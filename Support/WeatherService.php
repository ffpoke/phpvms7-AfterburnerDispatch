<?php

declare(strict_types=1);

namespace Modules\AfterburnerDispatch\Support;

use App\Models\Airport;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

if (!class_exists(WeatherService::class, false)) {
    /**
     * Server-Side AviationWeather.gov METAR & Weather Scout Engine (v5.0.0-beta.17.3).
     *
     * - Single/multi-airport METARs via https://aviationweather.gov/api/data/metar?ids=...&format=json
     *   (cached 15 min per ICAO; custom User-Agent; handles HTTP 204 & 429 backoff).
     * - Bulk Weather Scout via official https://aviationweather.gov/data/cache/metars.cache.csv.gz
     *   (1 single HTTP request cached 20 min, cross-referenced against VA airports table).
     */
    final class WeatherService
    {
        private const string USER_AGENT = 'phpVMS7-AfterburnerDispatch/5.0.0-beta.17.3 (AviationWeather-Client)';
        private const string METAR_API_URL = 'https://aviationweather.gov/api/data/metar';
        private const string BULK_METAR_CSV_GZ_URL = 'https://aviationweather.gov/data/cache/metars.cache.csv.gz';
        private const int SINGLE_CACHE_TTL = 900;  // 15 minutes
        private const int BULK_CACHE_TTL = 1200;   // 20 minutes
        private const string BACKOFF_CACHE_KEY = 'ab_awc_rate_backoff';

        /**
         * Fetch decoded METARs for up to 12 ICAO codes (cached 15 min per station).
         *
         * @param array<int, string> $icaos
         * @return array<string, array<string, mixed>>
         */
        public static function getMetars(array $icaos): array
        {
            $clean = [];
            foreach ($icaos as $code) {
                $c = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', trim((string) $code)) ?? '');
                if (strlen($c) >= 3 && strlen($c) <= 4) {
                    $clean[$c] = true;
                }
                if (count($clean) >= 12) {
                    break;
                }
            }
            $codes = array_keys($clean);
            if (empty($codes)) {
                return [];
            }

            $results = [];
            $missing = [];
            foreach ($codes as $icao) {
                $cached = Cache::get('ab_metar_v1_' . $icao);
                if (is_array($cached)) {
                    $results[$icao] = $cached;
                } else {
                    $missing[] = $icao;
                }
            }

            if (!empty($missing) && !Cache::get(self::BACKOFF_CACHE_KEY)) {
                try {
                    $res = Http::withHeaders([
                        'User-Agent' => self::USER_AGENT,
                        'Accept'     => 'application/json',
                    ])->timeout(10)->get(self::METAR_API_URL, [
                        'ids'    => implode(',', $missing),
                        'format' => 'json',
                    ]);

                    if ($res->status() === 429 || $res->serverError()) {
                        Cache::put(self::BACKOFF_CACHE_KEY, true, 120);
                    } elseif ($res->successful() && $res->status() !== 204) {
                        $rows = $res->json();
                        if (is_array($rows)) {
                            foreach ($rows as $row) {
                                if (!is_array($row)) {
                                    continue;
                                }
                                $norm = self::normalizeJsonRow($row);
                                if ($norm !== null) {
                                    $results[$norm['icao']] = $norm;
                                    Cache::put('ab_metar_v1_' . $norm['icao'], $norm, self::SINGLE_CACHE_TTL);
                                }
                            }
                        }
                    }
                } catch (\Throwable $e) {
                    // Fail gracefully — return any cached entries
                }
            }

            // Enrich airport names from local phpVMS airports table
            if (!empty($results)) {
                try {
                    $names = Airport::whereIn('id', array_keys($results))
                        ->pluck('name', 'id')
                        ->all();
                    foreach ($results as $icao => &$m) {
                        if (empty($m['airport_name']) && !empty($names[$icao])) {
                            $m['airport_name'] = (string) $names[$icao];
                        }
                    }
                    unset($m);
                } catch (\Throwable $e) {}
            }

            return $results;
        }

        /**
         * Scans VA airports against the cached bulk METAR feed (1 HTTP call / 20 min).
         *
         * @return array<string, mixed>
         */
        public static function scoutVaAirports(string $category = 'all', int $limit = 25): array
        {
            $cat = strtolower(trim($category));
            if (!in_array($cat, ['all', 'crosswind', 'imc', 'snow_icing', 'vfr'], true)) {
                $cat = 'all';
            }
            $limit = max(5, min(50, $limit));

            $vaAirports = [];
            try {
                $rows = Airport::select('id', 'icao', 'name', 'hub')->limit(3500)->get();
                foreach ($rows as $a) {
                    $code = strtoupper(trim((string) ($a->icao ?: $a->id)));
                    if (strlen($code) === 4) {
                        $vaAirports[$code] = [
                            'name' => (string) ($a->name ?? $code),
                            'hub'  => (bool) ($a->hub ?? false),
                        ];
                    }
                }
            } catch (\Throwable $e) {}

            $bulk = self::loadBulkMetarIndex($vaAirports);

            $matched = [];
            $counts = ['crosswind' => 0, 'imc' => 0, 'snow_icing' => 0, 'vfr' => 0];

            foreach ($vaAirports as $icao => $apMeta) {
                if (!isset($bulk[$icao])) {
                    continue;
                }
                $m = $bulk[$icao];
                $m['airport_name'] = $apMeta['name'];
                $m['is_hub'] = $apMeta['hub'];
                $tags = $m['tags'] ?? [];

                foreach (array_keys($counts) as $ck) {
                    if (in_array($ck, $tags, true)) {
                        $counts[$ck]++;
                    }
                }

                $include = match ($cat) {
                    'all' => in_array('crosswind', $tags, true) || in_array('imc', $tags, true) || in_array('snow_icing', $tags, true),
                    default => in_array($cat, $tags, true),
                };

                if ($include) {
                    $matched[] = $m;
                }
            }

            // Fallback to VFR if 'all' storm scan found nothing
            if ($cat === 'all' && empty($matched)) {
                foreach ($vaAirports as $icao => $apMeta) {
                    if (isset($bulk[$icao])) {
                        $m = $bulk[$icao];
                        $m['airport_name'] = $apMeta['name'];
                        $m['is_hub'] = $apMeta['hub'];
                        $matched[] = $m;
                        if (count($matched) >= $limit) {
                            break;
                        }
                    }
                }
            }

            usort($matched, static function (array $a, array $b) use ($cat): int {
                if ($cat === 'vfr') {
                    return (($a['wind_spd_kt'] ?? 0) <=> ($b['wind_spd_kt'] ?? 0))
                        ?: ((int) ($b['is_hub'] ?? false) <=> (int) ($a['is_hub'] ?? false));
                }
                $scoreA = self::severityScore($a);
                $scoreB = self::severityScore($b);
                return ($scoreB <=> $scoreA)
                    ?: ((int) ($b['is_hub'] ?? false) <=> (int) ($a['is_hub'] ?? false));
            });

            return [
                'success'        => true,
                'category'       => $cat,
                'counts'         => $counts,
                'scanned_total'  => count($vaAirports),
                'matched_total'  => count($matched),
                'items'          => array_slice($matched, 0, $limit),
                'source'         => 'aviationweather.gov',
                'cached_ttl_min' => (int) (self::BULK_CACHE_TTL / 60),
            ];
        }

        private static function severityScore(array $m): int
        {
            $score = 0;
            $cat = (string) ($m['flt_cat'] ?? 'VFR');
            if ($cat === 'LIFR') {
                $score += 50;
            } elseif ($cat === 'IFR') {
                $score += 35;
            } elseif ($cat === 'MVFR') {
                $score += 12;
            }
            $wind = max((int) ($m['wind_spd_kt'] ?? 0), (int) ($m['wind_gust_kt'] ?? 0));
            $score += $wind * 2;
            if (in_array('snow_icing', (array) ($m['tags'] ?? []), true)) {
                $score += 40;
            }
            return $score;
        }

        /**
         * Downloads and caches AviationWeather.gov bulk metars.cache.csv.gz once every 20 minutes.
         *
         * @return array<string, array<string, mixed>>
         */
        /**
         * Streaming low-RAM bulk METAR loader (2 GB VPS safe):
         * Downloads metars.cache.csv.gz to a temp file and streams with gzopen()/gzgets(),
         * keeping ONLY stations present in the VA's airport table (~2-3 MB peak RAM).
         *
         * @param array<string, array<string, mixed>> $vaAirports
         * @return array<string, array<string, mixed>>
         */
        private static function loadBulkMetarIndex(array $vaAirports = []): array
        {
            $cacheFile = storage_path('app/afterburner_bulk_metars_v2.json');
            if (is_file($cacheFile) && (time() - (int) @filemtime($cacheFile)) < self::BULK_CACHE_TTL) {
                $raw = @file_get_contents($cacheFile);
                if (is_string($raw) && $raw !== '' && json_validate($raw)) {
                    $dec = json_decode($raw, true);
                    if (is_array($dec) && !empty($dec)) {
                        return $dec;
                    }
                }
            }

            if (Cache::get(self::BACKOFF_CACHE_KEY)) {
                return [];
            }

            $tmpGz = storage_path('app/afterburner_bulk_metars_tmp.csv.gz');
            try {
                $res = Http::withHeaders([
                    'User-Agent' => self::USER_AGENT,
                    'Accept'     => 'application/gzip, application/octet-stream, */*',
                ])->timeout(20)->sink($tmpGz)->get(self::BULK_METAR_CSV_GZ_URL);

                if ($res->status() === 429 || $res->serverError()) {
                    Cache::put(self::BACKOFF_CACHE_KEY, true, 120);
                    @unlink($tmpGz);
                    return [];
                }
                if (!$res->successful() || !is_file($tmpGz)) {
                    @unlink($tmpGz);
                    return [];
                }

                $index = self::streamParseBulkGz($tmpGz, $vaAirports);
                @unlink($tmpGz);
                if (!empty($index)) {
                    @file_put_contents($cacheFile, json_encode($index, JSON_UNESCAPED_SLASHES));
                }
                return $index;
            } catch (\Throwable $e) {
                @unlink($tmpGz);
                return [];
            }
        }

        /**
         * @param array<string, array<string, mixed>> $vaAirports
         * @return array<string, array<string, mixed>>
         */
        private static function streamParseBulkGz(string $gzPath, array $vaAirports): array
        {
            if (!function_exists('gzopen')) {
                return [];
            }
            $fp = @gzopen($gzPath, 'rb');
            if ($fp === false) {
                return [];
            }

            $filterSet = !empty($vaAirports);
            $header = null;
            $idx = [];
            $out = [];

            try {
                while (!gzeof($fp)) {
                    $line = gzgets($fp, 8192);
                    if (!is_string($line)) {
                        break;
                    }
                    $line = trim($line);
                    if ($line === '') {
                        continue;
                    }
                    if ($header === null) {
                        if (str_starts_with($line, 'raw_text,station_id')) {
                            $header = str_getcsv($line);
                            foreach ($header as $i => $col) {
                                $cName = trim((string) $col);
                                if (!isset($idx[$cName])) {
                                    $idx[$cName] = $i;
                                }
                            }
                        }
                        continue;
                    }

                    $cols = str_getcsv($line);
                    $icao = strtoupper(trim((string) ($cols[$idx['station_id'] ?? 1] ?? '')));
                    if (strlen($icao) !== 4 || isset($out[$icao])) {
                        continue;
                    }
                    if ($filterSet && !isset($vaAirports[$icao])) {
                        continue;
                    }

                    $raw = trim((string) ($cols[$idx['raw_text'] ?? 0] ?? ''));
                    $obsTime = trim((string) ($cols[$idx['observation_time'] ?? 2] ?? ''));
                    $tempC = self::toNullableFloat($cols[$idx['temp_c'] ?? -1] ?? null);
                    $dewpC = self::toNullableFloat($cols[$idx['dewpoint_c'] ?? -1] ?? null);
                    $wdir = self::toNullableInt($cols[$idx['wind_dir_degrees'] ?? -1] ?? null);
                    $wspd = (int) round((float) ($cols[$idx['wind_speed_kt'] ?? -1] ?? 0));
                    $wgst = self::toNullableInt($cols[$idx['wind_gust_kt'] ?? -1] ?? null);
                    $vis = self::toNullableFloat($cols[$idx['visibility_statute_mi'] ?? -1] ?? null);
                    $altimInhg = self::toNullableFloat($cols[$idx['altim_in_hg'] ?? -1] ?? null);
                    $altimHpa = $altimInhg !== null ? round($altimInhg * 33.8639, 1) : null;
                    $wx = trim((string) ($cols[$idx['wx_string'] ?? -1] ?? ''));
                    $fltCat = strtoupper(trim((string) ($cols[$idx['flight_category'] ?? -1] ?? 'VFR'))) ?: 'VFR';
                    $ceilingFt = self::extractCeilingFromCsv($cols, $idx);

                    $out[$icao] = self::finalizeMetar([
                        'icao'         => $icao,
                        'airport_name' => '',
                        'raw'          => $raw,
                        'flt_cat'      => $fltCat,
                        'wind_dir'     => $wdir,
                        'wind_spd_kt'  => $wspd,
                        'wind_gust_kt' => $wgst,
                        'visib_sm'     => $vis,
                        'temp_c'       => $tempC,
                        'dewp_c'       => $dewpC,
                        'altim_inhg'   => $altimInhg !== null ? round($altimInhg, 2) : null,
                        'altim_hpa'    => $altimHpa,
                        'ceiling_ft'   => $ceilingFt,
                        'wx_string'    => $wx,
                        'obs_time'     => $obsTime,
                    ]);
                }
            } finally {
                @gzclose($fp);
            }

            return $out;
        }

        private static function normalizeJsonRow(array $row): ?array
        {
            $icao = strtoupper(trim((string) ($row['icaoId'] ?? $row['station_id'] ?? '')));
            if (strlen($icao) < 3) {
                return null;
            }
            $raw = trim((string) ($row['rawOb'] ?? $row['raw_text'] ?? ''));
            $altimHpa = self::toNullableFloat($row['altim'] ?? null);
            $altimInhg = $altimHpa !== null ? round($altimHpa / 33.8639, 2) : null;
            $wdir = is_numeric($row['wdir'] ?? null) ? (int) $row['wdir'] : null;
            $wspd = is_numeric($row['wspd'] ?? null) ? (int) round((float) $row['wspd']) : 0;
            $wgst = is_numeric($row['wgst'] ?? null) ? (int) round((float) $row['wgst']) : null;
            $visRaw = (string) ($row['visib'] ?? '');
            $vis = is_numeric(rtrim($visRaw, '+')) ? (float) rtrim($visRaw, '+') : null;
            $fltCat = strtoupper(trim((string) ($row['fltCat'] ?? $row['flight_category'] ?? 'VFR'))) ?: 'VFR';
            $wx = trim((string) ($row['wxString'] ?? $row['wx_string'] ?? ''));

            $ceilingFt = null;
            if (!empty($row['clouds']) && is_array($row['clouds'])) {
                foreach ($row['clouds'] as $cl) {
                    $cov = strtoupper((string) ($cl['cover'] ?? ''));
                    if (in_array($cov, ['BKN', 'OVC', 'OVX'], true) && is_numeric($cl['base'] ?? null)) {
                        $base = (int) $cl['base'];
                        if ($ceilingFt === null || $base < $ceilingFt) {
                            $ceilingFt = $base;
                        }
                    }
                }
            }

            return self::finalizeMetar([
                'icao'         => $icao,
                'airport_name' => trim((string) ($row['name'] ?? '')),
                'raw'          => $raw,
                'flt_cat'      => $fltCat,
                'wind_dir'     => $wdir,
                'wind_spd_kt'  => $wspd,
                'wind_gust_kt' => $wgst,
                'visib_sm'     => $vis,
                'temp_c'       => self::toNullableFloat($row['temp'] ?? null),
                'dewp_c'       => self::toNullableFloat($row['dewp'] ?? null),
                'altim_inhg'   => $altimInhg,
                'altim_hpa'    => $altimHpa !== null ? round($altimHpa, 1) : null,
                'ceiling_ft'   => $ceilingFt,
                'wx_string'    => $wx,
                'obs_time'     => (string) ($row['reportTime'] ?? $row['obsTime'] ?? ''),
            ]);
        }

        private static function finalizeMetar(array $m): array
        {
            $tags = [];
            $wspd = (int) ($m['wind_spd_kt'] ?? 0);
            $wgst = (int) ($m['wind_gust_kt'] ?? 0);
            $fltCat = (string) ($m['flt_cat'] ?? 'VFR');
            $wx = strtoupper((string) ($m['wx_string'] ?? '') . ' ' . (string) ($m['raw'] ?? ''));

            if ($wspd >= 18 || $wgst >= 22) {
                $tags[] = 'crosswind';
            }
            if (in_array($fltCat, ['IFR', 'LIFR'], true) || (($m['ceiling_ft'] ?? 99999) < 1000)) {
                $tags[] = 'imc';
            }
            if (preg_match('/\b(\+|\-)?(SN|FZRA|FZDZ|FZFG|BLSN|PL|GR|GS|TS|TSRA|IC)\b/', $wx) === 1) {
                $tags[] = 'snow_icing';
            }
            if ($fltCat === 'VFR' && $wspd <= 12 && $wgst === 0 && !in_array('snow_icing', $tags, true)) {
                $tags[] = 'vfr';
            }

            $windStr = $wspd === 0
                ? 'Calm'
                : (sprintf('%03d°', (int) ($m['wind_dir'] ?? 0)) . " @ {$wspd}kt" . ($wgst > 0 ? " G{$wgst}kt" : ''));
            $visStr = $m['visib_sm'] !== null ? ($m['visib_sm'] . ' SM') : 'N/A';
            $ceilStr = $m['ceiling_ft'] !== null ? ($m['ceiling_ft'] . ' ft') : 'Clear/Unlimited';
            $altStr = $m['altim_inhg'] !== null
                ? (number_format((float) $m['altim_inhg'], 2) . ' inHg / ' . round((float) ($m['altim_hpa'] ?? 1013)) . ' hPa')
                : 'N/A';

            $m['tags'] = $tags;
            $m['wind_text'] = $windStr;
            $m['summary'] = "{$fltCat} • Wind {$windStr} • Vis {$visStr} • Ceil {$ceilStr} • {$altStr}";
            return $m;
        }

        private static function extractCeilingFromCsv(array $cols, array $idx): ?int
        {
            if (isset($idx['sky_cover']) && isset($idx['cloud_base_ft_agl'])) {
                $cov = strtoupper(trim((string) ($cols[$idx['sky_cover']] ?? '')));
                if (in_array($cov, ['BKN', 'OVC', 'OVX'], true) && is_numeric($cols[$idx['cloud_base_ft_agl']] ?? null)) {
                    return (int) $cols[$idx['cloud_base_ft_agl']];
                }
            }
            return null;
        }

        private static function toNullableFloat(mixed $v): ?float
        {
            if ($v === null || $v === '') {
                return null;
            }
            return is_numeric($v) ? (float) $v : null;
        }

        private static function toNullableInt(mixed $v): ?int
        {
            if ($v === null || $v === '') {
                return null;
            }
            return is_numeric($v) ? (int) round((float) $v) : null;
        }
    }
}
