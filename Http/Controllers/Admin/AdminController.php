<?php

declare(strict_types=1);

namespace Modules\AfterburnerDispatch\Http\Controllers\Admin;

use App\Contracts\Controller;
use App\Models\Airline;
use App\Models\Airport;
use App\Models\Enums\Days;
use App\Models\Enums\FlightType;
use App\Models\Flight;
use App\Models\Subfleet;
use App\Services\AirportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Modules\AfterburnerDispatch\Mail\RouteRequestSubmittedMail;
use Modules\AfterburnerDispatch\Models\RouteRequest;
use Carbon\Carbon;
use Modules\AfterburnerDispatch\Support\ClientSettings;
use Modules\AfterburnerDispatch\Support\DiscordNotifier;
use Modules\AfterburnerDispatch\Support\DrmEntitlements;
use Modules\AfterburnerDispatch\Support\FlightAwareParser;
use Modules\AfterburnerDispatch\Support\RealWorldAirlines;
use Modules\AfterburnerDispatch\Support\SchemaHelper;
use Modules\AfterburnerDispatch\Support\CompanionModuleManager;
use Modules\AfterburnerDispatch\Support\RouteEstimatorService;
use Modules\AfterburnerDispatch\Support\TravelDispatchService;
use Modules\AfterburnerDispatch\Support\SubfleetSyncService;
use Modules\AfterburnerDispatch\Support\UpdateManager;

