<?php

declare(strict_types=1);

namespace Modules\AfterburnerDispatch\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

if (!class_exists(InstallTelemetry::class, false)) {
    /**
     * Lightweight, Fail-Open Installation & VA-Relayed Companion Telemetry (v5.0.0-beta.17.3).
     *
     * - Sends non-PII installation metadata (domain, VA name, version, PHP version,
     *   activation status) to AfterburnerServer once per 24h.
     * - Relays opt-in, zero-PII Companion App heartbeats (Option A) throttled to
     *   1 ping per anonymous install_hash per 24h. Never blocks or crashes the VA.
     */
    final class InstallTelemetry
    {
        private const string CACHE_KEY = 'rr_install_telemetry_last_v1';

        public static function pingIfDue(string $event = 'install_heartbeat', bool $force = false): void
        {
            if (PHP_SAPI === 'cli' && !$force) {
                return;
            }

            $ver = UpdateManager::getCurrentVersion();
            $key = DrmEntitlements::getLicenseKey();
            $status = ($key !== '') ? 'activated' : 'unactivated';
            $fingerprint = $ver . '|' . $status;

            if (!$force) {
                try {
                    if (Cache::get(self::CACHE_KEY) === $fingerprint) {
                        return;
                    }
                    Cache::put(self::CACHE_KEY, $fingerprint, now()->addHours(24));
                } catch (\Throwable $e) {
                    return;
                }
            }

            try {
                $endpoint = DrmEntitlements::getBaseApi() . '/telemetry/ping';
                Http::withHeaders([
                    'User-Agent' => 'phpVMS7-AfterburnerDispatch-Telemetry/' . $ver,
                    'Accept'     => 'application/json',
                ])->timeout(3)->connectTimeout(2)->post($endpoint, [
                    'domain'             => rtrim((string) url(''), '/'),
                    'app_name'           => substr((string) config('app.name', 'phpVMS VA'), 0, 120),
                    'module_version'     => $ver,
                    'edition'            => 'drm-client',
                    'php_version'        => PHP_VERSION,
                    'license_status'     => $status,
                    'license_key_prefix' => $key !== '' ? substr($key, 0, 12) : '',
                    'event'              => $event,
                ]);
            } catch (\Throwable $e) {
                // Fail-open
            }
        }

        /**
         * Relays an opt-in, anonymous Companion App heartbeat to AfterburnerServer (Option A).
         * Throttled to once per 24h per anonymous install_hash; strips all PII before relay.
         *
         * @param array<string, mixed> $payload
         * @return array<string, mixed>
         */
        public static function relayCompanionHeartbeat(array $payload): array
        {
            $rawId = trim((string) ($payload['install_id'] ?? ''));
            if ($rawId === '') {
                return ['success' => false, 'relayed' => false, 'message' => 'Missing anonymous install_id.'];
            }

            // Hash the random UUID again on the VA side so raw client UUID never leaves the VA
            $installHash = substr(hash('sha256', 'ab_comp_v1|' . $rawId), 0, 32);
            $throttleKey = 'ab_comp_telem_24h_' . $installHash;

            try {
                if (Cache::get($throttleKey)) {
                    return ['success' => true, 'relayed' => false, 'throttled' => true, 'message' => 'Already recorded within 24h.'];
                }
                Cache::put($throttleKey, 1, now()->addHours(24));
            } catch (\Throwable $e) {
                return ['success' => true, 'relayed' => false];
            }

            $allowedFeatures = ['hud', 'wind_widget', 'weather_scout', 'scenery', 'staff_console', 'navigraph', 'metar_sheet'];
            $cleanFeatures = [];
            if (is_array($payload['features'] ?? null)) {
                foreach ($payload['features'] as $f) {
                    $fk = strtolower(trim((string) $f));
                    if (in_array($fk, $allowedFeatures, true)) {
                        $cleanFeatures[$fk] = true;
                    }
                }
            }

            $theme = strtolower(trim((string) ($payload['theme_mode'] ?? 'system')));
            if (!in_array($theme, ['system', 'light', 'dark', 'cockpit'], true)) {
                $theme = 'system';
            }

            $ver = UpdateManager::getCurrentVersion();
            $key = DrmEntitlements::getLicenseKey();
            $out = [
                'domain'             => rtrim((string) url(''), '/'),
                'module_version'     => $ver,
                'license_key_prefix' => $key !== '' ? substr($key, 0, 12) : '',
                'install_hash'       => $installHash,
                'app_version'        => substr(trim((string) ($payload['app_version'] ?? '')), 0, 24),
                'android_api'        => max(0, min(99, (int) ($payload['android_api'] ?? 0))),
                'abi'                => substr(trim((string) ($payload['abi'] ?? '')), 0, 24),
                'theme_mode'         => $theme,
                'features'           => array_keys($cleanFeatures),
                'error_count'        => max(0, min(999, (int) ($payload['error_count'] ?? 0))),
            ];

            // Relay fail-open to AfterburnerServer (2s connect / 3s total timeout)
            $relayed = false;
            try {
                $baseApi = method_exists(DrmEntitlements::class, 'getBaseApi') ? DrmEntitlements::getBaseApi() : '';
                if ($baseApi !== '') {
                    $res = Http::withHeaders([
                        'User-Agent' => 'phpVMS7-AfterburnerDispatch-Telemetry/' . $ver,
                        'Accept'     => 'application/json',
                    ])->timeout(3)->connectTimeout(2)->post($baseApi . '/telemetry/companion', $out);
                    $relayed = $res->successful();
                }
            } catch (\Throwable $e) {
                $relayed = false;
            }

            return [
                'success' => true,
                'relayed' => $relayed,
                'message' => 'Anonymous Companion telemetry recorded.',
            ];
        }

        /**
         * Reports a throttled (1/24h per airline) non-PII telemetry ping when a VA issues a
         * standard name-only boarding pass so the developer can remind the VA about custom branding.
         */
        public static function pingCustomBrandingNotice(string $airlineName, string $airlineIcao = ''): void
        {
            if (PHP_SAPI === 'cli') {
                return;
            }
            $alClean = substr(trim($airlineName), 0, 120);
            $icaoClean = substr(strtoupper(trim($airlineIcao)), 0, 12);
            $cacheKey = 'rr_bp_branding_ping_v1_' . md5(strtolower($alClean . '|' . $icaoClean));

            try {
                if (Cache::get($cacheKey)) {
                    return;
                }
                Cache::put($cacheKey, 1, now()->addHours(24));
            } catch (\Throwable $e) {
                return;
            }

            try {
                $ver = UpdateManager::getCurrentVersion();
                $key = DrmEntitlements::getLicenseKey();
                $endpoint = DrmEntitlements::getBaseApi() . '/telemetry/ping';
                Http::withHeaders([
                    'User-Agent' => 'phpVMS7-AfterburnerDispatch-Telemetry/' . $ver,
                    'Accept'     => 'application/json',
                ])->timeout(2)->connectTimeout(2)->post($endpoint, [
                    'domain'             => rtrim((string) url(''), '/'),
                    'app_name'           => substr((string) config('app.name', 'phpVMS VA'), 0, 120),
                    'airline_name'       => $alClean,
                    'airline_icao'       => $icaoClean,
                    'module_version'     => $ver,
                    'edition'            => 'drm-client',
                    'php_version'        => PHP_VERSION,
                    'license_status'     => ($key !== '') ? 'activated' : 'unactivated',
                    'license_key_prefix' => $key !== '' ? substr($key, 0, 12) : '',
                    'event'              => 'boarding_pass_custom_branding',
                ]);
            } catch (\Throwable $e) {
                // Fail-open
            }
        }
    }
}
