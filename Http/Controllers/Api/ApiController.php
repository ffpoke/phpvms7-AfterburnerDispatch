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

class ApiController extends Controller
{
    private const string API_VERSION = '1.0.0';
    private const string MODULE_VERSION = '4.18.17';

    /**
     * Public handshake for mobile apps to verify VA connectivity & API version.
     * GET /api/afterburner/v1/status
     */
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
            'integrations'   => [
                'sayintentions' => SayIntentionsService::statusPayload(),
            ],
        ]);
    }

    /**
     * Compact airport bundle with ETag support so mobile apps cache airports locally (0% search CPU).
     * GET /api/afterburner/v1/airports/bundle
     */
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

        $items = collect($page->items())->map(static fn (RouteRequest $r) => [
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
            'created_at'              => $r->created_at ? $r->created_at->toIso8601String() : null,
            'updated_at'              => $r->updated_at ? $r->updated_at->toIso8601String() : null,
        ])->values()->all();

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
        $arr = $isMulti ? null : strtoupper(trim((string) $request->input('arr_airport_id', '')));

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
            'arr_airport_id'          => $isMulti ? ['nullable'] : ['required', 'string', 'min:3', 'max:8', 'exists:airports,id', 'different:dep_airport_id'],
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

        return response()->json([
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
        $items = collect($page->items())->map(static fn (RouteRequest $r) => [
            'id'                    => (int) $r->id,
            'pilot_id'              => (int) ($r->user->pilot_id ?? $r->user_id),
            'pilot_name'            => (string) ($r->user->name ?? 'Pilot'),
            'dep_airport_id'        => strtoupper((string) $r->dep_airport_id),
            'arr_airport_id'        => $r->arr_airport_id ? strtoupper((string) $r->arr_airport_id) : null,
            'multiple_destinations' => (bool) $r->multiple_destinations,
            'request_return'        => (bool) $r->request_return,
            'aircraft_type'         => (string) ($r->aircraft_type ?? ''),
            'notes'                 => (string) ($r->notes ?? ''),
            'status'                => (string) $r->status,
            'admin_notes'           => (string) ($r->admin_notes ?? ''),
            'created_at'            => $r->created_at ? $r->created_at->toIso8601String() : null,
        ])->values()->all();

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

    private function isAdminUser(User $user): bool
    {
        try {
            if (method_exists($user, 'hasRole') && $user->hasRole('admin')) {
                return true;
            }
            if (method_exists($user, 'ability') && $user->ability('admin', 'admin-access')) {
                return true;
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
