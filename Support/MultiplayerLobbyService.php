<?php

declare(strict_types=1);

namespace Modules\AfterburnerDispatch\Support;

use App\Models\Pirep;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

if (!class_exists(MultiplayerLobbyService::class, false)) {
    /**
     * Afterburner Dispatch: The Wingman Update (v5.0.0-beta.17.5):
     * - Intra-VA Group Flight Lobbies ("Wingman Dispatch") with automatic gate deconfliction
     * - Shared Cockpit (PF / PM) Matchmaker & Co-Pilot PIREP Linking
     * - Optional Cross-VA Alliance Lobby Bridge to AfterburnerServer v4.0.0-beta.1
     */
    final class MultiplayerLobbyService
    {
        private static bool $tablesChecked = false;

        public static function ensureTables(): void
        {
            if (self::$tablesChecked) {
                return;
            }
            self::$tablesChecked = true;

            try {
                if (!Schema::hasTable('afterburner_va_lobbies')) {
                    Schema::create('afterburner_va_lobbies', function (Blueprint $table) {
                        $table->bigIncrements('id');
                        $table->string('join_code', 16)->unique();
                        $table->string('mode', 24)->default('group_flight'); // group_flight | shared_cockpit
                        $table->unsignedBigInteger('host_user_id')->index();
                        $table->string('host_name', 80);
                        $table->string('title', 120);
                        $table->string('dep_icao', 8);
                        $table->string('arr_icao', 8)->nullable();
                        $table->string('aircraft_type', 80)->default('');
                        $table->string('network', 40)->default('MSFS West USA');
                        $table->string('sync_tool', 40)->default('None');
                        $table->string('departure_utc', 32)->default('');
                        $table->string('voice_url', 255)->default('');
                        $table->text('simbrief_route')->nullable();
                        $table->string('status', 20)->default('open'); // open | in_flight | completed
                        $table->timestamp('expires_at')->nullable();
                        $table->timestamps();
                    });
                }

                if (!Schema::hasTable('afterburner_va_lobby_members')) {
                    Schema::create('afterburner_va_lobby_members', function (Blueprint $table) {
                        $table->bigIncrements('id');
                        $table->unsignedBigInteger('lobby_id')->index();
                        $table->unsignedBigInteger('user_id')->index();
                        $table->string('pilot_name', 80);
                        $table->string('pilot_ident', 40)->default('');
                        $table->string('role', 24)->default('wingman'); // host | wingman | captain | first_officer
                        $table->string('assigned_gate', 20)->default('G1');
                        $table->string('pirep_id', 64)->nullable();
                        $table->timestamps();
                    });
                }
            } catch (\Throwable $e) {}
        }

        /**
         * List active Intra-VA lobbies (enriched with live ACARS phases & cached METARs)
         * plus optional Cross-VA Alliance lobbies from AfterburnerServer.
         */
        public static function listLobbies(bool $includeAlliance = true): array
        {
            self::ensureTables();
            $now = Carbon::now();

            // Auto-expire lobbies older than 18h
            try {
                DB::table('afterburner_va_lobbies')
                    ->whereIn('status', ['open', 'in_flight'])
                    ->whereNotNull('expires_at')
                    ->where('expires_at', '<', $now)
                    ->update(['status' => 'completed', 'updated_at' => $now]);
            } catch (\Throwable $e) {}

            $lobbies = DB::table('afterburner_va_lobbies')
                ->whereIn('status', ['open', 'in_flight'])
                ->orderByDesc('created_at')
                ->limit(25)
                ->get();

            $ids = $lobbies->pluck('id')->all();
            $membersByLobby = !empty($ids)
                ? DB::table('afterburner_va_lobby_members')->whereIn('lobby_id', $ids)->orderBy('id')->get()->groupBy('lobby_id')
                : collect();

            // Fetch live ACARS PIREPs for all lobby members in a single lightweight query
            $userIds = $membersByLobby->flatten()->pluck('user_id')->unique()->values()->all();
            $liveByUser = [];
            if (!empty($userIds)) {
                try {
                    $livePireps = Pirep::whereIn('user_id', $userIds)
                        ->whereIn('state', [0, 1]) // IN_PROGRESS / PENDING
                        ->orderByDesc('updated_at')
                        ->get(['id', 'user_id', 'status', 'distance', 'planned_distance', 'updated_at']);
                    foreach ($livePireps as $p) {
                        if (!isset($liveByUser[$p->user_id])) {
                            $liveByUser[$p->user_id] = $p;
                        }
                    }
                } catch (\Throwable $e) {}
            }

            $uniqueIcaos = [];
            foreach ($lobbies as $l) {
                if (!empty($l->dep_icao)) $uniqueIcaos[strtoupper((string) $l->dep_icao)] = true;
                if (!empty($l->arr_icao)) $uniqueIcaos[strtoupper((string) $l->arr_icao)] = true;
            }
            $metars = (!empty($uniqueIcaos) && class_exists(WeatherService::class))
                ? WeatherService::getMetars(array_keys($uniqueIcaos))
                : [];

            $vaName = (string) config('app.name', 'Virtual Airline');
            $vaList = [];
            foreach ($lobbies as $l) {
                $mems = ($membersByLobby[$l->id] ?? collect())->map(static function ($m) use ($liveByUser, $vaName): array {
                    $lp = $liveByUser[$m->user_id] ?? null;
                    $phase = 'Preflight';
                    $remNm = 0;
                    if ($lp) {
                        $st = strtoupper((string) ($lp->status ?? ''));
                        $phase = match ($st) {
                            'BST', 'BRD' => 'Boarding',
                            'TXO', 'TXI' => 'Taxi',
                            'TOF', 'CLB', 'CRZ', 'DSC', 'APP', 'ENR' => 'Airborne',
                            'ARR', 'LND', 'ONB' => 'Landed',
                            default => 'Active ACARS',
                        };
                        $planned = (int) round((float) ($lp->planned_distance ?? 0));
                        $flown = (int) round((float) ($lp->distance ?? 0));
                        $remNm = max(0, $planned - $flown);
                    }
                    return [
                        'user_id'         => (int) $m->user_id,
                        'pilot_handle'    => (string) $m->pilot_name,
                        'pilot_ident'     => (string) $m->pilot_ident,
                        'va_name'         => $vaName,
                        'role'            => (string) $m->role,
                        'assigned_gate'   => (string) $m->assigned_gate,
                        'acars_phase'     => $phase,
                        'distance_rem_nm' => $remNm,
                        'pirep_ref'       => $m->pirep_id,
                    ];
                })->values()->all();

                $dep = strtoupper((string) $l->dep_icao);
                $arr = $l->arr_icao ? strtoupper((string) $l->arr_icao) : null;

                $vaList[] = [
                    'id'             => (int) $l->id,
                    'join_code'      => (string) $l->join_code,
                    'scope'          => 'va',
                    'va_name'        => $vaName,
                    'mode'           => (string) $l->mode,
                    'host_handle'    => (string) $l->host_name,
                    'title'          => (string) $l->title,
                    'dep_icao'       => $dep,
                    'arr_icao'       => $arr,
                    'dep_flt_cat'    => $metars[$dep]['flt_cat'] ?? null,
                    'arr_flt_cat'    => ($arr && isset($metars[$arr])) ? ($metars[$arr]['flt_cat'] ?? null) : null,
                    'aircraft_type'  => (string) $l->aircraft_type,
                    'network'        => (string) $l->network,
                    'sync_tool'      => (string) $l->sync_tool,
                    'departure_utc'  => (string) $l->departure_utc,
                    'voice_url'      => (string) $l->voice_url,
                    'simbrief_route' => (string) ($l->simbrief_route ?? ''),
                    'status'         => (string) $l->status,
                    'member_count'   => count($mems),
                    'members'        => $mems,
                ];
            }

            $allianceList = [];
            if ($includeAlliance) {
                $allianceList = self::fetchAllianceLobbies();
            }

            return [
                'success'  => true,
                'va_name'  => $vaName,
                'lobbies'  => $vaList,
                'alliance' => $allianceList,
            ];
        }

        public static function createLobby(User $user, array $input): array
        {
            self::ensureTables();
            $dep = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', trim((string) ($input['dep_icao'] ?? ''))) ?? '');
            $arr = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', trim((string) ($input['arr_icao'] ?? ''))) ?? '');
            if ($dep === '') { $dep = 'OPEN'; }
            if ($dep !== 'OPEN' && strlen($dep) < 3) {
                return ['success' => false, 'message' => 'Enter a valid 3-4 letter departure ICAO code (or OPEN for Fly-In).'];
            }

            $mode = in_array($input['mode'] ?? '', ['group_flight', 'shared_cockpit'], true)
                ? (string) $input['mode']
                : 'group_flight';
            $rawScope = strtolower(trim((string) ($input['scope'] ?? 'va')));
            $scope = in_array($rawScope, ['alliance', 'partner'], true) ? $rawScope : 'va';

            // If user chose Partner VAs Only or Cross-VA Alliance lobby, broker through AfterburnerServer
            if (in_array($scope, ['alliance', 'partner'], true)) {
                return self::createAllianceLobbyRemote($user, $input, $dep, $arr, $mode, $scope);
            }

            $title = substr(trim((string) ($input['title'] ?? '')), 0, 120);
            if ($title === '') {
                $title = ($mode === 'shared_cockpit' ? 'Shared Cockpit: ' : 'Wingman Flight: ') . $dep . ($arr !== '' ? " → {$arr}" : '');
            }

            $joinCode = 'AB-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 4));
            $now = Carbon::now();

            $lobbyId = DB::table('afterburner_va_lobbies')->insertGetId([
                'join_code'      => $joinCode,
                'mode'           => $mode,
                'host_user_id'   => (int) $user->id,
                'host_name'      => substr((string) ($user->name ?? 'Pilot'), 0, 80),
                'title'          => $title,
                'dep_icao'       => $dep,
                'arr_icao'       => $arr !== '' ? $arr : null,
                'aircraft_type'  => substr(trim((string) ($input['aircraft_type'] ?? '')), 0, 80),
                'network'        => substr(trim((string) ($input['network'] ?? 'MSFS West USA')), 0, 40),
                'sync_tool'      => substr(trim((string) ($input['sync_tool'] ?? ($mode === 'shared_cockpit' ? 'FS Copilot' : 'None'))), 0, 40),
                'departure_utc'  => substr(trim((string) ($input['departure_utc'] ?? '')), 0, 32),
                'voice_url'      => self::sanitizeVoiceUrl((string) ($input['voice_url'] ?? '')),
                'simbrief_route' => substr(trim((string) ($input['simbrief_route'] ?? '')), 0, 1000) ?: null,
                'status'         => 'open',
                'expires_at'     => $now->copy()->addHours(18),
                'created_at'     => $now,
                'updated_at'     => $now,
            ]);

            DB::table('afterburner_va_lobby_members')->insert([
                'lobby_id'      => $lobbyId,
                'user_id'       => (int) $user->id,
                'pilot_name'    => substr((string) ($user->name ?? 'Pilot'), 0, 80),
                'pilot_ident'   => substr((string) ($user->ident ?? $user->pilot_id ?? ''), 0, 40),
                'role'          => $mode === 'shared_cockpit' ? 'captain' : 'host',
                'assigned_gate' => 'G1',
                'created_at'    => $now,
                'updated_at'    => $now,
            ]);

            return [
                'success'       => true,
                'join_code'     => $joinCode,
                'assigned_gate' => 'G1',
                'message'       => "Lobby {$joinCode} created! Assigned Gate: G1.",
            ];
        }

        public static function joinLobby(User $user, string $joinCode): array
        {
            self::ensureTables();
            $code = strtoupper(trim($joinCode));
            $lobby = DB::table('afterburner_va_lobbies')
                ->where('join_code', $code)
                ->whereIn('status', ['open', 'in_flight'])
                ->first();

            if (!$lobby) {
                // Fall back to Cross-VA Alliance broker if code isn't local
                return self::joinAllianceLobbyRemote($user, $code);
            }

            $existing = DB::table('afterburner_va_lobby_members')
                ->where('lobby_id', $lobby->id)
                ->where('user_id', (int) $user->id)
                ->first();
            if ($existing) {
                return [
                    'success'       => true,
                    'join_code'     => $code,
                    'role'          => $existing->role,
                    'assigned_gate' => $existing->assigned_gate,
                    'message'       => "Already in lobby {$code} ({$existing->role} • Gate {$existing->assigned_gate}).",
                ];
            }

            $members = DB::table('afterburner_va_lobby_members')->where('lobby_id', $lobby->id)->get();
            if ($lobby->mode === 'shared_cockpit') {
                $hasFo = $members->contains(static fn ($m) => $m->role === 'first_officer');
                if ($hasFo) {
                    return ['success' => false, 'message' => "Shared Cockpit lobby {$code} already has a First Officer."];
                }
                $role = 'first_officer';
                $gate = 'G1 (PM)';
            } else {
                $usedGates = $members->pluck('assigned_gate')->all();
                $g = 1;
                while (in_array('G' . $g, $usedGates, true) && $g < 99) {
                    $g++;
                }
                $role = 'wingman';
                $gate = 'G' . $g;
            }

            $now = Carbon::now();
            DB::table('afterburner_va_lobby_members')->insert([
                'lobby_id'      => $lobby->id,
                'user_id'       => (int) $user->id,
                'pilot_name'    => substr((string) ($user->name ?? 'Pilot'), 0, 80),
                'pilot_ident'   => substr((string) ($user->ident ?? $user->pilot_id ?? ''), 0, 40),
                'role'          => $role,
                'assigned_gate' => $gate,
                'created_at'    => $now,
                'updated_at'    => $now,
            ]);

            return [
                'success'       => true,
                'join_code'     => $code,
                'role'          => $role,
                'assigned_gate' => $gate,
                'message'       => "Joined {$code} as {$role} (Assigned Gate: {$gate}).",
            ];
        }

        public static function leaveLobby(User $user, string $joinCode): array
        {
            self::ensureTables();
            $code = strtoupper(trim($joinCode));
            $lobby = DB::table('afterburner_va_lobbies')->where('join_code', $code)->first();
            if (!$lobby) {
                return self::leaveAllianceLobbyRemote($user, $code);
            }

            DB::table('afterburner_va_lobby_members')
                ->where('lobby_id', $lobby->id)
                ->where('user_id', (int) $user->id)
                ->delete();

            $remaining = (int) DB::table('afterburner_va_lobby_members')->where('lobby_id', $lobby->id)->count();
            if ($remaining === 0) {
                DB::table('afterburner_va_lobbies')->where('id', $lobby->id)->update([
                    'status'     => 'completed',
                    'updated_at' => Carbon::now(),
                ]);
            }

            return ['success' => true, 'message' => "Left lobby {$code}."];
        }

        public static function linkCopilotPirep(User $user, string $joinCode, string $pirepId): array
        {
            self::ensureTables();
            $code = strtoupper(trim($joinCode));
            $lobby = DB::table('afterburner_va_lobbies')->where('join_code', $code)->first();
            if (!$lobby) {
                return ['success' => false, 'message' => "Lobby {$code} not found."];
            }
            $caller = DB::table('afterburner_va_lobby_members')
                ->where('lobby_id', $lobby->id)
                ->where('user_id', (int) $user->id)
                ->first();
            if (!$caller || !in_array($caller->role, ['captain', 'host'], true)) {
                return ['success' => false, 'message' => 'Only the lobby Captain or Host can link a Co-Pilot PIREP.'];
            }
            $cleanPirep = substr(trim($pirepId), 0, 64);
            if ($cleanPirep === '') {
                return ['success' => false, 'message' => 'Provide a valid PIREP ID.'];
            }
            DB::table('afterburner_va_lobby_members')
                ->where('lobby_id', $lobby->id)
                ->update(['pirep_id' => $cleanPirep, 'updated_at' => Carbon::now()]);

            return ['success' => true, 'message' => "Linked PIREP #{$cleanPirep} to all crew members in {$code} for staff credit."];
        }


        public static function listPartnerVas(): array
        {
            $dom = rtrim((string) url(''), '/');
            try {
                if (class_exists(\Modules\AfterburnerServer\Support\MultiplayerPassportService::class)) {
                    return \Modules\AfterburnerServer\Support\MultiplayerPassportService::listPartners($dom);
                }
                $base = method_exists(DrmEntitlements::class, 'getBaseApi') ? DrmEntitlements::getBaseApi() : '';
                if ($base !== '') {
                    $res = Http::timeout(4)->withHeaders(['X-Afterburner-Domain' => $dom])->get($base . '/multiplayer/partners');
                    if ($res->successful() && is_array($res->json())) {
                        return $res->json();
                    }
                }
            } catch (\Throwable $e) {}
            return ['success' => false, 'partners' => [], 'pending_invites' => [], 'message' => 'Partner VA broker unavailable.'];
        }

        public static function createPartnerInvite(): array
        {
            $dom = rtrim((string) url(''), '/');
            $vaName = (string) config('app.name', 'Virtual Airline');
            try {
                if (class_exists(\Modules\AfterburnerServer\Support\MultiplayerPassportService::class)) {
                    return \Modules\AfterburnerServer\Support\MultiplayerPassportService::createPartnerInvite($dom, $vaName);
                }
                $base = method_exists(DrmEntitlements::class, 'getBaseApi') ? DrmEntitlements::getBaseApi() : '';
                if ($base !== '') {
                    $res = Http::timeout(4)->withHeaders(['X-Afterburner-Domain' => $dom])->post($base . '/multiplayer/partners/invite', [
                        'domain'  => $dom,
                        'va_name' => $vaName,
                    ]);
                    return $res->json() ?: ['success' => false, 'message' => 'Partner VA broker unavailable.'];
                }
            } catch (\Throwable $e) {}
            return ['success' => false, 'message' => 'Partner VA broker unavailable.'];
        }

        public static function acceptPartnerInvite(string $inviteCode): array
        {
            $dom = rtrim((string) url(''), '/');
            $vaName = (string) config('app.name', 'Virtual Airline');
            try {
                if (class_exists(\Modules\AfterburnerServer\Support\MultiplayerPassportService::class)) {
                    Cache::forget('ab_va_alliance_lobbies_v1');
                    return \Modules\AfterburnerServer\Support\MultiplayerPassportService::acceptPartnerInvite($dom, $vaName, $inviteCode);
                }
                $base = method_exists(DrmEntitlements::class, 'getBaseApi') ? DrmEntitlements::getBaseApi() : '';
                if ($base !== '') {
                    $res = Http::timeout(4)->withHeaders(['X-Afterburner-Domain' => $dom])->post($base . '/multiplayer/partners/accept', [
                        'domain'      => $dom,
                        'va_name'     => $vaName,
                        'invite_code' => trim($inviteCode),
                    ]);
                    Cache::forget('ab_va_alliance_lobbies_v1');
                    return $res->json() ?: ['success' => false, 'message' => 'Partner VA broker unavailable.'];
                }
            } catch (\Throwable $e) {}
            return ['success' => false, 'message' => 'Partner VA broker unavailable.'];
        }

        public static function removePartnerVa(string $partnerDomain): array
        {
            $dom = rtrim((string) url(''), '/');
            try {
                if (class_exists(\Modules\AfterburnerServer\Support\MultiplayerPassportService::class)) {
                    Cache::forget('ab_va_alliance_lobbies_v1');
                    return \Modules\AfterburnerServer\Support\MultiplayerPassportService::removePartner($dom, $partnerDomain);
                }
                $base = method_exists(DrmEntitlements::class, 'getBaseApi') ? DrmEntitlements::getBaseApi() : '';
                if ($base !== '') {
                    $res = Http::timeout(4)->withHeaders(['X-Afterburner-Domain' => $dom])->post($base . '/multiplayer/partners/remove', [
                        'domain'         => $dom,
                        'partner_domain' => trim($partnerDomain),
                    ]);
                    Cache::forget('ab_va_alliance_lobbies_v1');
                    return $res->json() ?: ['success' => false, 'message' => 'Partner VA broker unavailable.'];
                }
            } catch (\Throwable $e) {}
            return ['success' => false, 'message' => 'Partner VA broker unavailable.'];
        }

        private static function fetchAllianceLobbies(): array
        {
            return Cache::remember('ab_va_alliance_lobbies_v1', 20, static function (): array {
                try {
                    $dom = rtrim((string) url(''), '/');
                    if (class_exists(\Modules\AfterburnerServer\Support\MultiplayerPassportService::class)) {
                        return \Modules\AfterburnerServer\Support\MultiplayerPassportService::listActiveLobbies(20, $dom);
                    }
                    $base = method_exists(DrmEntitlements::class, 'getBaseApi') ? DrmEntitlements::getBaseApi() : '';
                    if ($base === '') return [];
                    $res = Http::timeout(3)->connectTimeout(2)->withHeaders(['X-Afterburner-Domain' => $dom])->get($base . '/multiplayer/lobbies');
                    if ($res->successful() && is_array($res->json('data'))) {
                        return $res->json('data');
                    }
                } catch (\Throwable $e) {}
                return [];
            });
        }

        private static function createAllianceLobbyRemote(User $user, array $input, string $dep, string $arr, string $mode, string $scope = 'alliance'): array
        {
            $payload = [
                'scope'          => $scope,
                'mode'           => $mode,
                'host_handle'    => (string) ($user->name ?? 'Pilot'),
                'host_va_domain' => rtrim((string) url(''), '/'),
                'va_name'        => (string) config('app.name', 'Virtual Airline'),
                'pilot_ident'    => (string) ($user->ident ?? $user->pilot_id ?? ''),
                'title'          => (string) ($input['title'] ?? ''),
                'dep_icao'       => $dep,
                'arr_icao'       => $arr,
                'aircraft_type'  => (string) ($input['aircraft_type'] ?? ''),
                'network'        => (string) ($input['network'] ?? 'MSFS West USA'),
                'sync_tool'      => (string) ($input['sync_tool'] ?? 'None'),
                'departure_utc'  => (string) ($input['departure_utc'] ?? ''),
                'voice_url'      => (string) ($input['voice_url'] ?? ''),
                'simbrief_route' => (string) ($input['simbrief_route'] ?? ''),
            ];
            try {
                if (class_exists(\Modules\AfterburnerServer\Support\MultiplayerPassportService::class)) {
                    Cache::forget('ab_va_alliance_lobbies_v1');
                    return \Modules\AfterburnerServer\Support\MultiplayerPassportService::createLobby($payload);
                }
                $base = method_exists(DrmEntitlements::class, 'getBaseApi') ? DrmEntitlements::getBaseApi() : '';
                if ($base !== '') {
                    $res = Http::timeout(4)->post($base . '/multiplayer/lobbies', $payload);
                    Cache::forget('ab_va_alliance_lobbies_v1');
                    return $res->json() ?: ['success' => false, 'message' => 'Alliance broker unavailable.'];
                }
            } catch (\Throwable $e) {}
            return ['success' => false, 'message' => 'Alliance multiplayer broker unavailable.'];
        }

        private static function joinAllianceLobbyRemote(User $user, string $code): array
        {
            $member = [
                'pilot_handle' => (string) ($user->name ?? 'Pilot'),
                'va_domain'    => rtrim((string) url(''), '/'),
                'va_name'      => (string) config('app.name', 'Virtual Airline'),
                'pilot_ident'  => (string) ($user->ident ?? $user->pilot_id ?? ''),
            ];
            try {
                if (class_exists(\Modules\AfterburnerServer\Support\MultiplayerPassportService::class)) {
                    Cache::forget('ab_va_alliance_lobbies_v1');
                    return \Modules\AfterburnerServer\Support\MultiplayerPassportService::joinLobby($code, $member);
                }
                $base = method_exists(DrmEntitlements::class, 'getBaseApi') ? DrmEntitlements::getBaseApi() : '';
                if ($base !== '') {
                    $res = Http::timeout(4)->post($base . '/multiplayer/lobbies/' . urlencode($code) . '/join', $member);
                    Cache::forget('ab_va_alliance_lobbies_v1');
                    return $res->json() ?: ['success' => false, 'message' => "Lobby {$code} not found."];
                }
            } catch (\Throwable $e) {}
            return ['success' => false, 'message' => "Lobby {$code} not found."];
        }

        private static function leaveAllianceLobbyRemote(User $user, string $code): array
        {
            $handle = (string) ($user->name ?? 'Pilot');
            try {
                if (class_exists(\Modules\AfterburnerServer\Support\MultiplayerPassportService::class)) {
                    Cache::forget('ab_va_alliance_lobbies_v1');
                    return \Modules\AfterburnerServer\Support\MultiplayerPassportService::leaveLobby($code, $handle);
                }
                $base = method_exists(DrmEntitlements::class, 'getBaseApi') ? DrmEntitlements::getBaseApi() : '';
                if ($base !== '') {
                    $res = Http::timeout(4)->post($base . '/multiplayer/lobbies/' . urlencode($code) . '/leave', ['pilot_handle' => $handle]);
                    Cache::forget('ab_va_alliance_lobbies_v1');
                    return $res->json() ?: ['success' => false, 'message' => 'Unable to leave lobby.'];
                }
            } catch (\Throwable $e) {}
            return ['success' => false, 'message' => "Lobby {$code} not found."];
        }

        private static function sanitizeVoiceUrl(string $raw): string
        {
            $u = trim($raw);
            if ($u === '' || !str_starts_with(strtolower($u), 'https://')) {
                return '';
            }
            return substr($u, 0, 255);
        }

        public static function closeLobby(User $user, string $joinCode): array
        {
            self::ensureTables();
            $code = strtoupper(trim($joinCode));
            $lobby = DB::table('afterburner_va_lobbies')->where('join_code', $code)->first();
            if (!$lobby) {
                return ['success' => false, 'message' => "Lobby {$code} not found."];
            }
            $isHost = (int) $lobby->host_user_id === (int) $user->id;
            $isAdmin = method_exists($user, 'hasRole') && ($user->hasRole('admin') || $user->hasRole('super_admin'));
            if (!$isHost && !$isAdmin) {
                return ['success' => false, 'message' => 'Only the lobby host or VA staff can close this lobby.'];
            }
            DB::table('afterburner_va_lobbies')->where('id', $lobby->id)->update([
                'status'     => 'completed',
                'updated_at' => Carbon::now(),
            ]);
            return ['success' => true, 'message' => "Lobby {$code} closed."];
        }

        public static function reportLobby(User $user, string $joinCode, string $reason): array
        {
            self::ensureTables();
            $code = strtoupper(trim($joinCode));
            $reasonClean = substr(trim($reason), 0, 255) ?: 'Abuse / ToS report';
            try {
                if (!Schema::hasTable('afterburner_va_lobby_reports')) {
                    Schema::create('afterburner_va_lobby_reports', function (Blueprint $table) {
                        $table->bigIncrements('id');
                        $table->string('join_code', 16)->index();
                        $table->unsignedBigInteger('reporter_user_id');
                        $table->string('reason', 255);
                        $table->timestamps();
                    });
                }
                DB::table('afterburner_va_lobby_reports')->insert([
                    'join_code'        => $code,
                    'reporter_user_id' => (int) $user->id,
                    'reason'           => $reasonClean,
                    'created_at'       => Carbon::now(),
                    'updated_at'       => Carbon::now(),
                ]);
            } catch (\Throwable $e) {}
            return ['success' => true, 'message' => "Report logged for lobby {$code}."];
        }

        /**
         * VA-Local Pilot Quarterly (Q1-Q4 Mini Recap) & Annual Year-in-Review (Zero PII sent off-VA).
         */
        public static function getPilotRecap(User $user, ?int $year = null): array
        {
            self::ensureTables();
            $yr = $year ?: (int) Carbon::now()->year;
            $start = Carbon::create($yr, 1, 1, 0, 0, 0);
            $end = Carbon::create($yr, 12, 31, 23, 59, 59);
            $uid = (int) $user->id;

            $quarters = [
                'Q1' => ['requests' => 0, 'lobbies' => 0],
                'Q2' => ['requests' => 0, 'lobbies' => 0],
                'Q3' => ['requests' => 0, 'lobbies' => 0],
                'Q4' => ['requests' => 0, 'lobbies' => 0],
            ];
            $depCounts = [];
            $totalReqs = 0;
            $totalLobbies = 0;

            try {
                if (Schema::hasTable('route_requests')) {
                    $reqs = DB::table('route_requests')
                        ->where('user_id', $uid)
                        ->whereBetween('created_at', [$start, $end])
                        ->get(['dep_airport_id', 'created_at']);
                    foreach ($reqs as $r) {
                        $totalReqs++;
                        $m = (int) substr((string) $r->created_at, 5, 2);
                        $q = $m <= 3 ? 'Q1' : ($m <= 6 ? 'Q2' : ($m <= 9 ? 'Q3' : 'Q4'));
                        $quarters[$q]['requests']++;
                        $dep = strtoupper(trim((string) ($r->dep_airport_id ?? '')));
                        if ($dep !== '') {
                            $depCounts[$dep] = ($depCounts[$dep] ?? 0) + 1;
                        }
                    }
                }
                if (Schema::hasTable('afterburner_va_lobby_members')) {
                    $mems = DB::table('afterburner_va_lobby_members')
                        ->where('user_id', $uid)
                        ->whereBetween('created_at', [$start, $end])
                        ->get(['created_at']);
                    foreach ($mems as $mRow) {
                        $totalLobbies++;
                        $m = (int) substr((string) $mRow->created_at, 5, 2);
                        $q = $m <= 3 ? 'Q1' : ($m <= 6 ? 'Q2' : ($m <= 9 ? 'Q3' : 'Q4'));
                        $quarters[$q]['lobbies']++;
                    }
                }
            } catch (\Throwable $e) {}

            arsort($depCounts);
            $favAirport = !empty($depCounts) ? array_key_first($depCounts) : null;

            return [
                'success'          => true,
                'year'             => $yr,
                'pilot_name'       => (string) ($user->name ?? 'Pilot'),
                'va_name'          => (string) config('app.name', 'Virtual Airline'),
                'total_requests'   => $totalReqs,
                'total_lobbies'    => $totalLobbies,
                'favorite_airport' => $favAirport,
                'quarters'         => $quarters,
            ];
        }

        public static function toggleReadyCheck(User $user, string $joinCode): array
        {
            self::ensureTables();
            $code = strtoupper(trim($joinCode));
            $lobby = DB::table('afterburner_va_lobbies')->where('join_code', $code)->first();
            if (!$lobby) {
                return ['success' => false, 'message' => "Lobby {$code} not found."];
            }
            $mem = DB::table('afterburner_va_lobby_members')
                ->where('lobby_id', $lobby->id)
                ->where('user_id', (int) $user->id)
                ->first();
            if (!$mem) {
                return ['success' => false, 'message' => 'Join the lobby first to toggle Ready for Pushback.'];
            }
            $next = ($mem->status === 'ready_pushback') ? 'preflight' : 'ready_pushback';
            $updateCols = ['status' => $next, 'updated_at' => Carbon::now()];
            $preflightRecheck = null;

            // Auto-Update Before Flight when flying on an online network and marking Ready to Fly!
            $netStr = (string) ($lobby->network ?? '');
            $isOffline = strtolower(trim($netStr)) === 'offline' || $netStr === '';
            if ($next === 'ready_pushback' && !$isOffline) {
                $otherStands = DB::table('afterburner_va_lobby_members')
                    ->where('lobby_id', $lobby->id)
                    ->where('user_id', '!=', (int) $user->id)
                    ->pluck('assigned_gate')
                    ->filter()
                    ->all();
                $cs = ClientSettings::all();
                $taxiOn = ($cs['wingman_include_taxi_time'] ?? '1') === '1';
                $reSlot = WingmanGateService::assignStandForPilot(
                    (string) ($lobby->dep_icao ?? 'OPEN'),
                    (int) ($user->flight_time ?? 0),
                    $otherStands,
                    explode(',', $netStr),
                    false,
                    $taxiOn,
                    '*',
                    'auto',
                    (string) ($lobby->aircraft_type ?? '')
                );
                $oldGate = strtoupper((string) ($mem->assigned_gate ?? ''));
                $newGate = strtoupper((string) ($reSlot['gate'] ?? $oldGate));
                $reassigned = ($newGate !== '' && $newGate !== $oldGate);
                if ($reassigned) {
                    $updateCols['assigned_gate'] = $newGate;
                }
                $preflightRecheck = [
                    'reassigned'    => $reassigned,
                    'previous_gate' => $oldGate,
                    'gate'          => $newGate,
                    'active_runway' => $reSlot['active_runway'] ?? '',
                    'est_taxi_min'  => $reSlot['est_taxi_min'] ?? 0,
                    'atc_safe_note' => $reSlot['occupancy']['atc_safe_note'] ?? '',
                ];
            }

            DB::table('afterburner_va_lobby_members')->where('id', $mem->id)->update($updateCols);
            $msg = $next === 'ready_pushback'
                ? ($preflightRecheck
                    ? ($preflightRecheck['reassigned']
                        ? "Ready to Fly! Online check reassigned stand {$preflightRecheck['previous_gate']} → {$preflightRecheck['gate']} ({$preflightRecheck['active_runway']})."
                        : "Ready to Fly! Stand {$preflightRecheck['gate']} verified clear ({$preflightRecheck['active_runway']}).")
                    : 'Marked Ready to Fly!')
                : 'Returned to Preflight.';
            return [
                'success'           => true,
                'status'            => $next,
                'preflight_recheck' => $preflightRecheck,
                'message'           => $msg,
            ];
        }

        public static function evaluateWingmanSlot(User $user, string $depIcao, string $aircraftType, array $networks, bool $offlineOnly, ?bool $includeTaxi = null, array $takenStands = [], string $airlineIcao = '*', string $parkingZone = 'auto'): array
        {
            $cs = ClientSettings::all();
            $taxiOn = $includeTaxi !== null ? $includeTaxi : (($cs['wingman_include_taxi_time'] ?? '1') === '1');
            $pilotMins = (int) ($user->flight_time ?? 0);
            $slot = WingmanGateService::assignStandForPilot($depIcao, $pilotMins, $takenStands, $networks, $offlineOnly, $taxiOn, $airlineIcao, $parkingZone, $aircraftType);
            $rating = WingmanGateService::checkPilotRatingForAircraft($user, $aircraftType);
            return [
                'success'           => true,
                'slot'              => $slot,
                'rating'            => $rating,
                'free_transfer_cfg' => [
                    'enabled'    => ($cs['wingman_free_transfer_enabled'] ?? '0') === '1',
                    'no_plane'   => ($cs['wingman_free_transfer_no_plane'] ?? '1') === '1',
                    'with_plane' => ($cs['wingman_free_transfer_with_plane'] ?? '0') === '1',
                ],
            ];
        }

        public static function sendDiscordWingmanCallout(string $joinCode, string $mode, string $dep, string $arr, string $network, string $hostName, string $depUtc = ''): void
        {
            try {
                $cs = ClientSettings::all();
                $hook = trim((string) ($cs['discord_public_webhook'] ?? ''));
                if ($hook === '' || !str_starts_with(strtolower($hook), 'https://')) {
                    return;
                }
                $label = $mode === 'shared_cockpit' ? 'Shared Cockpit (FO Seat Open)' : 'Wingman Group Flight';
                Http::timeout(3)->post($hook, [
                    'embeds' => [[
                        'title'       => "✈️ Wingman Callout — {$label} ({$joinCode})",
                        'description' => "**{$hostName}** opened a flight from **{$dep}** → **" . ($arr ?: 'OPEN') . "** on **{$network}**" . ($depUtc !== '' ? " (Dep: `{$depUtc}`)" : "") . ".",
                        'color'       => 16744192,
                    ]],
                ]);
            } catch (\Throwable $e) {}
        }
    }
}
