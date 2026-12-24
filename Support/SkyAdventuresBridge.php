<?php

declare(strict_types=1);

namespace Modules\AfterburnerDispatch\Support;

use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

if (!class_exists(SkyAdventuresBridge::class, false)) {
    /**
     * Strictly Read-Only Companion Bridge for SkyAdventures (MANFahrer-GF/SkyAdventures) — Afterburner Formation v5.0.0-beta.17.5.
     *
     * ToS Compliance Guarantees:
     * - 100% READ-ONLY against all `sa_*` tables; NEVER writes to SkyAdventures signups, progress, tours, series, or events.
     * - Displays only minimal header metadata (title, category, route/time window, signed-up badge) with a mandatory
     *   "Sign Up in SkyAdventures" handoff link so pilots always complete sign-ups inside SkyAdventures.
     * - Tracks Afterburner-only "Want to Join / Looking for Crew" interest in Afterburner's own `afterburner_sa_interest` table
     *   for Group Flight & Shared Cockpit multiplayer coordination.
     */
    final class SkyAdventuresBridge
    {
        private static bool $interestTableChecked = false;

        public static function isActive(): bool
        {
            return CompanionModuleManager::isModuleEnabled('SkyAdventures') && Schema::hasTable('sa_tours');
        }

        private static function ensureInterestTable(): void
        {
            if (self::$interestTableChecked) {
                return;
            }
            self::$interestTableChecked = true;
            try {
                if (!Schema::hasTable('afterburner_sa_interest')) {
                    Schema::create('afterburner_sa_interest', function (Blueprint $table) {
                        $table->bigIncrements('id');
                        $table->string('item_type', 20); // tour | series | event
                        $table->string('item_key', 64);
                        $table->unsignedBigInteger('user_id')->index();
                        $table->timestamps();
                        $table->unique(['item_type', 'item_key', 'user_id'], 'ab_sa_int_unique');
                    });
                }
            } catch (\Throwable $e) {}
        }

        public static function getHealthStatus(): array
        {
            $installed = CompanionModuleManager::isModuleInstalled('SkyAdventures');
            $enabled = CompanionModuleManager::isModuleEnabled('SkyAdventures');
            $version = CompanionModuleManager::getInstalledVersion('SkyAdventures');
            $fleetEnabled = false;
            $lockedFerryCount = 0;

            if ($enabled && Schema::hasTable('sa_settings')) {
                try {
                    $val = DB::table('sa_settings')->where('id', 'fleet_enabled')->value('value');
                    $fleetEnabled = $val !== null && in_array(strtolower((string) $val), ['1', 'true', 'on', 'yes'], true);
                } catch (\Throwable $e) {}
            }
            if ($enabled && Schema::hasTable('sa_ferry_missions')) {
                try {
                    $lockedFerryCount = (int) DB::table('sa_ferry_missions')
                        ->where('status', 'open')
                        ->where('locked', true)
                        ->count();
                } catch (\Throwable $e) {}
            }

            $paxActive = DrmEntitlements::isPaxStudioInstalled();
            $warning = ($fleetEnabled && !$paxActive)
                ? 'SkyAdventures experimental Fleet/Ferry mode is ON, but PaxStudio is not installed/active. Install PaxStudio to prevent unguarded aircraft dispatch.'
                : null;

            return [
                'installed'          => $installed,
                'enabled'            => $enabled,
                'version'            => $version,
                'fleet_enabled'      => $fleetEnabled,
                'locked_ferry_count' => $lockedFerryCount,
                'paxstudio_active'   => $paxActive,
                'warning'            => $warning,
            ];
        }

        public static function toggleInterest(int $userId, string $itemType, string $itemKey): array
        {
            self::ensureInterestTable();
            if ($userId <= 0 || !in_array($itemType, ['tour', 'series', 'event'], true)) {
                return ['success' => false, 'message' => 'Invalid interest target.'];
            }
            $key = substr(trim($itemKey), 0, 64);
            if ($key === '') {
                return ['success' => false, 'message' => 'Missing item identifier.'];
            }
            $existing = DB::table('afterburner_sa_interest')
                ->where('item_type', $itemType)
                ->where('item_key', $key)
                ->where('user_id', $userId)
                ->first();

            if ($existing) {
                DB::table('afterburner_sa_interest')->where('id', $existing->id)->delete();
                $interested = false;
            } else {
                DB::table('afterburner_sa_interest')->insert([
                    'item_type'  => $itemType,
                    'item_key'   => $key,
                    'user_id'    => $userId,
                    'created_at' => Carbon::now(),
                    'updated_at' => Carbon::now(),
                ]);
                $interested = true;
            }

            $cnt = (int) DB::table('afterburner_sa_interest')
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
         * Minimal, strictly read-only feed of SkyAdventures Tours, Series & Events for Afterburner Multiplayer coordination.
         * Never exposes full leg briefings, images, or bypasses SkyAdventures sign-up.
         */
        public static function getMinimalHubFeed(int $userId, int $limitPerType = 6): array
        {
            if (!self::isActive()) {
                return ['active' => false, 'handoff_url' => url('/skyadventures'), 'items' => []];
            }
            self::ensureInterestTable();

            $interestCounts = [];
            $myInterests = [];
            try {
                $rows = DB::table('afterburner_sa_interest')->get(['item_type', 'item_key', 'user_id']);
                foreach ($rows as $r) {
                    $k = $r->item_type . ':' . $r->item_key;
                    $interestCounts[$k] = ($interestCounts[$k] ?? 0) + 1;
                    if ((int) $r->user_id === $userId) {
                        $myInterests[$k] = true;
                    }
                }
            } catch (\Throwable $e) {}

            $mySignups = [];
            if ($userId > 0 && Schema::hasTable('sa_signups')) {
                try {
                    foreach (DB::table('sa_signups')->where('user_id', $userId)->get(['parent_type', 'parent_id']) as $s) {
                        $mySignups[$s->parent_type . ':' . $s->parent_id] = true;
                    }
                } catch (\Throwable $e) {}
            }

            $items = [];
            $baseUrl = url('/skyadventures');

            // 1. Minimal Published Events / Fly-Ins / Fly-Outs
            if (Schema::hasTable('sa_events')) {
                try {
                    $events = DB::table('sa_events')
                        ->where('status', 'published')
                        ->whereNull('deleted_at')
                        ->orderByDesc('id')
                        ->limit($limitPerType)
                        ->get();
                    foreach ($events as $ev) {
                        $key = (string) $ev->id;
                        $ik = 'event:' . $key;
                        $dep = strtoupper(trim((string) ($ev->dep_icao ?? $ev->departure_icao ?? 'OPEN')));
                        $arr = strtoupper(trim((string) ($ev->arr_icao ?? $ev->arrival_icao ?? 'OPEN')));
                        $items[] = [
                            'source'         => 'skyadventures',
                            'category'       => 'event',
                            'item_key'       => $key,
                            'title'          => substr((string) ($ev->name ?? $ev->title ?? 'SkyAdventures Event'), 0, 100),
                            'subtitle'       => trim((string) ($ev->event_type ?? 'Event / Fly-In')),
                            'dep_icao'       => $dep !== '' ? $dep : 'OPEN',
                            'arr_icao'       => $arr !== '' ? $arr : 'OPEN',
                            'window_utc'     => substr((string) ($ev->starts_at ?? $ev->start_at ?? ''), 0, 16),
                            'signed_up'      => !empty($mySignups['event:' . $key]),
                            'want_to_join'   => !empty($myInterests[$ik]),
                            'interest_count' => (int) ($interestCounts[$ik] ?? 0),
                            'handoff_url'    => $baseUrl,
                            'handoff_label'  => 'Sign Up in SkyAdventures',
                        ];
                    }
                } catch (\Throwable $e) {}
            }

            // 2. Minimal Published Series
            if (Schema::hasTable('sa_series')) {
                try {
                    $series = DB::table('sa_series')
                        ->where('status', 'published')
                        ->whereNull('deleted_at')
                        ->orderByDesc('id')
                        ->limit($limitPerType)
                        ->get();
                    foreach ($series as $sr) {
                        $key = (string) $sr->id;
                        $ik = 'series:' . $key;
                        $items[] = [
                            'source'         => 'skyadventures',
                            'category'       => 'series',
                            'item_key'       => $key,
                            'title'          => substr((string) ($sr->name ?? $sr->title ?? 'SkyAdventures Series'), 0, 100),
                            'subtitle'       => 'Multi-Tour Series',
                            'dep_icao'       => 'OPEN',
                            'arr_icao'       => 'OPEN',
                            'window_utc'     => '',
                            'signed_up'      => !empty($mySignups['series:' . $key]),
                            'want_to_join'   => !empty($myInterests[$ik]),
                            'interest_count' => (int) ($interestCounts[$ik] ?? 0),
                            'handoff_url'    => $baseUrl,
                            'handoff_label'  => 'Sign Up in SkyAdventures',
                        ];
                    }
                } catch (\Throwable $e) {}
            }

            // 3. Minimal Published Tours (plus Wingman Match count on next open leg if signed up)
            try {
                $tours = DB::table('sa_tours')
                    ->where('status', 'published')
                    ->whereNull('deleted_at')
                    ->orderByDesc('id')
                    ->limit($limitPerType)
                    ->get();
                foreach ($tours as $tr) {
                    $key = (string) $tr->id;
                    $ik = 'tour:' . $key;
                    $dep = 'OPEN';
                    $arr = 'OPEN';
                    if (Schema::hasTable('sa_legs')) {
                        $firstLeg = DB::table('sa_legs')
                            ->where('parent_type', 'tour')
                            ->where('parent_id', $tr->id)
                            ->orderBy('order_index')
                            ->first(['dep_icao', 'arr_icao']);
                        if ($firstLeg) {
                            $dep = strtoupper((string) ($firstLeg->dep_icao ?: 'OPEN'));
                            $arr = strtoupper((string) ($firstLeg->arr_icao ?: 'OPEN'));
                        }
                    }
                    $items[] = [
                        'source'         => 'skyadventures',
                        'category'       => 'tour',
                        'item_key'       => $key,
                        'title'          => substr((string) ($tr->name ?? 'SkyAdventures Tour'), 0, 100),
                        'subtitle'       => 'Tour',
                        'dep_icao'       => $dep,
                        'arr_icao'       => $arr,
                        'window_utc'     => '',
                        'signed_up'      => !empty($mySignups['tour:' . $key]),
                        'want_to_join'   => !empty($myInterests[$ik]),
                        'interest_count' => (int) ($interestCounts[$ik] ?? 0),
                        'handoff_url'    => $baseUrl,
                        'handoff_label'  => 'Sign Up in SkyAdventures',
                    ];
                }
            } catch (\Throwable $e) {}

            return [
                'active'      => true,
                'handoff_url' => $baseUrl,
                'items'       => $items,
            ];
        }

        /**
         * Returns the pilot's next open SkyAdventures tour legs (for 1-click dispatch & scenery preview).
         */
        public static function getPilotNextLegs(int $userId, int $limit = 4): array
        {
            if ($userId <= 0 || !self::isActive() || !Schema::hasTable('sa_signups') || !Schema::hasTable('sa_legs')) {
                return [];
            }

            try {
                $signups = DB::table('sa_signups')
                    ->where('user_id', $userId)
                    ->where('parent_type', 'tour')
                    ->orderByDesc('signed_up_at')
                    ->limit(8)
                    ->get();

                if ($signups->isEmpty()) {
                    return [];
                }

                $completedLegIds = Schema::hasTable('sa_progress')
                    ? DB::table('sa_progress')->where('user_id', $userId)->pluck('leg_id')->all()
                    : [];

                $legsOut = [];
                foreach ($signups as $s) {
                    $tour = DB::table('sa_tours')
                        ->where('id', $s->parent_id)
                        ->where('status', 'published')
                        ->whereNull('deleted_at')
                        ->first();
                    if (!$tour) {
                        continue;
                    }
                    $nextLeg = DB::table('sa_legs')
                        ->where('parent_type', 'tour')
                        ->where('parent_id', $tour->id)
                        ->whereNotIn('id', $completedLegIds ?: [0])
                        ->orderBy('order_index')
                        ->first();
                    if ($nextLeg && !empty($nextLeg->dep_icao) && !empty($nextLeg->arr_icao)) {
                        $legsOut[] = [
                            'tour_id'   => (int) $tour->id,
                            'tour_name' => (string) $tour->name,
                            'leg_id'    => (int) $nextLeg->id,
                            'leg_order' => (int) $nextLeg->order_index,
                            'leg_name'  => (string) ($nextLeg->name ?: ($nextLeg->dep_icao . ' → ' . $nextLeg->arr_icao)),
                            'dep_icao'  => strtoupper((string) $nextLeg->dep_icao),
                            'arr_icao'  => strtoupper((string) $nextLeg->arr_icao),
                        ];
                        if (count($legsOut) >= $limit) {
                            break;
                        }
                    }
                }
                return $legsOut;
            } catch (\Throwable $e) {
                return [];
            }
        }

        /**
         * Returns aircraft IDs currently locked by open SkyAdventures mandatory ferry/maintenance missions.
         */
        public static function getLockedAircraftIds(): array
        {
            if (!self::isActive() || !Schema::hasTable('sa_ferry_missions')) {
                return [];
            }
            try {
                return DB::table('sa_ferry_missions')
                    ->where('status', 'open')
                    ->where('locked', true)
                    ->whereNotNull('aircraft_id')
                    ->pluck('aircraft_id')
                    ->map(fn ($id) => (int) $id)
                    ->all();
            } catch (\Throwable $e) {
                return [];
            }
        }
    }
}