class AdminController extends Controller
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

    public const int MAX_MULTI_RETURN_PAIRS = 4;
    public const int MAX_ROUTES_PER_REQUEST = 15;

    protected function ensureColumnsExist(): void
    {
        SchemaHelper::ensureRouteRequestsColumns();
    }

    protected function getEntitlements(bool $forceRefresh = false): array
    {
        return DrmEntitlements::current($forceRefresh);
    }

    protected function computeNextFlightNumbers($airlines): array
    {
        $map = [];
        foreach ($airlines as $airline) {
            $map[$airline->id] = 1;
        }

        try {
            $rows = DB::table('flights')
                ->selectRaw('airline_id, MAX(CAST(flight_number AS UNSIGNED)) as max_num')
                ->groupBy('airline_id')
                ->get();

            foreach ($rows as $r) {
                $max = (int) ($r->max_num ?? 0);
                $map[(int) $r->airline_id] = $max > 0 ? ($max + 1) : 1;
            }
        } catch (\Throwable $e) {
            // Fallback if SQL dialect differs
        }

        return $map;
    }

    public function index(Request $request)
    {
        $this->ensureColumnsExist();
        $this->repairPreviouslyGeneratedFlightsOnce();

        if ($request->filled('rr_activated_key')) {
            $activatedKey = trim((string) $request->query('rr_activated_key'));
            $activatedTier = strtoupper(trim((string) $request->query('rr_tier', 'Paid')));
            DrmEntitlements::saveLicenseKey($activatedKey);
            flash()->success('Payment Confirmed! License Key (' . $activatedKey . ') has been automatically saved and activated (' . $activatedTier . ' Tier Unlocked)!');
            return redirect()->route('afterburner.admin.index');
        }

        $drmEntitlements = $this->getEntitlements(false);
        $maxReturnPairs = (int) ($drmEntitlements['max_return_pairs'] ?? self::MAX_MULTI_RETURN_PAIRS);
        $maxRoutesPerReq = (int) ($drmEntitlements['max_routes_per_req'] ?? self::MAX_ROUTES_PER_REQUEST);

        $requests = RouteRequest::with(['user', 'typerating.subfleets.aircraft', 'typerating.subfleets.airline', 'dep_airport', 'arr_airport'])
            ->orderBy('created_at', 'desc')
            ->paginate(25);

        RouteRequest::hydrateGeneratedFlights($requests);

        $airlines = Airline::where('active', true)->orderBy('name', 'asc')->get();
        if ($airlines->isEmpty()) {
            $airlines = Airline::orderBy('name', 'asc')->get();
        }

        $nextFlightNumbers = $this->computeNextFlightNumbers($airlines);

        $subfleets = Subfleet::with(['airline', 'aircraft'])->orderBy('name', 'asc')->get();

        $flightTypes = [
            'J' => 'J — Scheduled Pax (Passenger Normal)',
            'C' => 'C — Charter Pax Only',
            'F' => 'F — Scheduled Cargo / Freighter',
            'A' => 'A — Additional Cargo / Mail',
            'H' => 'H — Charter Cargo / Mail',
            'E' => 'E — Special VIP Flight',
            'G' => 'G — Additional Pax (Shuttle)',
            'B' => 'B — Charter Special (Bus/Shuttle)',
            'M' => 'M — Mail Service',
            'O' => 'O — Charter Requiring Special Handling',
            'P' => 'P — Non-Revenue (Positioning / Ferry)',
            'T' => 'T — Technical / Training Test Flight',
            'W' => 'W — Military Flight',
            'K' => 'K — Crew Training Flight',
        ];
        if (class_exists(FlightType::class) && method_exists(FlightType::class, 'select')) {
            try {
                $enumTypes = FlightType::select();
                if (!empty($enumTypes)) {
                    $flightTypes = $enumTypes;
                }
            } catch (\Throwable $e) {}
        }

        $recipientEmail = config('afterburner.recipient_email', 'admin@flyfantasyair.net') ?: 'admin@flyfantasyair.net';
        $openGenId = (int) $request->query('open_gen', 0);
        $cacheHash = SchemaHelper::getAirportsCacheHash();
        $updateInfo = UpdateManager::check(false);
        $clientSettings = ClientSettings::all();

        // 7-Day Subscription Renewal Banner calculation
        $renewalBanner = null;
        $expStr = $drmEntitlements['expires_at'] ?? null;
        $curTier = (string) ($drmEntitlements['tier'] ?? 'basic');
        if (!empty($expStr) && in_array($curTier, ['executive', 'flagship'], true)) {
            try {
                $expCarbon = Carbon::parse($expStr);
                $daysLeft = (int) now()->diffInDays($expCarbon, false);
                if ($daysLeft <= 7) {
                    $renewalBanner = [
                        'tier'       => $curTier,
                        'tier_label' => $drmEntitlements['tier_label'] ?? ucfirst($curTier),
                        'expires_at' => $expCarbon->format('d M Y H:i') . ' UTC',
                        'days_left'  => $daysLeft,
                        'is_expired' => $expCarbon->isPast(),
                    ];
                }
            } catch (\Throwable $e) {}
        }

        $sceneryOverrides = \Illuminate\Support\Facades\Schema::hasTable('afterburner_scenery_overrides')
            ? \Illuminate\Support\Facades\DB::table('afterburner_scenery_overrides')->orderBy('icao')->orderByDesc('id')->get()
            : collect();
        $skyAdventuresHealth = \Modules\AfterburnerDispatch\Support\SkyAdventuresBridge::getHealthStatus();

        return view('afterburner::admin.index', [
            'sceneryOverrides'    => $sceneryOverrides,
            'scenerySubmissions'  => \Illuminate\Support\Facades\Schema::hasTable('afterburner_scenery_submissions')
                ? \Illuminate\Support\Facades\DB::table('afterburner_scenery_submissions as s')
                    ->leftJoin('users as u', 'u.id', '=', 's.user_id')
                    ->orderByRaw("CASE WHEN s.status = 'pending' THEN 0 ELSE 1 END")
                    ->orderByDesc('s.id')
                    ->limit(80)
                    ->get(['s.*', 'u.name as pilot_name'])
                : collect(),
            'typeRatingRequests'  => \Illuminate\Support\Facades\Schema::hasTable('afterburner_typerating_requests')
                ? \Illuminate\Support\Facades\DB::table('afterburner_typerating_requests as r')
                    ->leftJoin('users as u', 'u.id', '=', 'r.user_id')
                    ->leftJoin('airlines as al', 'al.id', '=', 'u.airline_id')
                    ->leftJoin('typeratings as t', 't.id', '=', 'r.typerating_id')
                    ->orderByRaw("CASE WHEN r.status = 'pending' THEN 0 ELSE 1 END")
                    ->orderByDesc('r.id')
                    ->limit(100)
                    ->get(['r.*', 'u.name as pilot_name', 'u.pilot_id as pilot_ident', 'al.icao as pilot_airline_icao', 't.type as tr_type', 't.name as tr_name'])
                    ->map(static function ($row) {
                        $cnt = 0;
                        try {
                            if (\Illuminate\Support\Facades\Schema::hasTable('typerating_subfleet')) {
                                $cnt = (int) \Illuminate\Support\Facades\DB::table('typerating_subfleet')
                                    ->where('typerating_id', (int) $row->typerating_id)
                                    ->count();
                            }
                        } catch (\Throwable $e) {}
                        $row->linked_subfleet_count = $cnt;
                        $pilotCode = '';
                        try {
                            $uModel = \App\Models\User::with('airline')->find((int) $row->user_id);
                            if ($uModel && !empty($uModel->ident)) {
                                $pilotCode = (string) $uModel->ident;
                            }
                        } catch (\Throwable $e) {}
                        if ($pilotCode === '' && !empty($row->pilot_ident)) {
                            $pilotCode = strtoupper((string) ($row->pilot_airline_icao ?? '')) . str_pad((string) $row->pilot_ident, 4, '0', STR_PAD_LEFT);
                        }
                        $row->pilot_code = $pilotCode;
                        return $row;
                    })
                : collect(),
            'supportedSimulators' => \Modules\AfterburnerDispatch\Support\SceneryService::SIMULATORS,
            'skyAdventuresHealth' => $skyAdventuresHealth,
            'requests'          => $requests,
            'airlines'          => $airlines,
            'nextFlightNumbers' => $nextFlightNumbers,
            'subfleets'         => $subfleets,
            'flightTypes'       => $flightTypes,
            'recipientEmail'    => $recipientEmail,
            'openGenId'         => $openGenId,
            'maxReturnPairs'    => $maxReturnPairs,
            'maxRoutesPerReq'   => $maxRoutesPerReq,
            'drmEntitlements'   => $drmEntitlements,
            'clientSettings'    => $clientSettings,
            'renewalBanner'     => $renewalBanner,
            'cacheHash'         => $cacheHash,
            'updateInfo'        => $updateInfo,
            'paxStudioUpdate'   => UpdateManager::checkPaxStudio($drmEntitlements),
            'syncPresets'       => SubfleetSyncService::getPresets(),
            'lastSyncBatch'     => SubfleetSyncService::getLastActiveBatch(),
            'rangeTable'          => RouteEstimatorService::getRangeTableForFrontend(),
            'companionModules'    => CompanionModuleManager::getStatusSummary(false),
            'moveRequests'        => TravelDispatchService::getRecentMoveRequests(),
            'travelFeatureActive' => TravelDispatchService::isFeatureActive($drmEntitlements),
            'isPrereleaseBuild'   => UpdateManager::isCurrentVersionPrerelease(),
            'disposableRates'     => TravelDispatchService::getDisposableBasicRates(),
            'subfleetCreatorData' => \Modules\AfterburnerDispatch\Support\SubfleetCreatorService::getBootstrapData(),
            'dispatchAnalytics'   => !empty($drmEntitlements['features']['dispatch_analytics_panel']) ? \Modules\AfterburnerDispatch\Support\DispatchAnalyticsService::getSnapshot() : null,
        ]);
    }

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

    public function parseFlightAware(Request $request, int $id): JsonResponse
    {
        $drmEntitlements = $this->getEntitlements(false);
        $faLookupOnly = empty($drmEntitlements['features']['fa_auto_matcher']);

        $routeRequest = RouteRequest::findOrFail($id);
        $depIcao = strtoupper(trim((string) $request->input('dep_airport_id', $routeRequest->dep_airport_id)));
        $arrIcao = strtoupper(trim((string) $request->input('arr_airport_id', $routeRequest->arr_airport_id ?? '')));

        $notesToParse = (string) $request->input('custom_urls', $routeRequest->notes ?? '');
        $matched = FlightAwareParser::parseAndMatchFromNotes($notesToParse, $depIcao, $arrIcao ?: null);

        $detectedArrAirport = null;
        if (!empty($matched['outbound']['destination'])) {
            $ap = $this->resolveAndVerifyAirport($matched['outbound']['destination']);
            if ($ap) {
                $detectedArrAirport = [
                    'id'   => $ap->id,
                    'text' => $ap->id . (!empty($ap->iata) ? ' / ' . $ap->iata : '') . ' — ' . $ap->name,
                ];
            }
        }

        return response()->json([
            'success'              => !empty($matched['urls']),
            'urls'                 => $matched['urls'],
            'outbound'             => $matched['outbound'],
            'return'               => $matched['return'],
            'swapped_order'        => $matched['swapped_order'],
            'detected_arr_airport' => $detectedArrAirport,
        ]);
    }

    public function quickGenerate(Request $request, int $id)
    {
        $this->ensureColumnsExist();
        $drmEntitlements = $this->getEntitlements(false);

        if (empty($drmEntitlements['features']['one_click_create'])) {
            flash()->error('1-Click Auto-Create requires Tier 2 (Executive Dispatch Edition) or Tier 3 (Flagship Edition). Please use the standard "+ Generate Flight" drawer.');
            return redirect()->route('afterburner.admin.index', ['open_gen' => $id]);
        }

        $routeRequest = RouteRequest::with(['user', 'typerating.subfleets.aircraft', 'typerating.subfleets.airline', 'dep_airport', 'arr_airport'])->findOrFail($id);

        $faImportMode = (string) $request->input('fa_import_mode', 'route_only');

        $depIcao = strtoupper(trim((string) $routeRequest->dep_airport_id));
        $arrIcao = strtoupper(trim((string) ($routeRequest->arr_airport_id ?? '')));

        $faMatched = FlightAwareParser::parseAndMatchFromNotes($routeRequest->notes, $depIcao, $arrIcao ?: null);

        if (($arrIcao === '' || $arrIcao === 'ANY' || $arrIcao === 'OPEN') && !empty($faMatched['outbound']['destination'])) {
            $arrIcao = strtoupper(trim((string) $faMatched['outbound']['destination']));
        }

        if ($arrIcao === '' || $arrIcao === 'ANY' || $arrIcao === 'OPEN') {
            flash()->warning('Request #' . $routeRequest->id . ' has an open (ANY) destination. Please select an Arrival Airport in the generator below.');
            return redirect()->route('afterburner.admin.index', ['open_gen' => $routeRequest->id]);
        }

        $linkedSubfleets = ($routeRequest->typerating && $routeRequest->typerating->subfleets)
            ? $routeRequest->typerating->subfleets
            : collect();

        $airlineId = null;
        foreach ($linkedSubfleets as $lsf) {
            if (!empty($lsf->airline_id)) {
                $airlineId = (int) $lsf->airline_id;
                break;
            }
        }
        if (!$airlineId) {
            $firstAirline = Airline::where('active', true)->orderBy('name', 'asc')->first() ?? Airline::orderBy('name', 'asc')->first();
            $airlineId = $firstAirline ? (int) $firstAirline->id : null;
        }

        if (!$airlineId) {
            flash()->error('No active VA Airline found in phpVMS.');
            return redirect()->route('afterburner.admin.index', ['open_gen' => $routeRequest->id]);
        }

        $airlines = Airline::where('id', $airlineId)->get();
        $nextNums = $this->computeNextFlightNumbers($airlines);
        $outboundNum = $nextNums[$airlineId] ?? 100;

        $rwLower = strtolower($routeRequest->realworld_airline ?? '');
        $isCharter = str_contains($rwLower, 'charter') || str_contains($rwLower, 'cobalt') || str_contains($rwLower, 'xo') || str_contains($rwLower, 'netjets') || str_contains($rwLower, 'vistajet') || str_contains($rwLower, 'flexjet') || str_contains($rwLower, 'wheels up') || str_contains($rwLower, 'jsx') || str_contains($rwLower, 'planesense');
        $flightType = $isCharter ? 'C' : 'J';

        $outRoute = null;
        $outLevel = null;
        $retRoute = null;
        $retLevel = null;

        if ($faImportMode !== 'none') {
            if (!empty($faMatched['outbound']['route'])) {
                $outRoute = $faMatched['outbound']['route'];
            }
            if (!empty($faMatched['return']['route'])) {
                $retRoute = $faMatched['return']['route'];
            }
            if ($faImportMode === 'route_and_altitude') {
                if (!empty($faMatched['outbound']['altitude_ft'])) {
                    $outLevel = (int) $faMatched['outbound']['altitude_ft'];
                }
                if (!empty($faMatched['return']['altitude_ft'])) {
                    $retLevel = (int) $faMatched['return']['altitude_ft'];
                }
            }
        }

        $synthRequest = Request::create(
            route('afterburner.admin.generate_flight', $routeRequest->id),
            'POST',
            [
                'airline_id'        => $airlineId,
                'flight_number'     => $outboundNum,
                'dep_airport_id'    => $depIcao,
                'arr_airport_id'    => $arrIcao,
                'flight_type'       => $flightType,
                'flight_hours'      => 0,
                'flight_minutes'    => 0,
                'level'             => $outLevel,
                'route'             => $outRoute,
                'create_return_leg' => $routeRequest->request_return ? 1 : 0,
                'return_flight_num' => $outboundNum + 1,
                'return_level'      => $retLevel,
                'return_route'      => $retRoute,
                'reject_return_leg' => 0,
                'subfleet_ids'      => $linkedSubfleets->pluck('id')->toArray(),
                'submit_action'     => 'complete',
            ]
        );

        return $this->generateFlight($synthRequest, $routeRequest->id);
    }

    protected function repairPreviouslyGeneratedFlightsOnce(): void
    {
        try {
            if (Cache::get('routerequest_legacy_repaired_v2') === true) {
                return;
            }
            $linkedRequests = RouteRequest::whereNotNull('flight_id')->get();
            foreach ($linkedRequests as $req) {
                $flight = Flight::find($req->flight_id);
                if (!$flight) {
                    continue;
                }
                $needsSave = false;
                if (empty($flight->dpt_airport_id) && !empty($req->dep_airport_id)) {
                    $flight->dpt_airport_id = strtoupper(trim($req->dep_airport_id));
                    $needsSave = true;
                }
                if ((empty($flight->distance) || (float) $flight->distance == 0) && !empty($flight->dpt_airport_id) && !empty($flight->arr_airport_id)) {
                    $depAp = Airport::find($flight->dpt_airport_id);
                    $arrAp = Airport::find($flight->arr_airport_id);
                    if ($depAp && $arrAp) {
                        $dist = $this->calculateDistanceNmi($depAp, $arrAp);
                        if ($dist > 0) {
                            $flight->distance = $dist;
                            $needsSave = true;
                        }
                    }
                }
                if ($needsSave) {
                    $flight->save();
                }
            }
            Cache::forever('routerequest_legacy_repaired_v2', true);
        } catch (\Throwable $e) {}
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

    protected function resolveAndVerifyAirport(string $icao): ?Airport
    {
        $icao = strtoupper(trim($icao));
        if ($icao === '' || $icao === 'ANY' || $icao === 'OPEN') {
            return null;
        }

        $airport = Airport::find($icao);
        if ($airport) {
            return $airport;
        }

        try {
            if (class_exists(AirportService::class)) {
                $airportSvc = app(AirportService::class);
                if (method_exists($airportSvc, 'lookupAirportIfNotFound')) {
                    return $airportSvc->lookupAirportIfNotFound($icao);
                }
                if (method_exists($airportSvc, 'lookupAirport')) {
                    $data = $airportSvc->lookupAirport($icao);
                    if (!empty($data) && is_array($data)) {
                        return Airport::create($data);
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('RouteRequest Airport Auto-Lookup failed for ' . $icao . ': ' . $e->getMessage());
        }

        return Airport::find($icao);
    }

    protected function calculateDistanceNmi(?Airport $dep, ?Airport $arr): int
    {
        if (!$dep || !$arr || $dep->lat === null || $dep->lon === null || $arr->lat === null || $arr->lon === null) {
            return 0;
        }

        $lat1 = deg2rad((float) $dep->lat);
        $lon1 = deg2rad((float) $dep->lon);
        $lat2 = deg2rad((float) $arr->lat);
        $lon2 = deg2rad((float) $arr->lon);

        $dLat = $lat2 - $lat1;
        $dLon = $lon2 - $lon1;

        $a = sin($dLat / 2) ** 2 + cos($lat1) * cos($lat2) * (sin($dLon / 2) ** 2);
        $c = 2 * asin(min(1.0, sqrt($a)));

        return (int) round(3440.065 * $c);
    }

    /**
     * v4.0.0 Afterburner 3-Tier DRM Schedule Generator:
     * Enforces:
     * - Tier 1 (Basic Dispatch Edition): Max 12 routes per request, max 3 round-trip pairs per request, max 28 routes per rolling 7-day week (each round-trip counts as 2).
     * - Tier 2 (Executive Dispatch Edition) & Tier 3 (Flagship Edition): Max 15 routes per request, max 4 round-trip pairs per request, unlimited weekly routes.
     */
    public function generateFlight(Request $request, int $id)
    {
        $this->ensureColumnsExist();
        $isAjax = $request->expectsJson() || $request->ajax() || $request->boolean('ajax_mode');

        $drmEntitlements = $this->getEntitlements(false);
        $maxReturnPairs = (int) ($drmEntitlements['max_return_pairs'] ?? self::MAX_MULTI_RETURN_PAIRS);
        $maxRoutesPerReq = (int) ($drmEntitlements['max_routes_per_req'] ?? self::MAX_ROUTES_PER_REQUEST);
        $tierLabel = $drmEntitlements['tier_label'] ?? 'Tier 1: Basic Dispatch Edition';

        $routeRequest = RouteRequest::with(['user', 'typerating.subfleets.aircraft', 'dep_airport', 'arr_airport'])->findOrFail($id);

        $depIcao = strtoupper(trim((string) $request->input('dep_airport_id', '')));
        $arrIcao = strtoupper(trim((string) $request->input('arr_airport_id', '')));
        $submitAction = $request->input('submit_action', 'complete');

        if ($arrIcao === '' || $arrIcao === 'ANY' || $arrIcao === 'OPEN') {
            $errMsg = 'Cannot generate a flight without a valid Destination (Arrival) Airport. Please select an Arrival Airport from the autocomplete list.';
            if ($isAjax) {
                return response()->json(['success' => false, 'message' => $errMsg], 422);
            }
            flash()->error($errMsg);
            return redirect()->route('afterburner.admin.index', ['open_gen' => $routeRequest->id]);
        }

        $depAirportModel = $this->resolveAndVerifyAirport($depIcao);
        if (!$depAirportModel) {
            $errMsg = 'Departure Airport "' . $depIcao . '" does not exist in your phpVMS Airports table!';
            if ($isAjax) {
                return response()->json(['success' => false, 'message' => $errMsg], 422);
            }
            flash()->error($errMsg);
            return redirect()->route('afterburner.admin.index', ['open_gen' => $routeRequest->id]);
        }

        $arrAirportModel = $this->resolveAndVerifyAirport($arrIcao);
        if (!$arrAirportModel) {
            $errMsg = 'Arrival Airport "' . $arrIcao . '" does not exist in your phpVMS Airports table!';
            if ($isAjax) {
                return response()->json(['success' => false, 'message' => $errMsg], 422);
            }
            flash()->error($errMsg);
            return redirect()->route('afterburner.admin.index', ['open_gen' => $routeRequest->id]);
        }

        $validated = $request->validate([
            'airline_id'          => ['required', 'integer', 'exists:airlines,id'],
            'flight_number'       => ['required', 'numeric', 'min:1', 'max:99999'],
            'dep_airport_id'      => ['required', 'string', 'min:3', 'max:5'],
            'arr_airport_id'      => ['required', 'string', 'min:3', 'max:5'],
            'flight_type'         => ['required', 'string', 'max:5'],
            'flight_hours'        => ['nullable', 'integer', 'min:0', 'max:48'],
            'flight_minutes'      => ['nullable', 'integer', 'min:0', 'max:59'],
            'flight_time'         => ['nullable', 'numeric', 'min:0', 'max:3000'],
            'level'               => ['nullable', 'numeric', 'min:0', 'max:60000'],
            'days'                => ['nullable', 'array'],
            'days.*'              => ['integer'],
            'dpt_time'            => ['nullable', 'string', 'max:10'],
            'arr_time'            => ['nullable', 'string', 'max:10'],
            'route_code'          => ['nullable', 'string', 'max:25'],
            'callsign'            => ['nullable', 'string', 'max:25'],
            'route'               => ['nullable', 'string', 'max:2000'],
            'notes'               => ['nullable', 'string', 'max:2000'],
            'subfleet_ids'        => ['nullable', 'array'],
            'subfleet_ids.*'      => ['integer'],
            'create_return_leg'   => ['nullable', 'boolean'],
            'return_flight_num'   => ['nullable', 'numeric', 'min:1', 'max:99999'],
            'return_level'        => ['nullable', 'numeric', 'min:0', 'max:60000'],
            'return_route'        => ['nullable', 'string', 'max:2000'],
            'reject_return_leg'   => ['nullable', 'boolean'],
        ]);

        $existingFlightModels = $routeRequest->generated_flight_models;
        $existingTotalRoutes = $existingFlightModels->count();
        $existingReturnCount = $existingFlightModels->filter(function ($gf) use ($routeRequest) {
            return strtoupper((string) $gf->arr_airport_id) === strtoupper((string) $routeRequest->dep_airport_id);
        })->count();

        $createReturn = filter_var($request->input('create_return_leg', false), FILTER_VALIDATE_BOOLEAN);
        $rejectReturn = filter_var($request->input('reject_return_leg', false), FILTER_VALIDATE_BOOLEAN);

        if ($createReturn && !$rejectReturn && $existingReturnCount >= $maxReturnPairs) {
            $createReturn = false;
        }

        // How many routes will this submission create? (Outbound = 1, Round-Trip = 2)
        $routesToCreateCount = ($createReturn && !$rejectReturn) ? 2 : 1;
        $bypassDuplicate = filter_var($request->input('bypass_duplicate', false), FILTER_VALIDATE_BOOLEAN);

        // v4.0.0: Two-Layer Duplicate Route Checker (Request-Level + Global phpVMS `flights` table)
        if (!$bypassDuplicate) {
            $dupWarnings = [];

            // Layer 1: Already created on THIS request
            foreach ($existingFlightModels as $ef) {
                $efDep = strtoupper((string) $ef->dpt_airport_id);
                $efArr = strtoupper((string) $ef->arr_airport_id);
                $efIdent = (optional($ef->airline)->icao ?? optional($ef->airline)->code ?? '') . $ef->flight_number;
                if ($efDep === $depAirportModel->id && $efArr === $arrAirportModel->id) {
                    $dupWarnings[] = "Already created on this request: {$efIdent} ({$efDep} → {$efArr})";
                }
                if ($createReturn && !$rejectReturn && $efDep === $arrAirportModel->id && $efArr === $depAirportModel->id) {
                    $dupWarnings[] = "Return leg already created on this request: {$efIdent} ({$efDep} → {$efArr})";
                }
            }

            // Layer 2: Single-query global check in phpVMS `flights` table (DEP->ARR and optional ARR->DEP)
            $globalQuery = Flight::with('airline')
                ->where('active', true)
                ->where(function ($q) use ($depAirportModel, $arrAirportModel, $createReturn, $rejectReturn) {
                    $q->where(function ($sub) use ($depAirportModel, $arrAirportModel) {
                        $sub->where('dpt_airport_id', $depAirportModel->id)
                            ->where('arr_airport_id', $arrAirportModel->id);
                    });
                    if ($createReturn && !$rejectReturn) {
                        $q->orWhere(function ($sub) use ($depAirportModel, $arrAirportModel) {
                            $sub->where('dpt_airport_id', $arrAirportModel->id)
                                ->where('arr_airport_id', $depAirportModel->id);
                        });
                    }
                })
                ->limit(10)
                ->get();

            foreach ($globalQuery as $gf) {
                $gIdent = (optional($gf->airline)->icao ?? optional($gf->airline)->code ?? '') . $gf->flight_number;
                $gRoute = !empty($gf->route) ? (' | Route: ' . substr((string) $gf->route, 0, 60)) : ' | Route: Auto';
                $dupWarnings[] = "Existing schedule: {$gIdent} ({$gf->dpt_airport_id} → {$gf->arr_airport_id}{$gRoute})";
            }

            $dupWarnings = array_values(array_unique($dupWarnings));
            if (!empty($dupWarnings)) {
                $dupMsg = 'Duplicate Route Detected! ' . implode(' • ', array_slice($dupWarnings, 0, 4)) . '. Check "Bypass Duplicate Check (Different Routing)" to create anyway.';
                if ($isAjax) {
                    return response()->json([
                        'success'     => false,
                        'duplicate'   => true,
                        'message'     => $dupMsg,
                        'duplicates'  => $dupWarnings,
                    ], 409);
                }
                flash()->warning($dupMsg);
                return redirect()->route('afterburner.admin.index', ['open_gen' => $routeRequest->id]);
            }
        }

        // 1. Enforce Per-Request Route Limit (12 on Tier 1 Basic, 15 on Tier 2 Executive & Tier 3 Flagship)
        if ($existingTotalRoutes >= $maxRoutesPerReq) {
            $errMsg = sprintf(
                'Per-Request Route Limit Reached (%d/%d routes already created on Request #%d under %s). Cannot create more routes on this request.',
                $existingTotalRoutes,
                $maxRoutesPerReq,
                $routeRequest->id,
                $tierLabel
            );
            if ($isAjax) {
                return response()->json(['success' => false, 'message' => $errMsg], 422);
            }
            flash()->error($errMsg);
            return redirect()->route('afterburner.admin.index', ['open_gen' => $routeRequest->id]);
        }

        if (($existingTotalRoutes + $routesToCreateCount) > $maxRoutesPerReq) {
            // Only 1 slot left on this request, so downgrade round-trip to outbound-only
            $createReturn = false;
            $routesToCreateCount = 1;
        }

        // 2. Enforce Weekly Route Creation Quota (28/week on Tier 1 Basic, Unlimited on Tier 2/3)
        $quotaCheck = DrmEntitlements::verifyAndRecordRouteCreation($routesToCreateCount);
        if (empty($quotaCheck['allowed'])) {
            $errMsg = $quotaCheck['message'] ?? 'Weekly route quota exceeded for your current license tier.';
            if ($isAjax) {
                return response()->json(['success' => false, 'message' => $errMsg], 429);
            }
            flash()->error($errMsg);
            return redirect()->route('afterburner.admin.index', ['open_gen' => $routeRequest->id]);
        }

        $hours   = (int) ($validated['flight_hours'] ?? 0);
        $minutes = (int) ($validated['flight_minutes'] ?? 0);
        $totalMinutes = ($hours * 60) + $minutes;

        if ($totalMinutes === 0 && isset($validated['flight_time']) && (int) $validated['flight_time'] > 0) {
            $totalMinutes = (int) $validated['flight_time'];
        }

        $daysMask = 0;
        if (!empty($validated['days']) && is_array($validated['days'])) {
            if (class_exists(Days::class) && method_exists(Days::class, 'getDaysMask')) {
                $daysMask = (int) Days::getDaysMask($validated['days']);
            } else {
                foreach ($validated['days'] as $dayBit) {
                    $daysMask |= (int) $dayBit;
                }
            }
        }

        $flightLevel = !empty($validated['level']) ? (int) $validated['level'] : null;
        $distanceNmi = $this->calculateDistanceNmi($depAirportModel, $arrAirportModel);
        $routeText = !empty($validated['route']) ? strtoupper(trim($validated['route'])) : null;

        $createdFlightIds = [];
        $createdBadges = [];

        $flightData = [
            'airline_id'     => (int) $validated['airline_id'],
            'flight_number'  => (int) $validated['flight_number'],
            'dpt_airport_id' => $depAirportModel->id,
            'arr_airport_id' => $arrAirportModel->id,
            'flight_type'    => $validated['flight_type'],
            'flight_time'    => $totalMinutes,
            'level'          => $flightLevel,
            'distance'       => $distanceNmi,
            'dpt_time'       => $validated['dpt_time'] ?? null,
            'arr_time'       => $validated['arr_time'] ?? null,
            'route'          => $routeText,
            'notes'          => $validated['notes'] ?? ('Simulating ' . $routeRequest->realworld_airline),
            'days'           => $daysMask,
            'active'         => true,
            'visible'        => true,
            'end_date'       => (!empty($ent['features']['auto_expiring_charters']) && (int) $request->input('expire_days', 0) > 0) ? now()->addDays(min(365, (int) $request->input('expire_days', 0)))->toDateString() : null,
        ];

        if (Schema::hasColumn('flights', 'route_code') && !empty($validated['route_code'])) {
            $flightData['route_code'] = strtoupper(trim($validated['route_code']));
        }
        if (Schema::hasColumn('flights', 'callsign') && !empty($validated['callsign'])) {
            $flightData['callsign'] = strtoupper(trim($validated['callsign']));
        }

        $outboundFlight = Flight::create($flightData);
        $createdFlightIds[] = $outboundFlight->id;

        $subfleetIds = !empty($validated['subfleet_ids']) ? $validated['subfleet_ids'] : [];
        if (empty($subfleetIds) && $routeRequest->typerating && $routeRequest->typerating->subfleets) {
            $subfleetIds = $routeRequest->typerating->subfleets->pluck('id')->toArray();
        }
        if (!empty($subfleetIds)) {
            $outboundFlight->subfleets()->syncWithoutDetaching($subfleetIds);
        }

        $airlineCode = optional($outboundFlight->airline)->icao ?? optional($outboundFlight->airline)->code ?? '';
        $outboundIdent = $airlineCode . $outboundFlight->flight_number;
        $notesSummary = sprintf('Flight %s (%s -> %s)', $outboundIdent, $depAirportModel->id, $arrAirportModel->id);
        $createdBadges[] = [
            'id'             => $outboundFlight->id,
            'ident'          => $outboundIdent,
            'dpt'            => $depAirportModel->id,
            'arr'            => $arrAirportModel->id,
            'edit_url'       => url('/admin/flights/' . $outboundFlight->id . '/edit'),
            'paxstudio_url'  => url('/paxstudio/loadsheet?flight_id=' . $outboundFlight->id),
        ];

        $lastFlightNumUsed = (int) $outboundFlight->flight_number;

        if ($createReturn && !$rejectReturn) {
            $returnFlightNum = !empty($validated['return_flight_num'])
                ? (int) $validated['return_flight_num']
                : ((int) $validated['flight_number'] + 1);

            $returnLevel = !empty($validated['return_level']) ? (int) $validated['return_level'] : null;
            $returnRoute = !empty($validated['return_route']) ? strtoupper(trim($validated['return_route'])) : null;

            $returnFlightData = [
                'airline_id'     => (int) $validated['airline_id'],
                'flight_number'  => $returnFlightNum,
                'dpt_airport_id' => $arrAirportModel->id,
                'arr_airport_id' => $depAirportModel->id,
                'flight_type'    => $validated['flight_type'],
                'flight_time'    => $totalMinutes,
                'level'          => $returnLevel,
                'distance'       => $distanceNmi,
                'route'          => $returnRoute,
                'notes'          => 'Return leg for ' . $routeRequest->realworld_airline,
                'days'           => $daysMask,
                'active'         => true,
                'visible'        => true,
                'end_date'       => (!empty($ent['features']['auto_expiring_charters']) && (int) $request->input('expire_days', 0) > 0) ? now()->addDays(min(365, (int) $request->input('expire_days', 0)))->toDateString() : null,
            ];

            if (Schema::hasColumn('flights', 'route_code') && !empty($validated['route_code'])) {
                $returnFlightData['route_code'] = strtoupper(trim($validated['route_code']));
            }
            if (Schema::hasColumn('flights', 'callsign') && !empty($validated['callsign'])) {
                $returnFlightData['callsign'] = strtoupper(trim($validated['callsign']));
            }

            $returnFlight = Flight::create($returnFlightData);
            $createdFlightIds[] = $returnFlight->id;
            $existingReturnCount++;
            $lastFlightNumUsed = max($lastFlightNumUsed, (int) $returnFlight->flight_number);

            if (!empty($subfleetIds)) {
                $returnFlight->subfleets()->syncWithoutDetaching($subfleetIds);
            }

            $returnIdent = $airlineCode . $returnFlight->flight_number;
            $notesSummary .= sprintf(' & Return Flight %s (%s -> %s)', $returnIdent, $arrAirportModel->id, $depAirportModel->id);
            $createdBadges[] = [
                'id'             => $returnFlight->id,
                'ident'          => $returnIdent,
                'dpt'            => $arrAirportModel->id,
                'arr'            => $depAirportModel->id,
                'edit_url'       => url('/admin/flights/' . $returnFlight->id . '/edit'),
                'paxstudio_url'  => url('/paxstudio/loadsheet?flight_id=' . $returnFlight->id),
            ];
        } elseif ($rejectReturn) {
            $notesSummary .= ' [Return Leg Rejected / Outbound Only]';
        }

        $existingFlights = is_array($routeRequest->generated_flights) ? $routeRequest->generated_flights : [];
        if (!empty($routeRequest->flight_id) && !in_array($routeRequest->flight_id, $existingFlights, true)) {
            $existingFlights[] = $routeRequest->flight_id;
        }
        foreach ($createdFlightIds as $newFId) {
            $existingFlights[] = $newFId;
        }
        $existingFlights = array_values(array_unique(array_filter($existingFlights)));

        $routeRequest->flight_id = $outboundFlight->id;
        $routeRequest->generated_flights = $existingFlights;

        if (count($existingFlights) > 2) {
            $routeRequest->multiple_destinations = true;
        }

        $routeRequest->admin_notes = !empty($routeRequest->admin_notes)
            ? $routeRequest->admin_notes . ' | ' . $notesSummary
            : $notesSummary;

        if ($submitAction === 'add_more') {
            $routeRequest->multiple_destinations = true;
            if ($routeRequest->status === 'pending') {
                $routeRequest->status = 'approved';
            }
            $routeRequest->save();

            $nextSuggestedOutbound = $lastFlightNumUsed + 1;
            $capReached = ($existingReturnCount >= $maxReturnPairs);
            $routeCapReached = (count($existingFlights) >= $maxRoutesPerReq);
            $updatedEntitlements = $this->getEntitlements(false);

            if ($isAjax) {
                return response()->json([
                    'success'                  => true,
                    'action'                   => 'add_more',
                    'message'                  => $notesSummary . ' created! (' . count($existingFlights) . '/' . $maxRoutesPerReq . ' routes on this request).',
                    'created_flights'          => $createdBadges,
                    'total_flights'            => count($existingFlights),
                    'max_routes_per_req'       => $maxRoutesPerReq,
                    'route_cap_reached'        => $routeCapReached,
                    'return_pairs_used'        => $existingReturnCount,
                    'max_return_pairs'         => $maxReturnPairs,
                    'return_cap_reached'       => $capReached,
                    'weekly_routes_used'       => $updatedEntitlements['weekly_routes_used'] ?? 0,
                    'weekly_route_cap'         => $updatedEntitlements['weekly_route_cap'] ?? null,
                    'next_outbound_flight_num' => $nextSuggestedOutbound,
                    'next_return_flight_num'   => $nextSuggestedOutbound + 1,
                    'admin_notes'              => $routeRequest->admin_notes,
                ]);
            }

            flash()->success(
                $notesSummary . ' created! Total flights for Request #' . $routeRequest->id . ': ' . count($existingFlights) . '/' . $maxRoutesPerReq . '. ' .
                'The generator below is ready for your next leg.'
            );

            return redirect()->route('afterburner.admin.index', ['open_gen' => $routeRequest->id]);
        }

        if (!$routeRequest->multiple_destinations || empty($routeRequest->arr_airport_id)) {
            $routeRequest->arr_airport_id = $arrAirportModel->id;
        }

        if (in_array($routeRequest->status, ['pending', 'approved', 'in_progress'], true)) {
            $routeRequest->status = 'completed';
        }

        $routeRequest->save();
        $routeRequest->load(['user', 'dep_airport', 'arr_airport', 'flight.airline']);

        $recipients = array_unique(array_filter([
            $routeRequest->recipient_email,
            config('afterburner.recipient_email', 'admin@flyfantasyair.net') ?: 'admin@flyfantasyair.net',
            optional($routeRequest->user)->email,
        ]));

        flash()->success(
            $notesSummary . ' created in phpVMS! Request #' . $routeRequest->id . ' (' . count($existingFlights) . '/' . $maxRoutesPerReq . ' route[s]) automatically marked "' . $routeRequest->status_label . '" and emailed.'
        );

        app()->terminating(function () use ($routeRequest, $recipients, $notesSummary) {
            try {
                if (!empty($recipients)) {
                    Mail::to($recipients)->send(new RouteRequestSubmittedMail($routeRequest, true));
                }
            } catch (\Throwable $e) {
                Log::error('RouteRequest Background GenerateFlight Email Error: ' . $e->getMessage());
            }
            try {
                DiscordNotifier::notifyPublicCompleted($routeRequest, $notesSummary);
            } catch (\Throwable $e2) {}
        });

        if ($isAjax) {
            return response()->json([
                'success'  => true,
                'action'   => 'complete',
                'redirect' => route('afterburner.admin.index'),
            ]);
        }

        return redirect()->route('afterburner.admin.index');
    }

    public function updateStatus(Request $request, int $id): RedirectResponse
    {
        $this->ensureColumnsExist();

        $routeRequest = RouteRequest::with(['user', 'dep_airport', 'arr_airport'])->findOrFail($id);

        $validated = $request->validate([
            'status'          => ['required', 'in:pending,approved,in_progress,completed,rejected,cancelled'],
            'admin_notes'     => ['nullable', 'string', 'max:2000'],
            'recipient_email' => ['nullable', 'email', 'max:191'],
        ]);

        $hasGeneratedFlights = !empty($routeRequest->flight_id) || (!empty($routeRequest->generated_flights) && count($routeRequest->generated_flights) > 0);

        if ($validated['status'] === 'completed' && empty($routeRequest->arr_airport_id) && !$hasGeneratedFlights) {
            flash()->error(
                'Cannot mark Request #' . $routeRequest->id .
                ' as Completed because it has no Destination (Arrival) Airport or generated flights yet. Use "+ Generate Flight" to create the schedule first.'
            );
            return redirect()->route('afterburner.admin.index');
        }

        $routeRequest->status = $validated['status'];
        $routeRequest->admin_notes = $validated['admin_notes'] ?? $routeRequest->admin_notes;

        if (!empty($validated['recipient_email'])) {
            $routeRequest->recipient_email = trim($validated['recipient_email']);
        }

        $routeRequest->save();

        $recipients = array_unique(array_filter([
            $routeRequest->recipient_email,
            config('afterburner.recipient_email', 'admin@flyfantasyair.net') ?: 'admin@flyfantasyair.net',
            optional($routeRequest->user)->email,
        ]));

        flash()->success('Route request #' . $routeRequest->id . ' updated to "' . $routeRequest->status_label . '" and notification email dispatched.');

        app()->terminating(function () use ($routeRequest, $recipients) {
            try {
                if (!empty($recipients)) {
                    Mail::to($recipients)->send(new RouteRequestSubmittedMail($routeRequest, true));
                }
            } catch (\Throwable $e) {
                Log::error('RouteRequest Background Status Email Error: ' . $e->getMessage());
            }
        });

        return redirect()->route('afterburner.admin.index');
    }

    /**
     * Dry-Run Preview for Bulk Subfleet-to-Route Auto-Sync across all phpVMS flights.
     */
    public function previewSubfleetSync(Request $request): JsonResponse
    {
        $ent = DrmEntitlements::current(false);
        $canBasicSync = !empty($ent['features']['subfleet_sync_basic']);
        $canMultiSync = !empty($ent['features']['subfleet_sync_multi']);
        if (!$canBasicSync) {
            return response()->json([
                'success' => false,
                'message' => 'Bulk Subfleet Sync (Basic) unlocks for Flagship on Dec 1, 2026, Executive on Jan 15, 2027, and Basic on Mar 15, 2027.',
            ], 403);
        }
        $subfleetIds = (array) $request->input('subfleet_ids', []);
        $matchMode   = (string) $request->input('match_mode', 'typerating');
        $airlineMode = (string) $request->input('airline_mode', 'same_airline');
        $airlineIds  = (array) $request->input('airline_ids', []);
        if (!$canMultiSync) {
            if (count($subfleetIds) > 1) {
                return response()->json(['success' => false, 'message' => 'Basic Tier supports syncing 1 subfleet at a time. Upgrade to Executive/Flagship for multi-subfleet sync.'], 403);
            }
            $airlineMode = 'same_airline';
            $airlineIds = [];
        }
        $activeOnly  = filter_var($request->input('active_only', true), FILTER_VALIDATE_BOOLEAN);

        $result = SubfleetSyncService::analyze($subfleetIds, $matchMode, $airlineMode, $airlineIds, $activeOnly);
        unset($result['pairs_to_insert']); // keep JSON payload lean

        return response()->json($result, !empty($result['success']) ? 200 : 422);
    }

    /**
     * 1-Click Execute for Bulk Subfleet-to-Route Auto-Sync (`INSERT IGNORE` into `flight_subfleet`).
     */
    public function executeSubfleetSync(Request $request): JsonResponse
    {
        $ent = DrmEntitlements::current(false);
        $canBasicSync = !empty($ent['features']['subfleet_sync_basic']);
        $canMultiSync = !empty($ent['features']['subfleet_sync_multi']);
        if (!$canBasicSync) {
            return response()->json([
                'success' => false,
                'message' => 'Bulk Subfleet Sync (Basic) unlocks for Flagship on Dec 1, 2026, Executive on Jan 15, 2027, and Basic on Mar 15, 2027.',
            ], 403);
        }
        $subfleetIds = (array) $request->input('subfleet_ids', []);
        $matchMode   = (string) $request->input('match_mode', 'typerating');
        $airlineMode = (string) $request->input('airline_mode', 'same_airline');
        $airlineIds  = (array) $request->input('airline_ids', []);
        if (!$canMultiSync) {
            if (count($subfleetIds) > 1) {
                return response()->json(['success' => false, 'message' => 'Basic Tier supports syncing 1 subfleet at a time. Upgrade to Executive/Flagship for multi-subfleet sync.'], 403);
            }
            $airlineMode = 'same_airline';
            $airlineIds = [];
        }
        $activeOnly  = filter_var($request->input('active_only', true), FILTER_VALIDATE_BOOLEAN);

        $result = SubfleetSyncService::execute($subfleetIds, $matchMode, $airlineMode, $airlineIds, $activeOnly);

        return response()->json($result, !empty($result['success']) ? 200 : 422);
    }

    public function undoSubfleetSync(): JsonResponse
    {
        $ent = DrmEntitlements::current(false);
        if (empty($ent['features']['subfleet_sync_power'])) {
            return response()->json(['success' => false, 'message' => 'Saved Presets & Undo Last Sync are permanent Tier 3 Flagship exclusives.'], 403);
        }
        $res = SubfleetSyncService::undoLastBatch();
        return response()->json($res, !empty($res['success']) ? 200 : 422);
    }

    public function saveSyncPreset(Request $request): JsonResponse
    {
        $ent = DrmEntitlements::current(false);
        if (empty($ent['features']['subfleet_sync_power'])) {
            return response()->json(['success' => false, 'message' => 'Saved Presets & Undo Last Sync are permanent Tier 3 Flagship exclusives.'], 403);
        }
        $res = SubfleetSyncService::savePreset(
            (string) $request->input('name', ''),
            (array) $request->input('subfleet_ids', []),
            (string) $request->input('match_mode', 'typerating'),
            (string) $request->input('airline_mode', 'same_airline'),
            (array) $request->input('airline_ids', []),
            filter_var($request->input('active_only', true), FILTER_VALIDATE_BOOLEAN)
        );
        return response()->json($res, !empty($res['success']) ? 200 : 422);
    }

    public function deleteSyncPreset(int $id): JsonResponse
    {
        $ent = DrmEntitlements::current(false);
        if (empty($ent['features']['subfleet_sync_power'])) {
            return response()->json(['success' => false, 'message' => 'Saved Presets & Undo Last Sync are permanent Tier 3 Flagship exclusives.'], 403);
        }
        $res = SubfleetSyncService::deletePreset($id);
        return response()->json($res);
    }

    public function previewFlightTimeFix(Request $request): JsonResponse
    {
        $ent = DrmEntitlements::current(false);
        if (empty($ent['features']['route_time_fixer'])) {
            return response()->json(['success' => false, 'message' => 'Old Route Time Estimator Fixer is a permanent Tier 3 Flagship exclusive.'], 403);
        }
        $mode = (string) $request->input('mode', 'missing_only');
        $activeOnly = filter_var($request->input('active_only', true), FILTER_VALIDATE_BOOLEAN);
        $res = RouteEstimatorService::previewFlightTimeFix($mode, $activeOnly);
        unset($res['updates']);
        return response()->json($res, !empty($res['success']) ? 200 : 422);
    }

    public function executeFlightTimeFix(Request $request): JsonResponse
    {
        $ent = DrmEntitlements::current(false);
        if (empty($ent['features']['route_time_fixer'])) {
            return response()->json(['success' => false, 'message' => 'Old Route Time Estimator Fixer is a permanent Tier 3 Flagship exclusive.'], 403);
        }
        $mode = (string) $request->input('mode', 'missing_only');
        $activeOnly = filter_var($request->input('active_only', true), FILTER_VALIDATE_BOOLEAN);
        $res = RouteEstimatorService::executeFlightTimeFix($mode, $activeOnly);
        return response()->json($res, !empty($res['success']) ? 200 : 422);
    }

    public function claimExecutiveTrial(Request $request): RedirectResponse
    {
        $vaName = trim((string) $request->input('va_name', config('app.name', 'Virtual Airline')));
        $email  = trim((string) $request->input('admin_email', optional(auth()->user())->email ?? ''));
        $res = DrmEntitlements::claimExecutiveTrial($vaName, $email);
        if (!empty($res['success'])) {
            flash()->success($res['message']);
        } else {
            flash()->error($res['message']);
        }
        return redirect()->route('afterburner.admin.index');
    }

    public function revertToStable(): RedirectResponse
    {
        $res = UpdateManager::revertToLastStable();
        if (!empty($res['success'])) {
            flash()->success($res['message']);
        } else {
            flash()->error($res['message']);
        }
        return redirect()->route('afterburner.admin.index');
    }

    public function saveCompanionGitHubPat(Request $request): RedirectResponse
    {
        if ($request->input('clear_github_pat') === '1') {
            ClientSettings::save(['github_pat_classic' => '']);
            foreach (array_keys(CompanionModuleManager::MODULES) as $mk) {
                \Illuminate\Support\Facades\Cache::forget('rr_companion_gh_' . strtolower($mk));
            }
            flash()->success('GitHub Personal Access Token (classic) cleared from your local database.');
            return redirect()->route('afterburner.admin.index');
        }

        $pat = trim((string) $request->input('github_pat_classic', ''));
        if ($pat === '') {
            flash()->error('Please paste a valid GitHub Personal Access Token (classic) with repo scope.');
            return redirect()->route('afterburner.admin.index');
        }

        ClientSettings::save(['github_pat_classic' => $pat]);
        foreach (array_keys(CompanionModuleManager::MODULES) as $mk) {
            \Illuminate\Support\Facades\Cache::forget('rr_companion_gh_' . strtolower($mk));
        }
        flash()->success('GitHub Personal Access Token (classic) encrypted & saved locally! Private companion repositories can now be checked and updated.');
        return redirect()->route('afterburner.admin.index');
    }

    public function installCompanionModule(Request $request): RedirectResponse
    {
        $moduleKey = trim((string) $request->input('module_key', ''));
        $res = CompanionModuleManager::installOrUpdate($moduleKey);
        if (!empty($res['success'])) {
            flash()->success($res['message']);
        } else {
            flash()->error($res['message']);
        }
        return redirect()->route('afterburner.admin.index');
    }

    public function resolveMoveRequest(Request $request, int $id): RedirectResponse
    {
        $decision = (string) $request->input('decision', 'deny');
        $notes = (string) $request->input('admin_notes', '');
        $adminId = (int) (optional(auth()->user())->id ?? 0);
        $res = TravelDispatchService::resolveMoveRequest($id, $decision, $adminId, $notes);
        if (!empty($res['success'])) {
            flash()->success($res['message']);
        } else {
            flash()->error($res['message']);
        }
        return redirect()->route('afterburner.admin.index');
    }

    public function saveVaFeatureToggles(Request $request): RedirectResponse
    {
        if (ClientSettings::VA_FEATURE_TOGGLES_UNDER_CONSTRUCTION) {
            flash()->warning('VA On-Demand Feature Toggles are currently Under Construction and will be unlocked in an upcoming release.');
            return redirect()->route('afterburner.admin.index');
        }

        $ent = $this->getEntitlements(true);
        $licensed = (array) ($ent['licensed_features'] ?? $ent['features'] ?? []);
        $enabledInput = $request->input('va_enabled_features', []);
        if (!is_array($enabledInput)) {
            $enabledInput = [];
        }

        $disabled = [];
        foreach ($licensed as $fKey => $hasAccess) {
            if ($hasAccess && empty($enabledInput[$fKey])) {
                $disabled[] = (string) $fKey;
            }
        }

        ClientSettings::saveVaDisabledFeatures($disabled);
        flash()->success('VA On-Demand Feature Toggles saved! (' . count($disabled) . ' entitled feature(s) disabled on demand).');
        return redirect()->route('afterburner.admin.index');
    }

    public function saveModuleSettings(Request $request): RedirectResponse
    {

        ClientSettings::save([
            'discord_staff_webhook'       => $request->input('discord_staff_webhook', ''),
            'discord_public_webhook'      => $request->input('discord_public_webhook', ''),
            'max_open_requests_per_pilot' => $request->input('max_open_requests_per_pilot', '0'),
            'pilot_cooldown_minutes'      => $request->input('pilot_cooldown_minutes', '0'),
            'range_overrides_json'        => $request->input('range_overrides_json', ''),
            'digest_enabled'              => $request->input('digest_enabled', '0'),
            'digest_window_hours'         => (string) max(1, min(720, (int) $request->input('digest_window_hours', 24))),
            'digest_recipient_email'      => trim((string) $request->input('digest_recipient_email', '')),
            'show_simbrief_with_paxstudio'     => $request->input('show_simbrief_with_paxstudio', '0'),
            'wingman_include_taxi_time'        => $request->has('wingman_include_taxi_time') ? '1' : '0',
            'wingman_auto_type_request'        => $request->has('wingman_auto_type_request') ? '1' : '0',
            'wingman_free_transfer_enabled'    => $request->has('wingman_free_transfer_enabled') ? '1' : '0',
            'wingman_free_transfer_no_plane'   => $request->has('wingman_free_transfer_no_plane') ? '1' : '0',
            'wingman_free_transfer_with_plane'    => $request->has('wingman_free_transfer_with_plane') ? '1' : '0',
            'wingman_warn_airline_not_at_airport' => $request->has('wingman_warn_airline_not_at_airport') ? '1' : '0',
            'companion_admin_pilots'      => trim((string) $request->input('companion_admin_pilots', '')),
            'update_drop_folder' => trim((string) $request->input('update_drop_folder', 'afterburner_updates')),
        ]);

        flash()->success('RouteRequest Dispatch Settings (Discord Webhooks, Cooldown & Max Open Requests) saved!');
        return redirect()->route('afterburner.admin.index');
    }

    public function testDiscordWebhooks(): RedirectResponse
    {

        $res = DiscordNotifier::testWebhooks();
        if (!empty($res['success'])) {
            flash()->success($res['message']);
        } else {
            flash()->error($res['message']);
        }

        return redirect()->route('afterburner.admin.index');
    }

    public function saveLicenseKey(Request $request): RedirectResponse
    {

        $key = trim((string) $request->input('license_key', ''));
        DrmEntitlements::saveLicenseKey($key);
        \Modules\AfterburnerDispatch\Support\InstallTelemetry::pingIfDue('activated', true);
        $ent = DrmEntitlements::current(true);

        if ($key === '') {
            flash()->info('License key cleared from database settings.');
        } elseif (!empty($ent['valid'])) {
            flash()->success('License Key saved and verified! Active Edition: ' . ($ent['tier_label'] ?? 'Verified'));
        } else {
            flash()->warning('License Key saved, but could not be verified with the Master DRM Server yet.');
        }

        return redirect()->route('afterburner.admin.index');
    }

    public function claimFreeLicense(Request $request): RedirectResponse
    {

        $vaName = trim((string) $request->input('va_name', config('app.name', 'Virtual Airline')));
        $adminEmail = trim((string) $request->input('admin_email', optional(auth()->user())->email ?? ''));

        $res = DrmEntitlements::claimFreeKey($vaName, $adminEmail);

        if (!empty($res['success'])) {
            flash()->success($res['message'] . ' Key: ' . $res['license_key']);
        } else {
            flash()->error($res['message'] ?? 'Could not provision Free Tier 1 key.');
        }

        return redirect()->route('afterburner.admin.index');
    }

    public function startCheckout(Request $request): RedirectResponse
    {

        $provider = strtolower(trim((string) $request->input('provider', 'square')));
        $tier     = strtolower(trim((string) $request->input('tier', 'executive')));
        $cycle    = strtolower(trim((string) $request->input('billing_cycle', 'lifetime')));
        $vaName   = trim((string) $request->input('va_name', config('app.name', 'Virtual Airline')));
        $email    = trim((string) $request->input('admin_email', optional(auth()->user())->email ?? ''));
        $retUrl   = route('afterburner.admin.index');
        $promo    = strtoupper(trim((string) $request->input('promo_code', '')));

        $billing = [
            'billing_country' => strtoupper(trim((string) $request->input('billing_country', ''))),
            'billing_state'   => strtoupper(trim((string) $request->input('billing_state', ''))),
            'billing_address' => trim((string) $request->input('billing_address', '')),
            'billing_city'    => trim((string) $request->input('billing_city', '')),
            'billing_zip'     => trim((string) $request->input('billing_zip', '')),
        ];
        $res = DrmEntitlements::createCheckoutSession($provider, $tier, $cycle, $vaName, $email, $retUrl, $promo, $billing);

        if (!empty($res['success']) && !empty($res['checkout_url'])) {
            return redirect()->away($res['checkout_url']);
        }

        flash()->error($res['message'] ?? 'Could not start checkout session.');
        return redirect()->route('afterburner.admin.index');
    }

    public function checkUpdate(Request $request): RedirectResponse
    {
        $info = UpdateManager::check(true);

        if (!empty($info['error'])) {
            flash()->warning('GitHub Update Check (' . $info['repo'] . '): ' . $info['error']);
        } elseif (!empty($info['update_available'])) {
            flash()->info(
                'Update Available! Version v' . $info['latest_version'] .
                (!empty($info['is_prerelease']) ? ' [PRE-RELEASE]' : '') .
                ' is ready on GitHub (' . $info['repo'] . ' — Channel: ' . ($info['channel'] ?? 'Stable') . ').'
            );
        } else {
            flash()->success(
                'RouteRequest is up to date! Installed Version: v' . $info['current_version'] .
                ' (Channel: ' . ($info['channel'] ?? 'Stable') . ').'
            );
        }

        return redirect()->route('afterburner.admin.index');
    }

        public function installFromDropFolder(Request $request): RedirectResponse
    {
        if ($request->filled('update_drop_folder')) {
            ClientSettings::save(['update_drop_folder' => trim((string) $request->input('update_drop_folder'))]);
        }
        $result = UpdateManager::installFromDropFolder();
        if (!empty($result['success'])) {
            flash()->success($result['message']);
        } else {
            flash()->error($result['message']);
        }
        return redirect()->route('afterburner.admin.index');
    }

    public function installUpdate(Request $request): RedirectResponse
    {
        $result = UpdateManager::installLatestUpdate();

        if (!empty($result['success'])) {
            flash()->success($result['message']);
        } else {
            flash()->error($result['message']);
        }

        return redirect()->route('afterburner.admin.index');
    }

    /**
     * Marks a RouteRequest as Completed (No More Routes) without creating any additional flights.
     * Supports zero-reload AJAX (collapses drawer & updates status badge) and standard form POST.
     */
    public function markCompleted(Request $request, int $id)
    {
        $this->ensureColumnsExist();
        $isAjax = $request->expectsJson() || $request->ajax() || $request->boolean('ajax_mode');

        $routeRequest = RouteRequest::with(['user', 'dep_airport', 'arr_airport', 'flight.airline'])->findOrFail($id);
        $genFlights = $routeRequest->generated_flight_models;

        if ($genFlights->isEmpty() && empty($routeRequest->arr_airport_id)) {
            $err = 'Cannot mark Completed before at least one flight is generated.';
            if ($isAjax) {
                return response()->json(['success' => false, 'message' => $err], 422);
            }
            flash()->error($err);
            return redirect()->route('afterburner.admin.index', ['open_gen' => $id]);
        }

        $routeRequest->status = 'completed';
        $routeRequest->save();

        $summaryParts = [];
        foreach ($genFlights as $gf) {
            $code = optional($gf->airline)->icao ?? optional($gf->airline)->code ?? '';
            $summaryParts[] = "{$code}{$gf->flight_number} ({$gf->dpt_airport_id} -> {$gf->arr_airport_id})";
        }
        $summaryText = !empty($summaryParts) ? implode(', ', $summaryParts) : ($routeRequest->dep_airport_id . ' -> ' . ($routeRequest->arr_airport_id ?: 'ANY'));

        $recipients = array_unique(array_filter([
            $routeRequest->recipient_email,
            config('afterburner.recipient_email', 'admin@flyfantasyair.net') ?: 'admin@flyfantasyair.net',
            optional($routeRequest->user)->email,
        ]));

        app()->terminating(function () use ($routeRequest, $recipients, $summaryText) {
            try {
                if (!empty($recipients)) {
                    Mail::to($recipients)->send(new RouteRequestSubmittedMail($routeRequest, true));
                }
            } catch (\Throwable $e) {
                Log::error('RouteRequest Background MarkCompleted Email Error: ' . $e->getMessage());
            }
            try {
                DiscordNotifier::notifyPublicCompleted($routeRequest, $summaryText);
            } catch (\Throwable $e2) {}
        });

        if ($isAjax) {
            return response()->json([
                'success' => true,
                'message' => 'Request #' . $routeRequest->id . ' marked Completed (No More Routes). Pilot email & Discord notifications dispatched!',
            ]);
        }

        flash()->success('Request #' . $routeRequest->id . ' marked Completed (No More Routes) and pilot notified!');
        return redirect()->route('afterburner.admin.index');
    }

    public function installPaxStudioUpdate(Request $request): RedirectResponse
    {
        $res = UpdateManager::installPaxStudioUpdate();
        if (!empty($res['success'])) {
            flash()->success($res['message']);
        } else {
            flash()->error($res['message']);
        }
        return redirect()->route('afterburner.admin.index');
    }

    public function destroy(int $id): RedirectResponse
    {
        $routeRequest = RouteRequest::findOrFail($id);
        $routeRequest->delete();

        flash()->success('Route request deleted.');
        return redirect()->route('afterburner.admin.index');
    }

    public function bulkCleanup(Request $request): RedirectResponse
    {
        $days = max(1, min(365, (int) $request->input('older_than_days', 30)));
        $cutoff = now()->subDays($days);
        $deleted = RouteRequest::whereIn('status', ['completed', 'cancelled', 'rejected'])
            ->where('updated_at', '<', $cutoff)
            ->delete();

        flash()->success("Bulk Cleanup complete: removed {$deleted} resolved route request(s) older than {$days} days.");
        return redirect()->route('afterburner.admin.index');
    }

    public function checkDispatchGuard(Request $request): JsonResponse
    {
        $ent = DrmEntitlements::current(false);
        if (empty($ent['features']['subfleet_dispatch_guard'])) {
            return response()->json(['success' => false, 'message' => 'Subfleet Range & Runway Guardrail is not yet unlocked for your tier.'], 403);
        }
        $dep = (string) $request->input('dep_airport_id', '');
        $arr = (string) $request->input('arr_airport_id', '');
        $sfIds = is_array($request->input('subfleet_ids')) ? $request->input('subfleet_ids') : [];
        $res = RouteEstimatorService::evaluateDispatchGuard($dep, $arr, $sfIds);
        return response()->json($res, !empty($res['success']) ? 200 : 422);
    }

    public function previewDispatchDigest(Request $request): JsonResponse
    {
        $ent = DrmEntitlements::current(false);
        if (empty($ent['features']['daily_dispatch_digest'])) {
            return response()->json(['success' => false, 'message' => 'Scheduled Batch Route Digest is not yet unlocked for your tier.'], 403);
        }
        $hours = max(1, min(720, (int) $request->input('hours', 24)));
        return response()->json([
            'success' => true,
            'summary' => \Modules\AfterburnerDispatch\Support\DispatchDigestService::buildSummary($hours),
        ]);
    }

    public function sendDispatchDigest(Request $request): RedirectResponse
    {
        $cs = ClientSettings::all();
        $hours = max(1, min(720, (int) $request->input('hours', (int) ($cs['digest_window_hours'] ?? 24))));
        $res = \Modules\AfterburnerDispatch\Support\DispatchDigestService::sendDigest($hours, true);
        if (!empty($res['success'])) {
            flash()->success($res['message']);
        } else {
            flash()->error($res['message'] ?? 'Unable to send Batch Route Digest.');
        }
        return redirect()->route('afterburner.admin.index');
    }

    public function createSubfleetFare(Request $request): JsonResponse
    {
        $ent = DrmEntitlements::current(false);
        if (empty($ent['features']['subfleet_creator_single']) && empty($ent['features']['subfleet_creator_bulk'])) {
            return response()->json(['success' => false, 'message' => 'Subfleet Creator is not yet unlocked for your current tier.'], 403);
        }
        return response()->json(\Modules\AfterburnerDispatch\Support\SubfleetCreatorService::createFareCode($request->all()));
    }

    public function executeSubfleetCreator(Request $request): JsonResponse
    {
        $ent = DrmEntitlements::current(false);
        $allowSingle = !empty($ent['features']['subfleet_creator_single']);
        $allowBulk = !empty($ent['features']['subfleet_creator_bulk']);
        if (!$allowSingle && !$allowBulk) {
            return response()->json(['success' => false, 'message' => 'Subfleet Creator is not yet unlocked for your current tier.'], 403);
        }
        return response()->json(\Modules\AfterburnerDispatch\Support\SubfleetCreatorService::executeCreate($request->all(), $allowBulk));
    }

    public function standardizeSubfleets(Request $request): JsonResponse
    {
        $ent = DrmEntitlements::current(false);
        if (empty($ent['features']['subfleet_creator_bulk'])) {
            return response()->json(['success' => false, 'message' => 'Existing Subfleet Standardizer requires Executive / Flagship bulk creator access.'], 403);
        }
        $updates = is_array($request->input('updates')) ? $request->input('updates') : [];
        $options = $request->only(['type_syntax', 'name_syntax', 'fix_cabins']);
        return response()->json(\Modules\AfterburnerDispatch\Support\SubfleetCreatorService::executeStandardize($updates, $options));
    }

    public function runSystemSelfTest(Request $request): JsonResponse
    {
        return response()->json(\Modules\AfterburnerDispatch\Support\DispatchAnalyticsService::runSystemSelfTest());
    }

    public function saveSceneryOverride(Request $request): RedirectResponse
    {
        SchemaHelper::ensureRouteRequestsColumns();
        $icao = strtoupper(preg_replace('/[^A-Z0-9]/', '', trim((string) $request->input('icao', ''))) ?? '');
        $title = substr(trim((string) $request->input('title', '')), 0, 180);
        $url = substr(trim((string) $request->input('url', '')), 0, 500);
        if ($icao === '' || $title === '' || $url === '') {
            return redirect()->route('afterburner.admin.index')->with('error', 'ICAO, Title, and URL are required for a VA Scenery Pin.');
        }
        \Illuminate\Support\Facades\DB::table('afterburner_scenery_overrides')->insert([
            'icao'         => $icao,
            'simulator'    => substr(trim((string) $request->input('simulator', 'all')), 0, 40),
            'tier'         => in_array((string) $request->input('tier', 'freeware'), ['freeware', 'payware'], true) ? (string) $request->input('tier') : 'freeware',
            'title'        => $title,
            'compat_type'  => in_array((string) $request->input('compat_type', 'native'), ['native', 'compatible'], true) ? (string) $request->input('compat_type') : 'native',
            'compat_label' => substr(trim((string) $request->input('compat_label', '')), 0, 120),
            'url'          => $url,
            'instructions' => substr(trim((string) $request->input('instructions', '')), 0, 500),
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);
        \Modules\AfterburnerDispatch\Support\SceneryService::reportOverrideToServer([
            'icao'        => $icao,
            'simulator'   => (string) $request->input('simulator', 'all'),
            'tier'        => (string) $request->input('tier', 'freeware'),
            'title'       => $title,
            'url'         => $url,
            'source_type' => 'admin_override',
        ]);
        return redirect()->route('afterburner.admin.index')->with('success', "VA Recommended Scenery pinned for {$icao}.");
    }

    public function deleteSceneryOverride(int $id): RedirectResponse
    {
        if (\Illuminate\Support\Facades\Schema::hasTable('afterburner_scenery_overrides')) {
            \Illuminate\Support\Facades\DB::table('afterburner_scenery_overrides')->where('id', $id)->delete();
        }
        return redirect()->route('afterburner.admin.index')->with('success', "Removed VA Scenery Pin #{$id}.");
    }

    public function requestDomainChange(Request $request): RedirectResponse
    {
        $key = DrmEntitlements::getLicenseKey();
        if ($key === '') {
            return redirect()->route('afterburner.admin.index')->with('error', 'Activate a license key before requesting a URL transfer or testing slot.');
        }
        try {
            $resp = \Illuminate\Support\Facades\Http::withHeaders([
                'X-Afterburner-License' => $key,
                'X-Afterburner-Domain'  => url(''),
                'Accept'                => 'application/json',
            ])->timeout(8)->post(DrmEntitlements::getBaseApi() . '/domain/request', [
                'slot'           => (string) $request->input('slot', 'live'),
                'request_type'   => (string) $request->input('request_type', 'transfer'),
                'requested_host' => (string) $request->input('requested_host', ''),
                'reason'         => (string) $request->input('reason', ''),
            ]);
            $json = $resp->json() ?? [];
            if ($resp->successful() && !empty($json['success'])) {
                return redirect()->route('afterburner.admin.index')->with('success', (string) ($json['message'] ?? 'Domain change request submitted!'));
            }
            return redirect()->route('afterburner.admin.index')->with('error', (string) ($json['error'] ?? 'Could not submit domain request.'));
        } catch (\Throwable $e) {
            return redirect()->route('afterburner.admin.index')->with('error', 'AfterburnerServer unreachable: ' . $e->getMessage());
        }
    }


    public function purgeLocalSceneryCache(): RedirectResponse
    {
        $cnt = \Modules\AfterburnerDispatch\Support\SceneryService::purgeLocalCache();
        return redirect()->route('afterburner.admin.index')->with('success', "Cleared {$cnt} locally cached airport scenery record(s).");
    }


    public function approveTypeRatingRequest(Request $request, int $id): RedirectResponse
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('afterburner_typerating_requests')) {
            return redirect()->route('afterburner.admin.index');
        }
        $req = \Illuminate\Support\Facades\DB::table('afterburner_typerating_requests')->where('id', $id)->first();
        if (!$req) {
            return redirect()->route('afterburner.admin.index')->with('error', 'Type Rating request not found.');
        }

        // Attach Type Rating to pilot in phpVMS 7 (typerating_user pivot)
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('typerating_user')) {
                $exists = \Illuminate\Support\Facades\DB::table('typerating_user')
                    ->where('typerating_id', (int) $req->typerating_id)
                    ->where('user_id', (int) $req->user_id)
                    ->exists();
                if (!$exists) {
                    \Illuminate\Support\Facades\DB::table('typerating_user')->insert([
                        'typerating_id' => (int) $req->typerating_id,
                        'user_id'       => (int) $req->user_id,
                    ]);
                }
            }
        } catch (\Throwable $e) {}

        // If no subfleet type is linked to this Type Rating in phpVMS 7, automatically create & link it!
        $createdSubfleetType = '';
        $trRow = \Illuminate\Support\Facades\Schema::hasTable('typeratings')
            ? \Illuminate\Support\Facades\DB::table('typeratings')->where('id', (int) $req->typerating_id)->first()
            : null;
        try {
            $hasLinkedSf = \Illuminate\Support\Facades\Schema::hasTable('typerating_subfleet')
                && \Illuminate\Support\Facades\DB::table('typerating_subfleet')->where('typerating_id', (int) $req->typerating_id)->exists();
            if (!$hasLinkedSf && $trRow && \Illuminate\Support\Facades\Schema::hasTable('subfleets')) {
                $pilotUser = \App\Models\User::find((int) $req->user_id);
                $airlineId = $pilotUser && (int) ($pilotUser->airline_id ?? 0) > 0
                    ? (int) $pilotUser->airline_id
                    : (int) (\App\Models\Airline::where('active', true)->value('id') ?: \App\Models\Airline::value('id') ?: 1);

                $baseType = strtoupper(trim((string) ($trRow->type ?? ('TR' . $req->typerating_id))));
                $reserved = [];
                $uniqueType = \Modules\AfterburnerDispatch\Support\SubfleetCreatorService::resolveUniqueSubfleetType($baseType, $reserved);
                $sfName = trim((string) ($trRow->name ?? $uniqueType));
                $simbriefIcao = strtoupper(preg_replace('/[^A-Z0-9]/', '', explode('.', $baseType)[0]) ?? '');

                $sf = new \App\Models\Subfleet();
                $sf->airline_id = $airlineId;
                $sf->type = substr($uniqueType, 0, 50);
                $sf->name = substr($sfName !== '' ? $sfName : $uniqueType, 0, 50);
                $sf->fuel_type = 1;
                if ($simbriefIcao !== '' && strlen($simbriefIcao) <= 4) {
                    $sf->simbrief_type = $simbriefIcao;
                }
                $sf->save();

                if (\Illuminate\Support\Facades\Schema::hasTable('typerating_subfleet')) {
                    \Illuminate\Support\Facades\DB::table('typerating_subfleet')->updateOrInsert(
                        ['typerating_id' => (int) $req->typerating_id, 'subfleet_id' => $sf->id],
                        ['typerating_id' => (int) $req->typerating_id, 'subfleet_id' => $sf->id]
                    );
                }
                $createdSubfleetType = (string) $sf->type;
            }
        } catch (\Throwable $e) {}

        $adminNotes = trim((string) $request->input('admin_notes', ''));
        $finalNote = $adminNotes !== ''
            ? substr($adminNotes, 0, 500)
            : ($createdSubfleetType !== '' ? "Approved & auto-created phpVMS 7 subfleet type {$createdSubfleetType}." : 'Approved & granted to pilot profile.');

        \Illuminate\Support\Facades\DB::table('afterburner_typerating_requests')->where('id', $id)->update([
            'status'      => 'approved',
            'admin_notes' => $finalNote,
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
            'updated_at'  => now(),
        ]);

        try {
            $u = \App\Models\User::find((int) $req->user_id);
            \Modules\AfterburnerDispatch\Support\DiscordNotifier::notifyTypeRatingReviewed([
                'approved'              => true,
                'pilot_name'            => $u ? ($u->ident . ' — ' . $u->name_private) : ('User #' . $req->user_id),
                'typerating_label'      => $trRow ? ($trRow->type . ' — ' . $trRow->name) : ('TR #' . $req->typerating_id),
                'admin_notes'           => $finalNote,
                'created_subfleet_type' => $createdSubfleetType,
            ]);
        } catch (\Throwable $e) {}

        $msg = 'Type Rating request #' . $id . ' approved and granted to pilot.';
        if ($createdSubfleetType !== '') {
            $msg .= ' Auto-created & linked missing phpVMS 7 subfleet type: ' . $createdSubfleetType . '.';
        }
        return redirect()->route('afterburner.admin.index')->with('success', $msg);
    }

    public function denyTypeRatingRequest(Request $request, int $id): RedirectResponse
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('afterburner_typerating_requests')) {
            return redirect()->route('afterburner.admin.index');
        }
        $req = \Illuminate\Support\Facades\DB::table('afterburner_typerating_requests')->where('id', $id)->first();
        $adminNotes = trim((string) $request->input('admin_notes', ''));
        $finalNote = $adminNotes !== '' ? substr($adminNotes, 0, 500) : 'Denied by staff.';
        \Illuminate\Support\Facades\DB::table('afterburner_typerating_requests')->where('id', $id)->update([
            'status'      => 'denied',
            'admin_notes' => $finalNote,
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
            'updated_at'  => now(),
        ]);

        try {
            if ($req) {
                $u = \App\Models\User::find((int) $req->user_id);
                $trRow = \Illuminate\Support\Facades\Schema::hasTable('typeratings')
                    ? \Illuminate\Support\Facades\DB::table('typeratings')->where('id', (int) $req->typerating_id)->first()
                    : null;
                \Modules\AfterburnerDispatch\Support\DiscordNotifier::notifyTypeRatingReviewed([
                    'approved'         => false,
                    'pilot_name'       => $u ? ($u->ident . ' — ' . $u->name_private) : ('User #' . $req->user_id),
                    'typerating_label' => $trRow ? ($trRow->type . ' — ' . $trRow->name) : ('TR #' . $req->typerating_id),
                    'admin_notes'      => $finalNote,
                ]);
            }
        } catch (\Throwable $e) {}

        return redirect()->route('afterburner.admin.index')->with('success', 'Type Rating request #' . $id . ' denied.');
    }

    public function approveScenerySubmission(Request $request, int $id): RedirectResponse
    {
        SchemaHelper::ensureRouteRequestsColumns();
        $sub = \Illuminate\Support\Facades\DB::table('afterburner_scenery_submissions')->where('id', $id)->first();
        if (!$sub) {
            return redirect()->route('afterburner.admin.index')->with('error', 'Scenery submission not found.');
        }
        \Illuminate\Support\Facades\DB::table('afterburner_scenery_overrides')->insert([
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
        \Illuminate\Support\Facades\DB::table('afterburner_scenery_submissions')->where('id', $id)->update([
            'status'      => 'approved',
            'admin_notes' => substr(trim((string) $request->input('admin_notes', 'Approved & pinned to VA overrides.')), 0, 400),
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
            'updated_at'  => now(),
        ]);
        \Modules\AfterburnerDispatch\Support\SceneryService::reportOverrideToServer([
            'icao'        => $sub->icao,
            'simulator'   => $sub->simulator ?: 'all',
            'tier'        => $sub->tier ?: 'freeware',
            'title'       => $sub->title,
            'url'         => $sub->url,
            'source_type' => 'pilot_submission',
        ]);
        return redirect()->route('afterburner.admin.index')->with('success', "Approved & pinned {$sub->title} ({$sub->icao}) and sent storefront link to AfterburnerServer for review.");
    }

    public function denyScenerySubmission(Request $request, int $id): RedirectResponse
    {
        SchemaHelper::ensureRouteRequestsColumns();
        \Illuminate\Support\Facades\DB::table('afterburner_scenery_submissions')->where('id', $id)->update([
            'status'      => 'denied',
            'admin_notes' => substr(trim((string) $request->input('admin_notes', 'Denied by staff.')), 0, 400),
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
            'updated_at'  => now(),
        ]);
        return redirect()->route('afterburner.admin.index')->with('success', "Scenery submission #{$id} denied.");
    }

    public function listPartnerVas(): JsonResponse
    {
        return response()->json(\Modules\AfterburnerDispatch\Support\MultiplayerLobbyService::listPartnerVas());
    }

    public function createPartnerInvite(): JsonResponse
    {
        return response()->json(\Modules\AfterburnerDispatch\Support\MultiplayerLobbyService::createPartnerInvite());
    }

    public function acceptPartnerInvite(Request $request): JsonResponse
    {
        $code = trim((string) $request->input('invite_code', ''));
        return response()->json(\Modules\AfterburnerDispatch\Support\MultiplayerLobbyService::acceptPartnerInvite($code));
    }

    public function removePartnerVa(Request $request): JsonResponse
    {
        $partner = trim((string) $request->input('partner_domain', ''));
        return response()->json(\Modules\AfterburnerDispatch\Support\MultiplayerLobbyService::removePartnerVa($partner));
    }
}
