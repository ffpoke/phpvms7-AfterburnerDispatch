<?php

declare(strict_types=1);

namespace Modules\AfterburnerDispatch\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

if (!class_exists(CacheHealthService::class, false)) {
    /**
     * Comprehensive Shared-Hosting & VPS Cache, Database, PHP-FPM Workers, Deep OPcache & Scenario Diagnostics (v5.0.0-beta.17.3).
     *
     * Safely probes every PHP/Laravel/Database/FPM/Server caching layer without crashing or blocking slow hosts
     * (all network probes enforce <=350ms connect timeouts and all filesystem/SQL probes are fail-open).
     */
    final class CacheHealthService
    {
        public static function getGuideUrl(): string
        {
            $repo = trim((string) config('afterburner.github_repo', 'ffpoke/phpvms7-AfterburnerDispatch')) ?: 'ffpoke/phpvms7-AfterburnerDispatch';
            return 'https://github.com/' . $repo . '/blob/main/CACHING-GUIDE.md';
        }

        public static function detectCacheEnvKey(): string
        {
            try {
                $cfgPath = base_path('config/cache.php');
                if (is_file($cfgPath) && is_readable($cfgPath)) {
                    $raw = (string) @file_get_contents($cfgPath);
                    if (str_contains($raw, "'CACHE_STORE'") || str_contains($raw, '"CACHE_STORE"')) {
                        return 'CACHE_STORE';
                    }
                }
            } catch (\Throwable $e) {}
            return 'CACHE_DRIVER';
        }

        /**
         * Runs the full multi-layer Database, PHP-FPM, OPcache, Application Cache, and Best-Scenario inspection.
         */
        public static function inspect(): array
        {
            $envKey = self::detectCacheEnvKey();
            $guideUrl = self::getGuideUrl();

            $activeDriver = strtolower(trim((string) config('cache.default', 'file')));
            if ($activeDriver === '') {
                $activeDriver = 'file';
            }

            $storeCfg = (array) config('cache.stores.' . $activeDriver, []);
            $storeDriver = strtolower(trim((string) ($storeCfg['driver'] ?? $activeDriver)));

            // 0) Detect System RAM (if readable on Linux)
            $ramInfo = self::inspectSystemRam();
            $ramMb = $ramInfo['total_mb']; // null on locked-down shared hosts

            // 1) Probe installed & reachable fast engines (zero-install detection)
            $apcuLoaded  = extension_loaded('apcu') && function_exists('apcu_enabled');
            $apcuEnabled = $apcuLoaded && @apcu_enabled();
            $apcuCli     = $apcuEnabled && in_array(strtolower((string) ini_get('apc.enable_cli')), ['1', 'on', 'true'], true);
            $apcuHealth  = self::inspectApcuMemory($apcuEnabled);

            $phpredisLoaded = extension_loaded('redis') && class_exists(\Redis::class);
            $predisLoaded   = class_exists(\Predis\Client::class);
            $redisProbe     = self::probeRedisServer($phpredisLoaded, $predisLoaded);

            $memcachedLoaded = extension_loaded('memcached') && class_exists(\Memcached::class);
            $memcachedProbe  = self::probeMemcachedServer($memcachedLoaded);

            $octaneLoaded = extension_loaded('swoole') || extension_loaded('openswoole') || function_exists('frankenphp_handle_request');
            $dynamoLoaded = class_exists(\Aws\DynamoDb\DynamoDbClient::class);

            $cacheDir = storage_path('framework/cache');
            $fileWritable = is_dir($cacheDir) ? is_writable($cacheDir) : is_writable(storage_path('framework'));
            $isTmpfs = self::isPathOnTmpfs($cacheDir);

            // 2) Active Data Cache Evaluation
            $activeEngineLabel = strtoupper($activeDriver);
            $activeStatus = 'pass';
            $activeNote = '';

            if ($storeDriver === 'octane') {
                $activeEngineLabel = 'Laravel Octane (In-Process RAM)';
                $activeStatus = 'pass';
                $activeNote = 'Optimal ultra-low-latency in-process cache.';
            } elseif ($storeDriver === 'apc' || $storeDriver === 'apcu') {
                $activeEngineLabel = 'APCu (Local Shared RAM)';
                $activeStatus = $apcuEnabled ? ($apcuHealth['thrashing'] ? 'warn' : 'pass') : 'fail';
                $activeNote = !$apcuEnabled
                    ? 'Cache is set to apc, but PHP apcu extension is disabled!'
                    : ('Single-server RAM speed (shm: ' . $apcuHealth['shm_size'] . $apcuHealth['usage_note'] . '; CLI: ' . ($apcuCli ? 'ON' : 'OFF — safe, pairing tokens use MySQL') . ').');
            } elseif ($storeDriver === 'redis') {
                $clientType = $phpredisLoaded ? 'phpredis C ext' : ($predisLoaded ? 'Predis PHP' : 'missing client');
                $engineName = $redisProbe['engine'] ?? 'Redis';
                $activeEngineLabel = $engineName . ' (' . $clientType . ')';
                if (!empty($redisProbe['reachable'])) {
                    $activeStatus = 'pass';
                    $verPart = !empty($redisProbe['version']) ? (' v' . $redisProbe['version']) : '';
                    $activeNote = 'Optimal production cache (' . $engineName . $verPart . ' responding via ' . $clientType . ').'
                        . (!$phpredisLoaded && $predisLoaded ? ' Tip: Enabling the C phpredis extension gives 2–3× faster Redis calls than Predis.' : '');
                } else {
                    $activeStatus = 'fail';
                    $activeNote = 'Configured for Redis, but live PING failed (' . ($redisProbe['error'] ?? 'unreachable') . ').';
                }
            } elseif ($storeDriver === 'memcached') {
                $activeEngineLabel = 'Memcached';
                $activeStatus = !empty($memcachedProbe['reachable']) ? 'pass' : 'fail';
                $activeNote = !empty($memcachedProbe['reachable'])
                    ? 'Fast in-memory object cache responding (' . ($memcachedProbe['version'] ?? 'OK') . ').'
                    : 'Configured for Memcached, but server did not respond (' . ($memcachedProbe['error'] ?? 'unreachable') . ').';
            } elseif ($storeDriver === 'failover') {
                $chain = implode(' → ', (array) ($storeCfg['stores'] ?? []));
                $activeEngineLabel = 'Laravel Failover (' . ($chain ?: 'multi-store') . ')';
                $activeStatus = 'pass';
                $activeNote = 'High-availability multi-store failover chain active.';
            } elseif ($storeDriver === 'file') {
                $activeEngineLabel = $isTmpfs ? 'File Cache on Linux RAM Disk (tmpfs)' : 'File Cache (Local Disk)';
                $activeStatus = $fileWritable ? 'pass' : 'fail';
                $activeNote = !$fileWritable
                    ? 'storage/framework/cache is NOT writable!'
                    : ($isTmpfs
                        ? 'Mounted on tmpfs RAM disk — near in-memory speed.'
                        : 'Reliable universal fallback (ideal for <=512MB RAM or SSD shared hosting without APCu/Redis).');
            } elseif ($storeDriver === 'database') {
                $tbl = (string) ($storeCfg['table'] ?? 'cache');
                $hasTbl = false;
                try {
                    $hasTbl = Schema::hasTable($tbl);
                } catch (\Throwable $e) {}
                $activeEngineLabel = 'Database Cache (SQL table `' . $tbl . '`)';
                $activeStatus = $hasTbl ? 'warn' : 'fail';
                $activeNote = $hasTbl
                    ? 'Adds extra SQL queries on every cache read. Switching to APCu, Valkey/Redis, Memcached, or SSD file cache reduces DB load.'
                    : ('Configured for database cache, but SQL table `' . $tbl . '` was not found!');
            } elseif ($storeDriver === 'dynamodb') {
                $activeEngineLabel = 'AWS DynamoDB';
                $activeStatus = $dynamoLoaded ? 'pass' : 'warn';
                $activeNote = $dynamoLoaded ? 'Cloud NoSQL cache active.' : 'AWS SDK not detected.';
            } elseif ($storeDriver === 'storage') {
                $activeEngineLabel = 'Laravel Storage Disk Cache';
                $activeStatus = 'warn';
                $activeNote = 'Object/filesystem storage cache; slower than in-memory or local SSD file cache.';
            } elseif (in_array($storeDriver, ['array', 'null'], true)) {
                $activeEngineLabel = strtoupper($storeDriver) . ' (Caching DISABLED)';
                $activeStatus = 'warn';
                $activeNote = 'Caching is disabled! METARs, OSM gates, Scenery, and DRM lookups repeat on every request.';
            }

            // 3) Zero-Install / Minimal-Config Quick Wins
            $quickWins = [];
            $isSlowDriver = in_array($storeDriver, ['file', 'database', 'storage', 'array', 'null'], true) && !$isTmpfs;

            if ($isSlowDriver) {
                if (!empty($redisProbe['reachable'])) {
                    $eng = $redisProbe['engine'] ?? 'Redis';
                    $ver = !empty($redisProbe['version']) ? (' v' . $redisProbe['version']) : '';
                    $quickWins[] = [
                        'priority' => 1,
                        'driver'   => 'redis',
                        'title'    => 'Zero-Install Speedup Ready: ' . $eng . $ver . ' is ALREADY running!',
                        'action'   => 'Set `' . $envKey . '=redis` in `.env` and run `php artisan optimize:clear` (no installs needed).',
                    ];
                }
                if ($apcuEnabled && ($ramMb === null || $ramMb >= 768)) {
                    $quickWins[] = [
                        'priority' => 2,
                        'driver'   => 'apc',
                        'title'    => 'Zero-Install Speedup Ready: PHP APCu is ALREADY enabled (' . $apcuHealth['shm_size'] . ')!',
                        'action'   => 'Fastest single-server/shared-hosting boost with zero daemon overhead — set `' . $envKey . '=apc` in `.env` and run `php artisan optimize:clear`.',
                    ];
                }
                if (!empty($memcachedProbe['reachable'])) {
                    $quickWins[] = [
                        'priority' => 3,
                        'driver'   => 'memcached',
                        'title'    => 'Zero-Install Speedup Ready: Memcached is ALREADY running!',
                        'action'   => 'Set `' . $envKey . '=memcached` in `.env` and run `php artisan optimize:clear`.',
                    ];
                }
                if (empty($quickWins) && $phpredisLoaded && empty($redisProbe['reachable'])) {
                    $quickWins[] = [
                        'priority' => 4,
                        'driver'   => 'redis_ext',
                        'title'    => 'PHP `redis` extension is already installed on this host',
                        'action'   => 'If your host provides a Redis/Valkey socket or port in cPanel/DirectAdmin, add `REDIS_HOST` + `' . $envKey . '=redis` to `.env`.',
                    ];
                }
                if (in_array($storeDriver, ['database', 'array', 'null'], true) && $fileWritable) {
                    $quickWins[] = [
                        'priority' => 5,
                        'driver'   => 'file',
                        'title'    => 'Instant Fallback Boost: Switch from `' . $storeDriver . '` to `file` cache',
                        'action'   => 'Zero installs required — set `' . $envKey . '=file` in `.env` to eliminate extra MySQL cache queries / enable persistent caching.',
                    ];
                }
            }

            // 4) Deep PHP OPcache Inspection (memory, interned strings, max files, hit rate, waste, cache_full, JIT CVE guard)
            $opcache = self::inspectOpcacheDeep($ramMb);
            if ($opcache['loaded'] && !$opcache['enabled']) {
                $quickWins[] = [
                    'priority' => 0,
                    'driver'   => 'opcache',
                    'title'    => 'Zero-Install Speedup Ready: PHP OPcache is installed but turned OFF!',
                    'action'   => 'Toggle `opcache.enable=1` in cPanel/DirectAdmin PHP Selector or `php.ini` for an immediate 2–5× PHP speedup.',
                ];
            }

            // 5) Database Type, Engine & Buffer Pool Inspection (MariaDB vs MySQL vs PostgreSQL vs SQLite)
            $dbHealth = self::inspectDatabase($ramMb);

            // 6) PHP-FPM Workers, SAPI & Memory Limit Inspection
            $fpmHealth = self::inspectPhpFpmAndSapi($ramMb);

            // 7) Session Driver & Redis Connection Guardrail
            $sessDriver = strtolower(trim((string) config('session.driver', 'file')));
            $sessConn   = strtolower(trim((string) config('session.connection', '')));
            $sessStatus = 'pass';
            $sessDetail = 'Driver: ' . strtoupper($sessDriver);
            if ($sessDriver === 'redis' && $sessConn === 'mysql') {
                $sessStatus = 'fail';
                $sessDetail .= ' — MISCONFIGURED! `SESSION_CONNECTION=mysql` will crash Redis sessions. Clear `SESSION_CONNECTION` or set it to `default`.';
            } elseif ($sessDriver === 'file' && !empty($redisProbe['reachable'])) {
                $sessDetail .= ' (Tip: ' . ($redisProbe['engine'] ?? 'Redis') . ' is already running — `SESSION_DRIVER=redis` is available.)';
            } elseif ($sessDriver === 'array') {
                $sessStatus = 'warn';
                $sessDetail .= ' (Non-persistent sessions — use `file`, `database`, or `redis` in production.)';
            }

            // 8) Laravel Compiled Caches (php artisan optimize)
            $cfgCached   = method_exists(app(), 'configurationIsCached') && app()->configurationIsCached();
            $routeCached = method_exists(app(), 'routesAreCached') && app()->routesAreCached();
            $evCached    = method_exists(app(), 'eventsAreCached') && app()->eventsAreCached();
            $optStatus   = ($cfgCached && $routeCached) ? 'pass' : 'warn';
            $optDetail   = 'Config: ' . ($cfgCached ? 'Cached' : 'Uncached')
                . ' | Routes: ' . ($routeCached ? 'Cached' : 'Uncached')
                . ' | Events: ' . ($evCached ? 'Cached' : 'Uncached')
                . ((!$cfgCached || !$routeCached) ? ' — Run `php artisan optimize` for faster request boot.' : ' (Optimized)');

            // 9) Web Server, Edge CDN & Realpath Cache
            $realpathSize = (string) ini_get('realpath_cache_size') ?: 'default';
            $srvSoft = (string) ($_SERVER['SERVER_SOFTWARE'] ?? '');
            $edgeHints = [];
            if (!empty($_SERVER['HTTP_CF_RAY'])) { $edgeHints[] = 'Cloudflare Edge CDN'; }
            if (!empty($_SERVER['HTTP_X_QUIC_CLOUD'])) { $edgeHints[] = 'QUIC.cloud CDN'; }
            if (!empty($_SERVER['HTTP_X_VARNISH'])) { $edgeHints[] = 'Varnish Proxy'; }
            if (stripos($srvSoft, 'litespeed') !== false || !empty($_SERVER['X-LSCACHE'])) { $edgeHints[] = 'LiteSpeed / LSCache'; }
            elseif (stripos($srvSoft, 'nginx') !== false) { $edgeHints[] = 'Nginx'; }
            elseif (stripos($srvSoft, 'apache') !== false) { $edgeHints[] = 'Apache'; }

            $infraDetail = (empty($edgeHints) ? ($srvSoft ?: 'Standard PHP-FPM') : implode(' + ', $edgeHints))
                . ' | realpath_cache: ' . $realpathSize
                . ($ramMb !== null ? (' | Host RAM: ' . ($ramMb >= 1024 ? (round($ramMb / 1024, 1) . ' GB') : ($ramMb . ' MB'))) : ' | Host RAM: Restricted/Shared')
                . ' — Exclude /afterburner, /admin/* & /api/* from full-page HTML caching.';

            // 10) Best-Scenario Advisor (Combines DB + FPM + OPcache + Data Cache + RAM)
            $scenario = self::buildScenarioRecommendation($ramMb, $dbHealth, $fpmHealth, $opcache, $redisProbe, $apcuEnabled);

            usort($quickWins, static fn (array $a, array $b): int => ($a['priority'] ?? 9) <=> ($b['priority'] ?? 9));

            $detectedList = [];
            if ($opcache['enabled']) { $detectedList[] = 'OPcache (' . $opcache['memory_mb'] . 'M)'; }
            if (!empty($redisProbe['reachable'])) { $detectedList[] = ($redisProbe['engine'] ?? 'Redis') . ' (LIVE)'; }
            elseif ($phpredisLoaded) { $detectedList[] = 'ext-redis (installed)'; }
            if ($apcuEnabled) { $detectedList[] = 'APCu (' . $apcuHealth['shm_size'] . ')'; }
            if (!empty($memcachedProbe['reachable'])) { $detectedList[] = 'Memcached (LIVE)'; }
            elseif ($memcachedLoaded) { $detectedList[] = 'ext-memcached (installed)'; }
            if ($octaneLoaded) { $detectedList[] = 'Octane SAPI'; }
            if ($dynamoLoaded) { $detectedList[] = 'DynamoDB SDK'; }
            if ($fileWritable) { $detectedList[] = $isTmpfs ? 'File (tmpfs RAM)' : 'File (Disk)'; }

            $checks = [
                [
                    'name'   => 'Best-Scenario Profile',
                    'status' => 'pass',
                    'detail' => $scenario['title'] . ' — ' . $scenario['summary'],
                ],
                [
                    'name'   => 'Database Engine & Tuning',
                    'status' => $dbHealth['status'],
                    'detail' => $dbHealth['detail'],
                ],
                [
                    'name'   => 'PHP-FPM Workers & SAPI',
                    'status' => $fpmHealth['status'],
                    'detail' => $fpmHealth['detail'],
                ],
                [
                    'name'   => 'PHP OPcache & Bytecode',
                    'status' => $opcache['status'],
                    'detail' => $opcache['detail'],
                ],
                [
                    'name'   => 'Application Data Cache',
                    'status' => $activeStatus,
                    'detail' => 'Active: ' . $activeEngineLabel . ' (' . $envKey . '=' . $activeDriver . ') — ' . $activeNote
                        . ' | Available on host: ' . implode(', ', $detectedList),
                ],
                [
                    'name'   => 'Laravel Compiled Caches',
                    'status' => $optStatus,
                    'detail' => $optDetail,
                ],
                [
                    'name'   => 'Session Driver & Guardrail',
                    'status' => $sessStatus,
                    'detail' => $sessDetail,
                ],
                [
                    'name'   => 'Web Server, CDN & Host RAM',
                    'status' => 'pass',
                    'detail' => $infraDetail,
                ],
            ];

            if (!empty($quickWins)) {
                $top = $quickWins[0];
                array_unshift($checks, [
                    'name'   => 'Zero-Install Speedup Ready',
                    'status' => 'warn',
                    'detail' => $top['title'] . ' ' . $top['action'],
                ]);
            }

            return [
                'env_key'             => $envKey,
                'active_driver'       => $activeDriver,
                'active_engine_label' => $activeEngineLabel,
                'active_status'       => $activeStatus,
                'active_note'         => $activeNote,
                'db_status'           => $dbHealth['status'],
                'db_label'            => $dbHealth['engine_label'],
                'db_detail'           => $dbHealth['detail'],
                'fpm_status'          => $fpmHealth['status'],
                'fpm_label'           => $fpmHealth['sapi_label'],
                'fpm_detail'          => $fpmHealth['detail'],
                'opcache_enabled'     => $opcache['enabled'],
                'opcache_status'      => $opcache['status'],
                'opcache_detail'      => $opcache['detail'],
                'session_driver'      => $sessDriver,
                'session_status'      => $sessStatus,
                'session_detail'      => $sessDetail,
                'optimize_status'     => $optStatus,
                'optimize_detail'     => $optDetail,
                'infra_detail'        => $infraDetail,
                'scenario'            => $scenario,
                'detected_engines'    => $detectedList,
                'quick_wins'          => $quickWins,
                'guide_url'           => $guideUrl,
                'checks'              => $checks,
            ];
        }

        private static function inspectSystemRam(): array
        {
            try {
                if (@is_readable('/proc/meminfo')) {
                    $txt = (string) @file_get_contents('/proc/meminfo');
                    if (preg_match('/MemTotal:\s+(\d+)\s+kB/i', $txt, $m)) {
                        $totalMb = (int) round(((float) $m[1]) / 1024);
                        $availMb = null;
                        if (preg_match('/MemAvailable:\s+(\d+)\s+kB/i', $txt, $m2)) {
                            $availMb = (int) round(((float) $m2[1]) / 1024);
                        }
                        return ['total_mb' => $totalMb, 'avail_mb' => $availMb];
                    }
                }
            } catch (\Throwable $e) {}
            return ['total_mb' => null, 'avail_mb' => null];
        }

        private static function inspectDatabase(?int $ramMb): array
        {
            $connName = (string) config('database.default', 'mysql');
            $driver = 'unknown';
            $versionRaw = '';
            try {
                $driver = strtolower((string) DB::connection()->getDriverName());
            } catch (\Throwable $e) {
                return [
                    'status'       => 'warn',
                    'engine_type'  => 'unknown',
                    'engine_label' => strtoupper($connName),
                    'detail'       => 'Unable to inspect database engine (' . $e->getMessage() . ').',
                ];
            }

            if ($driver === 'sqlite') {
                try {
                    $v = DB::select('SELECT sqlite_version() AS v');
                    $versionRaw = (string) ($v[0]->v ?? '');
                } catch (\Throwable $e) {}
                return [
                    'status'       => 'warn',
                    'engine_type'  => 'sqlite',
                    'engine_label' => 'SQLite ' . $versionRaw,
                    'detail'       => 'SQLite ' . $versionRaw . ' detected — OK for local dev/tiny solo VAs, but single-writer locking bottlenecks concurrent PIREPs & Wingman lobbies. Recommend MariaDB 10.11+/11.4+ or MySQL 8.0/8.4 for production.',
                ];
            }

            if ($driver === 'pgsql') {
                $sharedBuf = '';
                $maxConn = '';
                try {
                    $v = DB::select('SELECT version() AS v');
                    $versionRaw = (string) ($v[0]->v ?? '');
                    $sb = DB::select('SHOW shared_buffers');
                    if (!empty($sb)) { $sharedBuf = ' | shared_buffers: ' . (string) ($sb[0]->shared_buffers ?? ''); }
                    $mc = DB::select('SHOW max_connections');
                    if (!empty($mc)) { $maxConn = ' | max_connections: ' . (string) ($mc[0]->max_connections ?? ''); }
                } catch (\Throwable $e) {}
                return [
                    'status'       => 'pass',
                    'engine_type'  => 'pgsql',
                    'engine_label' => 'PostgreSQL',
                    'detail'       => 'PostgreSQL detected' . $sharedBuf . $maxConn . ' — Set shared_buffers to ~25% of VPS RAM on dedicated/VPS servers.',
                ];
            }

            // MySQL / MariaDB / Percona
            $engineType = 'mysql';
            $engineLabel = 'MySQL';
            $bpMb = null;
            $maxConn = null;
            $trxCommit = null;
            $tableCache = null;

            try {
                $v = DB::select('SELECT VERSION() AS v');
                $versionRaw = (string) ($v[0]->v ?? '');
                if (stripos($versionRaw, 'mariadb') !== false) {
                    $engineType = 'mariadb';
                    $engineLabel = 'MariaDB ' . explode('-', $versionRaw)[0];
                } elseif (stripos($versionRaw, 'percona') !== false) {
                    $engineType = 'percona';
                    $engineLabel = 'Percona ' . explode('-', $versionRaw)[0];
                } else {
                    $engineLabel = 'MySQL ' . explode('-', $versionRaw)[0];
                }

                $vars = DB::select("SHOW VARIABLES WHERE Variable_name IN ('innodb_buffer_pool_size','max_connections','innodb_flush_log_at_trx_commit','table_open_cache')");
                foreach ($vars as $row) {
                    $k = strtolower((string) ($row->Variable_name ?? ''));
                    $val = (string) ($row->Value ?? '');
                    if ($k === 'innodb_buffer_pool_size') { $bpMb = (int) round(((float) $val) / (1024 * 1024)); }
                    elseif ($k === 'max_connections') { $maxConn = (int) $val; }
                    elseif ($k === 'innodb_flush_log_at_trx_commit') { $trxCommit = $val; }
                    elseif ($k === 'table_open_cache') { $tableCache = (int) $val; }
                }
            } catch (\Throwable $e) {}

            $status = 'pass';
            $notes = [];
            if ($bpMb !== null) {
                $notes[] = 'InnoDB Buffer Pool: ' . $bpMb . ' MB';
                if ($ramMb !== null && $ramMb >= 3500 && $bpMb <= 128) {
                    $status = 'warn';
                    $notes[] = '(Default 128M on a ' . round($ramMb / 1024, 1) . 'GB VPS — raising innodb_buffer_pool_size to 1G–1.5G cuts disk I/O dramatically)';
                } elseif ($bpMb < 64) {
                    $status = 'warn';
                    $notes[] = '(Very low buffer pool — aim for 128M+ on 1GB servers)';
                }
            }
            if ($maxConn !== null) {
                $notes[] = 'max_connections: ' . $maxConn;
            }
            if ($trxCommit !== null) {
                $notes[] = 'flush_log_at_trx_commit=' . $trxCommit . ($trxCommit === '1' ? ' (strict ACID; VPS option: 2 for faster writes)' : ' (fast buffered writes)');
            }
            if ($tableCache !== null) {
                $notes[] = 'table_open_cache: ' . $tableCache;
            }

            $detail = $engineLabel . ' (' . $driver . ')'
                . (!empty($notes) ? (' — ' . implode(' | ', $notes)) : '')
                . ($engineType === 'mariadb' ? ' [Optimal lightweight engine for phpVMS]' : '');

            return [
                'status'       => $status,
                'engine_type'  => $engineType,
                'engine_label' => $engineLabel,
                'buffer_mb'    => $bpMb,
                'detail'       => $detail,
            ];
        }

        private static function inspectPhpFpmAndSapi(?int $ramMb): array
        {
            $sapi = strtolower(PHP_SAPI);
            $memLimitRaw = trim((string) ini_get('memory_limit'));
            $memLimitMb = self::parseIniBytesToMb($memLimitRaw);
            $status = 'pass';
            $notes = [];

            $sapiLabel = match (true) {
                str_contains($sapi, 'fpm')       => 'PHP-FPM (' . $sapi . ')',
                str_contains($sapi, 'litespeed') => 'LiteSpeed LSAPI',
                str_contains($sapi, 'apache')    => 'Apache mod_php (' . $sapi . ')',
                str_contains($sapi, 'cgi')       => 'CGI/FastCGI (' . $sapi . ')',
                str_contains($sapi, 'franken')   => 'FrankenPHP',
                default                          => strtoupper($sapi),
            };

            if (str_contains($sapi, 'apache')) {
                $status = 'warn';
                $notes[] = 'Apache mod_php uses 2× more RAM than PHP-FPM — switch to PHP-FPM (event MPM) or LSAPI when possible.';
            } elseif (str_contains($sapi, 'cgi') && !str_contains($sapi, 'fpm')) {
                $notes[] = 'Standard CGI/FastCGI detected — PHP-FPM or LiteSpeed LSAPI scales better under concurrent traffic.';
            }

            // Live native PHP-FPM pool worker telemetry via fpm_get_status() (PHP 8.3 FPM built-in — zero file perms needed!)
            $fpmLive = null;
            if (function_exists('fpm_get_status')) {
                try {
                    $st = @fpm_get_status();
                    if (is_array($st)) {
                        $fpmLive = $st;
                        $pmMode = (string) ($st['process-manager'] ?? 'unknown');
                        $active = (int) ($st['active-processes'] ?? 0);
                        $idle   = (int) ($st['idle-processes'] ?? 0);
                        $total  = (int) ($st['total-processes'] ?? ($active + $idle));
                        $maxAct = (int) ($st['max-active-processes'] ?? 0);
                        $maxHit = (int) ($st['max-children-reached'] ?? 0);
                        $queue  = (int) ($st['listen-queue'] ?? 0);

                        $notes[] = 'Pool `' . (string) ($st['pool'] ?? 'www') . '` (pm=' . $pmMode . '): '
                            . $active . ' active / ' . $idle . ' idle (' . $total . ' total, peak ' . $maxAct . ')';

                        if ($maxHit > 0 || $queue > 0) {
                            $status = 'warn';
                            $notes[] = 'BOTTLENECK: max_children reached ' . $maxHit . '× (listen queue: ' . $queue . ') — raise pm.max_children if RAM allows!';
                        }
                    }
                } catch (\Throwable $e) {}
            }

            if ($memLimitMb !== null && $memLimitMb > 0 && $memLimitMb < 128) {
                $status = 'warn';
                $notes[] = 'memory_limit=' . $memLimitRaw . ' (low — 128M–256M recommended for phpVMS + Scenery/Fleet sync)';
            } else {
                $notes[] = 'memory_limit=' . ($memLimitRaw ?: 'default');
            }

            // Recommended pm.max_children calculation based on host RAM
            if ($ramMb !== null) {
                $reserve = $ramMb <= 1200 ? 450 : ($ramMb <= 2500 ? 768 : (int) round($ramMb * 0.45));
                $phpPoolMb = max(256, $ramMb - $reserve);
                $estChildren = max(4, (int) floor(($phpPoolMb / 50) * 0.80));
                $recMode = $ramMb <= 1200 ? 'ondemand' : ($ramMb <= 6000 ? 'dynamic' : 'static/dynamic');
                $notes[] = 'Recommended FPM target: pm=' . $recMode . ', pm.max_children≈' . $estChildren . ' (at ~50MB/worker w/ 20% headroom)';
            } elseif ($fpmLive === null) {
                $notes[] = 'Shared/managed worker pool — use `pm=ondemand` on <=1GB RAM or `pm=dynamic` on 2–4GB VPS (see Caching Guide).';
            }

            return [
                'status'     => $status,
                'sapi'       => $sapi,
                'sapi_label' => $sapiLabel,
                'fpm_live'   => $fpmLive,
                'detail'     => $sapiLabel . ' — ' . implode(' | ', $notes),
            ];
        }

        private static function inspectOpcacheDeep(?int $ramMb): array
        {
            $loaded = extension_loaded('Zend OPcache');
            $enabled = $loaded && in_array(strtolower((string) ini_get('opcache.enable')), ['1', 'on', 'true'], true);
            $memMb = (int) ini_get('opcache.memory_consumption') ?: 128;
            $internedMb = (int) ini_get('opcache.interned_strings_buffer') ?: 8;
            $maxFiles = (int) ini_get('opcache.max_accelerated_files') ?: 10000;
            $valTs = !in_array(strtolower((string) ini_get('opcache.validate_timestamps')), ['0', 'off', 'false'], true);
            $revalFreq = (int) ini_get('opcache.revalidate_freq');

            if (!$enabled) {
                return [
                    'loaded'    => $loaded,
                    'enabled'   => false,
                    'memory_mb' => $memMb,
                    'status'    => 'warn',
                    'detail'    => $loaded
                        ? 'Extension installed but DISABLED (`opcache.enable=0`). Enable in php.ini or cPanel PHP Selector for a 2–5× PHP speedup!'
                        : 'Not loaded. Enabling PHP OPcache is the #1 performance optimization on both shared hosting and VPS.',
                ];
            }

            $status = 'pass';
            $parts = [
                'mem=' . $memMb . 'M',
                'interned=' . $internedMb . 'M',
                'max_files=' . number_format($maxFiles),
                $valTs ? ('validate_timestamps=1 (freq ' . $revalFreq . 's)') : 'validate_timestamps=0 (VPS max speed)',
            ];
            $tips = [];

            if ($memMb < 128) {
                $status = 'warn';
                $tips[] = 'Increase opcache.memory_consumption to >=128M (192–256M on 2GB+ VPS) in php.ini';
            }
            if ($internedMb <= 8) {
                $tips[] = 'Bump opcache.interned_strings_buffer from 8M to 16M–32M (or 64M on 4GB+ VPS) in php.ini';
            }
            if ($maxFiles < 16000) {
                $tips[] = 'Raise opcache.max_accelerated_files to 20000 for phpVMS + modules';
            }

            if (function_exists('opcache_get_status')) {
                try {
                    $st = @opcache_get_status(false);
                    if (is_array($st)) {
                        $stats = is_array($st['opcache_statistics'] ?? null) ? $st['opcache_statistics'] : [];
                        $memUsage = is_array($st['memory_usage'] ?? null) ? $st['memory_usage'] : [];
                        if (isset($stats['opcache_hit_rate'])) {
                            $hr = round((float) $stats['opcache_hit_rate'], 1);
                            $parts[] = 'Hit Rate: ' . $hr . '%';
                            if ($hr < 98.0 && ((int) ($stats['hits'] ?? 0)) > 50) {
                                $status = 'warn';
                                $tips[] = 'Hit rate <98% — increase memory_consumption or max_accelerated_files';
                            }
                        }
                        if (isset($memUsage['current_wasted_percentage'])) {
                            $waste = round((float) $memUsage['current_wasted_percentage'], 1);
                            $parts[] = 'Wasted: ' . $waste . '%';
                            if ($waste > 5.0) {
                                $status = 'warn';
                                $tips[] = 'Wasted memory >5% — reload PHP-FPM or increase memory_consumption';
                            }
                        }
                        if (!empty($st['cache_full'])) {
                            $status = 'warn';
                            $tips[] = 'OPcache is FULL (cache_full=true)! Increase opcache.memory_consumption in php.ini (not FPM pool conf)';
                        }
                        if (!empty($stats['oom_restarts']) && ((int) $stats['oom_restarts']) > 0) {
                            $status = 'warn';
                            $tips[] = 'OOM restarts detected (' . (int) $stats['oom_restarts'] . ') — raise memory_consumption';
                        }
                    }
                } catch (\Throwable $e) {}
            }

            $jitVal = strtolower(trim((string) ini_get('opcache.jit')));
            $jitBuf = trim((string) ini_get('opcache.jit_buffer_size'));
            $jitActive = ($jitVal !== '' && !in_array($jitVal, ['0', 'off', 'disable', 'false'], true))
                && ($jitBuf !== '' && $jitBuf !== '0' && $jitBuf !== '0M');
            if ($jitActive && version_compare(PHP_VERSION, '8.3.38', '<')) {
                $status = 'warn';
                $tips[] = 'SECURITY WARNING: OPcache JIT active on PHP ' . PHP_VERSION . ' — upgrade to PHP 8.3.38+ or set opcache.jit=off (CVE-2026-150691)';
            } elseif ($jitActive) {
                $parts[] = 'JIT: ON (' . $jitBuf . ')';
            }

            $detail = 'Active (' . implode(' | ', $parts) . ')'
                . (!empty($tips) ? (' — Tips: ' . implode('; ', $tips) . '.') : '');

            return [
                'loaded'    => true,
                'enabled'   => true,
                'memory_mb' => $memMb,
                'status'    => $status,
                'detail'    => $detail,
            ];
        }

        private static function inspectApcuMemory(bool $enabled): array
        {
            $shm = trim((string) ini_get('apc.shm_size')) ?: '32M';
            if (!$enabled) {
                return ['shm_size' => $shm, 'thrashing' => false, 'usage_note' => ''];
            }
            $usageNote = '';
            $thrashing = false;
            try {
                if (function_exists('apcu_sma_info')) {
                    $sma = @apcu_sma_info(true);
                    if (is_array($sma) && !empty($sma['seg_size'])) {
                        $seg = (float) $sma['seg_size'];
                        $avail = (float) ($sma['avail_mem'] ?? 0);
                        $usedPct = $seg > 0 ? round((($seg - $avail) / $seg) * 100, 0) : 0;
                        $usageNote .= ', ' . $usedPct . '% used';
                        if ($usedPct >= 90) {
                            $thrashing = true;
                            $usageNote .= ' — NEAR FULL (raise apc.shm_size to 64M or use file cache on <=512MB RAM)';
                        }
                    }
                }
                if (function_exists('apcu_cache_info')) {
                    $ci = @apcu_cache_info(true);
                    if (is_array($ci) && !empty($ci['expunges']) && ((int) $ci['expunges']) > 5) {
                        $thrashing = true;
                        $usageNote .= ', ' . (int) $ci['expunges'] . ' full-evictions (increase apc.shm_size)';
                    }
                }
            } catch (\Throwable $e) {}
            return ['shm_size' => $shm, 'thrashing' => $thrashing, 'usage_note' => $usageNote];
        }

        private static function buildScenarioRecommendation(
            ?int $ramMb,
            array $dbHealth,
            array $fpmHealth,
            array $opcache,
            array $redisProbe,
            bool $apcuEnabled
        ): array {
            if ($ramMb === null) {
                return [
                    'tier'    => 'shared',
                    'title'   => 'Shared / Managed Hosting Profile',
                    'summary' => 'Best Stack: MariaDB/MySQL + ' . ($fpmHealth['sapi_label'] ?? 'PHP-FPM/LSAPI')
                        . ' + OPcache (128M / 16M interned) + '
                        . (!empty($redisProbe['reachable']) ? (($redisProbe['engine'] ?? 'Redis') . ' (LIVE)') : ($apcuEnabled ? 'APCu (32–64M)' : 'SSD File Cache'))
                        . ' + `php artisan optimize`.',
                ];
            }
            if ($ramMb <= 1200) {
                return [
                    'tier'    => 'low_ram_vps',
                    'title'   => 'Low-RAM VPS Profile (' . $ramMb . ' MB RAM)',
                    'summary' => 'Best Stack: MariaDB (InnoDB BP 128M–256M) + PHP-FPM (`pm=ondemand`, max_children 5–10) + OPcache (128M / 16M interned) + '
                        . ($ramMb <= 600 ? 'SSD `file` cache (zero extra RAM)' : ($apcuEnabled ? 'APCu (`apc.shm_size=32M–64M`)' : 'APCu (32–64M) or SSD `file` cache'))
                        . '.',
                ];
            }
            if ($ramMb <= 5000) {
                return [
                    'tier'    => 'mid_vps',
                    'title'   => 'Standard VPS / CloudPanel Profile (' . round($ramMb / 1024, 1) . ' GB RAM)',
                    'summary' => 'Best Stack: MariaDB (InnoDB BP 512M–1.5G, trx_commit=2) + PHP-FPM (`pm=dynamic`, max_children 18–45) + OPcache (192–256M / 32M interned / 20k files) + Valkey/Redis (`phpredis`) or APCu (64M).',
                ];
            }
            return [
                'tier'    => 'high_vps',
                'title'   => 'High-Memory Dedicated / VPS Profile (' . round($ramMb / 1024, 1) . ' GB RAM)',
                'summary' => 'Best Stack: MariaDB/MySQL (InnoDB BP 3–4G+, trx_commit=2) + PHP-FPM (`pm=static` or `dynamic`, max_children 60–110) + OPcache (256–512M / 64M interned / `validate_timestamps=0` on deploy) + Valkey/Redis (`phpredis`) + `artisan optimize`.',
            ];
        }

        private static function parseIniBytesToMb(string $val): ?int
        {
            $v = strtolower(trim($val));
            if ($v === '' || $v === '-1') {
                return null;
            }
            if (!preg_match('/^(\d+)\s*([kmg])?$/', $v, $m)) {
                return null;
            }
            $n = (int) $m[1];
            return match ($m[2] ?? '') {
                'g' => $n * 1024,
                'm' => $n,
                'k' => (int) round($n / 1024),
                default => (int) round($n / (1024 * 1024)),
            };
        }

        private static function probeRedisServer(bool $phpredisLoaded, bool $predisLoaded): array
        {
            if (!$phpredisLoaded && !$predisLoaded) {
                return ['reachable' => false, 'engine' => null, 'version' => null, 'error' => 'No PHP Redis client installed'];
            }

            $host = (string) config('database.redis.default.host', config('database.redis.cache.host', '127.0.0.1'));
            $port = (int) config('database.redis.default.port', config('database.redis.cache.port', 6379));
            $pass = config('database.redis.default.password', config('database.redis.cache.password', null));

            if ($phpredisLoaded) {
                try {
                    $r = new \Redis();
                    $ok = str_starts_with($host, '/')
                        ? @$r->connect($host, 0, 0.35)
                        : @$r->connect($host, $port > 0 ? $port : 6379, 0.35);
                    if (!$ok) {
                        return ['reachable' => false, 'engine' => null, 'version' => null, 'error' => 'Cannot connect to ' . $host . ':' . $port];
                    }
                    if (is_string($pass) && $pass !== '' && strtolower($pass) !== 'null') {
                        @$r->auth($pass);
                    }
                    $pong = @$r->ping();
                    if ($pong === false) {
                        @$r->close();
                        return ['reachable' => false, 'engine' => null, 'version' => null, 'error' => 'PING failed'];
                    }
                    $info = [];
                    try {
                        $rawInfo = @$r->info('server');
                        if (is_array($rawInfo)) {
                            $info = $rawInfo;
                        }
                    } catch (\Throwable $e) {}
                    @$r->close();

                    [$eng, $ver] = self::identifyRespEngine($info);
                    return ['reachable' => true, 'engine' => $eng, 'version' => $ver, 'error' => null];
                } catch (\Throwable $e) {
                    return ['reachable' => false, 'engine' => null, 'version' => null, 'error' => $e->getMessage()];
                }
            }

            try {
                $params = [
                    'scheme'  => str_starts_with($host, '/') ? 'unix' : 'tcp',
                    'host'    => $host,
                    'port'    => $port > 0 ? $port : 6379,
                    'timeout' => 0.35,
                ];
                if (is_string($pass) && $pass !== '' && strtolower($pass) !== 'null') {
                    $params['password'] = $pass;
                }
                $c = new \Predis\Client($params);
                $c->ping();
                $info = [];
                try {
                    $srv = $c->info('server');
                    if (is_array($srv)) {
                        $info = isset($srv['Server']) && is_array($srv['Server']) ? $srv['Server'] : $srv;
                    }
                } catch (\Throwable $e) {}
                $c->disconnect();

                [$eng, $ver] = self::identifyRespEngine($info);
                return ['reachable' => true, 'engine' => $eng, 'version' => $ver, 'error' => null];
            } catch (\Throwable $e) {
                return ['reachable' => false, 'engine' => null, 'version' => null, 'error' => $e->getMessage()];
            }
        }

        private static function identifyRespEngine(array $info): array
        {
            if (!empty($info['valkey_version'])) {
                return ['Valkey', (string) $info['valkey_version']];
            }
            if (!empty($info['dragonfly_version'])) {
                return ['DragonflyDB', (string) $info['dragonfly_version']];
            }
            if (!empty($info['garnet_version'])) {
                return ['Garnet', (string) $info['garnet_version']];
            }
            if (!empty($info['server_name']) && stripos((string) $info['server_name'], 'valkey') !== false) {
                return ['Valkey', (string) ($info['redis_version'] ?? '')];
            }
            return ['Redis', (string) ($info['redis_version'] ?? '')];
        }

        private static function probeMemcachedServer(bool $loaded): array
        {
            if (!$loaded) {
                return ['reachable' => false, 'version' => null, 'error' => 'ext-memcached not loaded'];
            }
            try {
                $servers = (array) config('cache.stores.memcached.servers', []);
                $host = (string) ($servers[0]['host'] ?? '127.0.0.1');
                $port = (int) ($servers[0]['port'] ?? 11211);
                $mc = new \Memcached();
                $mc->setOption(\Memcached::OPT_CONNECT_TIMEOUT, 300);
                $mc->setOption(\Memcached::OPT_POLL_TIMEOUT, 300);
                $mc->addServer($host, $port);
                $vers = @$mc->getVersion();
                if (is_array($vers)) {
                    foreach ($vers as $v) {
                        if (is_string($v) && $v !== '' && $v !== '255.255.255') {
                            return ['reachable' => true, 'version' => $v, 'error' => null];
                        }
                    }
                }
                return ['reachable' => false, 'version' => null, 'error' => 'No live daemon on ' . $host . ':' . $port];
            } catch (\Throwable $e) {
                return ['reachable' => false, 'version' => null, 'error' => $e->getMessage()];
            }
        }

        private static function isPathOnTmpfs(string $path): bool
        {
            try {
                $real = realpath($path);
                if (!$real || !is_readable('/proc/mounts')) {
                    return false;
                }
                $lines = @file('/proc/mounts', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
                $bestMount = '';
                $bestFs = '';
                foreach ($lines as $line) {
                    $parts = explode(' ', $line);
                    if (count($parts) < 3) {
                        continue;
                    }
                    $mnt = $parts[1];
                    $fs  = $parts[2];
                    if (str_starts_with($real, $mnt) && strlen($mnt) > strlen($bestMount)) {
                        $bestMount = $mnt;
                        $bestFs = $fs;
                    }
                }
                return in_array(strtolower($bestFs), ['tmpfs', 'ramfs'], true);
            } catch (\Throwable $e) {
                return false;
            }
        }
    }
}
