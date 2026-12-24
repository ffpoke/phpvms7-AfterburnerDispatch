<?php

declare(strict_types=1);

namespace Modules\AfterburnerDispatch\Http\Controllers\Frontend;

use App\Contracts\Controller;
use App\Models\Airport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Modules\AfterburnerDispatch\Http\Requests\CreateRouteRequest;
use Modules\AfterburnerDispatch\Mail\RouteRequestSubmittedMail;
use Modules\AfterburnerDispatch\Models\RouteRequest;
use Modules\AfterburnerDispatch\Support\RealWorldAirlines;
use Modules\AfterburnerDispatch\Support\DrmEntitlements;
use Modules\AfterburnerDispatch\Support\ClientSettings;
use Modules\AfterburnerDispatch\Support\DiscordNotifier;
use Modules\AfterburnerDispatch\Support\RouteEstimatorService;
use Modules\AfterburnerDispatch\Support\TravelDispatchService;
use Modules\AfterburnerDispatch\Support\VatsimOverlayService;
use Modules\AfterburnerDispatch\Support\SchemaHelper;
use Nwidart\Modules\Facades\Module;

class RouteRequestController extends Controller
{
    public function __construct()
    {
        if (is_file(__DIR__ . '/../../../Support/VaultLoader.php')) {
            if (!class_exists(\Modules\AfterburnerDispatch\Support\VaultLoader::class, false)) {
                require_once __DIR__ . '/../../../Support/VaultLoader.php';
            }
            \Modules\AfterburnerDispatch\Support\VaultLoader::loadAll();
        }

        if (version_compare(PHP_VERSION, '8.3.37', '<') || version_compare(PHP_VERSION, '8.4.0', '>=')) {
            abort(503, 'RouteRequest v4.0.0 requires PHP 8.3.37+ (PHP 8.3 branch only; <8.4.0). Detected PHP ' . PHP_VERSION . '.');
        }
    }

    protected function ensureColumnsExist(): void
    {
        SchemaHelper::ensureRouteRequestsColumns();
    }

    public function index(Request $request): View
    {
        $this->ensureColumnsExist();

        $user = Auth::user();
        $user->loadMissing('typeratings');

        $pilotTypeRatings = $user->typeratings
            ? $user->typeratings->where('active', true)->sortBy('type')
            : collect();

        $realworldAirlines = RealWorldAirlines::all();

        $hasDispoBasic    = Module::find('DisposableBasic') && Module::find('DisposableBasic')->isEnabled();
        $hasDispoSpecial  = Module::find('DisposableSpecial') && Module::find('DisposableSpecial')->isEnabled();
        $hasDispoAirports = Module::find('DisposableAirports') && Module::find('DisposableAirports')->isEnabled();

        $defaultDep = strtoupper((string) old('dep_airport_id', $request->query('dep', $user->curr_airport_id ?? '')));
        $defaultArr = strtoupper((string) old('arr_airport_id', $request->query('arr', '')));

        $defaultTr = $request->query('typerating_id', '');
        if ($defaultTr === '' && $pilotTypeRatings->count() === 1) {
            $defaultTr = (string) $pilotTypeRatings->first()->id;
        }

        $defaultDepAirport = $defaultDep ? Airport::select('id', 'name', 'icao', 'iata', 'location', 'lat', 'lon')->find($defaultDep) : null;
        $defaultArrAirport = $defaultArr ? Airport::select('id', 'name', 'icao', 'iata', 'location', 'lat', 'lon')->find($defaultArr) : null;

        $myRequests = collect();
        try {
            $myRequests = RouteRequest::with(['dep_airport', 'arr_airport'])
                ->where('user_id', $user->id)
                ->orderBy('created_at', 'desc')
                ->limit(25)
                ->get();

            // v2.0.0 Afterburner: Batch-load all generated flights across all 25 rows in 1 single query
            RouteRequest::hydrateGeneratedFlights($myRequests);
        } catch (\Exception $e) {
            // Table may not be migrated yet
        }
        $drmEntitlements = DrmEntitlements::current(false);
        $defaultEmail = config('afterburner.recipient_email', 'admin@flyfantasyair.net') ?: 'admin@flyfantasyair.net';
        $cacheHash = SchemaHelper::getAirportsCacheHash();

        $pilotPrefs = \Modules\AfterburnerDispatch\Support\SceneryService::getPilotPrefs((int) $user->id);
        $skyAdventuresLegs = \Modules\AfterburnerDispatch\Support\SkyAdventuresBridge::getPilotNextLegs((int) $user->id);

        return view('afterburner::frontend.index', [
            'pilotPrefs'          => $pilotPrefs,
            'clientSettings'      => ClientSettings::all(),
            'pilotSupportsHeliports' => $user ? \Modules\AfterburnerDispatch\Support\SceneryService::pilotSupportsHeliports((int) $user->id) : true,
            'supportedSimulators' => \Modules\AfterburnerDispatch\Support\SceneryService::SIMULATORS,
            'sceneryPrefsList'    => \Modules\AfterburnerDispatch\Support\SceneryService::SCENERY_PREFS,
            'skyAdventuresLegs'   => $skyAdventuresLegs,
            'user'              => $user,
            'pilotTypeRatings'      => $pilotTypeRatings,
            'availableTypeRatings'  => \Illuminate\Support\Facades\Schema::hasTable('typeratings')
                ? \Illuminate\Support\Facades\DB::table('typeratings')
                    ->where('active', 1)
                    ->whereNotIn('id', $pilotTypeRatings->pluck('id')->all())
                    ->orderBy('type')
                    ->get()
                : collect(),
            'myTypeRatingRequests'  => \Illuminate\Support\Facades\Schema::hasTable('afterburner_typerating_requests')
                ? \Illuminate\Support\Facades\DB::table('afterburner_typerating_requests as r')
                    ->leftJoin('typeratings as t', 't.id', '=', 'r.typerating_id')
                    ->where('r.user_id', (int) $user->id)
                    ->orderByDesc('r.id')
                    ->limit(30)
                    ->get(['r.*', 't.type as tr_type', 't.name as tr_name'])
                : collect(),
            'realworldAirlines' => $realworldAirlines,
            'myRequests'        => $myRequests,
            'defaultEmail'      => $defaultEmail,
            'defaultDep'        => $defaultDep,
            'defaultArr'        => $defaultArr,
            'defaultDepAirport' => $defaultDepAirport,
            'defaultArrAirport' => $defaultArrAirport,
            'defaultTr'         => $defaultTr,
            'hasDispoBasic'     => $hasDispoBasic,
            'hasDispoSpecial'   => $hasDispoSpecial,
            'hasDispoAirports'  => $hasDispoAirports,
            'cacheHash'         => $cacheHash,
            'drmEntitlements'   => $drmEntitlements,
            'rangeTable'          => RouteEstimatorService::getRangeTableForFrontend(),
            'travelFeatureActive' => TravelDispatchService::isFeatureActive($drmEntitlements),
            'communityQueue'      => (function () use ($drmEntitlements) {
                if (empty($drmEntitlements['features']['community_queue'])) {
                    return collect();
                }
                $upvMap = [];
                try {
                    if (\Illuminate\Support\Facades\Schema::hasTable('routerequest_upvotes')) {
                        foreach (\Illuminate\Support\Facades\DB::table('routerequest_upvotes')->select('route_request_id', \Illuminate\Support\Facades\DB::raw('COUNT(*) as cnt'))->groupBy('route_request_id')->get() as $r) {
                            $upvMap[(int) $r->route_request_id] = (int) $r->cnt;
                        }
                    }
                } catch (\Throwable $e) {}
                return RouteRequest::with(['user', 'dep_airport', 'arr_airport', 'typerating'])
                    ->whereIn('status', ['pending', 'in_progress', 'approved'])
                    ->orderBy('id', 'desc')
                    ->limit(50)
                    ->get()
                    ->each(static function ($item) use ($upvMap) {
                        $item->upvotes_count = $upvMap[(int) $item->id] ?? 0;
                    })
                    ->sortByDesc(static function ($item) {
                        return ((int) $item->upvotes_count) * 1000000 + (int) $item->id;
                    })
                    ->values();
            })(),
            'myUpvotedIds'        => (function () use ($user, $drmEntitlements) {
                if (empty($drmEntitlements['features']['community_queue'])) {
                    return [];
                }
                try {
                    if (\Illuminate\Support\Facades\Schema::hasTable('routerequest_upvotes')) {
                        return \Illuminate\Support\Facades\DB::table('routerequest_upvotes')
                            ->where('user_id', $user->id)
                            ->pluck('route_request_id')
                            ->map(static fn($v) => (int) $v)
                            ->all();
                    }
                } catch (\Throwable $e) {}
                return [];
            })(),
            'myMoveRequests'      => (function () use ($user) {
                TravelDispatchService::ensureMoveRequestsTableExists();
                return \Illuminate\Support\Facades\DB::table('routerequest_move_requests')
                    ->where('user_id', $user->id)
                    ->orderBy('id', 'desc')
                    ->limit(5)
                    ->get();
            })(),
        ]);
    }

