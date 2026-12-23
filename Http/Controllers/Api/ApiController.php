<?php

declare(strict_types=1);

namespace Modules\AfterburnerDispatch\Http\Controllers\Api;

use App\Contracts\Controller;
use App\Models\Airport;
use App\Models\Flight;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Modules\AfterburnerDispatch\Models\RouteRequest;
use Modules\AfterburnerDispatch\Support\ClientSettings;
use Modules\AfterburnerDispatch\Support\DiscordNotifier;
use Modules\AfterburnerDispatch\Support\DrmEntitlements;
use Modules\AfterburnerDispatch\Support\RouteEstimatorService;
use Modules\AfterburnerDispatch\Support\SceneryService;
use Modules\AfterburnerDispatch\Support\SayIntentionsService;
use Modules\AfterburnerDispatch\Support\SchemaHelper;
use Modules\AfterburnerDispatch\Support\TravelDispatchService;
use Modules\AfterburnerDispatch\Support\VatsimOverlayService;
use Modules\AfterburnerDispatch\Support\WeatherService;
use Modules\AfterburnerDispatch\Support\CrewPairingService;

class ApiController extends Controller
{
    private const string API_VERSION = '1.0.0';
    private const string MODULE_VERSION = '5.0.0-beta.17.3';

    /**
     * Public handshake for mobile apps to verify VA connectivity & API version.
     * GET /api/afterburner/v1/status
     */
    /**
     * Exchanges a short-lived, single-use Aztec/QR pairing token for the pilot's API credentials over HTTPS.
     * The token is atomically consumed via Cache::pull() so it can only be redeemed once within 3 minutes.
     * POST /api/afterburner/v1/pair/exchange
     */
    public function exchangePairToken(Request $request): JsonResponse
    {
        $token = trim((string) $request->input('token', ''));
        if (!preg_match('/^abp_[a-f0-9]{32}$/', $token)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid pairing pass token format.',
            ], 422);
        }

        $record = \Modules\AfterburnerDispatch\Support\PairTokenService::consumeToken($token);
        if (!is_array($record) || empty($record['api_key'])) {
            return response()->json([
                'success' => false,
                'message' => 'This one-time pairing pass has expired or was already used. Click "New Pass" on /afterburner to generate a fresh pass.',
            ], 410)
                ->header('Cache-Control', 'no-store, no-cache, must-revalidate, private')
                ->header('Pragma', 'no-cache');
        }

        return response()->json([
            'success'  => true,
            'va_name'  => (string) ($record['va_name'] ?? config('app.name', 'phpVMS Virtual Airline')),
            'va_url'   => (string) ($record['va_url'] ?? rtrim((string) config('app.url', url('/')), '/')),
            'api_base' => '/api/afterburner/v1',
            'api_key'  => (string) $record['api_key'],
            'pilot_id' => (string) ($record['pilot_id'] ?? ''),
        ])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, private')
            ->header('Pragma', 'no-cache');
    }

    public function status(): JsonResponse
    {
        return response()->json([
            'success'        => true,
            'handler'        => 'AfterburnerDispatch',
            'module_version' => self::MODULE_VERSION,
            'api_version'    => self::API_VERSION,
            'va_name'        => (string) config('app.name', 'phpVMS Virtual Airline'),
            'auth'           => [
                'type'   => 'phpvms_api_key',
                'header' => 'X-API-Key',
            ],
            'endpoints'      => [
                'me'              => '/api/afterburner/v1/me',
                'airports_bundle' => '/api/afterburner/v1/airports/bundle',
                'requests'        => '/api/afterburner/v1/requests',
                'estimate'        => '/api/afterburner/v1/routes/estimate',
                'check_duplicate' => '/api/afterburner/v1/routes/check-duplicate',
                'scenery_lookup'  => '/api/afterburner/v1/scenery/lookup',
                'atc_overlay'     => '/api/afterburner/v1/atc/overlay',
                'travel_options'  => '/api/afterburner/v1/travel/options',
                'travel_execute'  => '/api/afterburner/v1/travel/execute',
                'admin_queue'     => '/api/afterburner/v1/admin/queue',
            ],
        ]);
    }

    /**
     * Authenticated pilot profile, license tier, unlocked features & scenery prefs.
     * GET /api/afterburner/v1/me
     */
    public function me(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user() ?? Auth::user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 401);
        }

        $user->loadMissing('typeratings');
        $ent = DrmEntitlements::current(false);
        $prefs = SceneryService::getPilotPrefs((int) $user->id);

        return response()->json([
            'success'        => true,
            'api_version'    => self::API_VERSION,
            'module_version' => self::MODULE_VERSION,
            'va'             => [
                'name' => (string) config('app.name', 'phpVMS Virtual Airline'),
                'url'  => rtrim((string) config('app.url', ''), '/'),
            ],
            'pilot'          => [
                'id'              => (int) $user->id,
                'pilot_id'        => (int) ($user->pilot_id ?? $user->id),
                'ident'           => (string) ($user->ident ?? ''),
                'name'            => (string) ($user->name ?? ''),
                'curr_airport_id' => $user->curr_airport_id ? strtoupper((string) $user->curr_airport_id) : null,
                'home_airport_id' => $user->home_airport_id ? strtoupper((string) $user->home_airport_id) : null,
                'is_admin'        => $this->isAdminUser($user),
                'typeratings'     => $user->typeratings->map(static fn ($tr) => [
                    'id'   => (int) $tr->id,
                    'name' => (string) $tr->name,
                    'type' => (string) ($tr->type ?? ''),
                ])->values()->all(),
            ],
            'entitlements'   => [
                'tier'     => (string) ($ent['tier'] ?? 'basic'),
                'valid'    => !empty($ent['valid']),
                'features' => (array) ($ent['features'] ?? []),
            ],
            'scenery_prefs'  => $prefs,
            'travel_active'  => TravelDispatchService::isFeatureActive($ent),
            'paxstudio_active' => !empty($ent['features']['pax_studio']) && DrmEntitlements::isPaxStudioInstalled(),
            'live_flight'      => $this->resolvePilotLiveFlight($user),
            'weather_scout_active' => true,
            'admin_web_url'        => url('/admin/afterburner'),
            'integrations'   => [
                'sayintentions' => SayIntentionsService::statusPayload(),
            ],
        ]);
    }

    /**
     * Compact airport bundle with ETag support so mobile apps cache airports locally (0% search CPU).
     * GET /api/afterburner/v1/airports/bundle
     */

    /**
     * Lightweight foreground ping endpoint to detect if the authenticated pilot is currently live (ACARS IN_PROGRESS).
     * GET /api/afterburner/v1/pilot/live-flight
     */
    public function currentBoardingPass(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 401);
        }
        $pass = \Modules\AfterburnerDispatch\Support\BoardingPassService::getLatestForUser($user);
        return response()->json(['success' => true, 'pass' => $pass]);
    }

    public function createBoardingPass(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 401);
        }
        $pass = \Modules\AfterburnerDispatch\Support\BoardingPassService::createPass($user, $request->all());
        return response()->json(['success' => true, 'pass' => $pass]);
    }

    public function liveFlight(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user() ?? Auth::user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 401);
        }

        $live = $this->resolvePilotLiveFlight($user);
        return response()->json([
            'success' => true,
            'is_live' => !empty($live['is_live']),
            'flight'  => $live['flight'],
        ]);
    }

    private function resolvePilotLiveFlight(User $user): array
    {
        try {
            if (!Schema::hasTable('pireps')) {
                return ['is_live' => false, 'flight' => null];
            }

            $inProgressState = class_exists(\App\Models\Enums\PirepState::class)
                ? \App\Models\Enums\PirepState::IN_PROGRESS
                : 0;

            $pirep = DB::table('pireps')
                ->leftJoin('airlines', 'pireps.airline_id', '=', 'airlines.id')
                ->where('pireps.user_id', $user->id)
                ->where('pireps.state', $inProgressState)
                ->where('pireps.updated_at', '>=', Carbon::now()->subHours(3))
                ->orderByDesc('pireps.updated_at')
                ->select([
                    'pireps.id',
                    'pireps.flight_number',
                    'pireps.dpt_airport_id',
                    'pireps.arr_airport_id',
                    'pireps.status',
                    'pireps.distance',
                    'pireps.planned_distance',
                    'pireps.updated_at',
                    'airlines.icao as airline_icao',
                ])
                ->first();

            if (!$pirep) {
                return ['is_live' => false, 'flight' => null];
            }

            $statusCode = strtoupper(trim((string) ($pirep->status ?? 'ENR')));
            $statusLabel = $statusCode;
            if (class_exists(\App\Models\Enums\PirepStatus::class) && method_exists(\App\Models\Enums\PirepStatus::class, 'label')) {
                try {
                    $lbl = \App\Models\Enums\PirepStatus::label($statusCode);
                    if (is_string($lbl) && $lbl !== '') {
                        $statusLabel = $lbl;
                    }
                } catch (\Throwable $e) {}
            }

            $ident = strtoupper(trim((string) ($pirep->airline_icao ?? ''))) . trim((string) ($pirep->flight_number ?? ''));
            return [
                'is_live' => true,
                'flight'  => [
                    'pirep_id'            => (string) $pirep->id,
                    'ident'               => $ident !== '' ? $ident : ('FLIGHT-' . $pirep->id),
                    'dpt_airport_id'      => strtoupper((string) ($pirep->dpt_airport_id ?? '')),
                    'arr_airport_id'      => strtoupper((string) ($pirep->arr_airport_id ?? '')),
                    'status'              => $statusCode,
                    'status_label'        => $statusLabel,
                    'distance_nm'         => (int) round((float) ($pirep->distance ?? 0)),
                    'planned_distance_nm' => (int) round((float) ($pirep->planned_distance ?? 0)),
                    'updated_at'          => $pirep->updated_at ? Carbon::parse((string) $pirep->updated_at)->toIso8601String() : null,
                ],
            ];
        } catch (\Throwable $e) {
            return ['is_live' => false, 'flight' => null];
        }
    }

    public function airportBundle(Request $request): JsonResponse
    {
        $count = (int) Airport::count();
        $maxId = (string) (Airport::max('id') ?? '');
        $etag = '"' . md5($count . '|' . $maxId . '|' . self::API_VERSION) . '"';

        if (trim((string) $request->header('If-None-Match', '')) === $etag) {
            return response()->json(null, 304)->header('ETag', $etag);
        }

        $airports = Airport::select('id', 'icao', 'iata', 'name', 'location', 'country', 'hub', 'lat', 'lon')
            ->orderBy('id', 'asc')
            ->get()
            ->map(static fn ($a) => [
                'id'      => strtoupper((string) $a->id),
                'icao'    => strtoupper((string) ($a->icao ?? $a->id)),
                'iata'    => strtoupper((string) ($a->iata ?? '')),
                'name'    => (string) ($a->name ?? ''),
                'loc'     => (string) ($a->location ?? ''),
                'country' => (string) ($a->country ?? ''),
                'hub'     => (bool) $a->hub,
                'lat'     => (float) ($a->lat ?? 0.0),
                'lon'     => (float) ($a->lon ?? 0.0),
            ])
            ->values()
            ->all();

        return response()->json([
            'success'  => true,
            'count'    => count($airports),
            'etag'     => trim($etag, '"'),
            'airports' => $airports,
        ])->header('ETag', $etag)->header('Cache-Control', 'private, max-age=3600');
    }

    /**
     * List pilot's own route requests or the Community Route Queue.
     * GET /api/afterburner/v1/requests?scope=mine|community&per_page=25
     */

    /**
     * Real-World Airline / Operator catalog with ETag support for mobile autocomplete.
     * GET /api/afterburner/v1/operators/bundle
     */
    public function operatorBundle(Request $request): JsonResponse
    {
        $rawGroups = \Modules\AfterburnerDispatch\Support\RealWorldAirlines::all();
        $flat = [];
        foreach ($rawGroups as $category => $entries) {
            if (!is_array($entries)) {
                continue;
            }
            $catLow = strtolower((string) $category);
            foreach ($entries as $label) {
                $name = trim((string) $label);
                if ($name === '' || str_starts_with($name, 'UNLICENSED')) {
                    continue;
                }
                $low = strtolower($name . ' ' . $catLow);
                $flat[] = [
                    'name'          => $name,
                    'category'      => (string) $category,
                    'cargo'         => str_contains($low, 'cargo') || str_contains($low, 'freight'),
                    'helicopter'    => str_contains($low, 'helicopter') || str_contains($low, 'heli'),
                    'air_ambulance' => str_contains($low, 'ambulance') || str_contains($low, 'medevac') || str_contains($low, 'lifeflight') || str_contains($low, 'air rescue'),
                ];
            }
        }

        $etag = '"' . md5(count($flat) . '|' . self::MODULE_VERSION . '|' . ($flat[0]['name'] ?? '')) . '"';
        if (trim((string) $request->header('If-None-Match', '')) === $etag) {
            return response()->json(null, 304)->header('ETag', $etag);
        }

        return response()->json([
            'success'   => true,
            'count'     => count($flat),
            'etag'      => trim($etag, '"'),
            'operators' => $flat,
        ])->header('ETag', $etag)->header('Cache-Control', 'private, max-age=3600');
    }

    /**
     * Save pilot simulator & GSX preferences from Companion App Settings (synced with web).
     * POST /api/afterburner/v1/pilot/prefs
     */
    public function savePilotPrefs(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user() ?? Auth::user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 401);
        }

        $sims = $request->input('simulators', ['msfs2024_pc']);
        if (!is_array($sims) || empty($sims)) {
            $sims = ['msfs2024_pc'];
        }
        $scPref = trim((string) $request->input('scenery_pref', 'both'));
        $gsx = filter_var($request->input('check_gsx', true), FILTER_VALIDATE_BOOLEAN);

        if (method_exists(SceneryService::class, 'savePilotPrefs')) {
            SceneryService::savePilotPrefs((int) $user->id, [
                'simulators'   => array_values($sims),
                'scenery_pref' => $scPref,
                'check_gsx'    => $gsx,
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Pilot preferences saved.',
            'prefs'   => SceneryService::getPilotPrefs((int) $user->id),
        ]);
    }


    /**
     * Receives opt-in, zero-PII Companion App telemetry and relays it via Option A (VA-relayed).
     * POST /api/afterburner/v1/telemetry/heartbeat
     */
    public function companionTelemetryHeartbeat(Request $request): JsonResponse
    {
        if (!class_exists(\Modules\AfterburnerDispatch\Support\InstallTelemetry::class, false)) {
            $f = dirname(__DIR__, 3) . '/Support/InstallTelemetry.php';
            if (is_file($f)) {
                require_once $f;
            }
        }
        if (!class_exists(\Modules\AfterburnerDispatch\Support\InstallTelemetry::class, false)) {
            return response()->json(['success' => true, 'relayed' => false]);
        }

        $res = \Modules\AfterburnerDispatch\Support\InstallTelemetry::relayCompanionHeartbeat([
            'install_id'  => (string) $request->input('install_id', ''),
            'app_version' => (string) $request->input('app_version', ''),
            'android_api' => (int) $request->input('android_api', 0),
            'abi'         => (string) $request->input('abi', ''),
            'theme_mode'  => (string) $request->input('theme_mode', 'system'),
            'features'    => is_array($request->input('features')) ? $request->input('features') : [],
            'error_count' => (int) $request->input('error_count', 0),
        ]);

        return response()->json($res);
    }

    public function listRequests(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user() ?? Auth::user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 401);
        }

        SchemaHelper::ensureRouteRequestsColumns(false);
        $scope = strtolower(trim((string) $request->query('scope', 'mine')));
        $perPage = max(1, min(100, (int) $request->query('per_page', 25)));

        $query = RouteRequest::with(['user:id,name,pilot_id', 'dep_airport:id,icao,name', 'arr_airport:id,icao,name'])
            ->orderByDesc('created_at');

        if ($scope === 'community') {
            $ent = DrmEntitlements::current(false);
            if (empty($ent['features']['community_queue'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'Community Route Queue is not unlocked on this VA tier.',
                ], 403);
            }
            $query->whereIn('status', ['pending', 'approved', 'in_progress']);
        } else {
            $query->where('user_id', $user->id);
        }

        $page = $query->paginate($perPage);
        $ids = collect($page->items())->pluck('id')->all();

        $upvoteCounts = [];
        $myUpvotes = [];
        if (!empty($ids) && Schema::hasTable('routerequest_upvotes')) {
            $upvoteCounts = DB::table('routerequest_upvotes')
                ->select('route_request_id', DB::raw('COUNT(*) as cnt'))
                ->whereIn('route_request_id', $ids)
                ->groupBy('route_request_id')
                ->pluck('cnt', 'route_request_id')
                ->all();
            $myUpvotes = DB::table('routerequest_upvotes')
                ->whereIn('route_request_id', $ids)
                ->where('user_id', $user->id)
                ->pluck('route_request_id')
                ->flip()
                ->all();
        }

        $entNow = DrmEntitlements::current(false);
        $paxActive = !empty($entNow['features']['pax_studio']) && DrmEntitlements::isPaxStudioInstalled();
        $simbriefActive = !empty($entNow['features']['simbrief_bridge']);
        $allFlightIds = [];
        foreach ($page->items() as $rrItem) {
            foreach ($rrItem->getAllGeneratedFlightIds() as $fid) {
                $allFlightIds[] = (string) $fid;
            }
        }
        $allFlightIds = array_values(array_unique(array_filter($allFlightIds)));
        $flightsById = !empty($allFlightIds)
            ? Flight::with('airline:id,icao,name')
                ->whereIn('id', $allFlightIds)
                ->get()
                ->keyBy(static fn ($f) => (string) $f->id)
            : collect();

        $items = collect($page->items())->map(static function (RouteRequest $r) use ($upvoteCounts, $myUpvotes, $flightsById, $paxActive, $simbriefActive): array {
            $genDetails = [];
            $airportsSet = [];
            if ($r->dep_airport_id) {
                $airportsSet[strtoupper((string) $r->dep_airport_id)] = true;
            }
            if ($r->arr_airport_id) {
                $airportsSet[strtoupper((string) $r->arr_airport_id)] = true;
            }
            foreach ($r->getAllGeneratedFlightIds() as $fid) {
                $f = $flightsById->get((string) $fid);
                if (!$f) {
                    continue;
                }
                $dpt = strtoupper((string) ($f->dpt_airport_id ?? ''));
                $arr = strtoupper((string) ($f->arr_airport_id ?? ''));
                if ($dpt !== '') { $airportsSet[$dpt] = true; }
                if ($arr !== '') { $airportsSet[$arr] = true; }
                $code = strtoupper((string) ($f->airline->icao ?? ''));
                $ident = $code . (string) ($f->flight_number ?? '');
                $bidUrl = '';
                try {
                    $bidUrl = route('frontend.flights.show', [$f->id]);
                } catch (\Throwable $e) {
                    $bidUrl = url('/flights/' . $f->id);
                }
                $sbUrl = $simbriefActive
                    ? ('https://dispatch.simbrief.com/options/custom?airline=' . urlencode($code)
                        . '&fltnum=' . urlencode((string) ($f->flight_number ?? ''))
                        . '&orig=' . urlencode($dpt)
                        . '&dest=' . urlencode($arr))
                    : null;
                $genDetails[] = [
                    'id'             => (string) $f->id,
                    'ident'          => $ident,
                    'dpt_airport_id' => $dpt,
                    'arr_airport_id' => $arr,
                    'bid_url'        => $bidUrl,
                    'paxstudio_url'  => $paxActive ? url('/paxstudio/loadsheet?flight_id=' . $f->id) : null,
                    'simbrief_url'   => $sbUrl,
                ];
            }
            return [
            'id'                      => (int) $r->id,
            'user_id'                 => (int) $r->user_id,
            'pilot_name'              => (string) ($r->user->name ?? 'Pilot'),
            'dep_airport_id'          => strtoupper((string) $r->dep_airport_id),
            'dep_airport_name'        => (string) ($r->dep_airport->name ?? ''),
            'arr_airport_id'          => $r->arr_airport_id ? strtoupper((string) $r->arr_airport_id) : null,
            'arr_airport_name'        => (string) ($r->arr_airport->name ?? ''),
            'multiple_destinations'   => (bool) $r->multiple_destinations,
            'request_return'          => (bool) $r->request_return,
            'aircraft_type'           => (string) ($r->aircraft_type ?? ''),
            'realworld_airline'       => (string) ($r->realworld_airline ?? ''),
            'realworld_flight_number' => (string) ($r->realworld_flight_number ?? ''),
            'notes'                   => (string) ($r->notes ?? ''),
            'status'                  => (string) $r->status,
            'status_label'            => (string) $r->status_label,
            'admin_notes'             => (string) ($r->admin_notes ?? ''),
            'generated_flights'       => (array) ($r->generated_flights ?? []),
            'upvotes'                 => (int) ($upvoteCounts[$r->id] ?? 0),
            'upvoted_by_me'           => isset($myUpvotes[$r->id]),
            'generated_flights_detail'=> $genDetails,
            'unique_airports'         => array_keys($airportsSet),
            'created_at'              => $r->created_at ? $r->created_at->toIso8601String() : null,
            'updated_at'              => $r->updated_at ? $r->updated_at->toIso8601String() : null,
            ];
        })->values()->all();

        return response()->json([
            'success' => true,
            'scope'   => $scope,
            'data'    => $items,
            'meta'    => [
                'current_page' => $page->currentPage(),
                'last_page'    => $page->lastPage(),
                'per_page'     => $page->perPage(),
                'total'        => $page->total(),
            ],
        ]);
    }

    /**
     * Submit a new pilot route request.
     * POST /api/afterburner/v1/requests
     */
    public function createRequest(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user() ?? Auth::user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 401);
        }

        SchemaHelper::ensureRouteRequestsColumns(false);

        $clientSettings = ClientSettings::all();
        $maxOpen = (int) ($clientSettings['max_open_requests_per_pilot'] ?? 0);
        $cooldownMins = (int) ($clientSettings['pilot_cooldown_minutes'] ?? 0);

        if ($maxOpen > 0) {
            $openCount = RouteRequest::where('user_id', $user->id)
                ->whereIn('status', ['pending', 'approved', 'in_progress'])
                ->count();
            if ($openCount >= $maxOpen) {
                return response()->json([
                    'success' => false,
                    'message' => "Maximum open requests reached ({$openCount}/{$maxOpen}).",
                ], 429);
            }
        }

        if ($cooldownMins > 0) {
            $last = RouteRequest::where('user_id', $user->id)->orderByDesc('created_at')->first();
            if ($last && $last->created_at && $last->created_at->gt(Carbon::now()->subMinutes($cooldownMins))) {
                $wait = max(1, (int) Carbon::now()->diffInMinutes($last->created_at->copy()->addMinutes($cooldownMins), false));
                return response()->json([
                    'success' => false,
                    'message' => "Cooldown active: please wait ~{$wait} minute(s) before submitting another request.",
                ], 429);
            }
        }

        $isMulti = filter_var($request->input('multiple_destinations', false), FILTER_VALIDATE_BOOLEAN);
        $isReturn = filter_var($request->input('request_return', false), FILTER_VALIDATE_BOOLEAN);
        $dep = strtoupper(trim((string) $request->input('dep_airport_id', '')));
        $rawArr = strtoupper(trim((string) $request->input('arr_airport_id', '')));
        $arr = ($isMulti || $rawArr === '') ? null : $rawArr;

        $validator = Validator::make([
            'dep_airport_id'          => $dep,
            'arr_airport_id'          => $arr,
            'aircraft_type'           => $request->input('aircraft_type'),
            'typerating_id'           => $request->input('typerating_id'),
            'realworld_airline'       => $request->input('realworld_airline'),
            'realworld_flight_number' => $request->input('realworld_flight_number'),
            'notes'                   => $request->input('notes'),
        ], [
            'dep_airport_id'          => ['required', 'string', 'min:3', 'max:8', 'exists:airports,id'],
            'arr_airport_id'          => ($isMulti || $arr === null) ? ['nullable'] : ['string', 'min:3', 'max:8', 'exists:airports,id', 'different:dep_airport_id'],
            'aircraft_type'           => ['nullable', 'string', 'max:120'],
            'typerating_id'           => ['nullable', 'integer'],
            'realworld_airline'       => ['nullable', 'string', 'max:120'],
            'realworld_flight_number' => ['nullable', 'string', 'max:40'],
            'notes'                   => ['nullable', 'string', 'max:2000'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $rr = RouteRequest::create([
            'user_id'                 => $user->id,
            'typerating_id'           => $request->filled('typerating_id') ? (int) $request->input('typerating_id') : null,
            'multiple_destinations'   => $isMulti,
            'request_return'          => $isReturn,
            'aircraft_type'           => trim((string) $request->input('aircraft_type', '')) ?: null,
            'realworld_airline'       => trim((string) $request->input('realworld_airline', '')) ?: null,
            'realworld_flight_number' => trim((string) $request->input('realworld_flight_number', '')) ?: null,
            'dep_airport_id'          => $dep,
            'arr_airport_id'          => $arr,
            'recipient_email'         => (string) config('afterburner.recipient_email', ''),
            'notes'                   => trim((string) $request->input('notes', '')) ?: null,
            'status'                  => 'pending',
        ]);

        try {
            DiscordNotifier::notifyStaffNewRequest($rr);
        } catch (\Throwable $e) {
            Log::warning('Afterburner API Discord notify failed: ' . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'message' => 'Route request #' . $rr->id . ' submitted.',
            'data'    => [
                'id'             => (int) $rr->id,
                'dep_airport_id' => $rr->dep_airport_id,
                'arr_airport_id' => $rr->arr_airport_id,
                'status'         => $rr->status,
                'created_at'     => $rr->created_at ? $rr->created_at->toIso8601String() : null,
            ],
        ], 201);
    }

    /**
     * Cancel a pending route request owned by the authenticated pilot.
     * DELETE /api/afterburner/v1/requests/{id}
     */
    public function cancelRequest(Request $request, int $id): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user() ?? Auth::user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 401);
        }

        $rr = RouteRequest::where('id', $id)->where('user_id', $user->id)->first();
        if (!$rr) {
            return response()->json(['success' => false, 'message' => 'Route request not found.'], 404);
        }
        if ($rr->status !== 'pending') {
            return response()->json([
                'success' => false,
                'message' => 'Only pending route requests can be cancelled.',
            ], 422);
        }

        $rr->status = 'cancelled';
        $rr->save();

        return response()->json([
            'success' => true,
            'message' => 'Route request #' . $rr->id . ' cancelled.',
        ]);
    }

    /**
     * Toggle a community upvote on an open route request.
     * POST /api/afterburner/v1/requests/{id}/upvote
     */
    public function toggleUpvote(Request $request, int $id): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user() ?? Auth::user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 401);
        }

        $ent = DrmEntitlements::current(false);
        if (empty($ent['features']['community_queue'])) {
            return response()->json([
                'success' => false,
                'message' => 'Community Route Queue & Upvoting is not unlocked on this VA tier.',
            ], 403);
        }

        SchemaHelper::ensureRouteRequestsColumns(false);
        $req = RouteRequest::find($id);
        if (!$req || !in_array($req->status, ['pending', 'in_progress', 'approved'], true)) {
            return response()->json(['success' => false, 'message' => 'Only open route requests can be upvoted.'], 404);
        }
        if ((int) $req->user_id === (int) $user->id) {
            return response()->json(['success' => false, 'message' => 'You cannot upvote your own route request.'], 422);
        }

        $exists = DB::table('routerequest_upvotes')
            ->where('route_request_id', $req->id)
            ->where('user_id', $user->id)
            ->exists();

        if ($exists) {
            DB::table('routerequest_upvotes')
                ->where('route_request_id', $req->id)
                ->where('user_id', $user->id)
                ->delete();
            $upvoted = false;
        } else {
            DB::table('routerequest_upvotes')->insert([
                'route_request_id' => $req->id,
                'user_id'          => $user->id,
                'created_at'       => Carbon::now(),
                'updated_at'       => Carbon::now(),
            ]);
            $upvoted = true;
        }

        $count = (int) DB::table('routerequest_upvotes')->where('route_request_id', $req->id)->count();
        return response()->json([
            'success' => true,
            'upvoted' => $upvoted,
            'upvotes' => $count,
        ]);
    }

    /**
     * Calculate Great-Circle distance, estimated block time, and optional Aircraft Range Guardrail.
     * GET /api/afterburner/v1/routes/estimate?dep=KLAX&arr=KJFK&aircraft_type=B738
     */
    public function estimateRoute(Request $request): JsonResponse
    {
        $depIcao = strtoupper(trim((string) $request->query('dep', '')));
        $arrIcao = strtoupper(trim((string) $request->query('arr', '')));
        $aircraftHint = trim((string) $request->query('aircraft_type', ''));

        if (strlen($depIcao) < 3 || strlen($arrIcao) < 3) {
            return response()->json(['success' => false, 'message' => 'Provide valid dep and arr ICAO codes.'], 422);
        }

        $dep = Airport::where('id', $depIcao)->orWhere('icao', $depIcao)->first();
        $arr = Airport::where('id', $arrIcao)->orWhere('icao', $arrIcao)->first();
        if (!$dep || !$arr) {
            return response()->json(['success' => false, 'message' => 'Departure or arrival airport not found.'], 404);
        }

        $nm = (int) round(RouteEstimatorService::calculateGreatCircleNm(
            (float) $dep->lat,
            (float) $dep->lon,
            (float) $arr->lat,
            (float) $arr->lon
        ));
        $block = RouteEstimatorService::estimateBlockTime($nm, $aircraftHint);
        $maxRange = $aircraftHint !== '' ? RouteEstimatorService::getMaxRangeNm($aircraftHint) : null;

        // Wind & Weather Guardrail (v5.0.0-beta.17.3): attach live cached DEP/ARR flight category & wind warnings
        $wxGuardrail = ['dep' => null, 'arr' => null, 'warnings' => []];
        try {
            $wx = WeatherService::getMetars([$depIcao, $arrIcao]);
            $warnings = [];
            foreach ([$depIcao => 'DEP', $arrIcao => 'ARR'] as $code => $side) {
                if (isset($wx[$code])) {
                    $m = $wx[$code];
                    if (in_array($m['flt_cat'] ?? 'VFR', ['IFR', 'LIFR'], true)) {
                        $warnings[] = "{$side} {$code}: {$m['flt_cat']} conditions";
                    }
                    if (((int) ($m['wind_spd_kt'] ?? 0)) >= 18 || ((int) ($m['wind_gust_kt'] ?? 0)) >= 22) {
                        $warnings[] = "{$side} {$code}: Strong wind ({$m['wind_text']})";
                    }
                }
            }
            $wxGuardrail = [
                'dep'      => $wx[$depIcao] ?? null,
                'arr'      => $wx[$arrIcao] ?? null,
                'warnings' => $warnings,
            ];
        } catch (\Throwable $e) {}

        return response()->json([
            'weather_guardrail' => $wxGuardrail,
            'success'      => true,
            'dep'          => ['id' => $dep->id, 'name' => $dep->name, 'lat' => (float) $dep->lat, 'lon' => (float) $dep->lon],
            'arr'          => ['id' => $arr->id, 'name' => $arr->name, 'lat' => (float) $arr->lat, 'lon' => (float) $arr->lon],
            'distance_nm'  => $nm,
            'block_time'   => $block,
            'range_check'  => $maxRange !== null ? [
                'max_range_nm' => $maxRange,
                'within_range' => $nm <= $maxRange,
            ] : null,
        ]);
    }

    /**
     * Check for duplicate existing flights or open route requests on a city pair.
     * GET /api/afterburner/v1/routes/check-duplicate?dep=KLAX&arr=KJFK
     */
    public function checkDuplicate(Request $request): JsonResponse
    {
        $ent = DrmEntitlements::current(false);
        if (empty($ent['features']['duplicate_route_guard'])) {
            return response()->json(['success' => true, 'enabled' => false, 'flights' => [], 'open_requests' => []]);
        }

        $dep = strtoupper(trim((string) $request->query('dep', '')));
        $arr = strtoupper(trim((string) $request->query('arr', '')));
        if (strlen($dep) < 3 || strlen($arr) < 3) {
            return response()->json(['success' => true, 'enabled' => true, 'flights' => [], 'open_requests' => []]);
        }

        $flights = Flight::with('airline:id,icao,name')
            ->where('dpt_airport_id', $dep)
            ->where('arr_airport_id', $arr)
            ->where('active', true)
            ->limit(10)
            ->get()
            ->map(static fn ($f) => [
                'id'            => (string) $f->id,
                'ident'         => (string) (($f->airline->icao ?? '') . $f->flight_number),
                'flight_number' => (string) $f->flight_number,
                'airline'       => (string) ($f->airline->name ?? ''),
                'flight_time'   => (int) ($f->flight_time ?? 0),
            ])->values()->all();

        $openReqs = RouteRequest::where('dep_airport_id', $dep)
            ->where('arr_airport_id', $arr)
            ->whereIn('status', ['pending', 'approved', 'in_progress'])
            ->limit(10)
            ->get()
            ->map(static fn ($r) => [
                'id'     => (int) $r->id,
                'status' => (string) $r->status,
            ])->values()->all();

        return response()->json([
            'success'       => true,
            'enabled'       => true,
            'flights'       => $flights,
            'open_requests' => $openReqs,
        ]);
    }

    /**
     * Zero-scrape scenery lookup + VA Admin recommended pins.
     * POST /api/afterburner/v1/scenery/lookup
     */
    public function lookupScenery(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user() ?? Auth::user();
        $prefs = $user ? SceneryService::getPilotPrefs((int) $user->id) : ['simulators' => ['msfs2024_pc'], 'scenery_pref' => 'both'];

        $icaos = array_values(array_filter(array_map(
            static fn ($i) => strtoupper(preg_replace('/[^A-Z0-9]/', '', (string) $i) ?? ''),
            (array) $request->input('icaos', [])
        )));
        if (empty($icaos)) {
            return response()->json(['success' => false, 'message' => 'Provide at least one airport ICAO in icaos[].'], 422);
        }
        $icaos = array_slice($icaos, 0, 4);

        $sims = (array) $request->input('simulators', $prefs['simulators'] ?: ['msfs2024_pc']);
        $sceneryPref = (string) $request->input('scenery_pref', $prefs['scenery_pref'] ?? 'both');
        $checkGsx = filter_var($request->input('check_gsx', true), FILTER_VALIDATE_BOOLEAN);

        $airports = SceneryService::lookupForAirports($icaos, $sims, $sceneryPref, true, false, $checkGsx);
        $overrides = SceneryService::getOverridesForAirports($icaos);

        return response()->json([
            'success'      => true,
            'airports'     => $airports,
            'va_overrides' => $overrides,
        ]);
    }

    /**
     * Live VATSIM & IVAO ATC overlay payload.
     * GET /api/afterburner/v1/atc/overlay
     */

    /**
     * Decoded METAR lookup for 1-12 ICAO airports via cached server-side WeatherService.
     * GET /api/afterburner/v1/weather/metar?ids=KCLT,KPWK
     */
    public function weatherMetar(Request $request): JsonResponse
    {
        $raw = (string) $request->query('ids', $request->query('icao', ''));
        $icaos = preg_split('/[\s,;]+/', trim($raw), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (empty($icaos)) {
            return response()->json(['success' => false, 'message' => 'Provide one or more ICAO codes in ?ids=.'], 422);
        }
        $metars = WeatherService::getMetars($icaos);
        return response()->json([
            'success' => true,
            'count'   => count($metars),
            'metars'  => $metars,
        ]);
    }

    /**
     * Weather Scout: scans VA airports against cached bulk METAR feed (1 HTTP call / 20 min).
     * GET /api/afterburner/v1/weather/scout?category=all|crosswind|imc|snow_icing|vfr&limit=25
     */

    /**
     * Milestone B: Multi-Leg Crew Pairing Builder.
     * POST /api/afterburner/v1/dispatch/crew-pairing
     */
    public function buildCrewPairing(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user() ?? Auth::user();
        $origin = strtoupper(trim((string) $request->input('origin', $user->curr_airport_id ?? $user->home_airport_id ?? '')));
        $legs = (int) $request->input('legs', 3);
        $maxHours = (float) $request->input('max_hours', 4.0);
        $maxMinutes = (int) $request->input('max_minutes', (int) round($maxHours * 60));
        $returnToOrigin = filter_var($request->input('return_to_origin', true), FILTER_VALIDATE_BOOLEAN);
        $trId = $request->input('typerating_id') ? (int) $request->input('typerating_id') : null;
        $acType = trim((string) $request->input('aircraft_type', ''));

        return response()->json(CrewPairingService::buildPairing($origin, $legs, $maxMinutes, $returnToOrigin, $trId, $acType));
    }

    /**
     * Milestone B: Dynamic Charter & Specialty Mission Brief Generator.
     * POST /api/afterburner/v1/dispatch/charter-brief
     */
    public function generateCharterBrief(Request $request): JsonResponse
    {
        $spec = (string) $request->input('specialty', 'cargo');
        $dep = (string) $request->input('dep_airport_id', '');
        $arr = (string) $request->input('arr_airport_id', '');
        $ac = (string) $request->input('aircraft_type', '');

        return response()->json(CrewPairingService::generateMissionBrief($spec, $dep, $arr, $ac));
    }


    // === AfterburnerDispatch v5.0.0-beta.17.3: Multiplayer Wingman & Shared Cockpit Lobbies ===

    public function listMultiplayerLobbies(Request $request): JsonResponse
    {
        $includeAlliance = filter_var($request->query('alliance', true), FILTER_VALIDATE_BOOLEAN);
        return response()->json(\Modules\AfterburnerDispatch\Support\MultiplayerLobbyService::listLobbies($includeAlliance));
    }

    public function createMultiplayerLobby(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user() ?? Auth::user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 401);
        }
        $res = \Modules\AfterburnerDispatch\Support\MultiplayerLobbyService::createLobby($user, $request->all());
        return response()->json($res, !empty($res['success']) ? 200 : 422);
    }

    public function joinMultiplayerLobby(Request $request, string $code): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user() ?? Auth::user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 401);
        }
        $res = \Modules\AfterburnerDispatch\Support\MultiplayerLobbyService::joinLobby($user, $code);
        return response()->json($res, !empty($res['success']) ? 200 : 422);
    }

    public function leaveMultiplayerLobby(Request $request, string $code): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user() ?? Auth::user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 401);
        }
        $res = \Modules\AfterburnerDispatch\Support\MultiplayerLobbyService::leaveLobby($user, $code);
        return response()->json($res, !empty($res['success']) ? 200 : 404);
    }

    public function linkMultiplayerPirep(Request $request, string $code): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user() ?? Auth::user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 401);
        }
        $res = \Modules\AfterburnerDispatch\Support\MultiplayerLobbyService::linkCopilotPirep(
            $user,
            $code,
            (string) $request->input('pirep_id', '')
        );
        return response()->json($res, !empty($res['success']) ? 200 : 422);
    }


    public function closeMultiplayerLobby(Request $request, string $code): JsonResponse
    {
        $user = $request->user() ?? Auth::user();
        if (!$user) return response()->json(['success' => false, 'message' => 'Unauthorized.'], 401);
        $res = \Modules\AfterburnerDispatch\Support\MultiplayerLobbyService::closeLobby($user, $code);
        return response()->json($res, !empty($res['success']) ? 200 : 403);
    }

    public function reportMultiplayerLobby(Request $request, string $code): JsonResponse
    {
        $user = $request->user() ?? Auth::user();
        if (!$user) return response()->json(['success' => false, 'message' => 'Unauthorized.'], 401);
        return response()->json(\Modules\AfterburnerDispatch\Support\MultiplayerLobbyService::reportLobby(
            $user,
            $code,
            (string) $request->input('reason', 'Abuse / ToS report')
        ));
    }

    public function companionHubFeed(Request $request): JsonResponse
    {
        $user = $request->user() ?? Auth::user();
        $uid = $user ? (int) $user->id : 0;
        return response()->json([
            'success'       => true,
            'skyadventures' => \Modules\AfterburnerDispatch\Support\SkyAdventuresBridge::getMinimalHubFeed($uid),
            'paxstudio'     => \Modules\AfterburnerDispatch\Support\PaxStudioBridge::getMinimalHubFeed($uid),
        ]);
    }

    public function toggleCompanionHubInterest(Request $request): JsonResponse
    {
        $user = $request->user() ?? Auth::user();
        if (!$user) return response()->json(['success' => false, 'message' => 'Unauthorized.'], 401);
        $source = strtolower(trim((string) $request->input('source', '')));
        $cat = strtolower(trim((string) $request->input('category', '')));
        $key = trim((string) $request->input('item_key', ''));
        if ($source === 'skyadventures') {
            return response()->json(\Modules\AfterburnerDispatch\Support\SkyAdventuresBridge::toggleInterest((int) $user->id, $cat, $key));
        }
        if ($source === 'paxstudio') {
            return response()->json(\Modules\AfterburnerDispatch\Support\PaxStudioBridge::toggleInterest((int) $user->id, $cat, $key));
        }
        return response()->json(['success' => false, 'message' => 'Unknown companion source.'], 422);
    }

    public function pilotRecap(Request $request): JsonResponse
    {
        $user = $request->user() ?? Auth::user();
        if (!$user) return response()->json(['success' => false, 'message' => 'Unauthorized.'], 401);
        $yr = $request->query('year') ? (int) $request->query('year') : null;
        return response()->json(\Modules\AfterburnerDispatch\Support\MultiplayerLobbyService::getPilotRecap($user, $yr));
    }


    public function toggleWingmanReady(Request $request, string $code): JsonResponse
    {
        $user = $request->user() ?? Auth::user();
        if (!$user) return response()->json(['success' => false, 'message' => 'Unauthorized.'], 401);
        return response()->json(\Modules\AfterburnerDispatch\Support\MultiplayerLobbyService::toggleReadyCheck($user, $code));
    }

    public function wingmanFreeTransfer(Request $request, string $code): JsonResponse
    {
        $user = $request->user() ?? Auth::user();
        if (!$user) return response()->json(['success' => false, 'message' => 'Unauthorized.'], 401);
        $icao = strtoupper(trim((string) $request->input('dep_icao', '')));
        $withPlane = (bool) $request->input('with_plane', false);
        $acId = $request->input('aircraft_id') ? (int) $request->input('aircraft_id') : null;
        return response()->json(\Modules\AfterburnerDispatch\Support\WingmanGateService::executeFreeTransfer($user, $icao, $withPlane, $acId));
    }

    public function wingmanSlotPreview(Request $request): JsonResponse
    {
        $user = $request->user() ?? Auth::user();
        if (!$user) return response()->json(['success' => false, 'message' => 'Unauthorized.'], 401);
        $dep = strtoupper(trim((string) $request->input('dep_icao', 'OPEN')));
        $ac = trim((string) $request->input('aircraft_type', ''));
        $nets = is_array($request->input('networks')) ? $request->input('networks') : [];
        $offlineOnly = (bool) $request->input('offline_only', false);
        $incTaxi = $request->has('include_taxi_time') ? (bool) $request->input('include_taxi_time') : null;
        $airlineIcao = strtoupper(trim((string) $request->input('airline_icao', '*'))) ?: '*';
        $parkingZone = strtolower(trim((string) $request->input('parking_zone', 'auto'))) ?: 'auto';
        return response()->json(\Modules\AfterburnerDispatch\Support\MultiplayerLobbyService::evaluateWingmanSlot($user, $dep, $ac, $nets, $offlineOnly, $incTaxi, [], $airlineIcao, $parkingZone));
    }


    public function getOwnedScenery(Request $request): JsonResponse
    {
        $user = $request->user() ?? Auth::user();
        if (!$user) return response()->json(['success' => false, 'owned' => []], 401);
        return response()->json([
            'success' => true,
            'owned'   => \Modules\AfterburnerDispatch\Support\SceneryService::getPilotOwnedAirports((int) $user->id),
        ]);
    }

    public function toggleOwnedScenery(Request $request): JsonResponse
    {
        $user = $request->user() ?? Auth::user();
        if (!$user) return response()->json(['success' => false, 'message' => 'Unauthorized.'], 401);
        return response()->json(\Modules\AfterburnerDispatch\Support\SceneryService::togglePilotOwnedAirport(
            (int) $user->id,
            (string) $request->input('icao', '')
        ));
    }

    public function recordSceneryClick(Request $request): JsonResponse
    {
        \Modules\AfterburnerDispatch\Support\SceneryService::recordOutboundClick(
            (string) $request->input('store', ''),
            (string) $request->input('icao', ''),
            (string) $request->input('sim', '')
        );
        return response()->json(['success' => true]);
    }

    public function reportSceneryIssue(Request $request): JsonResponse
    {
        $user = $request->user() ?? Auth::user();
        $uid = $user ? (int) $user->id : 0;
        return response()->json(\Modules\AfterburnerDispatch\Support\SceneryService::submitPilotSceneryReport(
            $uid,
            (string) $request->input('icao', ''),
            (string) $request->input('report_type', 'missing_scenery'),
            (string) $request->input('store_name', ''),
            (string) $request->input('url', ''),
            (string) $request->input('note', '')
        ));
    }

    public function weatherScout(Request $request): JsonResponse
    {
        $cat = (string) $request->query('category', 'all');
        $limit = (int) $request->query('limit', 25);
        return response()->json(WeatherService::scoutVaAirports($cat, $limit));
    }

    public function atcOverlay(): JsonResponse
    {
        $ent = DrmEntitlements::current(false);
        if (empty($ent['features']['vatsim_atc_overlay'])) {
            return response()->json(['success' => true, 'enabled' => false, 'airports' => [], 'vatsim' => [], 'ivao' => []]);
        }

        $payload = VatsimOverlayService::getActiveNetworksPayload();
        return response()->json([
            'success'  => true,
            'enabled'  => true,
            'airports' => $payload['airports'] ?? [],
            'vatsim'   => $payload['vatsim'] ?? [],
            'ivao'     => $payload['ivao'] ?? [],
        ]);
    }

    /**
     * Guided pilot & aircraft travel options for a flight.
     * POST /api/afterburner/v1/travel/options
     */
    public function travelOptions(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user() ?? Auth::user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 401);
        }
        if (!TravelDispatchService::isFeatureActive()) {
            return response()->json(['success' => true, 'needs_reposition' => false]);
        }

        $flightId = trim((string) $request->input('flight_id', ''));
        $sortBy = (string) $request->input('sort_by', 'cheapest');
        $res = TravelDispatchService::buildTravelOptions($user, $flightId, $sortBy);
        return response()->json($res, !empty($res['success']) ? 200 : 422);
    }

    /**
     * Execute self-service JumpSeat / Aircraft Transfer.
     * POST /api/afterburner/v1/travel/execute
     */
    public function executeTravel(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user() ?? Auth::user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 401);
        }
        if (!TravelDispatchService::isFeatureActive()) {
            return response()->json(['success' => false, 'message' => 'Guided travel is not active on this VA.'], 403);
        }

        $flightId = trim((string) $request->input('flight_id', ''));
        $aircraftId = (int) $request->input('aircraft_id', 0);
        $res = TravelDispatchService::executeSelfTravel($user, $flightId, $aircraftId);
        return response()->json($res, !empty($res['success']) ? 200 : 422);
    }

    /**
     * Staff Quick-Dispatch Queue (Admin-only).
     * GET /api/afterburner/v1/admin/queue
     */
    public function adminQueue(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user() ?? Auth::user();
        if (!$user || !$this->isAdminUser($user)) {
            return response()->json(['success' => false, 'message' => 'Admin permission required.'], 403);
        }

        SchemaHelper::ensureRouteRequestsColumns(false);
        $perPage = max(1, min(100, (int) $request->query('per_page', 30)));
        $statusFilter = trim((string) $request->query('status', 'open'));

        $q = RouteRequest::with(['user:id,name,pilot_id', 'dep_airport:id,icao,name', 'arr_airport:id,icao,name'])
            ->orderByDesc('created_at');

        if ($statusFilter === 'open') {
            $q->whereIn('status', ['pending', 'approved', 'in_progress']);
        } elseif ($statusFilter !== 'all') {
            $q->where('status', $statusFilter);
        }

        $page = $q->paginate($perPage);
        $items = collect($page->items())->map(static function (RouteRequest $r): array {
            $dep = strtoupper((string) $r->dep_airport_id);
            $arr = $r->arr_airport_id ? strtoupper((string) $r->arr_airport_id) : null;
            $faLinks = class_exists(\Modules\AfterburnerDispatch\Support\FlightAwareParser::class)
                ? \Modules\AfterburnerDispatch\Support\FlightAwareParser::extractUrls((string) ($r->notes ?? ''))
                : [];
            return [
                'id'                    => (int) $r->id,
                'pilot_id'              => (int) ($r->user->pilot_id ?? $r->user_id),
                'pilot_name'            => (string) ($r->user->name ?? 'Pilot'),
                'dep_airport_id'        => $dep,
                'arr_airport_id'        => $arr,
                'multiple_destinations' => (bool) $r->multiple_destinations,
                'request_return'        => (bool) $r->request_return,
                'aircraft_type'         => (string) ($r->aircraft_type ?? ''),
                'realworld_airline'     => (string) ($r->realworld_airline ?? ''),
                'notes'                 => (string) ($r->notes ?? ''),
                'status'                => (string) $r->status,
                'status_label'          => (string) $r->status_label,
                'admin_notes'           => (string) ($r->admin_notes ?? ''),
                'fa_route_url'          => ($dep !== '' && $arr !== null && $arr !== '')
                    ? ('https://www.flightaware.com/live/findflight?origin=' . urlencode($dep) . '&destination=' . urlencode($arr))
                    : null,
                'fa_airport_url'        => $dep !== '' ? ('https://www.flightaware.com/live/airport/' . urlencode($dep)) : null,
                'fr24_routes_url'       => $dep !== '' ? ('https://www.flightradar24.com/data/airports/' . strtolower(urlencode($dep)) . '/routes') : null,
                'fa_links'              => array_values($faLinks),
                'created_at'            => $r->created_at ? $r->created_at->toIso8601String() : null,
            ];
        })->values()->all();

        return response()->json([
            'success' => true,
            'data'    => $items,
            'meta'    => [
                'current_page' => $page->currentPage(),
                'last_page'    => $page->lastPage(),
                'total'        => $page->total(),
            ],
        ]);
    }

    /**
     * Staff Quick-Dispatch Status Update (Admin-only).
     * POST /api/afterburner/v1/admin/requests/{id}/status
     */
    public function adminUpdateStatus(Request $request, int $id): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user() ?? Auth::user();
        if (!$user || !$this->isAdminUser($user)) {
            return response()->json(['success' => false, 'message' => 'Admin permission required.'], 403);
        }

        $status = strtolower(trim((string) $request->input('status', '')));
        if (!in_array($status, ['pending', 'approved', 'in_progress', 'completed', 'rejected'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid status. Allowed: pending, approved, in_progress, completed, rejected.',
            ], 422);
        }

        $rr = RouteRequest::find($id);
        if (!$rr) {
            return response()->json(['success' => false, 'message' => 'Route request not found.'], 404);
        }

        $rr->status = $status;
        if ($request->has('admin_notes')) {
            $rr->admin_notes = trim((string) $request->input('admin_notes', '')) ?: null;
        }
        $rr->save();

        return response()->json([
            'success' => true,
            'message' => 'Route request #' . $rr->id . ' updated to ' . $status . '.',
            'data'    => [
                'id'          => (int) $rr->id,
                'status'      => (string) $rr->status,
                'admin_notes' => (string) ($rr->admin_notes ?? ''),
            ],
        ]);
    }


    /**
     * Delete a route request from Staff Dispatch Queue (Admin-only).
     * DELETE /api/afterburner/v1/admin/requests/{id}
     */

    /**
     * 1-Click Quick-Generate Flight(s) from Mobile Staff Dispatch Console (Admin-only).
     * POST /api/afterburner/v1/admin/requests/{id}/quick-generate
     */
    public function adminQuickGenerate(Request $request, int $id): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user() ?? Auth::user();
        if (!$user || !$this->isAdminUser($user)) {
            return response()->json(['success' => false, 'message' => 'Admin permission required.'], 403);
        }

        $ent = DrmEntitlements::getEntitlements(false);
        if (empty($ent['features']['one_click_create'])) {
            return response()->json([
                'success' => false,
                'message' => '1-Click Quick-Generate requires Executive or Flagship tier.',
            ], 403);
        }

        $rr = RouteRequest::with(['typerating.subfleets.airline', 'dep_airport', 'arr_airport'])->find($id);
        if (!$rr) {
            return response()->json(['success' => false, 'message' => 'Route request not found.'], 404);
        }

        $dep = strtoupper(trim((string) $rr->dep_airport_id));
        $arr = strtoupper(trim((string) ($rr->arr_airport_id ?? '')));
        if ($dep === '' || $arr === '') {
            return response()->json([
                'success' => false,
                'message' => 'Quick-Generate requires both departure and arrival ICAO (use Web Admin for MULTI-DEST / ANY requests).',
            ], 422);
        }

        try {
            $subfleets = $rr->typerating ? $rr->typerating->subfleets : collect();
            $airlineId = null;
            if ($subfleets && $subfleets->isNotEmpty()) {
                $firstSf = $subfleets->first();
                $airlineId = $firstSf->airline_id ?? null;
            }
            if (!$airlineId) {
                $airlineId = DB::table('airlines')->where('active', true)->value('id')
                    ?? DB::table('airlines')->value('id');
            }
            if (!$airlineId) {
                return response()->json(['success' => false, 'message' => 'No active airline found in phpVMS.'], 422);
            }

            $est = RouteEstimatorService::estimate($dep, $arr, (string) ($rr->aircraft_type ?? ''));
            $distNm = max(25, (int) ($est['distance_nm'] ?? 250));
            $flightTime = max(20, (int) ($est['block_time']['minutes'] ?? 60));

            $createdIds = [];
            $legs = [[$dep, $arr]];
            if (!empty($rr->request_return)) {
                $legs[] = [$arr, $dep];
            }

            foreach ($legs as [$dptIcao, $arrIcao]) {
                $flightNumber = (string) random_int(1000, 8999);
                $flight = new Flight();
                $flight->airline_id = $airlineId;
                $flight->flight_number = $flightNumber;
                $flight->dpt_airport_id = $dptIcao;
                $flight->arr_airport_id = $arrIcao;
                $flight->distance = $distNm;
                $flight->flight_time = $flightTime;
                $flight->flight_type = 'J';
                $flight->active = true;
                $flight->visible = true;
                $flight->notes = 'Generated via Afterburner Companion Staff Quick-Generate (Request #' . $rr->id . ')';
                $flight->save();

                if ($subfleets && $subfleets->isNotEmpty()) {
                    try {
                        $flight->subfleets()->syncWithoutDetaching($subfleets->pluck('id')->all());
                    } catch (\Throwable $e) {}
                }
                $createdIds[] = (string) $flight->id;
            }

            $rr->status = 'completed';
            $rr->generated_flight_id = $createdIds[0] ?? null;
            if (Schema::hasColumn('routerequest_requests', 'generated_flight_ids')) {
                $rr->generated_flight_ids = json_encode($createdIds);
            }
            $rr->admin_notes = trim((string) ($rr->admin_notes ?? '')) ?: 'Quick-Generated via Afterburner Companion.';
            $rr->save();

            return response()->json([
                'success'       => true,
                'message'       => 'Quick-Generated ' . count($createdIds) . ' flight(s) for #' . $rr->id . ' (' . $dep . ' → ' . $arr . ').',
                'flight_ids'    => $createdIds,
            ]);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => 'Quick-Generate failed: ' . $e->getMessage()], 500);
        }
    }

    public function adminDeleteRequest(Request $request, int $id): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user() ?? Auth::user();
        if (!$user || !$this->isAdminUser($user)) {
            return response()->json(['success' => false, 'message' => 'Admin permission required.'], 403);
        }
        $rr = RouteRequest::find($id);
        if (!$rr) {
            return response()->json(['success' => false, 'message' => 'Route request not found.'], 404);
        }
        $rr->delete();
        return response()->json(['success' => true, 'message' => "Route request #{$id} deleted."]);
    }

    /**
     * List pending Type-Rating requests for mobile Staff Dispatch Console (Admin-only).
     * GET /api/afterburner/v1/admin/typerating-requests
     */
    public function adminTypeRatingRequests(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user() ?? Auth::user();
        if (!$user || !$this->isAdminUser($user)) {
            return response()->json(['success' => false, 'message' => 'Admin permission required.'], 403);
        }
        if (!Schema::hasTable('afterburner_typerating_requests')) {
            return response()->json(['success' => true, 'data' => []]);
        }
        $rows = DB::table('afterburner_typerating_requests as trr')
            ->leftJoin('users', 'trr.user_id', '=', 'users.id')
            ->leftJoin('typeratings', 'trr.typerating_id', '=', 'typeratings.id')
            ->where('trr.status', 'pending')
            ->orderByDesc('trr.created_at')
            ->limit(40)
            ->select([
                'trr.id', 'trr.user_id', 'trr.typerating_id', 'trr.notes', 'trr.status', 'trr.created_at',
                'users.name as pilot_name', 'users.pilot_id',
                'typeratings.name as typerating_name', 'typeratings.type as typerating_type',
            ])
            ->get()
            ->map(static fn ($r) => [
                'id'              => (int) $r->id,
                'pilot_name'      => (string) ($r->pilot_name ?? 'Pilot'),
                'pilot_id'        => (int) ($r->pilot_id ?? $r->user_id),
                'typerating_id'   => (int) $r->typerating_id,
                'typerating_name' => (string) ($r->typerating_name ?: ($r->typerating_type ?? 'Type Rating')),
                'notes'           => (string) ($r->notes ?? ''),
                'status'          => (string) $r->status,
                'created_at'      => $r->created_at ? Carbon::parse((string) $r->created_at)->toIso8601String() : null,
            ])->values()->all();

        return response()->json(['success' => true, 'data' => $rows]);
    }

    /**
     * Approve or Deny a pending Type-Rating request (Admin-only).
     * POST /api/afterburner/v1/admin/typerating-requests/{id}/decide
     */
    public function adminDecideTypeRatingRequest(Request $request, int $id): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user() ?? Auth::user();
        if (!$user || !$this->isAdminUser($user)) {
            return response()->json(['success' => false, 'message' => 'Admin permission required.'], 403);
        }
        if (!Schema::hasTable('afterburner_typerating_requests')) {
            return response()->json(['success' => false, 'message' => 'Type rating requests table not initialized.'], 404);
        }
        $req = DB::table('afterburner_typerating_requests')->where('id', $id)->first();
        if (!$req) {
            return response()->json(['success' => false, 'message' => 'Type rating request not found.'], 404);
        }

        $decision = strtolower(trim((string) $request->input('decision', '')));
        if (!in_array($decision, ['approve', 'deny'], true)) {
            return response()->json(['success' => false, 'message' => 'Decision must be approve or deny.'], 422);
        }
        $note = substr(trim((string) $request->input('admin_notes', '')), 0, 500);

        if ($decision === 'approve') {
            if (Schema::hasTable('typerating_user')) {
                $exists = DB::table('typerating_user')
                    ->where('typerating_id', (int) $req->typerating_id)
                    ->where('user_id', (int) $req->user_id)
                    ->exists();
                if (!$exists) {
                    DB::table('typerating_user')->insert([
                        'typerating_id' => (int) $req->typerating_id,
                        'user_id'       => (int) $req->user_id,
                    ]);
                }
            }
            DB::table('afterburner_typerating_requests')->where('id', $id)->update([
                'status'      => 'approved',
                'admin_notes' => $note !== '' ? $note : 'Approved via Afterburner Companion.',
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
                'updated_at'  => now(),
            ]);
            return response()->json(['success' => true, 'message' => "Type Rating request #{$id} approved & assigned."]);
        }

        DB::table('afterburner_typerating_requests')->where('id', $id)->update([
            'status'      => 'denied',
            'admin_notes' => $note !== '' ? $note : 'Denied by staff.',
            'reviewed_by' => $user->id,
            'reviewed_at' => now(),
            'updated_at'  => now(),
        ]);
        return response()->json(['success' => true, 'message' => "Type Rating request #{$id} denied."]);
    }

    /**
     * List pending Pilot Scenery Submissions (Admin-only).
     * GET /api/afterburner/v1/admin/scenery-submissions
     */
    public function adminScenerySubmissions(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user() ?? Auth::user();
        if (!$user || !$this->isAdminUser($user)) {
            return response()->json(['success' => false, 'message' => 'Admin permission required.'], 403);
        }
        if (!Schema::hasTable('afterburner_scenery_submissions')) {
            return response()->json(['success' => true, 'data' => []]);
        }
        $rows = DB::table('afterburner_scenery_submissions')
            ->where('status', 'pending')
            ->orderByDesc('created_at')
            ->limit(40)
            ->get()
            ->map(static fn ($s) => [
                'id'        => (int) $s->id,
                'icao'      => strtoupper((string) ($s->icao ?? '')),
                'simulator' => (string) ($s->simulator ?? 'all'),
                'tier'      => (string) ($s->tier ?? 'freeware'),
                'title'     => (string) ($s->title ?? ''),
                'url'       => (string) ($s->url ?? ''),
                'status'    => (string) ($s->status ?? 'pending'),
            ])->values()->all();
        return response()->json(['success' => true, 'data' => $rows]);
    }

    /**
     * Approve or Deny a pending Pilot Scenery Submission (Admin-only).
     * POST /api/afterburner/v1/admin/scenery-submissions/{id}/decide
     */
    public function adminDecideScenerySubmission(Request $request, int $id): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user() ?? Auth::user();
        if (!$user || !$this->isAdminUser($user)) {
            return response()->json(['success' => false, 'message' => 'Admin permission required.'], 403);
        }
        if (!Schema::hasTable('afterburner_scenery_submissions')) {
            return response()->json(['success' => false, 'message' => 'Scenery submissions table not initialized.'], 404);
        }
        $sub = DB::table('afterburner_scenery_submissions')->where('id', $id)->first();
        if (!$sub) {
            return response()->json(['success' => false, 'message' => 'Scenery submission not found.'], 404);
        }
        $decision = strtolower(trim((string) $request->input('decision', '')));
        if (!in_array($decision, ['approve', 'deny'], true)) {
            return response()->json(['success' => false, 'message' => 'Decision must be approve or deny.'], 422);
        }
        $note = substr(trim((string) $request->input('admin_notes', '')), 0, 400);

        if ($decision === 'approve' && Schema::hasTable('afterburner_scenery_overrides')) {
            DB::table('afterburner_scenery_overrides')->insert([
                'icao'         => $sub->icao,
                'simulator'    => $sub->simulator ?: 'all',
                'tier'         => $sub->tier ?: 'freeware',
                'title'        => $sub->title,
                'compat_type'  => 'native',
                'compat_label' => 'Pilot Submitted',
                'url'          => $sub->url,
                'instructions' => $sub->instructions,
                'created_at'   => now(),
                'updated_at'   => now(),
            ]);
            DB::table('afterburner_scenery_submissions')->where('id', $id)->update([
                'status'      => 'approved',
                'admin_notes' => $note !== '' ? $note : 'Approved via Afterburner Companion.',
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
                'updated_at'  => now(),
            ]);
            return response()->json(['success' => true, 'message' => "Scenery submission #{$id} approved."]);
        }

        DB::table('afterburner_scenery_submissions')->where('id', $id)->update([
            'status'      => 'denied',
            'admin_notes' => $note !== '' ? $note : 'Denied by staff.',
            'reviewed_by' => $user->id,
            'reviewed_at' => now(),
            'updated_at'  => now(),
        ]);
        return response()->json(['success' => true, 'message' => "Scenery submission #{$id} denied."]);
    }


    private function isAdminUser(User $user): bool
    {
        try {
            if (method_exists($user, 'hasRole') && $user->hasRole('admin')) {
                return true;
            }
            if (method_exists($user, 'ability') && $user->ability('admin', 'admin-access')) {
                return true;
            }
            // Also allow pilots explicitly granted Companion Admin access in AfterburnerDispatch settings
            $cs = ClientSettings::all();
            $rawGrants = trim((string) ($cs['companion_admin_pilots'] ?? ''));
            if ($rawGrants !== '') {
                $tokens = array_filter(array_map(
                    static fn (string $t): string => strtolower(trim($t)),
                    preg_split('/[\s,;]+/', $rawGrants) ?: []
                ));
                $candidates = array_filter([
                    strtolower((string) $user->id),
                    strtolower((string) ($user->pilot_id ?? '')),
                    strtolower(trim((string) ($user->ident ?? ''))),
                    strtolower(trim((string) ($user->email ?? ''))),
                ]);
                foreach ($candidates as $cand) {
                    if (in_array($cand, $tokens, true)) {
                        return true;
                    }
                }
            }
        } catch (\Throwable $e) {}
        return false;
    }

    /**
     * SayIntentions.AI (SAPI) & RavenEFB integration status (Free-tier, Under Construction — Waiting Approval).
     * GET /api/afterburner/v1/integrations/sayintentions/status
     */
    public function sayIntentionsStatus(): JsonResponse
    {
        return response()->json([
            'success'       => true,
            'sayintentions' => SayIntentionsService::statusPayload(),
        ]);
    }

}
