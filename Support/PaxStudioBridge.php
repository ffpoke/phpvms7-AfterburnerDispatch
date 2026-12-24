<?php

declare(strict_types=1);

namespace Modules\AfterburnerDispatch\Support;

use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

if (!class_exists(PaxStudioBridge::class, false)) {
    /**
     * Strictly Read-Only Companion Bridge for PaxStudio (MANFahrer-GF/PaxStudio) — Afterburner Formation v5.0.0-beta.17.5.
     *
     * ToS Compliance Guarantees (identical to SkyAdventuresBridge):
     * - 100% READ-ONLY against PaxStudio and phpVMS tables; NEVER writes to PaxStudio loadsheets, dispatches, or contracts.
     * - Displays only minimal header metadata (title, category, route ICAO) with a mandatory "Open in PaxStudio" handoff
     *   link so pilots always complete loadsheets, boarding, and sign-ups directly inside PaxStudio.
     * - Tracks Afterburner-only "Want to Join / Looking for Crew" interest in Afterburner's own `afterburner_pax_interest`
     *   table for Group Flight & Shared Cockpit multiplayer coordination.
     */
    final class PaxStudioBridge
    {
        private static bool $interestTableChecked = false;

        public static function isActive(): bool
        {
            return DrmEntitlements::isPaxStudioInstalled();
        }

        private static function ensureInterestTable(): void
        {
            if (self::$interestTableChecked) {
                return;
            }
            self::$interestTableChecked = true;
            try {
                if (!Schema::hasTable('afterburner_pax_interest')) {
                    Schema::create('afterburner_pax_interest', function (Blueprint $table) {
                        $table->bigIncrements('id');
                        $table->string('item_type', 24); // charter | event | contract | flight
                        $table->string('item_key', 64);
                        $table->unsignedBigInteger('user_id')->index();
                        $table->timestamps();
                        $table->unique(['item_type', 'item_key', 'user_id'], 'ab_pax_int_unique');
                    });
                }
            } catch (\Throwable $e) {}
        }

        public static function toggleInterest(int $userId, string $itemType, string $itemKey): array
        {
            self::ensureInterestTable();
            if ($userId <= 0 || !in_array($itemType, ['charter', 'event', 'contract', 'flight'], true)) {
                return ['success' => false, 'message' => 'Invalid PaxStudio interest target.'];
            }
            $key = substr(trim($itemKey), 0, 64);
            if ($key === '') {
                return ['success' => false, 'message' => 'Missing item identifier.'];
            }
            $existing = DB::table('afterburner_pax_interest')
                ->where('item_type', $itemType)
                ->where('item_key', $key)
                ->where('user_id', $userId)
                ->first();

            if ($existing) {
                DB::table('afterburner_pax_interest')->where('id', $existing->id)->delete();
                $interested = false;
            } else {
                DB::table('afterburner_pax_interest')->insert([
                    'item_type'  => $itemType,
                    'item_key'   => $key,
                    'user_id'    => $userId,
                    'created_at' => Carbon::now(),
                    'updated_at' => Carbon::now(),
                ]);
                $interested = true;
            }

            $cnt = (int) DB::table('afterburner_pax_interest')
                ->where('item_type', $itemType)
                ->where('item_key', $key)
                ->count();

            return [
                'success'        => true,
                'interested'     => $interested,
                'interest_count' => $cnt,
                'message'        => $interested ? 'Marked as Want to Join / Looking for Crew!' : 'Removed from Want to Join.',
            ];
        }

        /**
         * Minimal, strictly read-only feed of active PaxStudio dispatches/events/contracts (when tables exist)
         * plus pilot's active bids ready for PaxStudio Loadsheet handoff + Multiplayer Group/Shared Cockpit launch.
         */
        public static function getMinimalHubFeed(int $userId, int $limit = 6): array
        {
            if (!self::isActive()) {
                return ['active' => false, 'handoff_url' => url('/paxstudio'), 'items' => []];
            }
            self::ensureInterestTable();

            $interestCounts = [];
            $myInterests = [];
            try {
                $rows = DB::table('afterburner_pax_interest')->get(['item_type', 'item_key', 'user_id']);
                foreach ($rows as $r) {
                    $k = $r->item_type . ':' . $r->item_key;
                    $interestCounts[$k] = ($interestCounts[$k] ?? 0) + 1;
                    if ((int) $r->user_id === $userId) {
                        $myInterests[$k] = true;
                    }
                }
            } catch (\Throwable $e) {}

            $items = [];
            $baseUrl = url('/paxstudio');

            // 1. Optional read-only probe for PaxStudio charters/contracts/events tables (if present in installed PaxStudio version)
            $probeTables = [
                ['table' => 'paxstudio_events', 'cat' => 'event', 'label' => 'PaxStudio Event'],
                ['table' => 'paxstudio_contracts', 'cat' => 'contract', 'label' => 'PaxStudio Contract'],
                ['table' => 'paxstudio_charters', 'cat' => 'charter', 'label' => 'PaxStudio Charter'],
            ];
            foreach ($probeTables as $pt) {
                if (!Schema::hasTable($pt['table'])) {
                    continue;
                }
                try {
                    $rows = DB::table($pt['table'])->orderByDesc('id')->limit($limit)->get();
                    foreach ($rows as $row) {
                        $key = (string) ($row->id ?? '');
                        if ($key === '') continue;
                        $ik = $pt['cat'] . ':' . $key;
                        $dep = strtoupper(trim((string) ($row->dep_icao ?? $row->dpt_airport_id ?? $row->origin_icao ?? 'OPEN')));
                        $arr = strtoupper(trim((string) ($row->arr_icao ?? $row->arr_airport_id ?? $row->dest_icao ?? 'OPEN')));
                        $items[] = [
                            'source'         => 'paxstudio',
                            'category'       => $pt['cat'],
                            'item_key'       => $key,
                            'title'          => substr((string) ($row->name ?? $row->title ?? ($pt['label'] . ' #' . $key)), 0, 100),
                            'subtitle'       => $pt['label'],
                            'dep_icao'       => $dep !== '' ? $dep : 'OPEN',
                            'arr_icao'       => $arr !== '' ? $arr : 'OPEN',
                            'window_utc'     => substr((string) ($row->starts_at ?? $row->departure_time ?? ''), 0, 16),
                            'signed_up'      => false,
                            'want_to_join'   => !empty($myInterests[$ik]),
                            'interest_count' => (int) ($interestCounts[$ik] ?? 0),
                            'handoff_url'    => $baseUrl,
                            'handoff_label'  => 'Open in PaxStudio',
                        ];
                    }
                } catch (\Throwable $e) {}
            }

            // 2. Pilot's active phpVMS Bids ready for PaxStudio Loadsheet + Group/Shared Cockpit formation
            if ($userId > 0 && Schema::hasTable('bids') && Schema::hasTable('flights')) {
                try {
                    $bids = DB::table('bids')
                        ->join('flights', 'bids.flight_id', '=', 'flights.id')
                        ->where('bids.user_id', $userId)
                        ->orderByDesc('bids.created_at')
                        ->limit($limit)
                        ->get(['flights.id as flight_id', 'flights.flight_number', 'flights.dpt_airport_id', 'flights.arr_airport_id']);
                    foreach ($bids as $b) {
                        $key = (string) $b->flight_id;
                        $ik = 'flight:' . $key;
                        $dep = strtoupper((string) ($b->dpt_airport_id ?: 'OPEN'));
                        $arr = strtoupper((string) ($b->arr_airport_id ?: 'OPEN'));
                        $items[] = [
                            'source'         => 'paxstudio',
                            'category'       => 'flight',
                            'item_key'       => $key,
                            'title'          => "Bid Flight #{$b->flight_number} ({$dep} → {$arr})",
                            'subtitle'       => 'PaxStudio Loadsheet Ready',
                            'dep_icao'       => $dep,
                            'arr_icao'       => $arr,
                            'window_utc'     => '',
                            'signed_up'      => true,
                            'want_to_join'   => !empty($myInterests[$ik]),
                            'interest_count' => (int) ($interestCounts[$ik] ?? 0),
                            'handoff_url'    => url('/paxstudio/loadsheet?flight_id=' . $b->flight_id),
                            'handoff_label'  => 'Open in PaxStudio',
                        ];
                    }
                } catch (\Throwable $e) {}
            }

            return [
                'active'      => true,
                'handoff_url' => $baseUrl,
                'items'       => array_slice($items, 0, $limit * 2),
            ];
        }
    }
}