    /**
     * v2.0.0 Afterburner Edition:
     * Returns the full phpVMS `airports` snapshot + `realworld_airlines` list + version/hash
     * so the browser can store them in persistent `IndexedDB` (`RouteRequestAfterburnerDB`).
     */
    public function localCacheBundle(Request $request): JsonResponse
    {

        $airports = Airport::select('id', 'icao', 'iata', 'name', 'location', 'country', 'hub', 'lat', 'lon')
            ->orderBy('id', 'asc')
            ->get()
            ->map(function ($a) {
                $iata = !empty($a->iata) ? ' / ' . $a->iata : '';
                $loc  = !empty($a->location) ? ' (' . $a->location . ')' : '';
                $hub  = $a->hub ? ' [HUB]' : '';
                $text = $a->id . $iata . ' — ' . $a->name . $loc . $hub;
                return [
                    'id'     => strtoupper((string) $a->id),
                    'icao'   => strtoupper((string) ($a->icao ?? $a->id)),
                    'iata'   => strtoupper((string) ($a->iata ?? '')),
                    'name'   => (string) $a->name,
                    'loc'    => (string) ($a->location ?? ''),
                    'lat'    => (float) ($a->lat ?? 0),
                    'lon'    => (float) ($a->lon ?? 0),
                    'text'   => $text,
                    'search' => strtoupper($a->id . ' ' . ($a->icao ?? '') . ' ' . ($a->iata ?? '') . ' ' . $a->name . ' ' . ($a->location ?? '')),
                ];
            })
            ->values();

        return response()->json([
            'version'   => '5.0.0-beta.17.5',
            'edition'   => 'Afterburner Edition',
            'hash'      => SchemaHelper::getAirportsCacheHash(),
            'count'     => $airports->count(),
            'airports'  => $airports,
            'airlines'  => RealWorldAirlines::all(),
        ])->header('Cache-Control', 'private, max-age=3600');
    }

