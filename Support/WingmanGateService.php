<?php

declare(strict_types=1);

namespace Modules\AfterburnerDispatch\Support;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

if (!class_exists(WingmanGateService::class, false)) {
    /**
     * Afterburner Dispatch: The Wingman Update (v5.0.0-beta.17.3)
     *
     * Smart Airport Parking, Airline Terminal & Multi-Network ATC Protection Engine:
     * - Airline-aware parking directory (`afterburner_airport_gates`) with automatic Airline-At-Airport
     *   verification and disableable warning popup (for Fictional VAs).
     * - Airport Section / Parking Zone Auto-Suggest + Pilot Override:
     *     `gate` (Passenger Terminal), `stand` (Remote Stand), `cargo` (Cargo Apron),
     *     `private_jet` (Private Jet / FBO), `helipad` (Helipad), `ga` (GA / Light Ramp).
     * - Multi-network live traffic occupancy check (VATSIM v3, IVAO Whazzup v2 >=20s cache, SayIntentions.AI)
     *   plus ToS-compliant compatibility for POSCON, PilotEdge, BeyondATC & MSFS Multiplayer.
     * - Pre-flight Auto-Update on "Ready to Fly" when flying online.
     * - Pilot-hours seniority ranking + weather-driven active runway + Taxi Time ON/OFF.
     * - Rating verification + optional auto-submit Type Request + Per-VA Free Transfers.
     */
    final class WingmanGateService
    {
        private static bool $tableChecked = false;

        public static function ensureGateTable(): void
        {
            if (self::$tableChecked) {
                return;
            }
            self::$tableChecked = true;
            try {
                if (!Schema::hasTable('afterburner_airport_gates')) {
                    Schema::create('afterburner_airport_gates', function (Blueprint $table) {
                        $table->bigIncrements('id');
                        $table->string('airport_icao', 8)->index();
                        $table->string('airline_icao', 8)->default('*')->index();
                        $table->string('stand_code', 16);
                        $table->string('stand_type', 20)->default('gate'); // gate | stand | cargo | private_jet | helipad | ga
                        $table->string('aircraft_class', 16)->default('any');
                        $table->integer('taxiway_rank')->default(10);
                        $table->integer('est_taxi_min')->default(8);
                        $table->decimal('lat', 10, 6)->nullable();
                        $table->decimal('lon', 10, 6)->nullable();
                        $table->timestamps();
                        $table->unique(['airport_icao', 'airline_icao', 'stand_code'], 'ab_gate_unique');
                    });
                }
            } catch (\Throwable $e) {}
        }

        /**
         * Auto-suggests the right airport parking section based on aircraft ICAO/type unless pilot overrides.
         */
        public static function resolveParkingZone(string $requestedZone, string $aircraftType = ''): string
        {
            $z = strtolower(trim($requestedZone));
            $valid = ['gate', 'stand', 'cargo', 'private_jet', 'helipad', 'ga'];
            if (in_array($z, $valid, true)) {
                return $z;
            }
            $ac = strtoupper(trim($aircraftType));
            if ($ac === '') {
                return 'gate';
            }
            // Helicopters
            if (preg_match('/\b(H125|H135|H145|H160|EC35|EC45|B06|B407|B412|B429|R22|R44|R66|S76|S92|AW139|UH60|CH47|HELI|ROTOR)\b/', $ac)) {
                return 'helipad';
            }
            // Cargo / Freighters
            if (preg_match('/(77F|74F|76F|75F|33F|30F|MD1F|MD11F|A306F|A332F|B738F|B734F|C130|C17|AN12|AN22|CARGO|FREIGHT)/', $ac)) {
                return 'cargo';
            }
            // Private Jets / FBO
            if (preg_match('/\b(C25|C510|C525|C550|C560|C56X|C680|C68A|C700|C750|CL30|CL35|CL60|GL5T|GLEX|GLF4|GLF5|GLF6|G650|G700|G800|E50P|E55P|LJ35|LJ45|LJ75|FA50|FA7X|FA8X|H25B|PC12|PC24|TBM9|SF50|HDJT|B350|BE20)\b/', $ac)) {
                return 'private_jet';
            }
            // General Aviation / Light Pistons
            if (preg_match('/\b(C150|C152|C172|C182|C206|C208|PA28|PA32|PA34|PA44|PA46|SR20|SR22|DA20|DA40|DA42|DA62|BE36|BE58|M20P|DR40|KODI)\b/', $ac)) {
                return 'ga';
            }
            return 'gate';
        }

        /**
         * Checks whether the chosen airline operates at $icao (via airport gate table or phpVMS flights).
         * Respects VA Admin setting `wingman_warn_airline_not_at_airport` (can be disabled for Fictional VAs).
         */
        public static function checkAirlineAtAirport(string $icao, string $airlineIcao): array
        {
            $icao = strtoupper(trim($icao));
            $al = strtoupper(trim($airlineIcao));
            $cs = ClientSettings::all();
            $warnEnabled = ($cs['wingman_warn_airline_not_at_airport'] ?? '1') === '1';

            if ($al === '' || $al === '*' || in_array($al, ['PVT', 'PERSONAL'], true) || $icao === '' || $icao === 'OPEN') {
                return ['operates_here' => true, 'warn_enabled' => $warnEnabled, 'warning' => null];
            }

            $operates = false;
            try {
                self::ensureGateTable();
                if (DB::table('afterburner_airport_gates')->where('airport_icao', $icao)->where('airline_icao', $al)->exists()) {
                    $operates = true;
                }
                if (!$operates && Schema::hasTable('airlines') && Schema::hasTable('flights')) {
                    $airlineId = DB::table('airlines')->where('icao', $al)->value('id');
                    if ($airlineId) {
                        $operates = DB::table('flights')
                            ->where('airline_id', (int) $airlineId)
                            ->where(function ($q) use ($icao) {
                                $q->where('dpt_airport_id', $icao)->orWhere('arr_airport_id', $icao);
                            })
                            ->exists();
                    }
                }
            } catch (\Throwable $e) {
                $operates = true;
            }

            if ($operates || !$warnEnabled) {
                return ['operates_here' => $operates, 'warn_enabled' => $warnEnabled, 'warning' => null];
            }

            return [
                'operates_here' => false,
                'warn_enabled'  => true,
                'warning'       => "⚠️ Airline Notice: {$al} does not have scheduled gates/flights on file at {$icao}. You can still override and use an open Stand, Cargo, FBO, or Terminal slot.",
            ];
        }

        public static function resolveWeatherRunway(string $icao): array
        {
            $icao = strtoupper(trim($icao));
            if ($icao === '' || $icao === 'OPEN') {
                return ['active_runway' => 'OPEN', 'wind_dir' => null, 'wind_kt' => 0, 'source' => 'open'];
            }
            $windDir = null;
            $windKt = 0;
            try {
                if (class_exists(WeatherService::class)) {
                    $wx = WeatherService::fetchMetar($icao);
                    $rawMetar = (string) ($wx['raw'] ?? $wx['rawOb'] ?? '');
                    if (preg_match('/\b(\d{3}|VRB)(\d{2,3})(?:G\d{2,3})?KT\b/', $rawMetar, $m)) {
                        if ($m[1] !== 'VRB') {
                            $windDir = (int) $m[1];
                        }
                        $windKt = (int) $m[2];
                    }
                }
            } catch (\Throwable $e) {}

            if ($windDir === null || $windKt < 3) {
                return ['active_runway' => 'RWY 27 (Calm)', 'wind_dir' => $windDir, 'wind_kt' => $windKt, 'source' => 'calm_default'];
            }
            $rwyNum = (int) round($windDir / 10);
            if ($rwyNum <= 0) $rwyNum = 36;
            if ($rwyNum > 36) $rwyNum = 36;
            $rwyStr = 'RWY ' . str_pad((string) $rwyNum, 2, '0', STR_PAD_LEFT);
            return ['active_runway' => $rwyStr, 'wind_dir' => $windDir, 'wind_kt' => $windKt, 'source' => 'noaa_metar'];
        }

        public static function checkOnlineNetworksOccupancy(string $icao, array $networks, bool $offlineOnly = false): array
        {
            $icao = strtoupper(trim($icao));
            if ($offlineOnly || $icao === '' || $icao === 'OPEN') {
                return [
                    'offline_only'      => true,
                    'checked_networks'  => [],
                    'ground_traffic'    => [],
                    'occupied_count'    => 0,
                    'network_tos_notes' => [],
                    'atc_safe_note'     => 'Offline Only mode — online ATC stand occupancy check skipped.',
                ];
            }

            $cleanNets = [];
            $tosNotes = [];
            foreach ($networks as $n) {
                $k = strtolower(trim((string) $n));
                if ($k !== '' && $k !== 'offline') {
                    $cleanNets[$k] = true;
                    if (str_contains($k, 'ivao')) {
                        $tosNotes[] = 'IVAO: Connect at gate/apron only (never runway/taxiway); 3-min stationary rule applies.';
                    } elseif (str_contains($k, 'pilotedge')) {
                        $tosNotes[] = 'PilotEdge: Use 3-letter ICAO callsign (not IATA); live FAA-standard ATC supersedes stand suggestions.';
                    } elseif (str_contains($k, 'poscon')) {
                        $tosNotes[] = 'POSCON: Live/Ghost mode supported (20m shared-cockpit protection zone); follow POSCON Pilot Policy.';
                    } elseif (str_contains($k, 'beyondatc')) {
                        $tosNotes[] = 'BeyondATC: Verify AI ground traffic separation; follow BeyondATC clearance instructions.';
                    }
                }
            }
            // Whenever any online network is active, check all public live feeds (VATSIM, IVAO, SayIntentions.AI) with >=20s cache
            foreach (['vatsim', 'ivao', 'sayintentions'] as $core) {
                $cleanNets[$core] = true;
            }
            $netList = array_keys($cleanNets);

            $cacheKey = 'ab_wm_occ_v4_' . $icao . '_' . md5(implode(',', $netList));
            return Cache::remember($cacheKey, 20, static function () use ($icao, $netList, $tosNotes): array {
                $ground = [];
                $checked = [];

                if (in_array('vatsim', $netList, true)) {
                    $checked[] = 'VATSIM';
                    try {
                        $vatsim = Cache::remember('ab_wm_feed_vatsim_v3', 20, static function () {
                            $r = Http::timeout(4)->withHeaders(['User-Agent' => 'AfterburnerWingman/5.0'])->get('https://data.vatsim.net/v3/vatsim-data.json');
                            return $r->successful() ? $r->json() : [];
                        });
                        foreach (($vatsim['pilots'] ?? []) as $p) {
                            $dep = strtoupper((string) ($p['flight_plan']['departure'] ?? ''));
                            $arr = strtoupper((string) ($p['flight_plan']['arrival'] ?? ''));
                            $gs = (int) ($p['groundspeed'] ?? 999);
                            if (($dep === $icao || $arr === $icao) && $gs < 30 && isset($p['latitude'], $p['longitude'])) {
                                $ground[] = ['network' => 'VATSIM', 'callsign' => (string) ($p['callsign'] ?? 'PILOT'), 'lat' => (float) $p['latitude'], 'lon' => (float) $p['longitude']];
                            }
                        }
                    } catch (\Throwable $e) {}
                }

                if (in_array('ivao', $netList, true)) {
                    $checked[] = 'IVAO';
                    try {
                        // Strict >=20s cache (IVAO enforces 15s minimum refresh interval)
                        $ivao = Cache::remember('ab_wm_feed_ivao_v2', 20, static function () {
                            $r = Http::timeout(4)->withHeaders(['User-Agent' => 'AfterburnerWingman/5.0'])->get('https://api.ivao.aero/v2/tracker/whazzup');
                            return $r->successful() ? $r->json() : [];
                        });
                        foreach (($ivao['clients']['pilots'] ?? []) as $p) {
                            $dep = strtoupper((string) ($p['flightPlan']['departureId'] ?? ''));
                            $arr = strtoupper((string) ($p['flightPlan']['arrivalId'] ?? ''));
                            $tr = $p['lastTrack'] ?? [];
                            $onGround = !empty($tr['onGround']) || ((int) ($tr['groundSpeed'] ?? 999) < 30);
                            if (($dep === $icao || $arr === $icao) && $onGround && isset($tr['latitude'], $tr['longitude'])) {
                                $ground[] = ['network' => 'IVAO', 'callsign' => (string) ($p['callsign'] ?? 'IVAO'), 'lat' => (float) $tr['latitude'], 'lon' => (float) $tr['longitude']];
                            }
                        }
                    } catch (\Throwable $e) {}
                }

                if (in_array('sayintentions', $netList, true)) {
                    $checked[] = 'SayIntentions.AI';
                    $siKey = trim((string) env('SAYINTENTIONS_TRACKER_KEY', env('SAYINTENTIONS_API_KEY', '')));
                    if ($siKey !== '') {
                        try {
                            $si = Cache::remember('ab_wm_feed_sayintentions', 20, static function () use ($siKey) {
                                $r = Http::timeout(4)->withHeaders([
                                    'x-api-key'  => $siKey,
                                    'Accept'     => 'application/json',
                                    'User-Agent' => 'AfterburnerWingman/5.0',
                                ])->get('https://tracker.sayintentions.ai/api/public/active-flights');
                                return $r->successful() ? $r->json() : [];
                            });
                            if (is_array($si)) {
                                foreach ($si as $f) {
                                    if (!is_array($f)) continue;
                                    $orig = strtoupper((string) ($f['origin'] ?? $f['flight_plan_origin'] ?? ''));
                                    $dest = strtoupper((string) ($f['final_destination'] ?? $f['flight_plan_destination'] ?? ''));
                                    $agl = (int) ($f['altitude_agl'] ?? 9999);
                                    if (($orig === $icao || $dest === $icao) && $agl < 150 && isset($f['lat'], $f['lon'])) {
                                        $ground[] = ['network' => 'SayIntentions.AI', 'callsign' => (string) ($f['callsign'] ?? $f['flight_icao'] ?? 'SI-TRAFFIC'), 'lat' => (float) $f['lat'], 'lon' => (float) $f['lon']];
                                    }
                                }
                            }
                        } catch (\Throwable $e) {}
                    }
                }

                $cnt = count($ground);
                return [
                    'offline_only'      => false,
                    'checked_networks'  => $checked,
                    'ground_traffic'    => array_slice($ground, 0, 40),
                    'occupied_count'    => $cnt,
                    'network_tos_notes' => $tosNotes,
                    'atc_safe_note'     => $cnt > 0
                        ? "Checked " . implode(', ', $checked) . ": {$cnt} online aircraft on ground at {$icao} — occupied stands skipped. Live ATC always supersedes."
                        : "Checked " . implode(', ', $checked) . ": No conflicting online ground traffic at {$icao}. Live ATC always supersedes.",
                ];
            });
        }

        public static function getAirportStands(string $icao, string $airlineIcao = '*', string $parkingZone = 'gate'): array
        {
            self::ensureGateTable();
            $icao = strtoupper(trim($icao));
            $al = strtoupper(trim($airlineIcao)) ?: '*';
            $zone = strtolower(trim($parkingZone)) ?: 'gate';

            $rows = [];
            try {
                $q = DB::table('afterburner_airport_gates')
                    ->where('airport_icao', $icao)
                    ->whereIn('airline_icao', [$al, '*'])
                    ->where('stand_type', $zone)
                    ->orderByRaw("CASE WHEN airline_icao = ? THEN 0 ELSE 1 END", [$al])
                    ->orderBy('taxiway_rank')
                    ->get();
                $rows = $q->map(fn ($r) => [
                    'stand_code'   => (string) $r->stand_code,
                    'stand_type'   => (string) $r->stand_type,
                    'airline_icao' => (string) $r->airline_icao,
                    'taxiway_rank' => (int) $r->taxiway_rank,
                    'est_taxi_min' => (int) $r->est_taxi_min,
                    'lat'          => $r->lat !== null ? (float) $r->lat : null,
                    'lon'          => $r->lon !== null ? (float) $r->lon : null,
                ])->all();
            } catch (\Throwable $e) {}

            if (!empty($rows)) {
                return $rows;
            }

            // On-demand OpenStreetMap gate/stand/ramp lookup via AfterburnerServer (24h Redis cached, © OpenStreetMap contributors)
            $osmAll = self::fetchOsmStandsFromServer($icao);
            if (!empty($osmAll)) {
                $zoneMatches = array_values(array_filter($osmAll, static fn (array $s): bool => ($s['stand_type'] ?? 'gate') === $zone));
                if (!empty($zoneMatches)) {
                    return $zoneMatches;
                }
                if ($zone === 'gate' || $zone === 'remote') {
                    return $osmAll;
                }
            }

            return match ($zone) {
                'cargo' => [
                    ['stand_code' => 'C1',   'stand_type' => 'cargo',       'airline_icao' => $al, 'taxiway_rank' => 1, 'est_taxi_min' => 7,  'lat' => null, 'lon' => null],
                    ['stand_code' => 'C2',   'stand_type' => 'cargo',       'airline_icao' => $al, 'taxiway_rank' => 2, 'est_taxi_min' => 8,  'lat' => null, 'lon' => null],
                    ['stand_code' => 'C3',   'stand_type' => 'cargo',       'airline_icao' => $al, 'taxiway_rank' => 3, 'est_taxi_min' => 9,  'lat' => null, 'lon' => null],
                    ['stand_code' => 'C4',   'stand_type' => 'cargo',       'airline_icao' => $al, 'taxiway_rank' => 4, 'est_taxi_min' => 10, 'lat' => null, 'lon' => null],
                ],
                'private_jet' => [
                    ['stand_code' => 'FBO1', 'stand_type' => 'private_jet', 'airline_icao' => $al, 'taxiway_rank' => 1, 'est_taxi_min' => 5,  'lat' => null, 'lon' => null],
                    ['stand_code' => 'FBO2', 'stand_type' => 'private_jet', 'airline_icao' => $al, 'taxiway_rank' => 2, 'est_taxi_min' => 6,  'lat' => null, 'lon' => null],
                    ['stand_code' => 'FBO3', 'stand_type' => 'private_jet', 'airline_icao' => $al, 'taxiway_rank' => 3, 'est_taxi_min' => 7,  'lat' => null, 'lon' => null],
                ],
                'helipad' => [
                    ['stand_code' => 'H1',   'stand_type' => 'helipad',     'airline_icao' => $al, 'taxiway_rank' => 1, 'est_taxi_min' => 2,  'lat' => null, 'lon' => null],
                    ['stand_code' => 'H2',   'stand_type' => 'helipad',     'airline_icao' => $al, 'taxiway_rank' => 2, 'est_taxi_min' => 2,  'lat' => null, 'lon' => null],
                    ['stand_code' => 'H3',   'stand_type' => 'helipad',     'airline_icao' => $al, 'taxiway_rank' => 3, 'est_taxi_min' => 3,  'lat' => null, 'lon' => null],
                ],
                'ga' => [
                    ['stand_code' => 'GA1',  'stand_type' => 'ga',          'airline_icao' => $al, 'taxiway_rank' => 1, 'est_taxi_min' => 4,  'lat' => null, 'lon' => null],
                    ['stand_code' => 'GA2',  'stand_type' => 'ga',          'airline_icao' => $al, 'taxiway_rank' => 2, 'est_taxi_min' => 5,  'lat' => null, 'lon' => null],
                    ['stand_code' => 'GA3',  'stand_type' => 'ga',          'airline_icao' => $al, 'taxiway_rank' => 3, 'est_taxi_min' => 6,  'lat' => null, 'lon' => null],
                    ['stand_code' => 'GA4',  'stand_type' => 'ga',          'airline_icao' => $al, 'taxiway_rank' => 4, 'est_taxi_min' => 7,  'lat' => null, 'lon' => null],
                ],
                'stand' => [
                    ['stand_code' => 'S1',   'stand_type' => 'stand',       'airline_icao' => $al, 'taxiway_rank' => 1, 'est_taxi_min' => 8,  'lat' => null, 'lon' => null],
                    ['stand_code' => 'S2',   'stand_type' => 'stand',       'airline_icao' => $al, 'taxiway_rank' => 2, 'est_taxi_min' => 9,  'lat' => null, 'lon' => null],
                    ['stand_code' => 'S3',   'stand_type' => 'stand',       'airline_icao' => $al, 'taxiway_rank' => 3, 'est_taxi_min' => 10, 'lat' => null, 'lon' => null],
                    ['stand_code' => 'S4',   'stand_type' => 'stand',       'airline_icao' => $al, 'taxiway_rank' => 4, 'est_taxi_min' => 11, 'lat' => null, 'lon' => null],
                ],
                default => [
                    ['stand_code' => 'G1',   'stand_type' => 'gate',        'airline_icao' => $al, 'taxiway_rank' => 1, 'est_taxi_min' => 5,  'lat' => null, 'lon' => null],
                    ['stand_code' => 'G2',   'stand_type' => 'gate',        'airline_icao' => $al, 'taxiway_rank' => 2, 'est_taxi_min' => 6,  'lat' => null, 'lon' => null],
                    ['stand_code' => 'G3',   'stand_type' => 'gate',        'airline_icao' => $al, 'taxiway_rank' => 3, 'est_taxi_min' => 7,  'lat' => null, 'lon' => null],
                    ['stand_code' => 'G4',   'stand_type' => 'gate',        'airline_icao' => $al, 'taxiway_rank' => 4, 'est_taxi_min' => 8,  'lat' => null, 'lon' => null],
                    ['stand_code' => 'G5',   'stand_type' => 'gate',        'airline_icao' => $al, 'taxiway_rank' => 5, 'est_taxi_min' => 9,  'lat' => null, 'lon' => null],
                    ['stand_code' => 'G6',   'stand_type' => 'gate',        'airline_icao' => $al, 'taxiway_rank' => 6, 'est_taxi_min' => 10, 'lat' => null, 'lon' => null],
                ],
            };
        }


        private static function fetchOsmStandsFromServer(string $icao): array
        {
            $icao = strtoupper(trim($icao));
            if ($icao === '' || !class_exists(DrmEntitlements::class)) {
                return [];
            }
            $cacheKey = 'ab_wm_osm_stands_v1_' . $icao;
            return Cache::remember($cacheKey, 86400, static function () use ($icao): array {
                try {
                    $base = rtrim((string) DrmEntitlements::getBaseApi(), '/');
                    if ($base === '') {
                        return [];
                    }
                    $params = [];
                    if (Schema::hasTable('airports')) {
                        $apt = DB::table('airports')->where('id', $icao)->orWhere('icao', $icao)->first(['lat', 'lon']);
                        if ($apt && $apt->lat !== null && $apt->lon !== null) {
                            $params['lat'] = (float) $apt->lat;
                            $params['lon'] = (float) $apt->lon;
                        }
                    }
                    $resp = Http::timeout(6)->connectTimeout(2)->get($base . '/gates/' . rawurlencode($icao), $params);
                    if ($resp->successful()) {
                        $json = $resp->json();
                        $stands = is_array($json['stands'] ?? null) ? $json['stands'] : [];
                        if (!empty($stands)) {
                            return $stands;
                        }
                    }
                } catch (\Throwable $e) {}
                return [];
            });
        }

        private static function haversineMeters(float $lat1, float $lon1, float $lat2, float $lon2): float
        {
            $r = 6371000.0;
            $dLat = deg2rad($lat2 - $lat1);
            $dLon = deg2rad($lon2 - $lon1);
            $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;
            return $r * 2 * atan2(sqrt($a), sqrt(1 - $a));
        }

        public static function assignStandForPilot(
            string $icao,
            int $pilotMinutes,
            array $takenStands,
            array $networks,
            bool $offlineOnly,
            bool $includeTaxiTime,
            string $airlineIcao = '*',
            string $parkingZone = 'auto',
            string $aircraftType = ''
        ): array {
            $resolvedZone = self::resolveParkingZone($parkingZone, $aircraftType);
            if (strtolower(trim($parkingZone)) === 'auto' && $resolvedZone === 'gate' && in_array(strtoupper(trim($airlineIcao)), ['PVT', 'PERSONAL'], true)) {
                $resolvedZone = 'ga';
            }
            $airlineCheck = self::checkAirlineAtAirport($icao, $airlineIcao);
            $wxRwy = self::resolveWeatherRunway($icao);
            $occ = self::checkOnlineNetworksOccupancy($icao, $networks, $offlineOnly);
            $stands = self::getAirportStands($icao, $airlineIcao, $resolvedZone);
            $takenMap = array_fill_keys(array_map('strtoupper', $takenStands), true);

            $openStands = [];
            foreach ($stands as $st) {
                $code = strtoupper($st['stand_code']);
                if (isset($takenMap[$code])) {
                    continue;
                }
                $blockedByOnline = false;
                if ($st['lat'] !== null && $st['lon'] !== null && !empty($occ['ground_traffic'])) {
                    foreach ($occ['ground_traffic'] as $tr) {
                        if (self::haversineMeters($st['lat'], $st['lon'], (float) $tr['lat'], (float) $tr['lon']) < 45.0) {
                            $blockedByOnline = true;
                            break;
                        }
                    }
                }
                if (!$blockedByOnline) {
                    $openStands[] = $st;
                }
            }

            if (empty($openStands)) {
                $prefix = match ($resolvedZone) {
                    'cargo' => 'C',
                    'private_jet' => 'FBO',
                    'helipad' => 'H',
                    'ga' => 'GA',
                    'stand' => 'S',
                    default => 'G',
                };
                $openStands[] = ['stand_code' => $prefix . (count($takenStands) + 10), 'stand_type' => $resolvedZone, 'taxiway_rank' => 20, 'est_taxi_min' => 10];
            }

            $pilotHours = round($pilotMinutes / 60, 1);
            $pickIdx = 0;
            if ($pilotHours < 25 && count($openStands) > 3) {
                $pickIdx = min(3, count($openStands) - 1);
            } elseif ($pilotHours < 100 && count($openStands) > 2) {
                $pickIdx = min(2, count($openStands) - 1);
            } elseif ($pilotHours < 250 && count($openStands) > 1) {
                $pickIdx = min(1, count($openStands) - 1);
            }
            $chosen = $openStands[$pickIdx];

            return [
                'gate'                   => $chosen['stand_code'],
                'stand_type'             => $chosen['stand_type'] ?? $resolvedZone,
                'parking_zone'           => $resolvedZone,
                'airline_icao'           => strtoupper(trim($airlineIcao)) ?: '*',
                'airline_not_at_airport' => !$airlineCheck['operates_here'] && $airlineCheck['warn_enabled'],
                'airline_warning'        => $airlineCheck['warning'],
                'active_runway'          => $wxRwy['active_runway'],
                'wind_kt'                => $wxRwy['wind_kt'],
                'include_taxi'           => $includeTaxiTime,
                'est_taxi_min'           => $includeTaxiTime ? (int) ($chosen['est_taxi_min'] ?? 8) : 0,
                'pilot_hours'            => $pilotHours,
                'occupancy'              => $occ,
            ];
        }

        public static function checkPilotRatingForAircraft(User $user, string $aircraftType): array
        {
            $ac = strtoupper(trim($aircraftType));
            if ($ac === '' || $ac === 'ANY') {
                return ['rated' => true, 'warning' => null, 'auto_requested' => false];
            }

            $rated = true;
            try {
                if (Schema::hasTable('subfleets') && Schema::hasTable('subfleet_rank') && !empty($user->rank_id)) {
                    $matchingSubfleets = DB::table('subfleets')
                        ->where('type', 'like', '%' . $ac . '%')
                        ->orWhere('name', 'like', '%' . $ac . '%')
                        ->pluck('id')
                        ->all();
                    if (!empty($matchingSubfleets)) {
                        $allowedByRank = DB::table('subfleet_rank')
                            ->where('rank_id', (int) $user->rank_id)
                            ->whereIn('subfleet_id', $matchingSubfleets)
                            ->exists();
                        $allowedByType = false;
                        if (Schema::hasTable('typerating_user') && Schema::hasTable('typerating_subfleet')) {
                            $userTr = DB::table('typerating_user')->where('user_id', (int) $user->id)->pluck('typerating_id')->all();
                            if (!empty($userTr)) {
                                $allowedByType = DB::table('typerating_subfleet')
                                    ->whereIn('typerating_id', $userTr)
                                    ->whereIn('subfleet_id', $matchingSubfleets)
                                    ->exists();
                            }
                        }
                        $rated = ($allowedByRank || $allowedByType);
                    }
                }
            } catch (\Throwable $e) {
                $rated = true;
            }

            if ($rated) {
                return ['rated' => true, 'warning' => null, 'auto_requested' => false];
            }

            $cs = ClientSettings::all();
            $autoReqEnabled = !empty($cs['wingman_auto_type_request']) && (string) $cs['wingman_auto_type_request'] === '1';
            $autoRequested = false;

            if ($autoReqEnabled && Schema::hasTable('afterburner_type_rating_requests')) {
                try {
                    $exists = DB::table('afterburner_type_rating_requests')
                        ->where('user_id', (int) $user->id)
                        ->where('status', 'pending')
                        ->where('requested_aircraft', $ac)
                        ->exists();
                    if (!$exists) {
                        DB::table('afterburner_type_rating_requests')->insert([
                            'user_id'            => (int) $user->id,
                            'requested_aircraft' => $ac,
                            'reason'             => 'Auto-submitted via Afterburner Wingman Multiplayer Lobby',
                            'status'             => 'pending',
                            'created_at'         => Carbon::now(),
                            'updated_at'         => Carbon::now(),
                        ]);
                        $autoRequested = true;
                    }
                } catch (\Throwable $e) {}
            }

            $warn = "⚠️ Rating Warning: You do not currently hold a VA rank or type rating for {$ac}.";
            if ($autoRequested) {
                $warn .= " A Type Rating Request has been auto-submitted to VA staff.";
            }

            return [
                'rated'          => false,
                'warning'        => $warn,
                'auto_requested' => $autoRequested,
            ];
        }

        public static function executeFreeTransfer(User $user, string $targetIcao, bool $withPlane = false, ?int $aircraftId = null): array
        {
            $cs = ClientSettings::all();
            if (empty($cs['wingman_free_transfer_enabled']) || (string) $cs['wingman_free_transfer_enabled'] !== '1') {
                return ['success' => false, 'message' => 'Free Wingman Transfers are disabled by your VA administration.'];
            }
            if ($withPlane) {
                if (empty($cs['wingman_free_transfer_with_plane']) || (string) $cs['wingman_free_transfer_with_plane'] !== '1') {
                    return ['success' => false, 'message' => 'Free Wingman Transfer WITH a plane is disabled by your VA.'];
                }
            } else {
                if (empty($cs['wingman_free_transfer_no_plane']) || (string) $cs['wingman_free_transfer_no_plane'] !== '1') {
                    return ['success' => false, 'message' => 'Free Wingman Transfer WITHOUT a plane is disabled by your VA.'];
                }
            }

            $icao = strtoupper(trim($targetIcao));
            if (strlen($icao) < 3 || $icao === 'OPEN') {
                return ['success' => false, 'message' => 'A valid destination airport ICAO is required for Free Transfer.'];
            }

            try {
                if (Schema::hasTable('airports') && !DB::table('airports')->where('id', $icao)->exists()) {
                    return ['success' => false, 'message' => "Airport {$icao} does not exist in your VA's airport database."];
                }

                if ($withPlane && $aircraftId) {
                    $lockedIds = class_exists(SkyAdventuresBridge::class) ? SkyAdventuresBridge::getLockedAircraftIds() : [];
                    if (in_array((int) $aircraftId, $lockedIds, true)) {
                        return ['success' => false, 'message' => 'This aircraft is locked by a SkyAdventures maintenance/ferry mission and cannot be transferred.'];
                    }
                    if (Schema::hasTable('aircraft')) {
                        DB::table('aircraft')->where('id', (int) $aircraftId)->update([
                            'airport_id' => $icao,
                            'updated_at' => Carbon::now(),
                        ]);
                    }
                }

                DB::table('users')->where('id', (int) $user->id)->update([
                    'curr_airport_id' => $icao,
                    'updated_at'      => Carbon::now(),
                ]);

                return [
                    'success' => true,
                    'airport' => $icao,
                    'message' => $withPlane && $aircraftId
                        ? "Free Wingman Transfer complete! You and Aircraft #{$aircraftId} are now positioned at {$icao}."
                        : "Free Wingman Transfer complete! You are now positioned at {$icao}.",
                ];
            } catch (\Throwable $e) {
                return ['success' => false, 'message' => 'Free transfer error: ' . $e->getMessage()];
            }
        }
    }
}
