<?php

declare(strict_types=1);

namespace Modules\AfterburnerDispatch\Support;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use ZipArchive;

if (!class_exists(UpdateManager::class, false)) {
    class UpdateManager
    {
        public const string MIN_PHP_VERSION = '8.3.37';
        public const string MAX_PHP_EXCLUSIVE = '8.4.0';
        public const string RECOMMENDED_PHP_VERSION = '8.3.37';

        /**
         * Validates every entry in a ZIP archive against Zip-Slip path traversal,
         * absolute paths, null bytes, and symlink attacks before extraction.
         *
         * @throws \RuntimeException if any unsafe entry is detected.
         */
        public static function assertSafeZipArchive(ZipArchive $zip): void
        {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $rawName = $zip->getNameIndex($i);
                if (!is_string($rawName) || $rawName === '') {
                    throw new \RuntimeException('ZIP archive contains an empty or unreadable entry name.');
                }

                // Reject null bytes
                if (str_contains($rawName, "\0")) {
                    throw new \RuntimeException('Blocked unsafe ZIP entry containing a null byte.');
                }

                // Normalize directory separators
                $normalized = str_replace('\\', '/', $rawName);

                // Reject absolute Unix/Windows/UNC paths (e.g. /etc/passwd, C:/..., //server/...)
                if (str_starts_with($normalized, '/') || preg_match('/^[A-Za-z]:\//', $normalized) === 1) {
                    throw new \RuntimeException('Blocked Zip-Slip attempt (absolute path): ' . $rawName);
                }

                // Reject any parent directory traversal segments (.. or .)
                $segments = explode('/', $normalized);
                foreach ($segments as $seg) {
                    if ($seg === '..') {
                        throw new \RuntimeException('Blocked Zip-Slip path traversal attempt: ' . $rawName);
                    }
                }

                // Reject POSIX symlinks inside ZIP archives (external_attributes mode 0120000 / 0xA000)
                $stat = $zip->statIndex($i);
                if (is_array($stat) && isset($stat['external_attributes'])) {
                    $unixMode = (((int) $stat['external_attributes']) >> 16) & 0xF000;
                    if ($unixMode === 0xA000) {
                        throw new \RuntimeException('Blocked unsafe symlink entry inside ZIP archive: ' . $rawName);
                    }
                }
            }
        }

        public const string CACHE_KEY = 'routerequest_github_update_v3_0';

        public static function getRepo(): string
        {
            return trim((string) config('afterburner.github_repo', 'ffpoke/phpvms7-AfterburnerDispatch')) ?: 'ffpoke/phpvms7-AfterburnerDispatch';
        }

                public static function getCompressionCapabilities(): array
        {
            $hasZstd = function_exists('zstd_uncompress') && function_exists('zstd_compress');
            $hasZip = class_exists(\ZipArchive::class);
            $hasZlib = function_exists('gzinflate') && function_exists('gzdeflate');

            return [
                'zstd_ready'            => $hasZstd,
                'zip_available'         => $hasZip,
                'zlib_available'        => $hasZlib,
                'active_format'         => $hasZstd ? 'zstd (zip fallback)' : 'zip',
                'preferred_next_format' => $hasZstd ? 'zstd' : 'zip',
            ];
        }

        public static function decodeZstdPayload(string $bytes): ?string
        {
            if (!function_exists('zstd_uncompress')) {
                return null;
            }
            $decoded = @zstd_uncompress($bytes);
            return is_string($decoded) ? $decoded : null;
        }

                public const string DRM_STRICT_FILENAME_REGEX = '/^Afterburner(?:Dispatch)?-phpvms7?-module-v\d+\.\d+\.\d+(?:-(?:alpha|beta|rc)\.\d+)?(?:-php83)?-DRM-Client\.(?:zip(?:\.zst)?)$/i';
        public const string PUBLIC_KEY_B64 = 'MwG16GpOXANYFMeNeV/IJr9eH3YDPASAo8QdkXaFsu0=';

        public static function isValidDrmReleaseFilename(string $filename): bool
        {
            return (bool) preg_match(self::DRM_STRICT_FILENAME_REGEX, basename($filename));
        }

        public static function sanitizeDropSubfolder(string $folder): string
        {
            $clean = str_replace(["\0", '\\'], ['', '/'], trim($folder));
            $clean = trim($clean, '/');
            $parts = array_filter(explode('/', $clean), static fn ($p) => $p !== '' && $p !== '.' && $p !== '..');
            $safe = implode('/', $parts);
            return $safe !== '' ? $safe : 'afterburner_updates';
        }

        public static function getDropFolderPath(): string
        {
            $cs = class_exists(ClientSettings::class) ? ClientSettings::all() : [];
            $sub = self::sanitizeDropSubfolder((string) ($cs['update_drop_folder'] ?? 'afterburner_updates'));
            $base = storage_path('app');
            $target = $base . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $sub);
            if (!is_dir($target)) {
                @mkdir($target, 0755, true);
            }
            $realBase = realpath($base) ?: $base;
            $realTarget = realpath($target) ?: $target;
            if (!str_starts_with($realTarget, $realBase)) {
                return $base . DIRECTORY_SEPARATOR . 'afterburner_updates';
            }
            return $realTarget;
        }

        public static function verifySignedZipComment(string $zipPath, ZipArchive $zip): array
        {
            $comment = trim((string) ($zip->getArchiveComment() ?: ''));
            $meta = self::parseZipMetaHeader($zip);
            $meta['sig_verified'] = false;
            if ($comment === '' || !str_contains($comment, '|sig=')) {
                return $meta;
            }
            $sigPos = strrpos($comment, '|sig=');
            $unsigned = substr($comment, 0, $sigPos);
            $sigB64 = trim(substr($comment, $sigPos + 5));
            $shaMatch = [];
            if (!preg_match('/\|sha256=([a-f0-9]{64})/i', $unsigned, $shaMatch)) {
                throw new \RuntimeException('Signed AB-META ZIP comment is missing sha256 digest.');
            }
            $expectedSha = strtolower($shaMatch[1]);
            $raw = @file_get_contents($zipPath);
            if (!is_string($raw) || $raw === '') {
                throw new \RuntimeException('Unable to read ZIP archive for rear integrity verification.');
            }
            $eocdPos = strrpos($raw, "\x50\x4b\x05\x06");
            if ($eocdPos === false) {
                throw new \RuntimeException('Incomplete or corrupted ZIP archive (missing EOCD rear trailer).');
            }
            $computedSha = hash('sha256', substr($raw, 0, $eocdPos + 20) . "\x00\x00");
            if (!hash_equals($expectedSha, $computedSha)) {
                throw new \RuntimeException('Blocked update: ZIP payload SHA-256 does not match signed AB-META rear trailer.');
            }
            if (!function_exists('sodium_crypto_sign_verify_detached')) {
                throw new \RuntimeException('PHP libsodium Ed25519 verification is required to verify signed updates.');
            }
            $pubKey = base64_decode(self::PUBLIC_KEY_B64, true);
            $sigBytes = base64_decode($sigB64, true);
            if ($pubKey === false || $sigBytes === false || strlen($sigBytes) !== 64 || !sodium_crypto_sign_verify_detached($sigBytes, $unsigned, $pubKey)) {
                throw new \RuntimeException('Blocked update: Ed25519 signature verification on AB-META rear trailer failed!');
            }
            $meta['sig_verified'] = true;
            $meta['sha256'] = $expectedSha;
            return $meta;
        }

        public static function scanDropFolder(): array
        {
            $dir = self::getDropFolderPath();
            $found = [];
            foreach (glob($dir . DIRECTORY_SEPARATOR . '*.zip') ?: [] as $file) {
                $base = basename($file);
                if (!self::isValidDrmReleaseFilename($base)) {
                    continue;
                }
                $zip = new ZipArchive();
                if ($zip->open($file) === true) {
                    try {
                        $meta = self::verifySignedZipComment($file, $zip);
                        $ver = $meta['version'] ?? null;
                        if ($ver === null && preg_match('/-v(\d+\.\d+\.\d+(?:-(?:alpha|beta|rc)\.\d+)?)-/i', $base, $m)) {
                            $ver = $m[1];
                        }
                        if ($ver !== null && ($meta['edition'] === null || $meta['edition'] === self::BUILD_EDITION)) {
                            $found[] = [
                                'path'         => $file,
                                'filename'     => $base,
                                'version'      => $ver,
                                'sig_verified' => !empty($meta['sig_verified']),
                            ];
                        }
                    } catch (\Throwable $e) {
                        // Skip invalid/corrupted/tampered archive during scan
                    } finally {
                        $zip->close();
                    }
                }
            }
            usort($found, static fn ($a, $b) => version_compare((string) $b['version'], (string) $a['version']));
            return $found;
        }

        public static function installFromDropFolder(): array
        {
            if (version_compare(PHP_VERSION, self::MIN_PHP_VERSION, '<') || version_compare(PHP_VERSION, self::MAX_PHP_EXCLUSIVE, '>=')) {
                return ['success' => false, 'message' => 'Afterburner Dispatch requires PHP ' . self::MIN_PHP_VERSION . '+ on the PHP 8.3 branch (<8.4.0). Detected PHP ' . PHP_VERSION . '.'];
            }
            if (!class_exists(ZipArchive::class)) {
                return ['success' => false, 'message' => 'PHP ZipArchive extension is required.'];
            }
            $dir = self::getDropFolderPath();
            $candidates = self::scanDropFolder();
            if (empty($candidates)) {
                return ['success' => false, 'message' => 'No valid strict-filename DRM Client ZIP found in fallback folder (' . $dir . '). Expected: Afterburner-phpvms-module-vX.Y.Z-DRM-Client.zip'];
            }
            $best = $candidates[0];
            $curVer = self::getCurrentVersion();
            if (version_compare((string) $best['version'], $curVer, '<=')) {
                return ['success' => false, 'message' => 'Fallback folder file ' . $best['filename'] . ' (v' . $best['version'] . ') is not newer than installed v' . $curVer . '.'];
            }

            $modulePath = base_path('modules/AfterburnerDispatch');
            if (!is_dir($modulePath) || !is_writable($modulePath)) {
                return ['success' => false, 'message' => 'The /modules/AfterburnerDispatch directory is not writable by PHP.'];
            }
            $tmpExtractDir = storage_path('app/routerequest_drop_extract_' . time());
            try {
                $zip = new ZipArchive();
                if ($zip->open($best['path']) !== true) {
                    return ['success' => false, 'message' => 'Failed to open fallback ZIP archive: ' . $best['filename']];
                }
                self::assertSafeZipArchive($zip);
                self::verifySignedZipComment($best['path'], $zip);
                self::assertZipHeaderCompatible($zip, false);
                File::makeDirectory($tmpExtractDir, 0755, true);
                $zip->extractTo($tmpExtractDir);
                $zip->close();

                $sourceDir = is_dir($tmpExtractDir . '/AfterburnerDispatch') ? ($tmpExtractDir . '/AfterburnerDispatch') : $tmpExtractDir;
                if (!is_file($sourceDir . '/module.json')) {
                    $dirs = File::directories($tmpExtractDir);
                    if (count($dirs) === 1 && is_file($dirs[0] . '/module.json')) {
                        $sourceDir = $dirs[0];
                    }
                }
                self::assertExtractedPackageCompatible($sourceDir, false);
                File::copyDirectory($sourceDir, $modulePath);
                File::deleteDirectory($tmpExtractDir);

                $installedDir = $dir . DIRECTORY_SEPARATOR . 'installed';
                if (!is_dir($installedDir)) {
                    @mkdir($installedDir, 0755, true);
                }
                @rename($best['path'], $installedDir . DIRECTORY_SEPARATOR . $best['filename']);

                try {
                    Cache::forget(self::CACHE_KEY . '_stable');
                    Cache::forget(self::CACHE_KEY . '_prerelease');
                    self::invalidateModuleOpcache(base_path('modules/AfterburnerDispatch'));
                    Artisan::call('optimize:clear');
                } catch (\Throwable $e) {}

                return [
                    'success' => true,
                    'message' => 'Installed v' . $best['version'] . ' from fallback folder (' . $best['filename'] . ')' . ($best['sig_verified'] ? ' [Ed25519 Verified]' : '') . ' and moved archive to installed/.',
                ];
            } catch (\Throwable $e) {
                if (is_dir($tmpExtractDir)) {
                    File::deleteDirectory($tmpExtractDir);
                }
                return ['success' => false, 'message' => 'Fallback folder install failed: ' . $e->getMessage()];
            }
        }

        public static function invalidateModuleOpcache(string $modulePath): void
        {
            try {
                if (function_exists('opcache_invalidate') && is_dir($modulePath)) {
                    foreach (File::allFiles($modulePath) as $f) {
                        if (strtolower($f->getExtension()) === 'php') {
                            @opcache_invalidate($f->getRealPath() ?: $f->getPathname(), true);
                        }
                    }
                }
                if (function_exists('opcache_reset')) {
                    @opcache_reset();
                }
            } catch (\Throwable $e) {}
        }

        public static function getCurrentVersion(): string
        {
            return ltrim(trim((string) config('afterburner.version', '5.0.0-beta.17.3')), 'vV');
        }

        public static function allowsPreReleases(): bool
        {
            if (!class_exists(DrmEntitlements::class, false)) {
                require_once __DIR__ . '/DrmEntitlements.php';
            }
            $ent = DrmEntitlements::current(false);
            return !empty($ent['features']['prerelease_updates']) || ($ent['tier'] ?? '') === 'flagship';
        }

        public static function check(bool $force = false): array
        {
            $allowPre = self::allowsPreReleases();
            $cacheKey = self::CACHE_KEY . ($allowPre ? '_prerelease' : '_stable');

            if ($force) {
                try {
                    Cache::forget($cacheKey);
                } catch (\Throwable $e) {}
            }

            $currentVersion = self::getCurrentVersion();
            $repo = self::getRepo();

            $defaultData = [
                'checked'          => false,
                'repo'             => $repo,
                'channel'          => $allowPre ? 'Flagship (Stable + Pre-Releases)' : 'Stable Releases Only',
                'current_version'  => $currentVersion,
                'latest_version'   => $currentVersion,
                'is_prerelease'    => false,
                'update_available' => false,
                'release_name'     => null,
                'changelog'        => null,
                'published_at'     => null,
                'download_url'     => null,
                'html_url'         => 'https://github.com/' . $repo . '/releases',
                'error'            => null,
            ];

            $fetchFn = function () use ($repo, $currentVersion, $allowPre, $defaultData) {
                try {
                    $url = $allowPre
                        ? ('https://api.github.com/repos/' . $repo . '/releases?per_page=10')
                        : ('https://api.github.com/repos/' . $repo . '/releases/latest');

                    $response = Http::withHeaders([
                        'User-Agent' => 'phpVMS7-AfterburnerDispatch-Updater/5.0.0-beta.17.3 (ffpoke/phpvms7-AfterburnerDispatch)',
                        'Accept'     => 'application/vnd.github+json',
                    ])->timeout(8)->get($url);

                    if ($response->status() === 404) {
                        $defaultData['checked'] = true;
                        return $defaultData;
                    }

                    if (!$response->successful()) {
                        $defaultData['error'] = 'GitHub API returned HTTP ' . $response->status();
                        return $defaultData;
                    }

                    $rawBody = $response->body();
                    if ($rawBody === '' || !json_validate($rawBody)) {
                        $defaultData['checked'] = true;
                        return $defaultData;
                    }
                    $json = json_decode($rawBody, true);
                    $releaseObj = null;

                    if ($allowPre && is_array($json)) {
                        foreach ($json as $rel) {
                            if (is_array($rel) && empty($rel['draft']) && !empty($rel['tag_name'])) {
                                $releaseObj = $rel;
                                break;
                            }
                        }
                    } elseif (is_array($json) && !empty($json['tag_name'])) {
                        $releaseObj = $json;
                    }

                    if (!$releaseObj || empty($releaseObj['tag_name'])) {
                        $defaultData['checked'] = true;
                        return $defaultData;
                    }

                    $latestTag = ltrim(trim((string) $releaseObj['tag_name']), 'vV');
                    $hasUpdate = version_compare($latestTag, $currentVersion, '>');

                    $downloadUrl = null;
                    $assetName = null;
                    $assetDigest = null;
                    $hasZstd = function_exists('zstd_uncompress');
                    if (!empty($releaseObj['assets']) && is_array($releaseObj['assets'])) {
                        $zipCandidate = null;
                        $zstCandidate = null;
                        foreach ($releaseObj['assets'] as $asset) {
                            $rawName = (string) ($asset['name'] ?? '');
                            if (!self::isValidDrmReleaseFilename($rawName) || empty($asset['browser_download_url'])) {
                                continue;
                            }
                            $lowerName = strtolower($rawName);
                            if (str_ends_with($lowerName, '.zip.zst')) {
                                $zstCandidate = $asset;
                            } elseif (str_ends_with($lowerName, '.zip')) {
                                $zipCandidate = $asset;
                            }
                        }
                        $chosen = ($hasZstd && $zstCandidate !== null) ? $zstCandidate : $zipCandidate;
                        if ($chosen !== null) {
                            $downloadUrl = (string) $chosen['browser_download_url'];
                            $assetName = (string) $chosen['name'];
                            $assetDigest = is_string($chosen['digest'] ?? null) ? trim($chosen['digest']) : null;
                        }
                    }

                    return [
                        'checked'          => true,
                        'repo'             => $repo,
                        'channel'          => $allowPre ? 'Flagship (Stable + Pre-Releases)' : 'Stable Releases Only',
                        'current_version'  => $currentVersion,
                        'latest_version'   => $latestTag,
                        'is_prerelease'    => !empty($releaseObj['prerelease']),
                        'update_available' => $hasUpdate,
                        'release_name'     => (string) ($releaseObj['name'] ?? ('v' . $latestTag)),
                        'changelog'        => (string) ($releaseObj['body'] ?? ''),
                        'published_at'     => !empty($releaseObj['published_at']) ? date('d.M.Y H:i', strtotime($releaseObj['published_at'])) : null,
                        'download_url'     => $downloadUrl,
                        'asset_name'       => $assetName,
                        'asset_digest'     => $assetDigest,
                        'html_url'         => (string) ($releaseObj['html_url'] ?? ('https://github.com/' . $repo . '/releases')),
                        'error'            => null,
                    ];
                } catch (\Throwable $e) {
                    $defaultData['error'] = $e->getMessage();
                    return $defaultData;
                }
            };

            try {
                return Cache::remember($cacheKey, 21600, $fetchFn);
            } catch (\Throwable $e) {
                return $fetchFn();
            }
        }

        public static function installLatestUpdate(): array
        {
            $info = self::check(true);

            if (empty($info['download_url'])) {
                return [
                    'success' => false,
                    'message' => 'No downloadable release ZIP found on GitHub (' . self::getRepo() . ').',
                ];
            }

            if (version_compare(PHP_VERSION, self::MIN_PHP_VERSION, '<') || version_compare(PHP_VERSION, self::MAX_PHP_EXCLUSIVE, '>=')) {
                return [
                    'success' => false,
                    'message' => 'Afterburner Dispatch v5.0.0-beta.17.3 requires PHP ' . self::MIN_PHP_VERSION . '+ on the PHP 8.3 branch (<8.4.0). Detected PHP ' . PHP_VERSION . '.',
                ];
            }

            if (!class_exists(ZipArchive::class)) {
                return [
                    'success' => false,
                    'message' => 'PHP ZipArchive extension is not enabled on this server. Please use the Direct Download ZIP button instead.',
                ];
            }

            $modulePath = base_path('modules/AfterburnerDispatch');
            if (!is_dir($modulePath) || !is_writable($modulePath)) {
                return [
                    'success' => false,
                    'message' => 'The /modules/AfterburnerDispatch directory is not writable by PHP on this web host. Please use the Direct Download ZIP button to update manually.',
                ];
            }

            $tmpZip = storage_path('app/routerequest_update_' . time() . '.zip');
            $tmpExtractDir = storage_path('app/routerequest_extract_' . time());

            try {
                $response = Http::withHeaders([
                    'User-Agent' => 'phpVMS7-AfterburnerDispatch-Updater/5.0.0-beta.17.3 (ffpoke/phpvms7-AfterburnerDispatch)',
                    'Accept'     => 'application/octet-stream, application/zip, */*',
                ])->timeout(45)->get($info['download_url']);

                if (!$response->successful()) {
                    return [
                        'success' => false,
                        'message' => 'Failed to download update archive from GitHub (HTTP ' . $response->status() . ').',
                    ];
                }

                File::put($tmpZip, $response->body());

                $zip = new ZipArchive();
                if ($zip->open($tmpZip) !== true) {
                    @unlink($tmpZip);
                    return [
                        'success' => false,
                        'message' => 'Downloaded file is not a valid ZIP archive.',
                    ];
                }

                self::verifySignedZipComment($tmpZip, $zip);
                self::assertZipHeaderCompatible($zip, false);
                self::assertSafeZipArchive($zip);
                File::makeDirectory($tmpExtractDir, 0755, true, true);
                $zip->extractTo($tmpExtractDir);
                $zip->close();
                @unlink($tmpZip);

                $sourceDir = $tmpExtractDir;
                if (is_dir($tmpExtractDir . '/AfterburnerDispatch') && file_exists($tmpExtractDir . '/AfterburnerDispatch/module.json')) {
                    $sourceDir = $tmpExtractDir . '/AfterburnerDispatch';
                } else {
                    $subdirs = File::directories($tmpExtractDir);
                    if (count($subdirs) === 1 && file_exists($subdirs[0] . '/module.json')) {
                        $sourceDir = $subdirs[0];
                    }
                }

                self::assertExtractedPackageCompatible($sourceDir, false);

                File::copyDirectory($sourceDir, $modulePath);
                File::deleteDirectory($tmpExtractDir);

                if (class_exists(SchemaHelper::class)) {
                    SchemaHelper::ensureRouteRequestsColumns(true);
                }

                try {
                    Artisan::call('migrate', ['--force' => true]);
                } catch (\Throwable $e) {}

                try {
                    Cache::forget(self::CACHE_KEY . '_stable');
                    Cache::forget(self::CACHE_KEY . '_prerelease');
                    self::invalidateModuleOpcache(base_path('modules/AfterburnerDispatch'));
                    Artisan::call('optimize:clear');
                } catch (\Throwable $e) {}

                return [
                    'success' => true,
                    'message' => 'Successfully updated Afterburner Dispatch to v' . ($info['latest_version'] ?? 'latest') . '! Caches and database schema have been refreshed.',
                ];
            } catch (\Throwable $e) {
                @unlink($tmpZip);
                if (is_dir($tmpExtractDir)) {
                    File::deleteDirectory($tmpExtractDir);
                }
                Log::error('Afterburner Dispatch 1-Click Update Error: ' . $e->getMessage());
                return [
                    'success' => false,
                    'message' => '1-Click Update encountered an error: ' . $e->getMessage(),
                ];
            }
        }

        /**
         * Evaluates installed PaxStudio version against the Master DRM Server's latest version
         * and minimum compatibility floor (default v2.22.0). Supports both minor & major updates.
         */
        public static function checkPaxStudio(array $entitlements): array
        {
            $installed = !empty($entitlements['paxstudio_installed']);
            $currentVer = DrmEntitlements::getPaxStudioInstalledVersion();
            $srvInfo = is_array($entitlements['paxstudio_update'] ?? null) ? $entitlements['paxstudio_update'] : [];

            $minVer = ltrim(trim((string) ($srvInfo['min_version'] ?? '2.22.0')), 'vV') ?: '2.22.0';
            $latestVer = ltrim(trim((string) ($srvInfo['latest_version'] ?? '2.25.1')), 'vV') ?: '2.25.1';
            $hasAutoZip = !empty($srvInfo['has_auto_zip']);

            $tooOld = ($installed && $currentVer !== null && version_compare($currentVer, $minVer, '<'));
            $updateAvailable = ($installed && $currentVer !== null && version_compare($latestVer, $currentVer, '>'));

            $updateType = 'minor';
            if ($updateAvailable && $currentVer !== null) {
                $curMajor = (int) explode('.', $currentVer)[0];
                $latMajor = (int) explode('.', $latestVer)[0];
                if ($latMajor > $curMajor) {
                    $updateType = 'major';
                }
            }

            return [
                'installed'        => $installed,
                'current_version'  => $currentVer,
                'min_version'      => $minVer,
                'latest_version'   => $latestVer,
                'too_old'          => $tooOld,
                'update_available' => $updateAvailable,
                'update_type'      => $updateType,
                'has_auto_zip'     => $hasAutoZip,
                'release_name'     => (string) ($srvInfo['release_name'] ?? ''),
                'published_at'     => (string) ($srvInfo['published_at'] ?? ''),
                'changelog'        => (string) ($srvInfo['changelog'] ?? ''),
            ];
        }

        /**
         * 1-Click Automatic Minor & Major Updater for PaxStudio via the Master DRM Server proxy.
         */
        public static function installPaxStudioUpdate(): array
        {
            if (!class_exists(\ZipArchive::class)) {
                return ['success' => false, 'message' => 'PHP ZipArchive extension is required for 1-Click PaxStudio updates.'];
            }

            $key = DrmEntitlements::getLicenseKey();
            $endpoint = DrmEntitlements::getBaseApi() . '/paxstudio/download';

            try {
                $response = Http::timeout(45)->withHeaders([
                    'X-Afterburner-License' => $key,
                    'X-Afterburner-Domain'  => url(''),
                ])->get($endpoint);

                if (!$response->successful()) {
                    $err = $response->json('error') ?? ('HTTP ' . $response->status());
                    return ['success' => false, 'message' => 'Could not download PaxStudio update from Master Server: ' . $err];
                }

                $tmpZip = storage_path('app/paxstudio_update_' . time() . '.zip');
                file_put_contents($tmpZip, $response->body());
                if (!empty($info['asset_digest']) && str_starts_with(strtolower((string) $info['asset_digest']), 'sha256:')) {
                    $expectedDigest = strtolower(substr((string) $info['asset_digest'], 7));
                    $actualDigest = hash_file('sha256', $tmpZip);
                    if (!is_string($actualDigest) || !hash_equals($expectedDigest, $actualDigest)) {
                        @unlink($tmpZip);
                        return ['success' => false, 'message' => 'Blocked GitHub update: Downloaded ZIP SHA-256 does not match GitHub Release digest!'];
                    }
                }
                if (!empty($info['asset_name']) && str_ends_with(strtolower((string) $info['asset_name']), '.zip.zst')) {
                    $zstBytes = @file_get_contents($tmpZip);
                    $decodedZip = is_string($zstBytes) ? self::decodeZstdPayload($zstBytes) : null;
                    if (!is_string($decodedZip) || !str_starts_with($decodedZip, 'PK')) {
                        @unlink($tmpZip);
                        return ['success' => false, 'message' => 'Failed to decompress Zstd DRM update (.zip.zst) — falling back to standard .zip is recommended.'];
                    }
                    file_put_contents($tmpZip, $decodedZip);
                }

                $zip = new \ZipArchive();
                if ($zip->open($tmpZip) !== true) {
                    @unlink($tmpZip);
                    return ['success' => false, 'message' => 'Downloaded PaxStudio archive is not a valid ZIP file.'];
                }

                self::assertSafeZipArchive($zip);

                $tmpExtractDir = storage_path('app/paxstudio_extract_' . time());
                File::makeDirectory($tmpExtractDir, 0755, true, true);
                $zip->extractTo($tmpExtractDir);
                $zip->close();
                @unlink($tmpZip);

                $sourceDir = $tmpExtractDir;
                if (is_dir($tmpExtractDir . '/PaxStudio') && file_exists($tmpExtractDir . '/PaxStudio/module.json')) {
                    $sourceDir = $tmpExtractDir . '/PaxStudio';
                } else {
                    $subdirs = File::directories($tmpExtractDir);
                    if (count($subdirs) === 1 && file_exists($subdirs[0] . '/module.json')) {
                        $sourceDir = $subdirs[0];
                    }
                }

                $targetDir = base_path('modules' . DIRECTORY_SEPARATOR . 'PaxStudio');
                if (!is_dir($targetDir)) {
                    File::makeDirectory($targetDir, 0755, true, true);
                }

                File::copyDirectory($sourceDir, $targetDir);
                File::deleteDirectory($tmpExtractDir);

                try {
                    self::invalidateModuleOpcache(base_path('modules/AfterburnerDispatch'));
                    Artisan::call('optimize:clear');
                } catch (\Throwable $e) {}

                DrmEntitlements::current(true);
                $newVer = DrmEntitlements::getPaxStudioInstalledVersion() ?? 'latest';

                return [
                    'success' => true,
                    'message' => 'PaxStudio updated automatically to v' . $newVer . ' and application cache cleared!',
                ];
            } catch (\Throwable $e) {
                return ['success' => false, 'message' => 'PaxStudio 1-Click Update failed: ' . $e->getMessage()];
            }
        }


        public const string BUILD_EDITION = 'drm-client';

        /**
         * Returns true if the currently installed RouteRequest version is a pre-release (-alpha, -beta, -rc).
         */
        public static function isCurrentVersionPrerelease(): bool
        {
            $cur = strtolower(self::getCurrentVersion());
            return str_contains($cur, '-alpha') || str_contains($cur, '-beta') || str_contains($cur, '-rc');
        }

        /**
         * Parses native ZIP archive comment header (RR-META|edition=...|version=...|min_php=...)
         * BEFORE extracting any files.
         */
        public static function parseZipMetaHeader(ZipArchive $zip): array
        {
            $comment = trim((string) ($zip->getArchiveComment() ?: ''));
            $meta = ['raw' => $comment, 'edition' => null, 'version' => null, 'min_php' => null];
            if (!str_starts_with($comment, 'AB-META|') && !str_starts_with($comment, 'RR-META|')) {
                return $meta;
            }
            foreach (explode('|', substr($comment, 8)) as $pair) {
                $parts = explode('=', $pair, 2);
                if (count($parts) === 2) {
                    $k = trim($parts[0]);
                    $v = trim($parts[1]);
                    if (in_array($k, ['edition', 'version', 'min_php'], true) && $v !== '') {
                        $meta[$k] = $v;
                    }
                }
            }
            return $meta;
        }

        /**
         * Pre-extraction guard using the native ZIP archive comment header.
         * Blocks cross-edition flashes (Standalone <-> DRM Client) and accidental downgrades.
         */
        private static function assertZipHeaderCompatible(ZipArchive $zip, bool $allowDowngrade = false): array
        {
            $meta = self::parseZipMetaHeader($zip);
            $expectedEdition = self::BUILD_EDITION;

            if ($meta['edition'] !== null && $meta['edition'] !== $expectedEdition) {
                throw new \RuntimeException(
                    "Blocked cross-edition install! This VA runs '{$expectedEdition}', but the ZIP header declares '{$meta['edition']}'."
                );
            }

            if ($meta['min_php'] !== null && version_compare(PHP_VERSION, $meta['min_php'], '<')) {
                throw new \RuntimeException(
                    "Update requires PHP {$meta['min_php']}+ (detected PHP " . PHP_VERSION . ")."
                );
            }

            if (!$allowDowngrade && $meta['version'] !== null) {
                $cur = self::getCurrentVersion();
                if (version_compare($meta['version'], $cur, '<=')) {
                    throw new \RuntimeException(
                        "Blocked downgrade / duplicate install: incoming v{$meta['version']} is not newer than installed v{$cur}."
                    );
                }
            }

            return $meta;
        }

        /**
         * Post-extraction secondary verification of module.json & DrmEntitlements.php
         * (protects against older ZIPs that predate the RR-META ZIP comment header).
         */
        private static function assertExtractedPackageCompatible(string $sourceDir, bool $allowDowngrade = false): array
        {
            $modJsonPath = $sourceDir . '/module.json';
            if (!file_exists($modJsonPath)) {
                throw new \RuntimeException('ZIP archive structure invalid (missing module.json).');
            }

            $raw = file_get_contents($modJsonPath);
            $mod = ($raw !== false && json_validate($raw)) ? json_decode($raw, true) : null;
            if (!is_array($mod)) {
                throw new \RuntimeException('module.json inside ZIP archive is unreadable or invalid JSON.');
            }

            $incomingVersion = ltrim(trim((string) ($mod['version'] ?? '')), 'vV');
            $incomingEdition = isset($mod['edition']) ? strtolower(trim((string) $mod['edition'])) : null;

            // Legacy fallback detection via DrmEntitlements.php
            if ($incomingEdition === null) {
                $drmFile = $sourceDir . '/Support/DrmEntitlements.php';
                if (file_exists($drmFile)) {
                    $drmTxt = (string) file_get_contents($drmFile);
                    $incomingEdition = str_contains($drmTxt, 'MASTER-FLAGSHIP-STANDALONE') ? 'standalone' : 'drm-client';
                }
            }

            $expectedEdition = self::BUILD_EDITION;
            if ($incomingEdition !== null && $incomingEdition !== $expectedEdition) {
                throw new \RuntimeException(
                    "Blocked cross-edition flash! Installed edition is '{$expectedEdition}', but archive contains '{$incomingEdition}'."
                );
            }

            if (!$allowDowngrade && $incomingVersion !== '') {
                $cur = self::getCurrentVersion();
                if (version_compare($incomingVersion, $cur, '<=')) {
                    throw new \RuntimeException(
                        "Blocked downgrade / duplicate install: archive version v{$incomingVersion} is not newer than installed v{$cur}."
                    );
                }
            }

            return [
                'version' => $incomingVersion ?: 'unknown',
                'edition' => $incomingEdition ?: $expectedEdition,
            ];
        }

        /**
         * 1-Click Revert to Last Stable GitHub Release (DRM Client Flagship Pre-Releases Only).
         * Allows downgrade while strictly enforcing `edition === drm-client` and Zip-Slip checks.
         */
        public static function revertToLastStable(): array
        {
            if (version_compare(PHP_VERSION, self::MIN_PHP_VERSION, '<') || version_compare(PHP_VERSION, self::MAX_PHP_EXCLUSIVE, '>=')) {
                return ['success' => false, 'message' => 'PHP ' . self::MIN_PHP_VERSION . '+ (PHP 8.3 branch only, <8.4.0) is required.'];
            }
            if (!class_exists(ZipArchive::class)) {
                return ['success' => false, 'message' => 'PHP ZipArchive extension is required.'];
            }

            try {
                $res = Http::withHeaders([
                    'User-Agent' => 'phpVMS7-AfterburnerDispatch-Updater/5.0.0-beta.17.3 (ffpoke/phpvms7-AfterburnerDispatch)',
                    'Accept'     => 'application/vnd.github+json',
                ])->timeout(15)->get('https://api.github.com/repos/' . self::GITHUB_REPO . '/releases/latest');

                if (!$res->successful() || !is_array($res->json())) {
                    return ['success' => false, 'message' => 'Could not fetch the latest stable release from GitHub (HTTP ' . $res->status() . ').'];
                }

                $rel = $res->json();
                $tag = ltrim((string) ($rel['tag_name'] ?? ''), 'vV');
                $dlUrl = (string) ($rel['zipball_url'] ?? '');
                foreach (($rel['assets'] ?? []) as $asset) {
                    $aName = strtolower((string) ($asset['name'] ?? ''));
                    if (str_ends_with($aName, '.zip') && !empty($asset['browser_download_url'])) {
                        $dlUrl = (string) $asset['browser_download_url'];
                        break;
                    }
                }

                if ($dlUrl === '') {
                    return ['success' => false, 'message' => 'No downloadable ZIP asset found on the latest stable release.'];
                }

                return self::downloadAndInstallModuleZip($dlUrl, 'Reverted Afterburner Dispatch back to Stable v' . ($tag ?: 'latest') . '!', true);
            } catch (\Throwable $e) {
                Log::error('Afterburner Dispatch Revert to Stable Error: ' . $e->getMessage());
                return ['success' => false, 'message' => 'Revert failed: ' . $e->getMessage()];
            }
        }

        /**
         * Shared Zip-Slip & Edition-Guarded installer for GitHub Releases on DRM Client.
         */
        private static function downloadAndInstallModuleZip(string $dlUrl, string $successMsg, bool $allowDowngrade = false): array
        {
            $modulePath = base_path('modules/AfterburnerDispatch');
            $tmpZip = storage_path('app/routerequest_gh_' . time() . '.zip');
            $tmpExtractDir = storage_path('app/routerequest_gh_extract_' . time());

            try {
                $response = Http::withHeaders([
                    'User-Agent' => 'phpVMS7-AfterburnerDispatch-Updater/5.0.0-beta.17.3',
                    'Accept'     => 'application/octet-stream, application/zip, */*',
                ])->timeout(45)->get($dlUrl);

                if (!$response->successful()) {
                    return ['success' => false, 'message' => 'Failed to download ZIP archive (HTTP ' . $response->status() . ').'];
                }

                File::put($tmpZip, $response->body());

                $zip = new ZipArchive();
                if ($zip->open($tmpZip) !== true) {
                    @unlink($tmpZip);
                    return ['success' => false, 'message' => 'Downloaded file is not a valid ZIP archive.'];
                }

                self::assertZipHeaderCompatible($zip, $allowDowngrade);
                self::assertSafeZipArchive($zip);
                File::makeDirectory($tmpExtractDir, 0755, true, true);
                $zip->extractTo($tmpExtractDir);
                $zip->close();
                @unlink($tmpZip);

                $sourceDir = $tmpExtractDir;
                if (is_dir($tmpExtractDir . '/AfterburnerDispatch') && file_exists($tmpExtractDir . '/AfterburnerDispatch/module.json')) {
                    $sourceDir = $tmpExtractDir . '/AfterburnerDispatch';
                } else {
                    $subdirs = File::directories($tmpExtractDir);
                    if (count($subdirs) === 1 && file_exists($subdirs[0] . '/module.json')) {
                        $sourceDir = $subdirs[0];
                    }
                }

                self::assertExtractedPackageCompatible($sourceDir, $allowDowngrade);

                File::copyDirectory($sourceDir, $modulePath);
                File::deleteDirectory($tmpExtractDir);

                if (class_exists(SchemaHelper::class)) {
                    SchemaHelper::ensureRouteRequestsColumns(true);
                }
                try {
                    Artisan::call('migrate', ['--force' => true]);
                } catch (\Throwable $e) {}
                try {
                    Cache::forget(self::CACHE_KEY . '_stable');
                    Cache::forget(self::CACHE_KEY . '_prerelease');
                    self::invalidateModuleOpcache(base_path('modules/AfterburnerDispatch'));
                    Artisan::call('optimize:clear');
                } catch (\Throwable $e) {}

                return ['success' => true, 'message' => $successMsg];
            } catch (\Throwable $e) {
                @unlink($tmpZip);
                if (is_dir($tmpExtractDir)) {
                    File::deleteDirectory($tmpExtractDir);
                }
                Log::error('Afterburner Dispatch Update Error: ' . $e->getMessage());
                return ['success' => false, 'message' => 'Update blocked / failed: ' . $e->getMessage()];
            }
        }
    }
}
