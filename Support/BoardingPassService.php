<?php

declare(strict_types=1);

namespace Modules\AfterburnerDispatch\Support;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

if (!class_exists(BoardingPassService::class, false)) {
    final class BoardingPassService
    {
        /**
         * Trademark-safe carrier template registry (intentionally ships empty with ZERO real-world
         * airline names, logos, or alliance trademarks). Any VA/airline not explicitly registered
         * displays the contact-module-admin notice and renders cleanly using the VA/Airline Name ONLY.
         */
        private const array CARRIER_TEMPLATES = [];

        public static function ensureTable(): void
        {
            if (Schema::hasTable('afterburner_boarding_passes')) {
                return;
            }
            try {
                Schema::create('afterburner_boarding_passes', function (Blueprint $table) {
                    $table->increments('id');
                    $table->string('pass_code', 24)->unique();
                    $table->unsignedBigInteger('user_id')->nullable()->index();
                    $table->string('pilot_ident', 32)->nullable();
                    $table->string('passenger_name', 80);
                    $table->string('airline_icao', 8)->nullable();
                    $table->string('airline_iata', 4)->nullable();
                    $table->string('airline_name', 120);
                    $table->string('flight_number', 16);
                    $table->string('dpt_icao', 8);
                    $table->string('arr_icao', 8);
                    $table->string('dpt_name', 120)->nullable();
                    $table->string('arr_name', 120)->nullable();
                    $table->string('aircraft_type', 32)->nullable();
                    $table->string('gate', 16)->default('TBD');
                    $table->string('boarding_group', 16)->default('GRP 1');
                    $table->string('seat', 8)->default('01A');
                    $table->string('cabin_code', 2)->default('Y');
                    $table->string('cabin_label', 32)->default('ECONOMY');
                    $table->string('seq_number', 8)->default('0001');
                    $table->string('pnr', 12);
                    $table->string('boarding_time', 24)->nullable();
                    $table->string('departure_date', 24);
                    $table->string('bcbp_string', 180);
                    $table->boolean('in_system')->default(false);
                    $table->text('template_error')->nullable();
                    $table->timestamps();
                });
            } catch (\Throwable $e) {}
        }

        /**
         * Resolves an official airline template by ICAO, IATA, or name.
         * If the airline/VA is custom or fictional (not in system), returns in_system=false
         * with an explicit contact-module-admin error notice and a clean name-only fallback.
         */
        public static function resolveTemplate(string $icao = '', string $iata = '', string $airlineName = ''): array
        {
            $icaoUp = strtoupper(preg_replace('/[^A-Z0-9]/', '', trim($icao)) ?? '');
            $iataUp = strtoupper(preg_replace('/[^A-Z0-9]/', '', trim($iata)) ?? '');
            $nameClean = trim($airlineName);
            $nameLower = strtolower($nameClean);

            $matchedIcao = null;
            if ($icaoUp !== '' && isset(self::CARRIER_TEMPLATES[$icaoUp])) {
                $matchedIcao = $icaoUp;
            } elseif ($iataUp !== '') {
                foreach (self::CARRIER_TEMPLATES as $code => $tpl) {
                    if ($tpl['iata'] === $iataUp) {
                        $matchedIcao = $code;
                        break;
                    }
                }
            } elseif ($nameLower !== '') {
                foreach (self::CARRIER_TEMPLATES as $code => $tpl) {
                    if ($nameLower === strtolower($tpl['name']) || str_contains($nameLower, strtolower($tpl['badge']))) {
                        $matchedIcao = $code;
                        break;
                    }
                }
            }

            if ($matchedIcao !== null) {
                $tpl = self::CARRIER_TEMPLATES[$matchedIcao];
                return [
                    'in_system'      => true,
                    'name_only'      => false,
                    'template_error' => null,
                    'airline_icao'   => $matchedIcao,
                    'airline_iata'   => $tpl['iata'],
                    'airline_name'   => $nameClean !== '' ? $nameClean : $tpl['name'],
                    'badge_text'     => $tpl['badge'],
                    'primary_hex'    => $tpl['primary'],
                    'accent_hex'     => $tpl['accent'],
                    'text_hex'       => $tpl['text'],
                    'alliance'       => $tpl['alliance'],
                ];
            }

            $displayName = $nameClean !== '' ? $nameClean : (string) config('app.name', 'Virtual Airline');
            return [
                'in_system'      => false,
                'name_only'      => true,
                'template_error' => 'Notice: "' . $displayName . '" is using the standard name-only boarding pass. Contact your VA administrator for custom branding.',
                'airline_icao'   => $icaoUp !== '' ? $icaoUp : 'ZZZ',
                'airline_iata'   => $iataUp !== '' ? substr($iataUp, 0, 2) : 'ZZ',
                'airline_name'   => $displayName,
                'badge_text'     => strtoupper($displayName),
                'primary_hex'    => '#1E293B',
                'accent_hex'     => '#475569',
                'text_hex'       => '#FFFFFF',
                'alliance'       => '',
            ];
        }

        /**
         * Builds a compliant 60-character IATA Resolution 792 (BCBP) mandatory payload.
         * Contains ZERO API keys or private credentials — purely flight/boarding data.
         */
        public static function buildIataBcbp(
            string $passengerName,
            string $pnr,
            string $origCode,
            string $destCode,
            string $carrierCode,
            string $flightNumber,
            Carbon $flightDate,
            string $cabinCode = 'Y',
            string $seat = '014A',
            string $seqNumber = '0001'
        ): string {
            // Format LASTNAME/FIRSTNAME padded to 20 chars uppercase ASCII
            $cleanName = strtoupper(preg_replace('/[^A-Z0-9 \/\-]/i', '', trim($passengerName)) ?? 'PILOT');
            if (!str_contains($cleanName, '/')) {
                $parts = preg_split('/\s+/', $cleanName) ?: ['PILOT'];
                if (count($parts) >= 2) {
                    $last = array_pop($parts);
                    $first = implode(' ', $parts);
                    $cleanName = $last . '/' . $first;
                } else {
                    $cleanName = $parts[0] . '/CREW';
                }
            }
            $name20 = str_pad(substr($cleanName, 0, 20), 20, ' ', STR_PAD_RIGHT);
            $pnr7   = str_pad(substr(strtoupper(preg_replace('/[^A-Z0-9]/', '', $pnr) ?? 'AB1234'), 0, 7), 7, ' ', STR_PAD_RIGHT);

            $orig3 = self::toThreeLetterAirport($origCode);
            $dest3 = self::toThreeLetterAirport($destCode);

            $carr3 = str_pad(substr(strtoupper(preg_replace('/[^A-Z0-9]/', '', $carrierCode) ?? 'ZZ'), 0, 3), 3, ' ', STR_PAD_RIGHT);
            $fnumDigits = preg_replace('/[^0-9]/', '', $flightNumber) ?? '100';
            if ($fnumDigits === '') {
                $fnumDigits = '100';
            }
            $fnum5 = str_pad(substr($fnumDigits, 0, 4), 4, '0', STR_PAD_LEFT) . ' ';

            $julian3 = str_pad((string) ($flightDate->dayOfYear), 3, '0', STR_PAD_LEFT);
            $comp1   = in_array(strtoupper($cabinCode), ['F', 'C', 'W', 'Y'], true) ? strtoupper($cabinCode) : 'Y';

            // Seat: 4 chars (3-digit zero-padded row + seat letter, e.g. 014A)
            $seatClean = strtoupper(preg_replace('/[^A-Z0-9]/', '', $seat) ?? '14A');
            if (preg_match('/^(\d{1,3})([A-Z])$/', $seatClean, $m)) {
                $seat4 = str_pad($m[1], 3, '0', STR_PAD_LEFT) . $m[2];
            } else {
                $seat4 = str_pad(substr($seatClean, 0, 4), 4, '0', STR_PAD_LEFT);
            }

            $seqDigits = preg_replace('/[^0-9]/', '', $seqNumber) ?? '1';
            $seq5 = str_pad(substr($seqDigits !== '' ? $seqDigits : '1', 0, 4), 4, '0', STR_PAD_LEFT) . ' ';

            // M1 (2) + name (20) + E (1) + PNR (7) + orig (3) + dest (3) + carrier (3) + flight (5) + julian (3) + comp (1) + seat (4) + seq (5) + status (1) + fieldSize (2) = 60 chars
            return 'M1' . $name20 . 'E' . $pnr7 . $orig3 . $dest3 . $carr3 . $fnum5 . $julian3 . $comp1 . $seat4 . $seq5 . '100';
        }

        private static function toThreeLetterAirport(string $code): string
        {
            $c = strtoupper(preg_replace('/[^A-Z0-9]/', '', trim($code)) ?? 'XXX');
            if (strlen($c) === 4 && ($c[0] === 'K' || $c[0] === 'C')) {
                return substr($c, 1, 3);
            }
            return str_pad(substr($c, 0, 3), 3, 'X', STR_PAD_RIGHT);
        }

        public static function cabinLabel(string $code): string
        {
            return match (strtoupper($code)) {
                'F' => 'FIRST CLASS',
                'C' => 'BUSINESS',
                'W' => 'PREMIUM ECONOMY',
                default => 'ECONOMY',
            };
        }


        /**
         * Automatically picks a real departure gate/stand for the given airport using
         * WingmanGateService (local VA gates first, then AfterburnerServer's 30-day cached
         * OpenStreetMap gate directory), falling back cleanly if offline.
         */
        public static function autoPickGate(string $dptIcao, string $airlineIcao = '', string $aircraftType = ''): array
        {
            $icao = strtoupper(preg_replace('/[^A-Z0-9]/', '', trim($dptIcao)) ?? '');
            $al   = strtoupper(preg_replace('/[^A-Z0-9]/', '', trim($airlineIcao)) ?? '');
            if ($icao === '') {
                return ['gate' => 'G12', 'source' => 'fallback', 'stand_type' => 'gate'];
            }

            try {
                if (class_exists(WingmanGateService::class)) {
                    $zone = WingmanGateService::resolveParkingZone('auto', $aircraftType);
                    $stands = WingmanGateService::getAirportStands($icao, $al !== '' ? $al : '*', $zone);

                    // If no passenger gates found, try remote stands as secondary
                    if (empty($stands) && $zone === 'gate') {
                        $stands = WingmanGateService::getAirportStands($icao, '*', 'stand');
                    }

                    if (!empty($stands)) {
                        $pool = array_slice($stands, 0, min(18, count($stands)));
                        $chosen = $pool[random_int(0, count($pool) - 1)];
                        $code = strtoupper(trim((string) ($chosen['stand_code'] ?? '')));
                        if ($code !== '') {
                            $src = (string) ($chosen['source'] ?? '');
                            $sourceLabel = ($src === 'osm') ? 'OSM' : 'VA Gate DB';
                            return [
                                'gate'       => substr($code, 0, 16),
                                'source'     => $sourceLabel,
                                'stand_type' => (string) ($chosen['stand_type'] ?? $zone),
                            ];
                        }
                    }
                }
            } catch (\Throwable $e) {}

            // Deterministic realistic fallback gate if airport has zero OSM/local stands
            $letter = ['A', 'B', 'C', 'D'][random_int(0, 3)];
            $num    = random_int(1, 28);
            return [
                'gate'       => $letter . $num,
                'source'     => 'Auto',
                'stand_type' => 'gate',
            ];
        }

        /**
         * Creates and persists a shareable boarding pass for a pilot (from input or active bid/flight).
         */
        public static function createPass(User $user, array $input = []): array
        {
            self::ensureTable();

            // Attempt to auto-fill from active bid / PIREP if fields are omitted or left blank
            $auto = self::detectActiveFlightDefaults($user);
            $pick = static function (string $key, string $fallback) use ($input, $auto): string {
                $v = isset($input[$key]) ? trim((string) $input[$key]) : '';
                if ($v !== '') {
                    return $v;
                }
                $av = isset($auto[$key]) ? trim((string) $auto[$key]) : '';
                return $av !== '' ? $av : $fallback;
            };

            $dptIcao     = strtoupper($pick('dpt_icao', (string) ($user->curr_airport_id ?: 'KJFK')));
            $arrIcao     = strtoupper($pick('arr_icao', 'KLAX'));
            $airlineIcao = strtoupper($pick('airline_icao', ''));
            $airlineIata = strtoupper($pick('airline_iata', ''));
            $airlineName = $pick('airline_name', (string) config('app.name', 'Virtual Airline'));
            $flightNum   = $pick('flight_number', '101');
            $aircraft    = strtoupper($pick('aircraft_type', 'A320'));

            $rawGate    = strtoupper(trim((string) ($input['gate'] ?? '')));
            $gateSource = 'manual';
            if ($rawGate === '' || $rawGate === 'AUTO') {
                $picked     = self::autoPickGate($dptIcao, $airlineIcao, $aircraft);
                $gate       = $picked['gate'];
                $gateSource = $picked['source'];
            } else {
                $gate = $rawGate;
            }

            $group       = strtoupper($pick('boarding_group', 'GRP 1')) ?: 'GRP 1';
            $cabinCode   = strtoupper($pick('cabin_code', 'C'));
            if (!in_array($cabinCode, ['F', 'C', 'W', 'Y'], true)) {
                $cabinCode = 'Y';
            }
            $defaultSeat  = $cabinCode === 'F' ? '1A' : ($cabinCode === 'C' ? '3A' : '14A');
            $seat         = strtoupper($pick('seat', $defaultSeat)) ?: $defaultSeat;
            $paxName      = $pick('passenger_name', (string) ($user->name ?? 'PILOT'));
            $boardingTime = $pick('boarding_time', Carbon::now('UTC')->addMinutes(35)->format('H:i') . 'Z');

            $tpl = self::resolveTemplate($airlineIcao, $airlineIata, $airlineName);
            $pnr = strtoupper(Str::random(6));
            $passCode = 'BP-' . strtoupper(Str::random(8));
            $seq = str_pad((string) random_int(1, 240), 4, '0', STR_PAD_LEFT);
            $nowUtc = Carbon::now('UTC');

            $bcbp = self::buildIataBcbp(
                $paxName,
                $pnr,
                $dptIcao,
                $arrIcao,
                $tpl['airline_iata'] ?: $tpl['airline_icao'],
                $flightNum,
                $nowUtc,
                $cabinCode,
                $seat,
                $seq
            );

            $dptName = self::lookupAirportName($dptIcao);
            $arrName = self::lookupAirportName($arrIcao);

            $row = [
                'pass_code'      => $passCode,
                'user_id'        => (int) $user->id,
                'pilot_ident'    => (string) ($user->ident ?? $user->pilot_id ?? $user->id),
                'passenger_name' => $paxName,
                'airline_icao'   => $tpl['airline_icao'],
                'airline_iata'   => $tpl['airline_iata'],
                'airline_name'   => $tpl['airline_name'],
                'flight_number'  => strtoupper($flightNum),
                'dpt_icao'       => $dptIcao,
                'arr_icao'       => $arrIcao,
                'dpt_name'       => $dptName,
                'arr_name'       => $arrName,
                'aircraft_type'  => $aircraft,
                'gate'           => $gate,
                'boarding_group' => $group,
                'seat'           => $seat,
                'cabin_code'     => $cabinCode,
                'cabin_label'    => self::cabinLabel($cabinCode),
                'seq_number'     => $seq,
                'pnr'            => $pnr,
                'boarding_time'  => $boardingTime,
                'departure_date' => strtoupper($nowUtc->format('d M Y')),
                'bcbp_string'    => $bcbp,
                'in_system'      => (bool) $tpl['in_system'],
                'template_error' => $tpl['template_error'],
                'created_at'     => $nowUtc,
                'updated_at'     => $nowUtc,
            ];

            try {
                DB::table('afterburner_boarding_passes')->insert($row);
            } catch (\Throwable $e) {}

            $formatted = self::formatPassArray($row, $tpl);
            $formatted['gate_source'] = $gateSource;
            Cache::put('ab_bpass_v1_' . $passCode, $formatted, 86400);
            if (empty($tpl['in_system']) && class_exists(InstallTelemetry::class)) {
                InstallTelemetry::pingCustomBrandingNotice((string) $tpl['airline_name'], (string) $tpl['airline_icao']);
            }
            return $formatted;
        }

        public static function getByCode(string $passCode): ?array
        {
            self::ensureTable();
            $code = strtoupper(trim($passCode));
            if ($code === '') {
                return null;
            }
            $cached = Cache::get('ab_bpass_v1_' . $code);
            if (is_array($cached)) {
                return $cached;
            }
            $row = DB::table('afterburner_boarding_passes')->where('pass_code', $code)->first();
            if (!$row) {
                return null;
            }
            $arr = (array) $row;
            $tpl = self::resolveTemplate((string) ($arr['airline_icao'] ?? ''), (string) ($arr['airline_iata'] ?? ''), (string) ($arr['airline_name'] ?? ''));
            $formatted = self::formatPassArray($arr, $tpl);
            Cache::put('ab_bpass_v1_' . $code, $formatted, 86400);
            return $formatted;
        }

        public static function getLatestForUser(User $user): array
        {
            self::ensureTable();
            $row = DB::table('afterburner_boarding_passes')
                ->where('user_id', (int) $user->id)
                ->orderByDesc('id')
                ->first();

            if ($row) {
                $arr = (array) $row;
                $tpl = self::resolveTemplate((string) ($arr['airline_icao'] ?? ''), (string) ($arr['airline_iata'] ?? ''), (string) ($arr['airline_name'] ?? ''));
                return self::formatPassArray($arr, $tpl);
            }

            return self::createPass($user, []);
        }

        public static function listForUser(User $user, int $limit = 10): array
        {
            self::ensureTable();
            $rows = DB::table('afterburner_boarding_passes')
                ->where('user_id', (int) $user->id)
                ->orderByDesc('id')
                ->limit($limit)
                ->get();

            $out = [];
            foreach ($rows as $row) {
                $arr = (array) $row;
                $tpl = self::resolveTemplate((string) ($arr['airline_icao'] ?? ''), (string) ($arr['airline_iata'] ?? ''), (string) ($arr['airline_name'] ?? ''));
                $out[] = self::formatPassArray($arr, $tpl);
            }
            return $out;
        }

        private static function formatPassArray(array $row, array $tpl): array
        {
            $code = (string) ($row['pass_code'] ?? '');
            return [
                'pass_code'      => $code,
                'public_url'     => url('/afterburner/pass/' . urlencode($code)),
                'pilot_ident'    => (string) ($row['pilot_ident'] ?? ''),
                'passenger_name' => (string) ($row['passenger_name'] ?? 'PILOT'),
                'airline_icao'   => (string) ($row['airline_icao'] ?? $tpl['airline_icao']),
                'airline_iata'   => (string) ($row['airline_iata'] ?? $tpl['airline_iata']),
                'airline_name'   => (string) ($row['airline_name'] ?? $tpl['airline_name']),
                'flight_number'  => (string) ($row['flight_number'] ?? '101'),
                'dpt_icao'       => (string) ($row['dpt_icao'] ?? 'KJFK'),
                'arr_icao'       => (string) ($row['arr_icao'] ?? 'KLAX'),
                'dpt_name'       => (string) ($row['dpt_name'] ?? ''),
                'arr_name'       => (string) ($row['arr_name'] ?? ''),
                'aircraft_type'  => (string) ($row['aircraft_type'] ?? 'A320'),
                'gate'           => (string) ($row['gate'] ?? 'TBD'),
                'boarding_group' => (string) ($row['boarding_group'] ?? 'GRP 1'),
                'seat'           => (string) ($row['seat'] ?? '14A'),
                'cabin_code'     => (string) ($row['cabin_code'] ?? 'Y'),
                'cabin_label'    => (string) ($row['cabin_label'] ?? 'ECONOMY'),
                'seq_number'     => (string) ($row['seq_number'] ?? '0001'),
                'pnr'            => (string) ($row['pnr'] ?? 'AB1234'),
                'boarding_time'  => (string) ($row['boarding_time'] ?? ''),
                'departure_date' => (string) ($row['departure_date'] ?? ''),
                'bcbp_string'    => (string) ($row['bcbp_string'] ?? ''),
                'template'       => $tpl,
            ];
        }

        private static function detectActiveFlightDefaults(User $user): array
        {
            $defaults = [];
            try {
                // 1) Check user's airline from phpVMS airlines table
                if (!empty($user->airline_id) && Schema::hasTable('airlines')) {
                    $al = DB::table('airlines')->where('id', $user->airline_id)->first(['icao', 'iata', 'name']);
                    if ($al) {
                        $defaults['airline_icao'] = (string) ($al->icao ?? '');
                        $defaults['airline_iata'] = (string) ($al->iata ?? '');
                        $defaults['airline_name'] = (string) ($al->name ?? '');
                    }
                }
                // 2) Check latest bid for active route info
                if (Schema::hasTable('bids') && Schema::hasTable('flights')) {
                    $bid = DB::table('bids')
                        ->join('flights', 'bids.flight_id', '=', 'flights.id')
                        ->where('bids.user_id', (int) $user->id)
                        ->orderByDesc('bids.id')
                        ->first(['flights.dpt_airport_id', 'flights.arr_airport_id', 'flights.flight_number', 'flights.airline_id']);
                    if ($bid) {
                        $defaults['dpt_icao'] = (string) $bid->dpt_airport_id;
                        $defaults['arr_icao'] = (string) $bid->arr_airport_id;
                        $defaults['flight_number'] = (string) $bid->flight_number;
                        if (!empty($bid->airline_id) && Schema::hasTable('airlines')) {
                            $al = DB::table('airlines')->where('id', $bid->airline_id)->first(['icao', 'iata', 'name']);
                            if ($al) {
                                $defaults['airline_icao'] = (string) ($al->icao ?? '');
                                $defaults['airline_iata'] = (string) ($al->iata ?? '');
                                $defaults['airline_name'] = (string) ($al->name ?? '');
                            }
                        }
                    }
                }
            } catch (\Throwable $e) {}
            return $defaults;
        }

        private static function lookupAirportName(string $icao): string
        {
            if ($icao === '' || !Schema::hasTable('airports')) {
                return '';
            }
            try {
                $apt = DB::table('airports')->where('id', $icao)->orWhere('icao', $icao)->first(['name']);
                return $apt ? (string) $apt->name : '';
            } catch (\Throwable $e) {
                return '';
            }
        }
    }
}
