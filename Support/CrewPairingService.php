<?php

declare(strict_types=1);

namespace Modules\AfterburnerDispatch\Support;

use App\Models\Airport;
use App\Models\Flight;
use Illuminate\Support\Facades\DB;

if (!class_exists(CrewPairingService::class, false)) {
    /**
     * Milestone B (v5.0.0-beta.17.5):
     * - Multi-Leg Crew Pairing Builder (chains 2-5 legs from pilot location inside a block-time budget)
     * - Dynamic Charter & Specialty Mission Brief Generator (Cargo AOG, Air Ambulance, Helicopter, VIP Charter)
     */
    final class CrewPairingService
    {
        /**
         * Build a 2-5 leg crew pairing starting at $originIcao within $maxTotalMinutes.
         *
         * @return array<string, mixed>
         */
        public static function buildPairing(
            string $originIcao,
            int $legsCount = 3,
            int $maxTotalMinutes = 240,
            bool $returnToOrigin = true,
            ?int $typeratingId = null,
            string $aircraftType = ''
        ): array {
            $origin = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', trim($originIcao)) ?? '');
            if (strlen($origin) < 3) {
                return ['success' => false, 'message' => 'Enter a valid 3-4 letter origin ICAO code.'];
            }

            $legsCount = max(2, min(5, $legsCount));
            $maxTotalMinutes = max(60, min(960, $maxTotalMinutes));

            $subfleetIds = [];
            if ($typeratingId !== null && $typeratingId > 0) {
                try {
                    $subfleetIds = DB::table('typerating_subfleet')
                        ->where('typerating_id', $typeratingId)
                        ->pluck('subfleet_id')
                        ->map(static fn ($v) => (int) $v)
                        ->all();
                } catch (\Throwable $e) {
                    $subfleetIds = [];
                }
            }

            $legs = [];
            $visited = [$origin => true];
            $current = $origin;
            $elapsedMin = 0;
            $totalNm = 0;

            for ($i = 1; $i <= $legsCount; $i++) {
                $isFinalLeg = ($i === $legsCount);
                $remainingLegs = $legsCount - $i + 1;
                $budgetForLeg = (int) floor(($maxTotalMinutes - $elapsedMin) / max(1, $remainingLegs));
                $maxLegMin = max(35, min($maxTotalMinutes - $elapsedMin, (int) round($budgetForLeg * 1.45)));

                $picked = null;

                if ($isFinalLeg && $returnToOrigin && $current !== $origin) {
                    $picked = self::findScheduledLeg($current, $origin, $maxLegMin + 45, $subfleetIds);
                    if ($picked === null) {
                        $picked = self::buildSyntheticLeg($current, $origin, $aircraftType);
                    }
                }

                if ($picked === null) {
                    $candidates = self::findScheduledOutgoing($current, $maxLegMin, $subfleetIds, $visited, $returnToOrigin ? $origin : null);
                    if (!empty($candidates)) {
                        $picked = $candidates[array_rand($candidates)];
                    } else {
                        $picked = self::findSyntheticHop($current, $maxLegMin, $visited, $aircraftType);
                    }
                }

                if ($picked === null) {
                    break;
                }

                $picked['leg_number'] = $i;
                $legs[] = $picked;
                $elapsedMin += (int) ($picked['flight_time_min'] ?? 60);
                $totalNm += (int) ($picked['distance_nm'] ?? 200);
                $current = (string) $picked['arr_airport_id'];
                $visited[$current] = true;
            }

            if (empty($legs)) {
                return ['success' => false, 'message' => "Could not generate a pairing from {$origin}. Ensure your VA has airports configured."];
            }

            $uniqueIcaos = [];
            foreach ($legs as $l) {
                $uniqueIcaos[$l['dpt_airport_id']] = true;
                $uniqueIcaos[$l['arr_airport_id']] = true;
            }
            $metars = class_exists(WeatherService::class) ? WeatherService::getMetars(array_keys($uniqueIcaos)) : [];
            foreach ($legs as &$l) {
                $depM = $metars[$l['dpt_airport_id']] ?? null;
                $arrM = $metars[$l['arr_airport_id']] ?? null;
                $l['dep_flt_cat'] = $depM['flt_cat'] ?? null;
                $l['arr_flt_cat'] = $arrM['flt_cat'] ?? null;
                $l['arr_wind'] = $arrM['wind_text'] ?? null;
            }
            unset($l);

            $hours = intdiv($elapsedMin, 60);
            $mins = $elapsedMin % 60;
            $pairingCode = 'PAIR-' . $origin . '-' . strtoupper(substr(md5($origin . microtime(true)), 0, 4));

            return [
                'success'           => true,
                'pairing_code'      => $pairingCode,
                'origin'            => $origin,
                'final_airport'     => $current,
                'returned_to_base'  => ($current === $origin),
                'legs_count'        => count($legs),
                'total_distance_nm' => $totalNm,
                'total_minutes'     => $elapsedMin,
                'total_block_text'  => sprintf('%dh %02dm', $hours, $mins),
                'legs'              => $legs,
            ];
        }

        /**
         * Generate a dynamic Charter / Specialty Mission Brief ready to attach to a Route Request.
         *
         * @return array<string, mixed>
         */
        public static function generateMissionBrief(
            string $specialty = 'cargo',
            string $depIcao = '',
            string $arrIcao = '',
            string $aircraftType = ''
        ): array {
            $spec = strtolower(trim($specialty));
            if (!in_array($spec, ['cargo', 'air_ambulance', 'helicopter', 'vip_charter'], true)) {
                $spec = 'cargo';
            }

            $dep = strtoupper(trim($depIcao)) ?: 'ORIGIN';
            $arr = strtoupper(trim($arrIcao)) ?: 'DEST';
            $ac = trim($aircraftType) ?: 'Assigned Aircraft';
            $code = strtoupper(substr($spec, 0, 3)) . '-' . random_int(100, 999);

            $templates = [
                'cargo' => [
                    ['title' => 'AOG Critical Engine Spares', 'payload' => random_int(4200, 14500) . ' lbs palletized', 'priority' => 'AOG PRIORITY 1', 'handling' => 'Immediate ramp offload to maintenance van upon block-in.'],
                    ['title' => 'Cold-Chain Pharmaceutical Express', 'payload' => random_int(2800, 9600) . ' lbs temp-controlled (2–8°C)', 'priority' => 'TIME-CRITICAL', 'handling' => 'Maintain cargo hold conditioning; priority customs clearance arranged.'],
                    ['title' => 'Overnight E-Commerce Feeder Hub Transfer', 'payload' => random_int(6500, 22000) . ' lbs ULDs / parcels', 'priority' => 'SCHEDULED EXPRESS', 'handling' => 'Tight 35-minute sort window at destination cargo apron.'],
                ],
                'air_ambulance' => [
                    ['title' => 'Urgent Organ Transport Mission', 'payload' => '2 surgical couriers + insulated transport unit', 'priority' => 'LIFEGUARD / MEDEVAC', 'handling' => 'File STS/MEDEVAC; direct FBO ambulance transfer on arrival.'],
                    ['title' => 'Critical-Care Patient Inter-Hospital Transfer', 'payload' => '1 stretcher patient + 2 flight nurses (850 lbs equip)', 'priority' => 'LIFEGUARD PRIORITY', 'handling' => 'Request smooth ride / lower cabin altitude profile if weather permits.'],
                    ['title' => 'Remote Clinic Medical Supply & Evac', 'payload' => '1,400 lbs trauma kits + 3 medical staff', 'priority' => 'URGENT HUMANITARIAN', 'handling' => 'Verify destination runway lighting & local winds prior to descent.'],
                ],
                'helicopter' => [
                    ['title' => 'Offshore Platform Crew Rotation', 'payload' => random_int(4, 10) . ' offshore technicians + 450 lbs gear', 'priority' => 'ROTATION CHARTER', 'handling' => 'Confirm surface winds/gusts and deck clearance before final approach.'],
                    ['title' => 'Executive City-Center Heliport Shuttle', 'payload' => random_int(2, 6) . ' VIP executives + cabin luggage', 'priority' => 'ON-DEMAND VIP', 'handling' => 'Noise-abatement departure corridor; discrete FBO ramp pickup.'],
                    ['title' => 'Utility & Mountain Relay Inspection Lift', 'payload' => '3 line engineers + 600 lbs diagnostic equipment', 'priority' => 'SPECIAL OPS', 'handling' => 'Monitor density altitude and ridge turbulence along route.'],
                ],
                'vip_charter' => [
                    ['title' => 'Executive Board Summit Charter', 'payload' => random_int(4, 12) . ' VIP passengers + catering', 'priority' => 'PRIVATE JET CHARTER', 'handling' => 'FBO red-carpet ramp parking; wheels-up flexibility +/- 15 min.'],
                    ['title' => 'Championship Team / Media Charter', 'payload' => random_int(18, 46) . ' passengers + 2,400 lbs team gear', 'priority' => 'SPORTS CHARTER', 'handling' => 'Private terminal bus transfer coordinated directly at stand.'],
                    ['title' => 'Diplomatic & Film Production Charter', 'payload' => random_int(6, 16) . ' passengers + fragile camera cases', 'priority' => 'PRIORITY CHARTER', 'handling' => 'Hand-load fragile cases in aft hold; dedicated FBO security escort.'],
                ],
            ];

            $pool = $templates[$spec];
            $pick = $pool[array_rand($pool)];
            $labelMap = [
                'cargo'         => 'Cargo Express',
                'air_ambulance' => 'Air Ambulance / Medevac',
                'helicopter'    => 'Helicopter Ops',
                'vip_charter'   => 'VIP Charter',
            ];

            $remarks = sprintf(
                '[%s | %s] %s (%s -> %s) | Payload: %s | Priority: %s | %s',
                $labelMap[$spec],
                $code,
                $pick['title'],
                $dep,
                $arr,
                $pick['payload'],
                $pick['priority'],
                $pick['handling']
            );

            return [
                'success'         => true,
                'mission_code'    => $code,
                'specialty'       => $spec,
                'specialty_label' => $labelMap[$spec],
                'title'           => $pick['title'],
                'route'           => "{$dep} → {$arr}",
                'aircraft'        => $ac,
                'payload'         => $pick['payload'],
                'priority'        => $pick['priority'],
                'handling'        => $pick['handling'],
                'remarks_text'    => $remarks,
            ];
        }

        private static function findScheduledLeg(string $dep, string $arr, int $maxMin, array $subfleetIds): ?array
        {
            try {
                $q = Flight::where('dpt_airport_id', $dep)
                    ->where('arr_airport_id', $arr)
                    ->where('active', true)
                    ->where('visible', true);
                if (!empty($subfleetIds)) {
                    $q->whereHas('subfleets', static fn ($sq) => $sq->whereIn('subfleets.id', $subfleetIds));
                }
                $f = $q->orderBy('flight_time')->first();
                if ($f) {
                    $ft = max(25, (int) ($f->flight_time ?: 60));
                    if ($ft <= $maxMin) {
                        return [
                            'source'          => 'scheduled',
                            'flight_id'       => (string) $f->id,
                            'ident'           => trim((string) ($f->ident ?? ($f->airline?->icao . $f->flight_number))),
                            'dpt_airport_id'  => $dep,
                            'arr_airport_id'  => $arr,
                            'distance_nm'     => (int) round((float) ($f->distance ?: 200)),
                            'flight_time_min' => $ft,
                        ];
                    }
                }
            } catch (\Throwable $e) {}
            return null;
        }

        /**
         * @return array<int, array<string, mixed>>
         */
        private static function findScheduledOutgoing(string $dep, int $maxMin, array $subfleetIds, array $visited, ?string $avoidUntilEnd): array
        {
            $out = [];
            try {
                $q = Flight::where('dpt_airport_id', $dep)
                    ->where('active', true)
                    ->where('visible', true)
                    ->limit(40);
                if (!empty($subfleetIds)) {
                    $q->whereHas('subfleets', static fn ($sq) => $sq->whereIn('subfleets.id', $subfleetIds));
                }
                foreach ($q->get() as $f) {
                    $arr = strtoupper(trim((string) $f->arr_airport_id));
                    if ($arr === '' || $arr === $dep || isset($visited[$arr])) {
                        continue;
                    }
                    if ($avoidUntilEnd !== null && $arr === $avoidUntilEnd) {
                        continue;
                    }
                    $ft = max(25, (int) ($f->flight_time ?: 60));
                    if ($ft > $maxMin) {
                        continue;
                    }
                    $out[] = [
                        'source'          => 'scheduled',
                        'flight_id'       => (string) $f->id,
                        'ident'           => trim((string) ($f->ident ?? ($f->airline?->icao . $f->flight_number))),
                        'dpt_airport_id'  => $dep,
                        'arr_airport_id'  => $arr,
                        'distance_nm'     => (int) round((float) ($f->distance ?: 200)),
                        'flight_time_min' => $ft,
                    ];
                }
            } catch (\Throwable $e) {}
            return $out;
        }

        private static function findSyntheticHop(string $dep, int $maxMin, array $visited, string $aircraftType): ?array
        {
            try {
                $orig = Airport::where('id', $dep)->orWhere('icao', $dep)->first();
                if (!$orig || !$orig->lat || !$orig->lon) {
                    return null;
                }
                $maxNm = max(80, (int) round(($maxMin / 60.0) * 410));
                $minNm = 45;
                $lat = (float) $orig->lat;
                $lon = (float) $orig->lon;
                $degBox = min(14.0, ($maxNm / 60.0) + 1.0);

                $nearby = Airport::select('id', 'icao', 'name', 'lat', 'lon', 'hub')
                    ->whereBetween('lat', [$lat - $degBox, $lat + $degBox])
                    ->whereBetween('lon', [$lon - $degBox, $lon + $degBox])
                    ->limit(120)
                    ->get();

                $candidates = [];
                foreach ($nearby as $ap) {
                    $code = strtoupper(trim((string) ($ap->icao ?: $ap->id)));
                    if (strlen($code) !== 4 || $code === $dep || isset($visited[$code]) || !$ap->lat || !$ap->lon) {
                        continue;
                    }
                    $nm = (int) round(RouteEstimatorService::calculateGreatCircleNm($lat, $lon, (float) $ap->lat, (float) $ap->lon));
                    $block = RouteEstimatorService::estimateBlockTime($nm, $aircraftType);
                    $mins = (int) ($block['minutes'] ?? 0);
                    if ($nm >= $minNm && $nm <= $maxNm && $mins >= 25 && $mins <= $maxMin) {
                        $candidates[] = [
                            'source'          => 'suggested_route_request',
                            'flight_id'       => null,
                            'ident'           => 'NEW REQ',
                            'dpt_airport_id'  => $dep,
                            'arr_airport_id'  => $code,
                            'distance_nm'     => $nm,
                            'flight_time_min' => $mins,
                        ];
                    }
                }
                if (!empty($candidates)) {
                    return $candidates[array_rand($candidates)];
                }
            } catch (\Throwable $e) {}
            return null;
        }

        private static function buildSyntheticLeg(string $dep, string $arr, string $aircraftType): ?array
        {
            try {
                $a1 = Airport::where('id', $dep)->orWhere('icao', $dep)->first();
                $a2 = Airport::where('id', $arr)->orWhere('icao', $arr)->first();
                if (!$a1 || !$a2 || !$a1->lat || !$a1->lon || !$a2->lat || !$a2->lon) {
                    return null;
                }
                $nm = max(35, (int) round(RouteEstimatorService::calculateGreatCircleNm((float) $a1->lat, (float) $a1->lon, (float) $a2->lat, (float) $a2->lon)));
                $block = RouteEstimatorService::estimateBlockTime($nm, $aircraftType);
                $mins = max(25, (int) ($block['minutes'] ?? 55));
                return [
                    'source'          => 'suggested_route_request',
                    'flight_id'       => null,
                    'ident'           => 'NEW REQ',
                    'dpt_airport_id'  => $dep,
                    'arr_airport_id'  => $arr,
                    'distance_nm'     => $nm,
                    'flight_time_min' => $mins,
                ];
            } catch (\Throwable $e) {
                return null;
            }
        }
    }
}