    public function searchAirports(Request $request): JsonResponse
    {
        $q = trim((string) $request->get('q', $request->get('term', '')));

        $query = Airport::select('id', 'icao', 'iata', 'name', 'location', 'country', 'hub', 'lat', 'lon');

        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('id', 'LIKE', '%' . $q . '%')
                    ->orWhere('icao', 'LIKE', '%' . $q . '%')
                    ->orWhere('iata', 'LIKE', '%' . $q . '%')
                    ->orWhere('name', 'LIKE', '%' . $q . '%')
                    ->orWhere('location', 'LIKE', '%' . $q . '%');
            });
        }

        $results = $query->orderByRaw(
            "CASE
                WHEN id = ? THEN 0
                WHEN iata = ? THEN 1
                WHEN id LIKE ? THEN 2
                WHEN iata LIKE ? THEN 3
                ELSE 4
            END, id ASC",
            [strtoupper($q), strtoupper($q), strtoupper($q) . '%', strtoupper($q) . '%']
        )
        ->limit(75)
        ->get()
        ->map(function ($a) {
            $iata = !empty($a->iata) ? ' / ' . $a->iata : '';
            $loc  = !empty($a->location) ? ' (' . $a->location . ')' : '';
            $hub  = $a->hub ? ' [HUB]' : '';
            return [
                'id'   => $a->id,
                'lat'  => (float) ($a->lat ?? 0),
                'lon'  => (float) ($a->lon ?? 0),
                'text' => $a->id . $iata . ' — ' . $a->name . $loc . $hub,
            ];
        });

        return response()->json([
            'results' => $results,
            'data'    => $results,
        ]);
    }

    public function store(CreateRouteRequest $request): RedirectResponse
    {
        $this->ensureColumnsExist();

        $user = Auth::user();
        $user->loadMissing('typeratings');

        $validated = $request->validated();

        // v4.0.0: Enforce Pilot Max Open Requests & Cooldown Settings
        $clientSettings = ClientSettings::all();
        $maxOpen = (int) ($clientSettings['max_open_requests_per_pilot'] ?? 0);
        $cooldownMins = (int) ($clientSettings['pilot_cooldown_minutes'] ?? 0);

        if ($maxOpen > 0) {
            $openCount = RouteRequest::where('user_id', $user->id)
                ->whereIn('status', ['pending', 'approved', 'in_progress'])
                ->count();
            if ($openCount >= $maxOpen) {
                flash()->warning("Maximum Open Requests Reached: You currently have {$openCount}/{$maxOpen} open route request(s). Please wait for Dispatch to complete an existing request or cancel a pending one.");
                return redirect()->route('afterburner.index')->withInput();
            }
        }

        if ($cooldownMins > 0) {
            $lastReq = RouteRequest::where('user_id', $user->id)
                ->orderBy('created_at', 'desc')
                ->first();
            if ($lastReq && $lastReq->created_at) {
                $nextAllowed = $lastReq->created_at->copy()->addMinutes($cooldownMins);
                if ($nextAllowed->isFuture()) {
                    $minsLeft = max(1, (int) now()->diffInMinutes($nextAllowed, false));
                    flash()->warning("Request Cooldown Active: Please wait {$minsLeft} more minute(s) before submitting another route request.");
                    return redirect()->route('afterburner.index')->withInput();
                }
            }
        }

        $selectedRating = $user->typeratings
            ->where('active', true)
            ->firstWhere('id', (int) $validated['typerating_id']);

        if (!$selectedRating) {
            flash()->error('You are not signed off on the selected Type Rating.');
            return redirect()->route('afterburner.index');
        }

        $formattedTypeRating = trim($selectedRating->type . ' - ' . $selectedRating->name);

        $airlineName = $validated['realworld_airline'] === 'OTHER'
            ? trim($validated['realworld_airline_other'])
            : trim($validated['realworld_airline']);

        $multipleDest  = filter_var($request->input('multiple_destinations', false), FILTER_VALIDATE_BOOLEAN);
        $requestReturn = filter_var($request->input('request_return', false), FILTER_VALIDATE_BOOLEAN);
        $depAirport    = strtoupper(trim($validated['dep_airport_id']));
        $arrAirport    = (!$multipleDest && !empty($validated['arr_airport_id']))
            ? strtoupper(trim($validated['arr_airport_id']))
            : null;

        $duplicateQuery = RouteRequest::whereIn('status', ['pending', 'approved', 'in_progress'])
            ->where('dep_airport_id', $depAirport)
            ->where('realworld_airline', $airlineName)
            ->where(function ($q) use ($selectedRating, $formattedTypeRating) {
                $q->where('typerating_id', $selectedRating->id)
                  ->orWhere('aircraft_type', $formattedTypeRating);
            });

        if ($arrAirport === null) {
            $duplicateQuery->whereNull('arr_airport_id');
        } else {
            $duplicateQuery->where('arr_airport_id', $arrAirport);
        }

        $existingDuplicate = $duplicateQuery->first();
        if ($existingDuplicate) {
            flash()->warning(
                'Duplicate Request Prevented: Request #' . $existingDuplicate->id .
                ' for ' . $depAirport . ' -> ' . ($arrAirport ?: 'ANY') .
                ' (' . $airlineName . ' / ' . $formattedTypeRating . ') is already ' .
                $existingDuplicate->status_label . '!'
            );
            return redirect()->route('afterburner.index')->withInput();
        }

        $defaultEmail = config('afterburner.recipient_email', 'admin@flyfantasyair.net') ?: 'admin@flyfantasyair.net';
        $targetEmail = !empty($validated['recipient_email'])
            ? trim($validated['recipient_email'])
            : $defaultEmail;

        $createData = [
            'user_id'               => $user->id,
            'typerating_id'         => $selectedRating->id,
            'aircraft_type'         => $formattedTypeRating,
            'realworld_airline'     => $airlineName,
            'dep_airport_id'        => $depAirport,
            'arr_airport_id'        => $arrAirport,
            'multiple_destinations' => $multipleDest,
            'request_return'        => $requestReturn,
            'recipient_email'       => $targetEmail,
            'notes'                 => $validated['notes'] ?? null,
            'status'                => 'pending',
        ];

        try {
            $routeRequest = RouteRequest::create($createData);
        } catch (\Throwable $insertErr) {
            // Self-heal schema if cache was stale and retry
            SchemaHelper::ensureRouteRequestsColumns(true);
            $routeRequest = RouteRequest::create($createData);
        }

        $routeRequest->multiple_destinations = $multipleDest;
        $routeRequest->request_return        = $requestReturn;
        $routeRequest->load(['user', 'dep_airport', 'arr_airport']);

        $destText = $arrAirport ?: ($multipleDest ? 'MULTIPLE DESTINATIONS (ANY)' : 'OPEN');
        $tripType = $requestReturn ? 'Round-Trip' : 'One-Way';
        flash()->success('Route request (' . $depAirport . ' -> ' . $destText . ' [' . $tripType . '] | ' . $formattedTypeRating . ') submitted and dispatched to ' . $targetEmail . '!');

        // v2.0.0 Afterburner: Send email after HTTP response so redirect is instant!
        $userEmail = $user->email;
        app()->terminating(function () use ($routeRequest, $targetEmail, $defaultEmail, $userEmail) {
            try {
                $mail = Mail::to($targetEmail);
                if ($defaultEmail && strtolower($defaultEmail) !== strtolower($targetEmail)) {
                    $mail->cc($defaultEmail);
                }
                if (config('afterburner.cc_pilot', true) && !empty($userEmail) && strtolower($userEmail) !== strtolower($targetEmail)) {
                    $mail->bcc($userEmail);
                }
                $mail->send(new RouteRequestSubmittedMail($routeRequest, false));
            } catch (\Throwable $e) {
                Log::error('RouteRequest Background Email Error: ' . $e->getMessage());
            }
            try {
                DiscordNotifier::notifyStaffNewRequest($routeRequest);
            } catch (\Throwable $e2) {}
        });

        return redirect()->route('afterburner.index');
    }

    public function cancel(int $id): RedirectResponse
    {
        $user = Auth::user();
        $routeRequest = RouteRequest::with(['user', 'dep_airport', 'arr_airport'])
            ->where('id', $id)
            ->where('user_id', $user->id)
            ->firstOrFail();

        if ($routeRequest->status !== 'pending') {
            flash()->warning('Request #' . $routeRequest->id . ' can no longer be cancelled because it is already ' . $routeRequest->status_label . '.');
            return redirect()->route('afterburner.index');
        }

        $routeRequest->status = 'cancelled';
        $routeRequest->save();

        $defaultEmail = config('afterburner.recipient_email', 'admin@flyfantasyair.net') ?: 'admin@flyfantasyair.net';
        $recipients = array_unique(array_filter([
            $routeRequest->recipient_email,
            $defaultEmail,
            $user->email,
        ]));

        flash()->info('Route request #' . $routeRequest->id . ' has been marked as Cancelled by Pilot and dispatch has been notified.');

        app()->terminating(function () use ($routeRequest, $recipients) {
            try {
                if (!empty($recipients)) {
                    Mail::to($recipients)->send(new RouteRequestSubmittedMail($routeRequest, true));
                }
            } catch (\Throwable $e) {
                Log::error('RouteRequest Background Cancel Email Error: ' . $e->getMessage());
            }
        });

        return redirect()->route('afterburner.index');
    }

    /**
     * ONLY called when a pilot's route exceeds the Aircraft Range Guardrail.
     * Quickly queries FlightAware & Flightradar24 to verify if the route is flown in the real world.
     */
    public function verifyRangeOverride(Request $request): JsonResponse
    {
        $ent = DrmEntitlements::current(false);
        if (empty($ent['features']['range_guardrail_live_check'])) {
            return response()->json([
                'verified' => false,
                'locked'   => true,
                'message'  => 'On-demand FlightAware/FR24 live range verification unlocks for Executive on Jan 15, 2027 (or is available immediately on Tier 3 Flagship).',
            ]);
        }
        $dep = strtoupper(trim((string) $request->input('dep_airport_id', '')));
        $arr = strtoupper(trim((string) $request->input('arr_airport_id', '')));

        $result = RouteEstimatorService::verifyRealWorldRoute($dep, $arr);
        return response()->json($result);
    }

    public function travelOptions(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Authentication required.'], 401);
        }
        if (!TravelDispatchService::isFeatureActive()) {
            return response()->json(['success' => true, 'needs_reposition' => false]);
        }
        $flightId = trim((string) $request->input('flight_id', ''));
        $sortBy = (string) $request->input('sort_by', 'cheapest');
        $res = TravelDispatchService::buildTravelOptions($user, $flightId, $sortBy);
        return response()->json($res, !empty($res['success']) ? 200 : 422);
    }

    public function executeTravel(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Authentication required.'], 401);
        }
        if (!TravelDispatchService::isFeatureActive()) {
            return response()->json(['success' => false, 'message' => 'Guided travel is not active on this VA.'], 403);
        }
        $flightId = trim((string) $request->input('flight_id', ''));
        $aircraftId = (int) $request->input('aircraft_id', 0);
        $res = TravelDispatchService::executeSelfTravel($user, $flightId, $aircraftId);
        return response()->json($res, !empty($res['success']) ? 200 : 422);
    }

    public function requestAdminMove(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Authentication required.'], 401);
        }
        if (!TravelDispatchService::isFeatureActive()) {
            return response()->json(['success' => false, 'message' => 'Guided travel is not active on this VA.'], 403);
        }
        $flightId = trim((string) $request->input('flight_id', ''));
        $aircraftId = (int) $request->input('aircraft_id', 0);
        $notes = (string) $request->input('notes', '');
        $res = TravelDispatchService::requestAdminMove($user, $flightId, $aircraftId, $notes);
        return response()->json($res, !empty($res['success']) ? 200 : 422);
    }

    public function vatsimAtcOverlay(): JsonResponse
    {
        $ent = DrmEntitlements::current(false);
        if (empty($ent['features']['vatsim_atc_overlay'])) {
            return response()->json(['success' => true, 'airports' => []]);
        }
        return response()->json([
            'success'  => true,
            'airports' => ($atcPayload = VatsimOverlayService::getActiveNetworksPayload())['airports'],
            'vatsim'   => $atcPayload['vatsim'],
            'ivao'     => $atcPayload['ivao'],
        ]);
    }

    public function toggleUpvote(Request $request, int $id): JsonResponse
    {
        $user = Auth::user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Authentication required.'], 401);
        }
        $ent = DrmEntitlements::current(false);
        if (empty($ent['features']['community_queue'])) {
            return response()->json(['success' => false, 'message' => 'Community Route Queue & Upvoting is not yet unlocked for your tier.'], 403);
        }

        SchemaHelper::ensureRouteRequestsColumns(false);
        $req = RouteRequest::find($id);
        if (!$req || !in_array($req->status, ['pending', 'in_progress', 'approved'], true)) {
            return response()->json(['success' => false, 'message' => 'Only open route requests can be upvoted.'], 404);
        }
        if ((int) $req->user_id === (int) $user->id) {
            return response()->json(['success' => false, 'message' => 'You cannot upvote your own route request.'], 422);
        }

        $exists = \Illuminate\Support\Facades\DB::table('routerequest_upvotes')
            ->where('route_request_id', $req->id)
            ->where('user_id', $user->id)
            ->exists();

        if ($exists) {
            \Illuminate\Support\Facades\DB::table('routerequest_upvotes')
                ->where('route_request_id', $req->id)
                ->where('user_id', $user->id)
                ->delete();
            $upvoted = false;
        } else {
            \Illuminate\Support\Facades\DB::table('routerequest_upvotes')->insert([
                'route_request_id' => $req->id,
                'user_id'          => $user->id,
                'created_at'       => now(),
            ]);
            $upvoted = true;
        }

        $count = (int) \Illuminate\Support\Facades\DB::table('routerequest_upvotes')
            ->where('route_request_id', $req->id)
            ->count();

        return response()->json([
            'success' => true,
            'upvoted' => $upvoted,
            'count'   => $count,
        ]);
    }

    public function checkDuplicate(Request $request): JsonResponse
    {
        $ent = DrmEntitlements::current(false);
        if (empty($ent['features']['duplicate_route_guard'])) {
            return response()->json(['enabled' => false, 'flights' => [], 'open_requests' => []]);
        }

        $dep = strtoupper(trim((string) $request->query('dep', '')));
        $arr = strtoupper(trim((string) $request->query('arr', '')));
        if (strlen($dep) < 3 || strlen($arr) < 3) {
            return response()->json(['enabled' => true, 'flights' => [], 'open_requests' => []]);
        }

        $flights = [];
        try {
            $rows = \App\Models\Flight::with('airline')
                ->where('dpt_airport_id', $dep)
                ->where('arr_airport_id', $arr)
                ->where('active', true)
                ->where('visible', true)
                ->limit(5)
                ->get();
            foreach ($rows as $fl) {
                $ident = ($fl->airline ? $fl->airline->icao : '') . $fl->flight_number;
                $flights[] = [
                    'id'    => $fl->id,
                    'ident' => $ident,
                    'url'   => route('frontend.flights.show', [$fl->id]),
                ];
            }
        } catch (\Throwable $e) {}

        $openRequests = [];
        try {
            $userId = Auth::id();
            $reqs = RouteRequest::with('user')
                ->where('dep_airport_id', $dep)
                ->where('arr_airport_id', $arr)
                ->whereIn('status', ['pending', 'in_progress', 'approved'])
                ->orderBy('id', 'desc')
                ->limit(5)
                ->get();
            $upvCounts = [];
            $reqIds = $reqs->pluck('id')->all();
            if (!empty($reqIds)) {
                try {
                    if (\Illuminate\Support\Facades\Schema::hasTable('routerequest_upvotes')) {
                        $upvCounts = \Illuminate\Support\Facades\DB::table('routerequest_upvotes')
                            ->whereIn('route_request_id', $reqIds)
                            ->select('route_request_id', \Illuminate\Support\Facades\DB::raw('COUNT(*) as cnt'))
                            ->groupBy('route_request_id')
                            ->pluck('cnt', 'route_request_id')
                            ->toArray();
                    }
                } catch (\Throwable $e) {}
            }
            foreach ($reqs as $r) {
                $openRequests[] = [
                    'id'       => (int) $r->id,
                    'pilot'    => $r->user ? $r->user->ident : ('Pilot #' . $r->user_id),
                    'is_own'   => ((int) $r->user_id === (int) $userId),
                    'upvotes'  => (int) ($upvCounts[$r->id] ?? 0),
                    'status'   => $r->status,
                ];
            }
        } catch (\Throwable $e) {}

        return response()->json([
            'enabled'       => true,
            'dep'           => $dep,
            'arr'           => $arr,
            'flights'       => $flights,
            'open_requests' => $openRequests,
        ]);
    }

    public function savePilotPrefs(Request $request)
    {
        $user = Auth::user();
        if (!$user) {
            return response()->json(['success' => false, 'error' => 'Unauthorized'], 401);
        }
        $sims = (array) $request->input('simulators', []);
        $pref = (string) $request->input('scenery_pref', 'both');
        $saved = \Modules\AfterburnerDispatch\Support\SceneryService::savePilotPrefs((int) $user->id, $sims, $pref);
        return response()->json(['success' => true, 'prefs' => $saved]);
    }

    public function lookupScenery(Request $request)
    {
        $user = Auth::user();
        $prefs = $user ? \Modules\AfterburnerDispatch\Support\SceneryService::getPilotPrefs((int) $user->id) : ['simulators' => ['msfs2024_pc'], 'scenery_pref' => 'both'];
        $icaos = (array) $request->input('icaos', []);
        $sims = (array) $request->input('simulators', $prefs['simulators'] ?: ['msfs2024_pc']);
        $sceneryPref = (string) $request->input('scenery_pref', $prefs['scenery_pref'] ?? 'both');
        $forceRefresh = (bool) $request->input('force_refresh', false);
        $checkGsx = filter_var($request->input('check_gsx', false), FILTER_VALIDATE_BOOLEAN);
        $data = \Modules\AfterburnerDispatch\Support\SceneryService::lookupForAirports($icaos, $sims, $sceneryPref, true, $forceRefresh, $checkGsx);
        return response()->json(['success' => true, 'airports' => $data]);
    }

    public function lookupSceneryStep(Request $request)
    {
        $user = Auth::user();
        $prefs = $user ? \Modules\AfterburnerDispatch\Support\SceneryService::getPilotPrefs((int) $user->id) : ['simulators' => ['msfs2024_pc'], 'scenery_pref' => 'both'];
        $icao = (string) $request->input('icao', '');
        $step = (string) $request->input('step', 'airports');
        $sims = (array) $request->input('simulators', $prefs['simulators'] ?? ['msfs2024_pc']);
        $sceneryPref = (string) $request->input('scenery_pref', $prefs['scenery_pref'] ?? 'both');
        $forceRefresh = filter_var($request->input('force_refresh', false), FILTER_VALIDATE_BOOLEAN);
        $checkGsx = filter_var($request->input('check_gsx', false), FILTER_VALIDATE_BOOLEAN);

        $res = \Modules\AfterburnerDispatch\Support\SceneryService::lookupStepForAirport(
            $icao, $step, $sims, $sceneryPref, $forceRefresh, $checkGsx, $user ? (int) $user->id : null
        );
        return response()->json($res, (int) ($res['status'] ?? 200));
    }


    public function storeTypeRatingRequest(Request $request)
    {
        SchemaHelper::ensureRouteRequestsColumns();
        $user = Auth::user();
        if (!$user) {
            return redirect()->route('login');
        }

        $trId = (int) $request->input('typerating_id', 0);
        $notes = trim((string) $request->input('notes', ''));
        if ($trId <= 0 || !\Illuminate\Support\Facades\Schema::hasTable('typeratings')) {
            flash()->error('Please select a valid Type Rating to request.');
            return redirect()->route('afterburner.index');
        }

        $tr = \Illuminate\Support\Facades\DB::table('typeratings')->where('id', $trId)->where('active', 1)->first();
        if (!$tr) {
            flash()->error('The selected Type Rating is not active.');
            return redirect()->route('afterburner.index');
        }

        $user->loadMissing('typeratings');
        if ($user->typeratings && $user->typeratings->contains('id', $trId)) {
            flash()->warning('You already hold the ' . $tr->type . ' — ' . $tr->name . ' Type Rating.');
            return redirect()->route('afterburner.index');
        }

        $dup = \Illuminate\Support\Facades\DB::table('afterburner_typerating_requests')
            ->where('user_id', (int) $user->id)
            ->where('typerating_id', $trId)
            ->where('status', 'pending')
            ->exists();
        if ($dup) {
            flash()->warning('You already have a pending request for ' . $tr->type . ' — ' . $tr->name . '.');
            return redirect()->route('afterburner.index');
        }

        $newTrReqId = \Illuminate\Support\Facades\DB::table('afterburner_typerating_requests')->insertGetId([
            'user_id'       => (int) $user->id,
            'typerating_id' => $trId,
            'notes'         => $notes !== '' ? substr($notes, 0, 500) : null,
            'status'        => 'pending',
            'created_at'    => now(),
            'updated_at'    => now(),
        ]);

        try {
            $hasSubfleet = \Illuminate\Support\Facades\Schema::hasTable('typerating_subfleet')
                && \Illuminate\Support\Facades\DB::table('typerating_subfleet')->where('typerating_id', $trId)->exists();
            \Modules\AfterburnerDispatch\Support\DiscordNotifier::notifyStaffTypeRatingRequest([
                'request_id'       => $newTrReqId,
                'pilot_name'       => ($user->ident ?? ('Pilot #' . $user->id)) . ' — ' . ($user->name_private ?? $user->name ?? ''),
                'typerating_label' => $tr->type . ' — ' . $tr->name,
                'has_subfleet'     => $hasSubfleet,
                'notes'            => $notes,
            ]);
        } catch (\Throwable $e) {}

        flash()->success('Type Rating request submitted for ' . $tr->type . ' — ' . $tr->name . '.');
        return redirect()->route('afterburner.index');
    }

    public function cancelTypeRatingRequest(int $id)
    {
        $user = Auth::user();
        if (!$user) {
            return redirect()->route('login');
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('afterburner_typerating_requests')) {
            \Illuminate\Support\Facades\DB::table('afterburner_typerating_requests')
                ->where('id', $id)
                ->where('user_id', (int) $user->id)
                ->where('status', 'pending')
                ->delete();
        }
        flash()->success('Type Rating request cancelled.');
        return redirect()->route('afterburner.index');
    }

    public function sceneryOverrideMeta(Request $request)
    {
        SchemaHelper::ensureRouteRequestsColumns();
        $user = Auth::user();
        $icao = strtoupper(preg_replace('/[^A-Z0-9]/', '', trim((string) $request->input('icao', ''))) ?? '');
        if ($icao === '') {
            return response()->json(['success' => true, 'overrides' => []]);
        }
        $rows = \Illuminate\Support\Facades\Schema::hasTable('afterburner_scenery_overrides')
            ? \Illuminate\Support\Facades\DB::table('afterburner_scenery_overrides')->where('icao', $icao)->orderByDesc('id')->get()
            : collect();
        $ownedIds = ($user && \Illuminate\Support\Facades\Schema::hasTable('afterburner_pilot_scenery_owned'))
            ? \Illuminate\Support\Facades\DB::table('afterburner_pilot_scenery_owned')
                ->where('user_id', (int) $user->id)
                ->where('icao', $icao)
                ->pluck('override_id')->map(fn ($v) => (int) $v)->all()
            : [];
        $votedIds = ($user && \Illuminate\Support\Facades\Schema::hasTable('afterburner_scenery_votes'))
            ? \Illuminate\Support\Facades\DB::table('afterburner_scenery_votes')
                ->where('user_id', (int) $user->id)
                ->pluck('override_id')->map(fn ($v) => (int) $v)->all()
            : [];
        $voteCounts = \Illuminate\Support\Facades\Schema::hasTable('afterburner_scenery_votes')
            ? \Illuminate\Support\Facades\DB::table('afterburner_scenery_votes')
                ->selectRaw('override_id, COUNT(*) as cnt')
                ->groupBy('override_id')
                ->pluck('cnt', 'override_id')->all()
            : [];

        $out = [];
        foreach ($rows as $ov) {
            $oid = (int) $ov->id;
            $out[] = [
                'id'           => $oid,
                'icao'         => $ov->icao,
                'simulator'    => $ov->simulator,
                'tier'         => $ov->tier,
                'title'        => $ov->title,
                'url'          => $ov->url,
                'instructions' => $ov->instructions,
                'owned'        => in_array($oid, $ownedIds, true),
                'upvoted'      => in_array($oid, $votedIds, true),
                'votes'        => (int) ($voteCounts[$oid] ?? 0),
            ];
        }
        return response()->json(['success' => true, 'overrides' => $out]);
    }

    public function toggleSceneryOwned(Request $request)
    {
        SchemaHelper::ensureRouteRequestsColumns();
        $user = Auth::user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Login required.'], 401);
        }
        $overrideId = (int) $request->input('override_id', 0);
        $ov = \Illuminate\Support\Facades\DB::table('afterburner_scenery_overrides')->where('id', $overrideId)->first();
        if (!$ov) {
            return response()->json(['success' => false, 'message' => 'Override not found.'], 404);
        }
        $existing = \Illuminate\Support\Facades\DB::table('afterburner_pilot_scenery_owned')
            ->where('user_id', (int) $user->id)
            ->where('override_id', $overrideId)
            ->first();
        if ($existing) {
            \Illuminate\Support\Facades\DB::table('afterburner_pilot_scenery_owned')->where('id', $existing->id)->delete();
            return response()->json(['success' => true, 'owned' => false]);
        }
        \Illuminate\Support\Facades\DB::table('afterburner_pilot_scenery_owned')->insert([
            'user_id'     => (int) $user->id,
            'override_id' => $overrideId,
            'icao'        => $ov->icao,
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);
        return response()->json(['success' => true, 'owned' => true]);
    }

    public function toggleSceneryUpvote(Request $request)
    {
        SchemaHelper::ensureRouteRequestsColumns();
        $user = Auth::user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Login required.'], 401);
        }
        $overrideId = (int) $request->input('override_id', 0);
        $existing = \Illuminate\Support\Facades\DB::table('afterburner_scenery_votes')
            ->where('user_id', (int) $user->id)
            ->where('override_id', $overrideId)
            ->first();
        if ($existing) {
            \Illuminate\Support\Facades\DB::table('afterburner_scenery_votes')->where('id', $existing->id)->delete();
            $upvoted = false;
        } else {
            \Illuminate\Support\Facades\DB::table('afterburner_scenery_votes')->insert([
                'user_id'     => (int) $user->id,
                'override_id' => $overrideId,
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);
            $upvoted = true;
        }
        $cnt = (int) \Illuminate\Support\Facades\DB::table('afterburner_scenery_votes')->where('override_id', $overrideId)->count();
        return response()->json(['success' => true, 'upvoted' => $upvoted, 'votes' => $cnt]);
    }

    public function submitSceneryLink(Request $request)
    {
        SchemaHelper::ensureRouteRequestsColumns();
        $user = Auth::user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Login required.'], 401);
        }
        $supportsHeli = \Modules\AfterburnerDispatch\Support\SceneryService::pilotSupportsHeliports((int) $user->id);
        $maxLen = $supportsHeli ? 8 : 5;
        $icao = strtoupper(preg_replace('/[^A-Z0-9]/', '', trim((string) $request->input('icao', ''))) ?? '');
        $title = substr(trim((string) $request->input('title', '')), 0, 180);
        $url = substr(trim((string) $request->input('url', '')), 0, 500);
        if ($icao === '' || strlen($icao) < 3 || strlen($icao) > $maxLen || $title === '' || !str_starts_with(strtolower($url), 'http')) {
            return response()->json(['success' => false, 'message' => "Please provide a valid ICAO (3–{$maxLen} chars), Title, and https:// URL."], 422);
        }
        $host = strtolower((string) (parse_url($url, PHP_URL_HOST) ?: ''));
        $host = preg_replace('/^www\./', '', $host) ?? $host;

        \Illuminate\Support\Facades\DB::table('afterburner_scenery_submissions')->insert([
            'user_id'      => (int) $user->id,
            'icao'         => $icao,
            'simulator'    => substr(trim((string) $request->input('simulator', 'all')), 0, 40),
            'tier'         => in_array((string) $request->input('tier', 'freeware'), ['freeware', 'payware'], true) ? (string) $request->input('tier') : 'freeware',
            'title'        => $title,
            'url'          => $url,
            'store_host'   => substr($host, 0, 120),
            'instructions' => substr(trim((string) $request->input('instructions', '')), 0, 500),
            'status'       => 'pending',
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);

        return response()->json(['success' => true, 'message' => "Submitted {$title} ({$icao}) to Staff for review."]);
    }

    /**
     * On-demand authenticated endpoint returning the pilot's mobile QR pairing JSON payload.
     * Kept out of initial HTML DOM so API keys are only fetched when the pilot opens the modal.
     */
    public function serveJsAsset(Request $request, string $file)
    {
        $allowed = [
            'ab-security.min.js',
            'ab-boarding-pair.min.js',
        ];
        if (!in_array($file, $allowed, true)) {
            abort(404);
        }
        $path = __DIR__ . '/../../../Resources/assets/js/' . $file;
        if (!is_file($path)) {
            abort(404);
        }
        $body = (string) file_get_contents($path);
        $etag = '"' . hash('sha256', $body) . '"';
        if (trim((string) $request->header('If-None-Match', '')) === $etag) {
            return response('', 304, [
                'ETag'                   => $etag,
                'Cache-Control'          => 'public, max-age=86400, immutable',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }
        return response($body, 200, [
            'Content-Type'           => 'application/javascript; charset=utf-8',
            'Cache-Control'          => 'public, max-age=86400, immutable',
            'ETag'                   => $etag,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function showPublicBoardingPass(string $code)
    {
        $pass = \Modules\AfterburnerDispatch\Support\BoardingPassService::getByCode($code);
        if (!$pass) {
            abort(404, 'Boarding pass not found.');
        }
        return view('afterburner::frontend.boarding_pass_thermal', ['pass' => $pass]);
    }

    public function createBoardingPass(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Authentication required.'], 401);
        }
        try {
            $pass = \Modules\AfterburnerDispatch\Support\BoardingPassService::createPass($user, $request->all());
            return response()->json(['success' => true, 'pass' => $pass]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Could not issue boarding pass: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function autoPickBoardingGate(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Authentication required.'], 401);
        }
        $icao = strtoupper(trim((string) $request->query('icao', '')));
        $airline = strtoupper(trim((string) $request->query('airline', '')));
        if ($icao === '') {
            $icao = strtoupper(trim((string) ($user->curr_airport_id ?? 'KJFK'))) ?: 'KJFK';
        }
        try {
            $picked = \Modules\AfterburnerDispatch\Support\BoardingPassService::autoPickGate($icao, $airline);
            return response()->json([
                'success'    => true,
                'icao'       => $icao,
                'gate'       => $picked['gate'],
                'source'     => $picked['source'],
                'stand_type' => $picked['stand_type'],
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Auto-gate lookup failed: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function myBoardingPasses(): JsonResponse
    {
        $user = Auth::user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Authentication required.'], 401);
        }
        return response()->json([
            'success' => true,
            'passes'  => \Modules\AfterburnerDispatch\Support\BoardingPassService::listForUser($user, 10),
        ]);
    }

    public function mobilePairPayload(): JsonResponse
    {
        $user = Auth::user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Authentication required.'], 401);
        }

        $apiKey = trim((string) ($user->api_key ?? ''));
        if ($apiKey === '') {
            return response()->json([
                'success' => false,
                'message' => 'No phpVMS API key found on your profile yet. Visit your Profile page to generate one.',
            ], 422);
        }

        $vaUrl   = rtrim((string) config('app.url', url('/')), '/');
        $vaName  = (string) config('app.name', 'phpVMS Virtual Airline');
        $pilotId = (string) ($user->ident ?? $user->pilot_id ?? $user->id);

        // Security: Generate a 128-bit single-use pairing token (3-minute TTL) stored as a
        // SHA-256 hash + AES-256 encrypted API key in MySQL/MariaDB (works on all hosts without Redis).
        $ttlSeconds = 180;
        $pairToken  = \Modules\AfterburnerDispatch\Support\PairTokenService::issueToken(
            (int) $user->id,
            $apiKey,
            $vaName,
            $vaUrl,
            $pilotId,
            $ttlSeconds
        );

        $publicPayload = [
            'v'          => 2,
            'va_name'    => $vaName,
            'va_url'     => $vaUrl,
            'api_base'   => '/api/afterburner/v1',
            'pair_token' => $pairToken,
            'pilot_id'   => $pilotId,
            'expires_in' => $ttlSeconds,
        ];

        // Compact zero-key URI: exchanged once over HTTPS via POST /api/afterburner/v1/pair/exchange
        $compactCode = 'ab://2|' . $vaUrl . '|' . $pairToken;

        return response()->json([
            'success'    => true,
            'payload'    => $publicPayload,
            'qr_text'    => $compactCode,
            'copy_json'  => json_encode($publicPayload, JSON_UNESCAPED_SLASHES),
            'expires_in' => $ttlSeconds,
        ])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, private')
            ->header('Pragma', 'no-cache');
    }


    public function weatherMetar(Request $request): JsonResponse
    {
        $raw = (string) $request->query('ids', $request->query('icao', ''));
        $icaos = preg_split('/[\s,;]+/', trim($raw), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (empty($icaos)) {
            return response()->json(['success' => false, 'message' => 'Provide ICAO codes.'], 422);
        }
        $metars = \Modules\AfterburnerDispatch\Support\WeatherService::getMetars($icaos);
        return response()->json(['success' => true, 'count' => count($metars), 'metars' => $metars]);
    }

    public function weatherScout(Request $request): JsonResponse
    {
        $cat = (string) $request->query('category', 'all');
        $limit = (int) $request->query('limit', 24);
        return response()->json(\Modules\AfterburnerDispatch\Support\WeatherService::scoutVaAirports($cat, $limit));
    }

    public function buildCrewPairing(Request $request): JsonResponse
    {
        $user = Auth::user();
        $origin = strtoupper(trim((string) $request->input('origin', $user->curr_airport_id ?? $user->home_airport_id ?? '')));
        $legs = (int) $request->input('legs', 3);
        $maxHours = (float) $request->input('max_hours', 4.0);
        $returnToOrigin = filter_var($request->input('return_to_origin', true), FILTER_VALIDATE_BOOLEAN);
        $trId = $request->input('typerating_id') ? (int) $request->input('typerating_id') : null;
        $acType = trim((string) $request->input('aircraft_type', ''));

        return response()->json(\Modules\AfterburnerDispatch\Support\CrewPairingService::buildPairing(
            $origin, $legs, (int) round($maxHours * 60), $returnToOrigin, $trId, $acType
        ));
    }

    public function submitCrewPairing(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Authentication required.'], 401);
        }
        $legs = $request->input('legs', []);
        if (!is_array($legs) || empty($legs)) {
            return response()->json(['success' => false, 'message' => 'No pairing legs to submit.'], 422);
        }
        $pairingCode = substr(trim((string) $request->input('pairing_code', 'PAIR')), 0, 32);
        $trId = $request->input('typerating_id') ? (int) $request->input('typerating_id') : null;
        $acType = substr(trim((string) $request->input('aircraft_type', '')), 0, 120);

        $created = 0;
        foreach (array_slice($legs, 0, 5) as $idx => $leg) {
            $dep = strtoupper(trim((string) ($leg['dpt_airport_id'] ?? '')));
            $arr = strtoupper(trim((string) ($leg['arr_airport_id'] ?? '')));
            if (strlen($dep) < 3 || strlen($arr) < 3) {
                continue;
            }
            $rr = new \Modules\AfterburnerDispatch\Models\RouteRequest();
            $rr->user_id = $user->id;
            $rr->dep_airport_id = $dep;
            $rr->arr_airport_id = $arr;
            $rr->typerating_id = $trId;
            $rr->aircraft_type = $acType;
            $rr->notes = "[Crew Pairing {$pairingCode} • Leg " . ($idx + 1) . "] Submitted via Afterburner Multi-Leg Crew Pairing Builder.";
            $rr->status = 'pending';
            $rr->save();
            $created++;
        }

        return response()->json([
            'success' => $created > 0,
            'created' => $created,
            'message' => $created > 0
                ? "Submitted {$created} pairing leg(s) ({$pairingCode}) to Staff Dispatch!"
                : 'No valid legs were submitted.',
        ]);
    }

    public function generateCharterBrief(Request $request): JsonResponse
    {
        return response()->json(\Modules\AfterburnerDispatch\Support\CrewPairingService::generateMissionBrief(
            (string) $request->input('specialty', 'cargo'),
            (string) $request->input('dep_airport_id', ''),
            (string) $request->input('arr_airport_id', ''),
            (string) $request->input('aircraft_type', '')
        ));
    }

    public function listMultiplayerLobbies(Request $request): JsonResponse
    {
        return response()->json(\Modules\AfterburnerDispatch\Support\MultiplayerLobbyService::listLobbies(true));
    }

    public function createMultiplayerLobby(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (!$user) return response()->json(['success' => false, 'message' => 'Authentication required.'], 401);
        return response()->json(\Modules\AfterburnerDispatch\Support\MultiplayerLobbyService::createLobby($user, $request->all()));
    }

    public function joinMultiplayerLobby(Request $request, string $code): JsonResponse
    {
        $user = Auth::user();
        if (!$user) return response()->json(['success' => false, 'message' => 'Authentication required.'], 401);
        return response()->json(\Modules\AfterburnerDispatch\Support\MultiplayerLobbyService::joinLobby($user, $code));
    }

    public function leaveMultiplayerLobby(Request $request, string $code): JsonResponse
    {
        $user = Auth::user();
        if (!$user) return response()->json(['success' => false, 'message' => 'Authentication required.'], 401);
        return response()->json(\Modules\AfterburnerDispatch\Support\MultiplayerLobbyService::leaveLobby($user, $code));
    }

    public function closeMultiplayerLobby(Request $request, string $code): JsonResponse
    {
        $user = Auth::user();
        if (!$user) return response()->json(['success' => false, 'message' => 'Authentication required.'], 401);
        return response()->json(\Modules\AfterburnerDispatch\Support\MultiplayerLobbyService::closeLobby($user, $code));
    }

    public function reportMultiplayerLobby(Request $request, string $code): JsonResponse
    {
        $user = Auth::user();
        if (!$user) return response()->json(['success' => false, 'message' => 'Authentication required.'], 401);
        return response()->json(\Modules\AfterburnerDispatch\Support\MultiplayerLobbyService::reportLobby($user, $code, (string) $request->input('reason', 'Abuse / ToS report')));
    }

    public function companionHubFeed(): JsonResponse
    {
        $uid = Auth::id() ? (int) Auth::id() : 0;
        return response()->json([
            'success'       => true,
            'skyadventures' => \Modules\AfterburnerDispatch\Support\SkyAdventuresBridge::getMinimalHubFeed($uid),
            'paxstudio'     => \Modules\AfterburnerDispatch\Support\PaxStudioBridge::getMinimalHubFeed($uid),
        ]);
    }

    public function toggleCompanionHubInterest(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (!$user) return response()->json(['success' => false, 'message' => 'Authentication required.'], 401);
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
        $user = Auth::user();
        if (!$user) return response()->json(['success' => false, 'message' => 'Authentication required.'], 401);
        $yr = $request->query('year') ? (int) $request->query('year') : null;
        return response()->json(\Modules\AfterburnerDispatch\Support\MultiplayerLobbyService::getPilotRecap($user, $yr));
    }

    public function toggleWingmanReady(Request $request, string $code): JsonResponse
    {
        $user = Auth::user();
        if (!$user) return response()->json(['success' => false, 'message' => 'Unauthorized.'], 401);
        return response()->json(\Modules\AfterburnerDispatch\Support\MultiplayerLobbyService::toggleReadyCheck($user, $code));
    }

    public function wingmanFreeTransfer(Request $request, string $code): JsonResponse
    {
        $user = Auth::user();
        if (!$user) return response()->json(['success' => false, 'message' => 'Unauthorized.'], 401);
        $icao = strtoupper(trim((string) $request->input('dep_icao', '')));
        $withPlane = (bool) $request->input('with_plane', false);
        $acId = $request->input('aircraft_id') ? (int) $request->input('aircraft_id') : null;
        return response()->json(\Modules\AfterburnerDispatch\Support\WingmanGateService::executeFreeTransfer($user, $icao, $withPlane, $acId));
    }

    public function wingmanSlotPreview(Request $request): JsonResponse
    {
        $user = Auth::user();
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
        $user = Auth::user();
        if (!$user) return response()->json(['success' => false, 'owned' => []], 401);
        return response()->json([
            'success' => true,
            'owned'   => \Modules\AfterburnerDispatch\Support\SceneryService::getPilotOwnedAirports((int) $user->id),
        ]);
    }

    public function toggleOwnedScenery(Request $request): JsonResponse
    {
        $user = Auth::user();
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
        $user = Auth::user();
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

}
