@extends('app')
@section('title', 'Afterburner Dispatch')

@section('content')
@php
  if (empty($realworldAirlines) && class_exists(\Modules\AfterburnerDispatch\Support\RealWorldAirlines::class)) {
    $realworldAirlines = \Modules\AfterburnerDispatch\Support\RealWorldAirlines::all();
  }
@endphp
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="" />
<style>
  @media (max-width: 767.98px) {
    .rr-desktop-table { display: none !important; }
    .rr-mobile-card { display: block !important; }
  }
  @media (min-width: 768px) {
    .rr-desktop-table { display: table !important; }
    .rr-mobile-card { display: none !important; }
  }
  .rr-afterburner-badge {
    background: linear-gradient(90deg, #0284c7, #2563eb);
    color: #fff;
    padding: 2px 8px;
    border-radius: 4px;
    font-size: 11px;
    font-weight: 700;
  }

  .rr-wm-check {
    border: 1.5px solid #475569 !important;
    cursor: pointer;
  }
  .rr-wm-net-pill {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 3px 9px;
    border-radius: 6px;
    border: 1px solid #94a3b8;
    background: #ffffff;
    color: #0f172a;
    font-size: 12px;
    font-weight: 600;
    cursor: pointer;
    user-select: none;
  }
  .rr-wm-net-pill.rr-wm-disabled {
    opacity: 0.45;
    pointer-events: none;
  }
  .rr-tabs-shell {
    position: relative;
    display: flex;
    align-items: stretch;
    border-bottom: 2px solid #cbd5e1;
    margin: 0 0 12px 0;
    overflow: hidden;
  }
  .rr-tabs-nav {
    display: flex;
    flex-wrap: nowrap;
    overflow-x: auto;
    overflow-y: hidden;
    -webkit-overflow-scrolling: touch;
    scrollbar-width: none;
    -ms-overflow-style: none;
    scroll-behavior: smooth;
    gap: 6px;
    border-bottom: none;
    margin: 0;
    padding: 2px 4px 0 4px;
    flex: 1 1 auto;
    min-width: 0;
  }
  .rr-tabs-nav::-webkit-scrollbar {
    display: none;
    height: 0;
    width: 0;
  }
  .rr-tab-scroll-btn {
    appearance: none;
    flex: 0 0 30px;
    width: 30px;
    border: 1px solid #cbd5e1;
    border-bottom: none;
    border-radius: 6px 6px 0 0;
    background: #e2e8f0;
    color: #0f172a;
    font-size: 18px;
    font-weight: 700;
    line-height: 1;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    transition: background-color 0.15s ease, opacity 0.15s ease;
    z-index: 2;
    padding: 0;
  }
  .rr-tab-scroll-btn:hover {
    background: #cbd5e1;
    color: #0284c7;
  }
  .rr-tab-scroll-btn.rr-scroll-hidden {
    display: none;
  }
  .rr-tab-btn {
    flex: 0 0 auto;
    white-space: nowrap;
    appearance: none;
    background: #f1f5f9;
    border: 1px solid #cbd5e1;
    border-bottom: none;
    border-radius: 6px 6px 0 0;
    padding: 8px 14px;
    font-size: 13px;
    font-weight: 600;
    color: #334155;
    cursor: pointer;
    margin-bottom: -2px;
    transition: background-color 0.15s ease, color 0.15s ease;
    display: inline-flex;
    align-items: center;
    gap: 6px;
  }
  .rr-tab-btn:hover {
    background: #e2e8f0;
    color: #0f172a;
  }
  .rr-tab-btn.rr-tab-active {
    background: #ffffff;
    color: #0284c7;
    border-color: #0284c7;
    border-top: 3px solid #0284c7;
    border-bottom: 2px solid #ffffff;
  }
  .rr-tab-badge {
    display: inline-block;
    padding: 1px 6px;
    border-radius: 10px;
    font-size: 11px;
    font-weight: 700;
    background: #e2e8f0;
    color: #334155;
  }
  .rr-tab-btn.rr-tab-active .rr-tab-badge {
    background: #0284c7;
    color: #ffffff;
  }
  .rr-tab-pane {
    display: none;
  }
  .rr-tab-pane.rr-tab-pane-active {
    display: block;
  }
  /* v4.0.0: Pilot Frontend Formatting Polish & Community Queue Upvoting */
  .rr-tabs-nav { gap: 4px; margin-bottom: 14px; }
  .rr-tab-btn { padding: 8px 13px; border-radius: 7px 7px 0 0; line-height: 1.25; }
  .rr-card-clean { border-radius: 8px; overflow: hidden; box-shadow: 0 1px 3px rgba(15, 23, 42, 0.06); }
  .rr-card-clean .card-header { padding: 10px 14px !important; }
  .rr-card-clean table.table th { font-size: 12px; text-transform: uppercase; letter-spacing: 0.03em; padding: 9px 10px; white-space: nowrap; }
  .rr-card-clean table.table td { padding: 9px 10px; vertical-align: middle; }
  .rr-upvote-btn {
    display: inline-flex; align-items: center; gap: 5px;
    padding: 4px 10px; border-radius: 999px; font-size: 12px; font-weight: 600;
    border: 1px solid #cbd5e1; background: #f8fafc; color: #334155;
    cursor: pointer; transition: all 0.15s ease;
  }
  .rr-upvote-btn:hover { border-color: #0284c7; color: #0284c7; background: #f0f9ff; }
  .rr-upvote-btn.rr-upvoted { border-color: #0284c7; background: #0284c7; color: #ffffff; }


  /* v4.0.0: Travel & Aircraft Repositioning Modal (inherits VA theme font) */
  #rr_travel_modal_backdrop {
    position: fixed;
    inset: 0;
    background: rgba(15, 23, 42, 0.72);
    z-index: 9999;
    display: none;
    align-items: center;
    justify-content: center;
    padding: 14px;
  }
  #rr_travel_modal_card {
    background: #ffffff;
    color: #0f172a;
    border-radius: 10px;
    max-width: 680px;
    width: 100%;
    max-height: 90vh;
    overflow-y: auto;
    box-shadow: 0 20px 50px rgba(0, 0, 0, 0.35);
    border: 1px solid #cbd5e1;
  }


  /* v4.0.0: Unified Split Flight Chips (pure VA theme font inheritance) */
  .rr-flight-chips-wrap {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 5px;
    margin-top: 6px;
  }
  .rr-flight-chip {
    display: inline-flex;
    align-items: center;
    border-radius: 5px;
    overflow: hidden;
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.14);
    font-size: 0.78em;
    font-weight: 600;
    line-height: 1.25;
  }
  .rr-flight-chip-bid {
    background: #0284c7;
    color: #ffffff !important;
    padding: 3px 7px;
    text-decoration: none !important;
  }
  .rr-flight-chip-bid:hover { background: #0369a1; }
  .rr-flight-chip-pax {
    background: linear-gradient(90deg, #7c3aed, #4f46e5);
    color: #ffffff !important;
    padding: 3px 7px;
    text-decoration: none !important;
    border-left: 1px solid rgba(255, 255, 255, 0.25);
  }
  .rr-flight-chip-sb {
    background: #0f766e;
    color: #ffffff !important;
    padding: 3px 7px;
    text-decoration: none !important;
    border-left: 1px solid rgba(255, 255, 255, 0.25);
  }
  .rr-flight-chip-sb:hover { background: #115e59; }

  /* Accessibility & Frosted-Theme Contrast Pack (v5.0.0-beta.17.3) */
  .rr-tab-btn:focus-visible, .rr-tab-scroll-btn:focus-visible, .btn:focus-visible, input:focus-visible, select:focus-visible, textarea:focus-visible {
    outline: 3px solid #0284c7 !important;
    outline-offset: 2px !important;
  }
  .btn-outline-secondary {
    background-color: #f1f5f9 !important;
    border-color: #64748b !important;
    color: #0f172a !important;
    font-weight: 600 !important;
  }
  .btn-outline-secondary:hover {
    background-color: #334155 !important;
    border-color: #334155 !important;
    color: #ffffff !important;
  }
  body.rr-a11y-solid .card, body.rr-a11y-solid .rr-mobile-card, body.rr-a11y-solid .tab-pane {
    background: #ffffff !important;
    color: #0f172a !important;
    backdrop-filter: none !important;
  }
  body.rr-a11y-large {
    font-size: 115% !important;
  }
  body.rr-a11y-large .small, body.rr-a11y-large .btn-xs {
    font-size: 0.92rem !important;
  }
  @media (prefers-reduced-motion: reduce) {
    .rr-tabs-nav, *, *::before, *::after {
      scroll-behavior: auto !important;
      animation-duration: 0.01ms !important;
      transition-duration: 0.01ms !important;
    }
  }

</style>

<div style="display:flex;justify-content:flex-end;gap:6px;margin-bottom:6px;flex-wrap:wrap;" aria-label="Display Accessibility Controls">
  <button type="button" class="btn btn-xs btn-outline-secondary" onclick="rrToggleA11ySolid()" title="Switch frosted cards to solid high-contrast white">&#9680; Solid Cards</button>
  <button type="button" class="btn btn-xs btn-outline-secondary" onclick="rrToggleA11yLarge()" title="Increase dispatch text size by 15%">A+ Large Text</button>
</div>
<div class="rr-tabs-shell">
  <button type="button" class="rr-tab-scroll-btn rr-scroll-hidden" id="rr_fe_tab_left" aria-label="Scroll tabs left">&lsaquo;</button>
  <div class="rr-tabs-nav" id="rr_pilot_tabs">
  <button type="button" class="rr-tab-btn rr-tab-active" data-rr-tab="fe_request" onclick="rrSwitchPilotTab('fe_request')">
    <i class="fas fa-route"></i> Request a New Route
  </button>
  <button type="button" class="rr-tab-btn" data-rr-tab="fe_history" onclick="rrSwitchPilotTab('fe_history')">
    <i class="fas fa-history"></i> My Requested Routes <span class="rr-tab-badge">{{ count($myRequests) }}</span>
  </button>
  @if(!empty($drmEntitlements['features']['community_queue']))
    <button type="button" class="rr-tab-btn" data-rr-tab="fe_community" onclick="rrSwitchPilotTab('fe_community')">
      <i class="fas fa-fire"></i> Community Queue <span class="rr-tab-badge">{{ isset($communityQueue) ? count($communityQueue) : 0 }}</span>
    </button>
  @endif
  <button type="button" class="rr-tab-btn" data-rr-tab="fe_ratings" onclick="rrSwitchPilotTab('fe_ratings')">
    <i class="fas fa-certificate"></i> My Signed-Off Type Ratings <span class="rr-tab-badge">{{ $pilotTypeRatings->count() }}</span>
  </button>
  <button type="button" class="rr-tab-btn" data-rr-tab="fe_scenery" onclick="rrSwitchPilotTab('fe_scenery')">
    <i class="fas fa-map-marked-alt"></i> Scenery Lookup
  </button>
  <button type="button" class="rr-tab-btn" data-rr-tab="fe_multiplayer" onclick="rrSwitchPilotTab('fe_multiplayer'); rrLoadMpLobbies(true); rrLoadCompanionHub();">
    <i class="fas fa-users"></i> Multiplayer &amp; Wingman <span id="rr_mp_unread_badge" class="badge rounded-pill bg-danger ms-1 d-none" title="Active / Unchecked Multiplayer Sessions">0</span>
  </button>
  <button type="button" class="rr-tab-btn" data-rr-tab="fe_pairing" onclick="rrSwitchPilotTab('fe_pairing')">
    <i class="fas fa-project-diagram"></i> Crew Pairing &amp; Charter
  </button>
  <button type="button" class="rr-tab-btn" data-rr-tab="fe_weather" onclick="rrSwitchPilotTab('fe_weather'); rrLoadWeatherScout('all');">
    <i class="fas fa-cloud-sun-rain"></i> Weather Scout
  </button>
  <button type="button" class="rr-tab-btn" data-rr-tab="fe_sayintentions" onclick="rrSwitchPilotTab('fe_sayintentions')" title="SayIntentions.AI & RavenEFB — Under Construction (Waiting Approval)">
    <i class="fas fa-headset"></i> SayIntentions / RavenEFB <span class="badge bg-warning text-dark ms-1" style="font-size:10px;">🚧</span>
  </button>
  <button type="button" class="rr-tab-btn" style="margin-left:auto;background:#0e7490;color:#fff;border-color:#0e7490;" onclick="rrOpenBoardingPassModal()" title="Issue a shareable Thermal Boarding Pass">
    <i class="fas fa-ticket-alt"></i> Boarding Pass
  </button>
  <button type="button" class="rr-tab-btn" style="background:#0f172a;color:#fff;border-color:#0f172a;" onclick="rrOpenMobilePairModal()" title="Pair your phone with Afterburner REST API v1">
    <i class="fas fa-qrcode"></i> Pair Mobile App
  </button>
  </div>
  <button type="button" class="rr-tab-scroll-btn rr-scroll-hidden" id="rr_fe_tab_right" aria-label="Scroll tabs right">&rsaquo;</button>
</div>

@php
  $rrReleaseTs = strtotime('2026-12-19 00:00:00 UTC');
  $rrReleaseExpiresTs = $rrReleaseTs + (21 * 86400);
  $rrShowReleaseBar = (time() >= $rrReleaseTs && time() < $rrReleaseExpiresTs);
@endphp
@if($rrShowReleaseBar)
<div id="rr_whats_new_fe_bar" class="alert alert-info py-2 px-3 mb-3 d-flex justify-content-between align-items-start flex-wrap gap-2 small" style="border-left: 4px solid #0284c7; background: #f0f9ff; color: #0c4a6e;">
  <div>
    <strong>&#10024; What&rsquo;s New in Afterburner: The Wingman Update (v5.0.0-beta.17.3)</strong>
    <span class="badge bg-primary ms-1">Released Dec 19, 2026</span>
    <span class="text-muted ms-1">(Shown for 21 days &bull; until Jan 9, 2027)</span>
    <div class="mt-1">
      &bull; <strong>Wingman Group Flights &amp; Shared Cockpit</strong> with airline terminal/section parking, seniority gates, weather runways &amp; live multi-network ATC checks.
      &bull; <strong>Ready to Fly Auto-Update</strong> re-verifies open stands before pushback on VATSIM, IVAO, SayIntentions.AI, POSCON, PilotEdge &amp; BeyondATC.
      &bull; <strong>SkyAdventures &amp; PaxStudio Crew Hub</strong> + <strong>Pilot Quarterly &amp; Annual Recaps</strong>.
      &bull; <strong>Clean Scrollbar-Free Tab Strip</strong> with &lsaquo;/&rsaquo; arrows &amp; high-contrast Wingman controls.
    </div>
  </div>
  <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2" onclick="localStorage.setItem('rr_wn_fe_500b6','1');document.getElementById('rr_whats_new_fe_bar').style.display='none';">&times; Dismiss</button>
</div>
<script>if (localStorage.getItem('rr_wn_fe_500b6') === '1') { var _b = document.getElementById('rr_whats_new_fe_bar'); if (_b) _b.style.display = 'none'; }</script>
@endif

<div class="row">
  <div id="rr_tab_pane_fe_request" class="col-12 mb-3 rr-tab-pane rr-tab-pane-active">
    <div class="card mb-3 rr-card-clean">
      <div class="card-header p-2 d-flex justify-content-between align-items-center">
        <h5 class="m-0">
          <i class="fas fa-route me-1"></i>
          Request a New Route
        </h5>
        <span class="rr-afterburner-badge" title="Afterburner Dispatch Suite v5.0.0-beta.17.3 (Local IndexedDB Engine)">
          <i class="fas fa-bolt me-1"></i>v5.0.0-beta.17.3 Afterburner
        </span>
      </div>

      @if($pilotTypeRatings->isEmpty())
        <div class="card-body p-3">
          @include('flash::message')
          <div class="alert alert-warning mb-0">
            <h6 class="fw-bold mb-1">
              <i class="fas fa-exclamation-triangle me-1"></i> No Signed-Off Type Ratings Found
            </h6>
            <p class="small mb-0">
              You do not currently hold any active Type Ratings on your pilot profile. Please contact Staff / Training to have your Type Rating(s) assigned before submitting a route request.
            </p>
          </div>
        </div>
        <div class="card-footer p-1 text-end">
          <button type="button" class="btn btn-sm btn-secondary" disabled>
            <i class="fas fa-lock me-1"></i> Type Rating Required
          </button>
        </div>
      @else
        
{{-- v5.0.0-beta.17.3: Pilot Simulator Onboarding + SkyAdventures Bridge + Multi-Sim Scenery Panel --}}
@php
  $rrPilotSims = $pilotPrefs['simulators'] ?? [];
  $rrSceneryPref = $pilotPrefs['scenery_pref'] ?? 'both';
  $rrNeedsSimOnboard = !empty($pilotPrefs['needs_onboarding']);
@endphp
<div id="rr_sim_prefs_card" class="card mb-3" style="border:1px solid {{ $rrNeedsSimOnboard ? '#f59e0b' : '#cbd5e1' }};background:{{ $rrNeedsSimOnboard ? '#fffbeb' : '#f8fafc' }};border-radius:6px;padding:12px;">
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;">
    <div>
      <strong>&#127918; Dispatch Simulator &amp; Scenery Options</strong>
      @if($rrNeedsSimOnboard)
        <span class="badge bg-warning text-dark ms-1">First-Use / Upgrade Setup — Select Your Simulator(s)</span>
      @else
        <span class="text-muted ms-1" style="font-size:12px;">Active: {{ implode(', ', array_map(fn($k) => $supportedSimulators[$k] ?? $k, $rrPilotSims)) }}</span>
      @endif
    </div>
    <button type="button" class="btn btn-xs btn-outline-secondary" onclick="var el=document.getElementById('rr_sim_prefs_body');el.style.display=(el.style.display==='none'?'block':'none');">Configure Simulators</button>
  </div>
  <div id="rr_sim_prefs_body" style="margin-top:10px;display:{{ $rrNeedsSimOnboard ? 'block' : 'none' }};">
    <div style="display:flex;flex-wrap:wrap;gap:10px;margin-bottom:8px;">
      @foreach(($supportedSimulators ?? []) as $sKey => $sLabel)
        <label style="font-size:12px;font-weight:500;cursor:pointer;">
          <input type="checkbox" class="rr-sim-cb" value="{{ $sKey }}" {{ in_array($sKey, $rrPilotSims, true) ? 'checked' : '' }}> {{ $sLabel }}
        </label>
      @endforeach
    </div>
    <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
      <select id="rr_scenery_pref_sel" class="form-control form-control-sm" style="width:auto;font-size:12px;">
        @foreach(($sceneryPrefsList ?? []) as $pKey => $pLabel)
          <option value="{{ $pKey }}" {{ $rrSceneryPref === $pKey ? 'selected' : '' }}>{{ $pLabel }}</option>
        @endforeach
      </select>
      <label id="rr_gsx_profile_wrap" title="Check for GSX / GSX Pro airport profiles (requires MSFS 2024 PC, MSFS 2020 PC, Prepar3D v6, or Prepar3D v5)" style="font-size:12px;font-weight:500;margin:0;display:inline-flex;align-items:center;gap:4px;cursor:pointer;">
        <input type="checkbox" id="rr_gsx_profile_cb" onchange="rrOnGsxToggle()"> Check GSX Profiles
      </label>
      <button type="button" class="btn btn-sm btn-primary" onclick="rrSavePilotSimPrefs()">Save Simulator Preferences</button>
      <span id="rr_sim_prefs_msg" style="font-size:12px;"></span>
    </div>
  </div>
</div>

@if(!empty($skyAdventuresLegs))
  <div class="alert alert-info mb-3" style="font-size:12px;padding:10px 12px;">
    <strong>&#129517; SkyAdventures Active Tour Legs:</strong>
    @foreach($skyAdventuresLegs as $leg)
      <button type="button" class="btn btn-xs btn-primary ms-1 mb-1" onclick="rrPrefillSkyAdventureLeg('{{ $leg['dep_icao'] }}','{{ $leg['arr_icao'] }}')">
        {{ $leg['tour_name'] }} &bull; Leg #{{ $leg['leg_order'] }} ({{ $leg['dep_icao'] }} &rarr; {{ $leg['arr_icao'] }})
      </button>
    @endforeach
  </div>
@endif

<div id="rr_scenery_panel" style="display:none;border:1px solid #bfdbfe;background:#eff6ff;border-radius:6px;padding:12px;margin-bottom:14px;font-size:12px;">
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;">
    <strong>&#127758; Origin &amp; Destination Scenery Availability &amp; Ratings</strong>
    <div>
      <span class="text-muted" style="font-size:11px;margin-right:6px;">Verified across storefronts &bull; Default sim editions listed</span>
      <button type="button" class="btn btn-xs btn-outline-primary py-0 px-2" onclick="rrRefreshSceneryPanel(null, true)">&#8635; Refresh Cache</button>
    </div>
  </div>
  <div id="rr_scenery_body">Select departure and arrival airports to view simulator-specific scenery &amp; reviews.</div>
</div>

<form method="POST" action="{{ route('afterburner.store') }}" id="rr_pilot_form">
          @csrf
          <div class="card-body p-3">
            @include('flash::message')

            @if($errors->any())
              <div class="alert alert-danger p-2 mb-2 small">
                <ul class="mb-0 ps-3">
                  @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                  @endforeach
                </ul>
              </div>
            @endif

            <!-- 1. Pilot's Signed-Off Native Type Rating -->
            <div class="mb-3">
              <label class="form-label small fw-bold">
                <i class="fas fa-id-badge text-primary me-1"></i> Type Rating <span class="text-danger">*</span>
              </label>
              <select
                name="typerating_id"
                id="typerating_id"
                class="form-control select2 @error('typerating_id') is-invalid @enderror"
                style="width: 100%;"
                required
              >
                <option value="">-- Select Your Signed-Off Type Rating --</option>
                @foreach($pilotTypeRatings as $tr)
                  <option value="{{ $tr->id }}" {{ (string) old('typerating_id', $defaultTr) === (string) $tr->id ? 'selected' : '' }}>
                    {{ $tr->type }} — {{ $tr->name }}
                  </option>
                @endforeach
              </select>
            </div>

            <!-- 2. Real-World / Charter Airline Counterpart (Hydrated via Local IndexedDB or Server Fallback) -->
            <div class="mb-3">
              <label class="form-label small fw-bold">
                <i class="fas fa-globe-americas text-primary me-1"></i> Real Airline / Operator <span class="text-danger">*</span>
              </label>
              <div id="rr_op_specialty_filters" class="d-flex flex-wrap align-items-center gap-1 mb-2" style="font-size: 11px;">
                <span class="text-muted me-1">Specialty Filter (click to cycle <strong>Any → Only → Hide</strong>):</span>
                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2" data-spec="cargo" data-state="any" onclick="rrCycleOpSpecFilter(this)">&#128230; Cargo: Any</button>
                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2" data-spec="heli" data-state="any" onclick="rrCycleOpSpecFilter(this)">&#128641; Helicopter: Any</button>
                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2" data-spec="amb" data-state="any" onclick="rrCycleOpSpecFilter(this)">&#128657; Air Ambulance: Any</button>
                <button type="button" class="btn btn-xs btn-link py-0 px-1 text-decoration-none" onclick="rrResetOpSpecFilters()">Reset</button>
              </div>
              <select
                name="realworld_airline"
                id="realworld_airline"
                class="form-control select2 @error('realworld_airline') is-invalid @enderror"
                onchange="toggleOtherAirline(this.value)"
                style="width: 100%;"
                required
              >
                <option value="">-- Select Real-World, Personal or Charter Operator --</option>
            <option value="Personal / Private Owner (PVT)">Personal / Private Owner (PVT) — GA / Piston / Private</option>
                @foreach($realworldAirlines as $groupLabel => $operators)
                  <optgroup label="{{ $groupLabel }}">
                    @foreach($operators as $val => $label)
                      <option value="{{ $val }}" {{ old('realworld_airline') === $val ? 'selected' : '' }}>
                        {{ $label }}
                      </option>
                    @endforeach
                  </optgroup>
                @endforeach
                <optgroup label="Unlisted Real-World / Charter Operator">
                  <option value="OTHER" {{ old('realworld_airline') === 'OTHER' ? 'selected' : '' }}>
                    Other Real-World / Charter Operator (Specify Below)...
                  </option>
                </optgroup>
              </select>
            </div>

            <div class="mb-3" id="other_airline_wrapper" style="{{ old('realworld_airline') === 'OTHER' ? '' : 'display: none;' }}">
              <label class="form-label small fw-bold">Specify Operator Name &amp; ICAO <span class="text-danger">*</span></label>
              <input
                type="text"
                name="realworld_airline_other"
                id="realworld_airline_other"
                class="form-control @error('realworld_airline_other') is-invalid @enderror"
                placeholder="Enter operator name & ICAO..."
                value="{{ old('realworld_airline_other') }}"
              >
            </div>

            <!-- 3. Starting Airport (Required — Powered by Local IndexedDB 0ms Search) -->
            <div class="mb-3">
              <label class="form-label small fw-bold">
                <i class="fas fa-plane-departure text-success me-1"></i> Starting Airport <span class="text-danger">*</span>
              </label>
              <select
                name="dep_airport_id"
                id="dep_airport_id"
                class="form-control airport_search @error('dep_airport_id') is-invalid @enderror"
                style="width: 100%;"
                required
              >
                <option value="">-- Type ICAO (KLAX), IATA (LAX), or City --</option>
                @if($defaultDep)
                  <option value="{{ $defaultDep }}" selected>
                    {{ $defaultDep }}{{ $defaultDepAirport && $defaultDepAirport->iata ? ' / ' . $defaultDepAirport->iata : '' }} — {{ $defaultDepAirport ? $defaultDepAirport->name : 'Selected Airport' }}
                  </option>
                @endif
              </select>
            </div>

            <!-- 4. Ending Airport (Optional — Powered by Local IndexedDB 0ms Search) -->
            <div class="mb-3">
              <label class="form-label small fw-bold">
                <i class="fas fa-plane-arrival text-info me-1"></i> Ending Airport
              </label>
              <select
                name="arr_airport_id"
                id="arr_airport_id"
                class="form-control airport_search @error('arr_airport_id') is-invalid @enderror"
                style="width: 100%;"
              >
                <option value="">-- Optional: Leave Blank for ANY Destination --</option>
                @if($defaultArr)
                  <option value="{{ $defaultArr }}" selected>
                    {{ $defaultArr }}{{ $defaultArrAirport && $defaultArrAirport->iata ? ' / ' . $defaultArrAirport->iata : '' }} — {{ $defaultArrAirport ? $defaultArrAirport->name : 'Selected Airport' }}
                  </option>
                @endif
              </select>
            </div>

            <!-- v4.0.0: Live Duplicate Route Detection & Community Merge -->
            @if(!empty($drmEntitlements['features']['duplicate_route_guard']))
              <div id="rr_duplicate_guard_box" class="alert alert-warning py-2 px-3 mb-3 small" style="display: none;"></div>
            @endif

            <!-- v4.0.0: Interactive Great-Circle Map, Auto-Block-Time Estimator & Aircraft Range Guardrail -->
            <div id="rr_gc_map_panel" class="mb-3 rounded border" style="display: none; background: #f8fafc; overflow: hidden;">
              <div class="p-2 d-flex justify-content-between align-items-center flex-wrap gap-2" style="background: #e0f2fe; border-bottom: 1px solid #bae6fd;">
                <div class="small fw-bold" style="color: #0369a1;">
                  <i class="fas fa-globe-americas me-1"></i>
                  <span id="rr_gc_route_title">DEP ➔ ARR</span>
                </div>
                <div class="d-flex flex-wrap gap-2 small">
                  <span class="badge bg-primary" id="rr_gc_dist_badge">0 NM</span>
                  <span class="badge bg-success" id="rr_gc_time_badge">Est. Block: 0h 00m</span>
                  <span class="badge bg-secondary" id="rr_gc_range_badge">Max Range: —</span>
                </div>
              </div>
                            <div id="rr_pilot_leaflet_map" style="height: 315px; width: 100%;"></div>
              @if(!empty($drmEntitlements['features']['vatsim_atc_overlay']))
                <div class="p-1 px-2 border-top d-flex justify-content-between align-items-center flex-wrap gap-2 small">
                  <span id="rr_vatsim_status" class="text-muted">Live Human-Controlled ATC Overlays (VATSIM &amp; IVAO) available</span>
                  <div class="d-flex gap-1 flex-wrap">
                    <button type="button" id="rr_btn_vatsim_atc" class="btn btn-xs btn-outline-success py-0 px-2" onclick="window.rrToggleAtcNetwork && window.rrToggleAtcNetwork('vatsim')">
                      &#128225; VATSIM ATC
                    </button>
                    <button type="button" id="rr_btn_ivao_atc" class="btn btn-xs btn-outline-primary py-0 px-2" onclick="window.rrToggleAtcNetwork && window.rrToggleAtcNetwork('ivao')">
                      &#128225; IVAO ATC
                    </button>
                  </div>
                </div>
              @else
                <div class="p-1 px-2 border-top d-flex justify-content-between align-items-center small text-muted" style="background: #f1f5f9;">
                  <span>&#128274; Live Human-Controlled ATC Overlays (VATSIM &amp; IVAO) &mdash; Paid Editions Only</span>
                </div>
              @endif

              <!-- Range Guardrail Warning + FR24/FA Real-World Check (ONLY shown when route exceeds max range) -->
              <div id="rr_range_guardrail_box" class="p-2" style="display: none; background: #fef2f2; border-top: 2px solid #dc2626; font-size: 12px;">
                <div class="fw-bold text-danger mb-1" id="rr_range_guardrail_title">
                  &#9888; Aircraft Range Guardrail Triggered
                </div>
                <div id="rr_range_fr24_status" class="mb-1 text-dark">
                  <i class="fas fa-spinner fa-spin me-1"></i> Checking FlightAware &amp; Flightradar24 for real-world flights on this route...
                </div>
                <div id="rr_range_override_wrap" class="form-check mt-1" style="display: none;">
                  <input class="form-check-input" type="checkbox" id="rr_range_override_cb" name="range_override_confirmed" value="1">
                  <label class="form-check-label fw-bold text-danger" for="rr_range_override_cb">
                    I confirm this route uses an extended-range variant / charter exception and want to submit anyway.
                  </label>
                </div>
              </div>
            </div>

            <!-- 5. Trip Options: Return Flight (Round-Trip) & Multiple Destinations -->
            <div class="p-2 mb-3 rounded border bg-light bg-opacity-10">
              <div class="form-check mb-2">
                <input type="hidden" name="request_return" value="0">
                <input
                  class="form-check-input"
                  type="checkbox"
                  name="request_return"
                  id="request_return"
                  value="1"
                  {{ old('request_return') ? 'checked' : '' }}
                >
                <label class="form-check-label small fw-bold" for="request_return">
                  <i class="fas fa-exchange-alt text-success me-1"></i>
                  Also Request Return Flight (Round-Trip back to Starting Airport)
                </label>
                <div class="text-muted" style="font-size: 11px;">
                  Leave unchecked if you only want a One-Way flight without returning to the same airport.
                </div>
              </div>

              <div class="form-check mb-0">
                <input type="hidden" name="multiple_destinations" value="0">
                <input
                  class="form-check-input"
                  type="checkbox"
                  name="multiple_destinations"
                  id="multiple_destinations"
                  value="1"
                  onchange="toggleMultipleDestinations(this.checked)"
                  {{ old('multiple_destinations') ? 'checked' : '' }}
                >
                <label class="form-check-label small fw-bold" for="multiple_destinations">
                  <i class="fas fa-project-diagram text-primary me-1"></i>
                  Request Multiple Destinations (Requires Ending Airport to be ANY / Open — Max 4 Return Pairs)
                </label>
              </div>
            </div>

            <!-- Target Notification Email -->
            @if(config('afterburner.allow_custom_recipient', false))
              <div class="mb-3">
                <label class="form-label small fw-bold">Send To Email <span class="text-danger">*</span></label>
                <input
                  type="email"
                  name="recipient_email"
                  id="recipient_email"
                  class="form-control"
                  value="{{ old('recipient_email', $defaultEmail) }}"
                  required
                >
              </div>
            @else
              <input type="hidden" name="recipient_email" value="{{ $defaultEmail }}">
            @endif

            <!-- Pilot Remarks / FlightAware Links -->
            <div class="mb-2">
              <label class="form-label small fw-bold">
                Route Remarks / FlightAware Link(s)
              </label>
              <textarea
                name="notes"
                id="notes"
                rows="2"
                class="form-control"
                placeholder="Optional: Paste 1 or 2 FlightAware flight links (outbound/return), preferred destinations, or remarks..."
              >{{ old('notes') }}</textarea>
            </div>
          </div>

          <div class="card-footer p-2 d-flex justify-content-between align-items-center flex-wrap gap-1">
            <div class="small text-muted">
              <span id="rr_cache_status_badge" class="badge bg-secondary text-white">
                <i class="fas fa-bolt me-1"></i>Syncing Local Cache...
              </span>
              <button type="button" class="btn btn-link btn-sm p-0 ms-1 text-decoration-none small" onclick="window.RRAfterburnerCache && window.RRAfterburnerCache.forceRefresh()" title="Force refresh local airport & airline cache">
                &#8635; Refresh
              </button>
            </div>
            <button type="submit" class="btn btn-sm bg-primary text-white">
              <i class="fas fa-check me-1"></i> Submit Route Request
            </button>
          </div>
        </form>
      @endif
    </div>

  </div>

  <!-- Tab 3: Pilot's Signed-Off Type Ratings Summary Card -->
  
  



{{-- Afterburner v5.0.0-beta.17.3: Group Flight Lobbies, Gate Deconfliction, Shared Cockpit & Cross-VA Alliance --}}
<div id="rr_tab_pane_fe_multiplayer" class="rr-tab-pane">
  <div class="row g-3">
    <div class="col-lg-5">
      <div class="card shadow-sm h-100" style="border-left:4px solid #8b5cf6;">
        <div class="card-body">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <h5 class="mb-0"><i class="fas fa-fighter-jet me-1"></i> Create Multiplayer Lobby</h5>
            <span class="badge bg-dark">Wingman v5.0.0-beta.17.3</span>
          </div>
          <p class="small text-muted mb-2">Launch a Group Flight (auto-deconflicted gates G1, G2, G3...) or a Shared Cockpit (Captain + FO) session.</p>
          <div class="row g-2 mb-2">
            <div class="col-6">
              <label class="form-label small fw-bold mb-1">Mode</label>
              <select id="rr_mp_mode" class="form-select form-select-sm">
                <option value="group_flight">Group Flight (Wingman)</option>
                <option value="shared_cockpit">Shared Cockpit (PF/PM)</option>
              </select>
            </div>
            <div class="col-6">
              <label class="form-label small fw-bold mb-1">Scope</label>
              <select id="rr_mp_scope" class="form-select form-select-sm">
                <option value="va">This VA Only</option>
                <option value="partner">Partner VAs Only</option>
                <option value="alliance">Cross-VA Alliance</option>
              </select>
            </div>
            <div class="col-6">
              <label class="form-label small fw-bold mb-1">DEP ICAO</label>
              <input type="text" id="rr_mp_dep" class="form-control form-control-sm text-uppercase" maxlength="4" value="{{ Auth::user()->curr_airport_id ?? '' }}" placeholder="KLAX">
            </div>
            <div class="col-6">
              <label class="form-label small fw-bold mb-1">ARR ICAO</label>
              <input type="text" id="rr_mp_arr" class="form-control form-control-sm text-uppercase" maxlength="4" placeholder="KMRY">
            </div>
            <div class="col-12">
              <div class="p-2 rounded border" style="background:rgba(255,255,255,0.78);border-color:#94a3b8 !important;">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-1">
                  <span class="small fw-bold" style="color:#0f172a;">ATC Network(s) <span class="fw-normal text-muted">(Select all that apply)</span></span>
                  <label class="form-check-label small fw-bold d-inline-flex align-items-center gap-1 mb-0" style="color:#b91c1c;cursor:pointer;">
                    <input type="checkbox" id="rr_mp_offline_only" class="form-check-input rr-wm-check mt-0" onchange="rrToggleMpOffline(this.checked)">
                    Offline Only (No Online ATC)
                  </label>
                </div>
                <div id="rr_mp_atc_group" class="d-flex flex-wrap gap-1 mb-1">
                  <label class="rr-wm-net-pill"><input type="checkbox" class="form-check-input rr-wm-check rr-mp-atc-cb mt-0" value="VATSIM" checked onchange="rrSyncMpAtcState()"> VATSIM</label>
                  <label class="rr-wm-net-pill"><input type="checkbox" class="form-check-input rr-wm-check rr-mp-atc-cb mt-0" value="IVAO" onchange="rrSyncMpAtcState()"> IVAO</label>
                  <label class="rr-wm-net-pill"><input type="checkbox" class="form-check-input rr-wm-check rr-mp-atc-cb mt-0" value="SayIntentions.AI" onchange="rrSyncMpAtcState()"> SayIntentions.AI</label>
                  <label class="rr-wm-net-pill"><input type="checkbox" class="form-check-input rr-wm-check rr-mp-atc-cb mt-0" value="POSCON" onchange="rrSyncMpAtcState()"> POSCON</label>
                  <label class="rr-wm-net-pill"><input type="checkbox" class="form-check-input rr-wm-check rr-mp-atc-cb mt-0" value="PilotEdge" onchange="rrSyncMpAtcState()"> PilotEdge</label>
                  <label class="rr-wm-net-pill"><input type="checkbox" class="form-check-input rr-wm-check rr-mp-atc-cb mt-0" value="BeyondATC" onchange="rrSyncMpAtcState()"> BeyondATC</label>
                </div>
                <div class="small" style="font-size:11px;color:#334155;">Any online ATC selection automatically checks open stands across VATSIM, IVAO &amp; SayIntentions.AI before assigning gates.</div>
              </div>
            </div>
            <div class="col-6">
              <label class="form-label small fw-bold mb-1">Sim Multiplayer Server (Optional)</label>
              <select id="rr_mp_sim_srv" class="form-select form-select-sm">
                <option value="">None (ATC Network Only)</option>
                <option value="MSFS West USA">MSFS West USA</option>
                <option value="MSFS East USA">MSFS East USA</option>
                <option value="MSFS North Europe">MSFS North Europe</option>
                <option value="MSFS West Europe">MSFS West Europe</option>
                <option value="MSFS SE Asia">MSFS SE Asia</option>
                <option value="JoinFS / X-Plane">JoinFS / X-Plane</option>
              </select>
            </div>
            <div class="col-6 d-flex align-items-end pb-1">
              <label class="form-check-label small fw-bold d-inline-flex align-items-center gap-1" style="cursor:pointer;">
                <input type="checkbox" id="rr_mp_taxi_on" class="form-check-input rr-wm-check mt-0" checked> Include Taxi Time
              </label>
            </div>
            @php
              $wmVaAirlines = [];
              try {
                $wmVaAirlines = \Illuminate\Support\Facades\DB::table('airlines')->where('active', 1)->orderBy('icao')->get(['icao', 'name'])->all();
              } catch (\Throwable $e) {}
            @endphp
            <div class="col-6">
              <label class="form-label small fw-bold mb-1">Airline (Terminal / Gate Match)</label>
              <select id="rr_mp_airline" class="form-select form-select-sm">
                <option value="*">Auto / Any VA Airline</option>
                <option value="PVT">PVT — Personal / Private Owner (GA / FBO / Heli)</option>
                @foreach($wmVaAirlines as $al)
                  <option value="{{ strtoupper($al->icao) }}">{{ strtoupper($al->icao) }} — {{ $al->name }}</option>
                @endforeach
              </select>
              <label class="form-check-label small mt-1">
                <input type="checkbox" id="rr_mp_custom_al_cb" class="form-check-input rr-wm-check" onchange="document.getElementById('rr_mp_custom_al_wrap').classList.toggle('d-none', !this.checked)">
                Use Custom / Standard ICAO
              </label>
              <div id="rr_mp_custom_al_wrap" class="d-none mt-1">
                <input type="text" id="rr_mp_custom_al" list="rr_std_airlines_dl" class="form-control form-control-sm text-uppercase" maxlength="4" placeholder="e.g. AAL, DAL, BAW, FDX">
                <datalist id="rr_std_airlines_dl">
                  <option value="PVT">Personal / Private Owner (GA / Private)</option>
                  <option value="AAL">American Airlines</option><option value="DAL">Delta Air Lines</option><option value="UAL">United Airlines</option>
                  <option value="SWA">Southwest Airlines</option><option value="JBU">JetBlue</option><option value="ASA">Alaska Airlines</option>
                  <option value="BAW">British Airways</option><option value="AFR">Air France</option><option value="DLH">Lufthansa</option>
                  <option value="KLM">KLM</option><option value="UAE">Emirates</option><option value="QTR">Qatar Airways</option>
                  <option value="ANA">All Nippon Airways</option><option value="JAL">Japan Airlines</option><option value="FDX">FedEx Express (Cargo)</option>
                  <option value="UPS">UPS Airlines (Cargo)</option><option value="GTI">Atlas Air (Cargo)</option><option value="EJA">NetJets (Private Jet)</option>
                  <option value="NJE">NetJets Europe (Private Jet)</option><option value="LXJ">Flexjet (Private Jet)</option>
                </datalist>
              </div>
            </div>
            <div class="col-6">
              <label class="form-label small fw-bold mb-1">Airport Section / Parking Zone</label>
              <select id="rr_mp_zone" class="form-select form-select-sm">
                <option value="auto">Auto-Suggest (Based on Aircraft)</option>
                <option value="gate">Passenger Gate (Terminal)</option>
                <option value="stand">Remote Stand</option>
                <option value="cargo">Cargo Area / Apron</option>
                <option value="private_jet">Private Jet / FBO Area</option>
                <option value="helipad">Helipad</option>
                <option value="ga">GA / Light Ramp</option>
              </select>
            </div>

            <div class="col-6">
              <label class="form-label small fw-bold mb-1">Aircraft</label>
              <input type="text" id="rr_mp_ac" class="form-control form-control-sm" placeholder="e.g. A320neo / PC-12">
            </div>
            <div class="col-6">
              <label class="form-label small fw-bold mb-1">Shared Cockpit Tool</label>
              <select id="rr_mp_sync" class="form-select form-select-sm">
                <option>None</option>
                <option>FS Copilot</option>
                <option>YourControls</option>
                <option>SmartCopilot</option>
                <option>Native</option>
              </select>
            </div>
            <div class="col-6">
              <label class="form-label small fw-bold mb-1">Departure UTC</label>
              <input type="text" id="rr_mp_utc" class="form-control form-control-sm" placeholder="18:00Z">
            </div>
            <div class="col-6">
              <label class="form-label small fw-bold mb-1">Voice Link (https://)</label>
              <input type="url" id="rr_mp_voice" class="form-control form-control-sm" placeholder="https://discord.gg/...">
            </div>
          </div>
          <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
            <button type="button" class="btn btn-sm fw-semibold text-white" style="background:#2563eb;border-color:#1d4ed8;white-space:nowrap;" onclick="rrCreateMpLobby()"><i class="fas fa-plus me-1"></i> Create Lobby</button>
            <button type="button" class="btn btn-sm fw-semibold text-white" style="background:#0284c7;border-color:#0369a1;white-space:nowrap;" onclick="rrPreviewWingmanSlot()"><i class="fas fa-parking me-1"></i> Check Gate &amp; Rating</button>
            <button type="button" class="btn btn-sm fw-semibold text-white" style="background:#15803d;border-color:#166534;white-space:nowrap;" onclick="rrWingmanFreeTransfer(false)" title="Free Transfer Pilot to Lobby Airport"><i class="fas fa-plane-departure me-1"></i> Free Transfer</button>
            <button type="button" class="btn btn-sm fw-semibold text-white" style="background:#334155;border-color:#1e293b;white-space:nowrap;" onclick="rrWingmanFreeTransfer(true)" title="Free Transfer With Plane (if VA allows)">+ Plane</button>
            <div class="input-group input-group-sm" style="width:auto;max-width:210px;">
              <input type="text" id="rr_mp_join_code" class="form-control form-control-sm text-uppercase fw-semibold" style="max-width:110px;background:#ffffff;color:#0f172a;border-color:#64748b;" placeholder="AB-7K4P">
              <button type="button" class="btn btn-sm fw-semibold text-white" style="background:#0f766e;border-color:#115e59;white-space:nowrap;" onclick="rrJoinMpCode()">Join Code</button>
            </div>
          </div>
          <div id="rr_wm_slot_banner" aria-live="polite" class="small mb-1"></div>
          <div id="rr_mp_msg" class="small text-primary"></div>
        </div>
      </div>
    </div>
    <div class="col-lg-7">
      <div class="card shadow-sm h-100">
        <div class="card-body">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <h5 class="mb-0"><i class="fas fa-broadcast-tower me-1"></i> Active Wingman &amp; Alliance Lobbies</h5>
            <button type="button" class="btn btn-xs btn-outline-secondary" onclick="rrLoadMpLobbies()"><i class="fas fa-sync"></i> Refresh</button>
          </div>
          <div id="rr_mp_list" class="small text-muted">Click Refresh to load active VA &amp; Cross-VA Alliance lobbies.</div>
        </div>
      </div>
    </div>
  </div>

  <div class="row g-3 mt-1">
    <div class="col-12">
      <div class="card shadow-sm" style="border-left:4px solid #0ea5e9;">
        <div class="card-body">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <h5 class="mb-0"><i class="fas fa-compass me-1"></i> SkyAdventures &amp; PaxStudio — Want to Join (Minimal Crew Hub)</h5>
            <div class="d-flex gap-2">
              <button type="button" class="btn btn-xs btn-outline-primary" onclick="rrLoadPilotRecap()"><i class="fas fa-trophy me-1"></i> My Recap</button>
              <button type="button" class="btn btn-xs btn-outline-secondary" onclick="rrLoadCompanionHub()"><i class="fas fa-sync"></i> Refresh Hub</button>
            </div>
          </div>
          <p class="small text-muted mb-2">Minimal read-only preview — complete all official sign-ups and loadsheets directly inside <strong>SkyAdventures</strong> or <strong>PaxStudio</strong>. Tap <em>Want to Join</em> or launch a Wingman Group Flight / Shared Cockpit lobby here.</p>
          <div id="rr_pilot_recap_box" class="alert alert-light border small d-none mb-2"></div>
          <div id="rr_companion_hub_list" class="small text-muted">Click Refresh Hub to view active SkyAdventures Tours/Series/Events and PaxStudio flights.</div>
        </div>
      </div>
    </div>
  </div>
</div>
<script>
window.rrSyncMpUnreadBadge = function(lobbies, markSeen) {
  var b = document.getElementById('rr_mp_unread_badge');
  if (!b) return;
  var codes = (lobbies || []).map(function(l){ return String(l.join_code || ''); }).filter(Boolean);
  var seen = {};
  try { seen = JSON.parse(localStorage.getItem('ab_mp_seen_codes_v1') || '{}') || {}; } catch (e) {}
  if (markSeen) {
    codes.forEach(function(c){ seen[c] = Date.now(); });
    try { localStorage.setItem('ab_mp_seen_codes_v1', JSON.stringify(seen)); } catch (e) {}
  }
  var unchecked = codes.filter(function(c){ return !seen[c]; }).length;
  var total = codes.length;
  if (unchecked > 0) {
    b.textContent = String(unchecked);
    b.className = 'badge rounded-pill bg-danger ms-1';
    b.title = unchecked + ' new / unchecked multiplayer session(s)';
  } else if (total > 0) {
    b.textContent = String(total);
    b.className = 'badge rounded-pill bg-secondary ms-1';
    b.title = total + ' active multiplayer session(s)';
  } else {
    b.className = 'badge rounded-pill bg-danger ms-1 d-none';
  }
};
(function() {
  function pollMpCount() {
    fetch('{{ route("afterburner.multiplayer.lobbies.index") }}', { headers: { 'Accept': 'application/json' } })
      .then(function(r){ return r.json(); })
      .then(function(d){
        var all = (d.lobbies || []).concat(d.alliance || []);
      window.rrSyncMpUnreadBadge(all, !!markSeen);
        var mpPane = document.getElementById('rr_tab_pane_fe_multiplayer');
        var isVisible = !!(mpPane && mpPane.classList.contains('active'));
        window.rrSyncMpUnreadBadge(all, isVisible);
      }).catch(function(){});
  }
  setTimeout(pollMpCount, 1200);
  setInterval(pollMpCount, 60000);
})();

window.rrLoadMpLobbies = function(markSeen) {
  var box = document.getElementById('rr_mp_list');
  if (!box) return;
  box.textContent = 'Loading active lobbies...';
  fetch('{{ route("afterburner.multiplayer.lobbies.index") }}', { headers: { 'Accept': 'application/json' } })
    .then(function(r){ return r.json(); })
    .then(function(d){
      var all = (d.lobbies || []).concat(d.alliance || []);
      if (!all.length) { box.innerHTML = '<div class="text-muted">No active lobbies yet — create one to start a Group Flight or Shared Cockpit session!</div>'; return; }
      var html = '';
      all.forEach(function(l){
        var badge = l.scope === 'partner' ? '<span class="badge bg-success">Partner VA</span>' : (l.scope === 'alliance' ? '<span class="badge bg-info text-dark">Alliance</span>' : '<span class="badge bg-primary">VA</span>');
        var modeBadge = l.mode === 'shared_cockpit' ? '<span class="badge bg-warning text-dark">Shared Cockpit</span>' : '<span class="badge bg-secondary">Group Flight</span>';
        var memHtml = (l.members || []).map(function(m){
          return '<span class="badge bg-light text-dark border me-1">' + m.pilot_handle + ' [' + m.assigned_gate + ' • ' + m.role + ' • ' + m.acars_phase + ']</span>';
        }).join('');
        html += '<div class="border rounded p-2 mb-2">'
          + '<div class="d-flex justify-content-between align-items-center">'
          + '<div><strong>' + l.join_code + '</strong> ' + badge + ' ' + modeBadge + ' — <strong>' + l.dep_icao + (l.arr_icao ? (' &rarr; ' + l.arr_icao) : '') + '</strong></div>'
          + '<div><button type="button" class="btn btn-xs btn-success me-1" onclick="rrJoinMpDirect(\'' + l.join_code + '\')">Join</button>'
          + '<button type="button" class="btn btn-xs btn-primary me-1" onclick="rrReadyToFlyMp(\'' + l.join_code + '\')" title="Auto-rechecks online ATC traffic & weather runway before pushback">Ready to Fly</button>'
          + '<button type="button" class="btn btn-xs fw-semibold text-white me-1" style="background:#0e7490;border-color:#155e75;" onclick="rrOpenTripScenery(\'' + (l.dep_icao || '') + '\',\'' + (l.arr_icao || '') + '\')" title="1-Click Full-Trip Scenery Check (DEP + ARR)">Scenery</button>'
          + '<button type="button" class="btn btn-xs btn-outline-danger" onclick="rrLeaveMpDirect(\'' + l.join_code + '\')">Leave</button></div>'
          + '</div>'
          + '<div class="small text-muted">' + l.title + ' • ' + l.network + (l.aircraft_type ? (' • ' + l.aircraft_type) : '') + '</div>'
          + '<div class="mt-1">' + memHtml + '</div></div>';
      });
      box.innerHTML = html;
    })
    .catch(function(){ box.textContent = 'Error loading lobbies.'; });
};
window.rrCreateMpLobby = function() {
  var msg = document.getElementById('rr_mp_msg');
  fetch('{{ route("afterburner.multiplayer.lobbies.store") }}', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
    body: JSON.stringify({
      mode: document.getElementById('rr_mp_mode').value,
      scope: document.getElementById('rr_mp_scope').value,
      dep_icao: document.getElementById('rr_mp_dep').value,
      arr_icao: document.getElementById('rr_mp_arr').value,
      network: rrGetSelectedMpNetworks().join(', '),
      aircraft_type: document.getElementById('rr_mp_ac').value,
      sync_tool: document.getElementById('rr_mp_sync').value,
      departure_utc: (document.getElementById('rr_mp_utc') || {}).value || '',
      voice_url: (document.getElementById('rr_mp_voice') || {}).value || '',
      offline_only: !!(document.getElementById('rr_mp_offline_only') && document.getElementById('rr_mp_offline_only').checked),
      include_taxi_time: !!(document.getElementById('rr_mp_taxi_on') && document.getElementById('rr_mp_taxi_on').checked),
      airline_icao: (document.getElementById('rr_mp_custom_al_cb') && document.getElementById('rr_mp_custom_al_cb').checked) ? ((document.getElementById('rr_mp_custom_al') || {}).value || '*') : ((document.getElementById('rr_mp_airline') || {}).value || '*'),
      parking_zone: (document.getElementById('rr_mp_zone') || {}).value || 'auto'
    })
  }).then(function(r){ return r.json(); }).then(function(res){
    if (msg) msg.textContent = res.message || 'Created.';
    rrLoadMpLobbies();
  });
};
window.rrJoinMpDirect = function(code) {
  var msg = document.getElementById('rr_mp_msg');
  var base = '{{ url("/afterburner/multiplayer/lobbies") }}';
  fetch(base + '/' + encodeURIComponent(code) + '/join', {
    method: 'POST',
    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' }
  }).then(function(r){ return r.json(); }).then(function(res){
    if (msg) msg.textContent = res.message || 'Joined.';
    rrLoadMpLobbies();
  });
};
window.rrJoinMpCode = function() {
  var code = (document.getElementById('rr_mp_join_code') || {}).value || '';
  if (code.trim()) rrJoinMpDirect(code.trim());
};



window.rrToggleMpOffline = function(isOffline) {
  var cbs = document.querySelectorAll('.rr-mp-atc-cb');
  cbs.forEach(function(cb) {
    if (isOffline) cb.checked = false;
    cb.disabled = !!isOffline;
    if (cb.parentElement) cb.parentElement.classList.toggle('rr-wm-disabled', !!isOffline);
  });
  var srv = document.getElementById('rr_mp_sim_srv');
  if (srv) {
    if (isOffline) srv.value = '';
    srv.disabled = !!isOffline;
  }
};
window.rrSyncMpAtcState = function() {
  var offCb = document.getElementById('rr_mp_offline_only');
  var anyChecked = Array.prototype.some.call(document.querySelectorAll('.rr-mp-atc-cb'), function(cb){ return cb.checked; });
  if (anyChecked && offCb && offCb.checked) {
    offCb.checked = false;
    rrToggleMpOffline(false);
  }
};
window.rrGetSelectedMpNetworks = function() {
  var off = !!(document.getElementById('rr_mp_offline_only') && document.getElementById('rr_mp_offline_only').checked);
  if (off) return ['Offline'];
  var nets = [];
  document.querySelectorAll('.rr-mp-atc-cb:checked').forEach(function(cb){ nets.push(cb.value); });
  var srv = (document.getElementById('rr_mp_sim_srv') || {}).value || '';
  if (srv) nets.push(srv);
  return nets.length ? nets : ['Offline'];
};

window.rrPreviewWingmanSlot = function() {
  var b = document.getElementById('rr_wm_slot_banner');
  if (!b) return;
  b.innerHTML = '<span class="text-muted">Checking VATSIM, IVAO, SayIntentions.AI traffic, METAR runway &amp; pilot rating...</span>';
  var dep = ((document.getElementById('rr_mp_dep') || {}).value || 'OPEN').trim().toUpperCase();
  var ac = ((document.getElementById('rr_mp_ac') || {}).value || '').trim().toUpperCase();
  var nets = rrGetSelectedMpNetworks();
  var off = !!(document.getElementById('rr_mp_offline_only') && document.getElementById('rr_mp_offline_only').checked);
  var taxi = !!(document.getElementById('rr_mp_taxi_on') && document.getElementById('rr_mp_taxi_on').checked);
  var useCustom = !!(document.getElementById('rr_mp_custom_al_cb') && document.getElementById('rr_mp_custom_al_cb').checked);
  var airlineIcao = useCustom ? (((document.getElementById('rr_mp_custom_al') || {}).value || '*').trim().toUpperCase()) : (((document.getElementById('rr_mp_airline') || {}).value || '*').trim().toUpperCase());
  var zone = (document.getElementById('rr_mp_zone') || {}).value || 'auto';
  fetch('{{ route("afterburner.multiplayer.slot_preview") }}', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
    body: JSON.stringify({ dep_icao: dep, aircraft_type: ac, networks: nets, offline_only: off || (nets.length === 1 && nets[0] === 'Offline'), include_taxi_time: taxi, airline_icao: airlineIcao, parking_zone: zone })
  }).then(function(r){ return r.json(); }).then(function(d){
    if (!d.success) { b.textContent = d.message || 'Preview failed.'; return; }
    var s = d.slot || {};
    if (s.airline_not_at_airport && s.airline_warning) {
      alert(s.airline_warning);
    }
    var html = '<div class="alert alert-light border py-1 px-2 mb-1"><strong>Assigned Open Stand:</strong> <code>' + s.gate + '</code> (' + s.stand_type + ' • ' + (s.airline_icao || '*') + ') &bull; <strong>Active Weather Runway:</strong> <code>' + s.active_runway + '</code> &bull; <strong>Taxi:</strong> ' + (s.include_taxi ? (s.est_taxi_min + ' min') : 'OFF') + ' &bull; <strong>Your Hours:</strong> ' + s.pilot_hours + 'h<br><span class="text-muted">' + ((s.occupancy && s.occupancy.atc_safe_note) || '') + '</span></div>';
    if (s.airline_not_at_airport && s.airline_warning) {
      html += '<div class="alert alert-warning py-1 px-2 mb-1">' + s.airline_warning + '</div>';
    }
    if (d.rating && !d.rating.rated && d.rating.warning) {
      html += '<div class="alert alert-warning py-1 px-2 mb-0 fw-bold">' + d.rating.warning + '</div>';
    }
    b.innerHTML = html;
  }).catch(function(){ b.textContent = 'Slot preview error.'; });
};
window.rrWingmanFreeTransfer = function(withPlane) {
  var dep = ((document.getElementById('rr_mp_dep') || {}).value || '').trim().toUpperCase();
  if (!dep || dep.length < 3) { alert('Enter a Departure ICAO first.'); return; }
  fetch('{{ url("/afterburner/multiplayer/lobbies/TRANSFER/free-transfer") }}', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
    body: JSON.stringify({ dep_icao: dep, with_plane: !!withPlane })
  }).then(function(r){ return r.json(); }).then(function(d){
    var b = document.getElementById('rr_wm_slot_banner');
    if (b) b.innerHTML = '<div class="alert ' + (d.success ? 'alert-success' : 'alert-danger') + ' py-1 px-2 mb-0">' + (d.message || '') + '</div>';
  });
};

window.rrLoadCompanionHub = function() {
  var box = document.getElementById('rr_companion_hub_list');
  if (!box) return;
  box.textContent = 'Loading SkyAdventures & PaxStudio hub...';
  fetch('{{ route("afterburner.companion_hub.index") }}', { headers: { 'Accept': 'application/json' } })
    .then(function(r){ return r.json(); })
    .then(function(d){
      var items = ((d.skyadventures && d.skyadventures.items) || []).concat((d.paxstudio && d.paxstudio.items) || []);
      if (!items.length) { box.innerHTML = '<div class="text-muted">No active SkyAdventures or PaxStudio items detected.</div>'; return; }
      var html = '';
      items.forEach(function(it){
        var srcBadge = it.source === 'skyadventures' ? '<span class="badge bg-success">SkyAdventures</span>' : '<span class="badge bg-info text-dark">PaxStudio</span>';
        var catBadge = '<span class="badge bg-secondary text-uppercase">' + it.category + '</span>';
        var suBadge = it.signed_up ? '<span class="badge bg-primary">Signed Up</span>' : '<span class="badge bg-light text-dark border">Not Signed Up</span>';
        html += '<div class="border rounded p-2 mb-2 d-flex justify-content-between align-items-center flex-wrap gap-2">'
          + '<div>' + srcBadge + ' ' + catBadge + ' ' + suBadge + ' <strong>' + it.title + '</strong>'
          + '<div class="small text-muted">' + it.dep_icao + ' &rarr; ' + it.arr_icao + (it.window_utc ? (' • ' + it.window_utc + 'Z') : '') + ' • Crew Interested: <strong>' + it.interest_count + '</strong></div></div>'
          + '<div class="d-flex gap-1 flex-wrap">'
          + '<a href="' + it.handoff_url + '" target="_blank" rel="noopener" class="btn btn-xs btn-outline-dark">' + it.handoff_label + ' &#8599;</a>'
          + '<button type="button" class="btn btn-xs ' + (it.want_to_join ? 'btn-warning' : 'btn-outline-warning') + '" onclick="rrToggleHubInterest(\'' + it.source + '\',\'' + it.category + '\',\'' + it.item_key + '\')">' + (it.want_to_join ? '&#9733; Want to Join' : '&#9734; Want to Join') + '</button>'
          + '<button type="button" class="btn btn-xs btn-outline-primary" onclick="rrPrefillMpFromHub(\'' + it.dep_icao + '\',\'' + it.arr_icao + '\')">Form Lobby</button>'
          + '</div></div>';
      });
      box.innerHTML = html;
    })
    .catch(function(){ box.textContent = 'Error loading companion hub.'; });
};
window.rrToggleHubInterest = function(source, cat, key) {
  fetch('{{ route("afterburner.companion_hub.interest") }}', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
    body: JSON.stringify({ source: source, category: cat, item_key: key })
  }).then(function(){ rrLoadCompanionHub(); });
};
window.rrPrefillMpFromHub = function(dep, arr) {
  var dEl = document.getElementById('rr_mp_dep');
  var aEl = document.getElementById('rr_mp_arr');
  if (dEl) dEl.value = dep === 'OPEN' ? '' : dep;
  if (aEl) aEl.value = arr === 'OPEN' ? '' : arr;
  var msg = document.getElementById('rr_mp_msg');
  if (msg) msg.textContent = 'Prefilled route ' + dep + ' -> ' + arr + ' in Create Lobby above!';
};
window.rrLoadPilotRecap = function() {
  var box = document.getElementById('rr_pilot_recap_box');
  if (!box) return;
  box.classList.remove('d-none');
  box.textContent = 'Loading your Afterburner Wingman Recap...';
  fetch('{{ route("afterburner.pilot.recap") }}', { headers: { 'Accept': 'application/json' } })
    .then(function(r){ return r.json(); })
    .then(function(d){
      if (!d.success) { box.textContent = 'Recap unavailable.'; return; }
      var q = d.quarters || {};
      box.innerHTML = '<strong>&#127942; ' + d.year + ' Afterburner Wingman Recap (' + d.va_name + '):</strong> '
        + 'Routes Dispatched: <strong>' + d.total_requests + '</strong> &bull; '
        + 'Formation Lobbies Joined: <strong>' + d.total_lobbies + '</strong>'
        + (d.favorite_airport ? (' &bull; Top Airport: <code>' + d.favorite_airport + '</code>') : '')
        + '<br><span class="text-muted">Quarterly Mini Recaps: '
        + 'Q1(' + (q.Q1 ? q.Q1.requests : 0) + ' req / ' + (q.Q1 ? q.Q1.lobbies : 0) + ' mp) &bull; '
        + 'Q2(' + (q.Q2 ? q.Q2.requests : 0) + ' req / ' + (q.Q2 ? q.Q2.lobbies : 0) + ' mp) &bull; '
        + 'Q3(' + (q.Q3 ? q.Q3.requests : 0) + ' req / ' + (q.Q3 ? q.Q3.lobbies : 0) + ' mp) &bull; '
        + 'Q4(' + (q.Q4 ? q.Q4.requests : 0) + ' req / ' + (q.Q4 ? q.Q4.lobbies : 0) + ' mp)</span>';
    });
};


window.rrReadyToFlyMp = function(code) {
  fetch('{{ url("/afterburner/multiplayer/lobbies") }}/' + encodeURIComponent(code) + '/ready', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' }
  }).then(function(r){ return r.json(); }).then(function(d){
    var b = document.getElementById('rr_wm_slot_banner');
    if (b) b.innerHTML = '<div class="alert ' + (d.success ? 'alert-info' : 'alert-warning') + ' py-1 px-2 mb-1">' + (d.message || '') + '</div>';
    rrLoadMpLobbies();
  });
};

window.rrLeaveMpDirect = function(code) {
  var msg = document.getElementById('rr_mp_msg');
  var base = '{{ url("/afterburner/multiplayer/lobbies") }}';
  fetch(base + '/' + encodeURIComponent(code) + '/leave', {
    method: 'POST',
    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' }
  }).then(function(r){ return r.json(); }).then(function(res){
    if (msg) msg.textContent = res.message || 'Left.';
    rrLoadMpLobbies();
  });
};
</script>

{{-- Afterburner v5.0.0-beta.17.3 (Milestone B): Multi-Leg Crew Pairing Builder & Dynamic Charter Mission Briefs --}}
<div id="rr_tab_pane_fe_pairing" class="rr-tab-pane">
  <div class="row g-3">
    <div class="col-lg-7">
      <div class="card shadow-sm h-100" style="border-left:4px solid #6366f1;">
        <div class="card-body">
          <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
            <h5 class="mb-0"><i class="fas fa-project-diagram me-1"></i> Multi-Leg Crew Pairing Builder</h5>
            <span class="badge bg-primary">2–5 Legs • Live WX</span>
          </div>
          <p class="small text-muted mb-3">
            Chain 2 to 5 consecutive legs from your current airport within your available block time, with live arrival METAR categories and 1-click batch submission.
          </p>
          <div class="row g-2 mb-3">
            <div class="col-sm-3">
              <label class="form-label small fw-bold mb-1">Start ICAO</label>
              <input type="text" id="rr_pair_origin" class="form-control form-control-sm text-uppercase" maxlength="4" value="{{ Auth::user()->curr_airport_id ?? Auth::user()->home_airport_id ?? '' }}" placeholder="KCLT">
            </div>
            <div class="col-sm-3">
              <label class="form-label small fw-bold mb-1">Legs</label>
              <select id="rr_pair_legs" class="form-select form-select-sm">
                <option value="2">2 Legs</option>
                <option value="3" selected>3 Legs</option>
                <option value="4">4 Legs</option>
                <option value="5">5 Legs</option>
              </select>
            </div>
            <div class="col-sm-3">
              <label class="form-label small fw-bold mb-1">Max Hours</label>
              <select id="rr_pair_hours" class="form-select form-select-sm">
                <option value="2">2.0 hrs</option>
                <option value="3">3.0 hrs</option>
                <option value="4" selected>4.0 hrs</option>
                <option value="6">6.0 hrs</option>
                <option value="8">8.0 hrs</option>
                <option value="12">12.0 hrs</option>
              </select>
            </div>
            <div class="col-sm-3 d-flex align-items-end">
              <div class="form-check mb-1">
                <input class="form-check-input" type="checkbox" id="rr_pair_return" checked>
                <label class="form-check-label small" for="rr_pair_return">Return to Base</label>
              </div>
            </div>
          </div>
          <div class="d-flex gap-2 mb-3">
            <button type="button" class="btn btn-sm btn-primary" onclick="rrBuildCrewPairing()">
              <i class="fas fa-magic me-1"></i> Generate Pairing
            </button>
            <button type="button" id="rr_pair_submit_btn" class="btn btn-sm btn-success" style="display:none;" onclick="rrSubmitCrewPairing()">
              <i class="fas fa-paper-plane me-1"></i> Submit All Legs as Requests
            </button>
          </div>
          <div id="rr_pair_status" class="small text-muted mb-2">Configure your start airport and block-time budget, then click Generate Pairing.</div>
          <div id="rr_pair_results"></div>
        </div>
      </div>
    </div>

    <div class="col-lg-5">
      <div class="card shadow-sm h-100" style="border-left:4px solid #0ea5e9;">
        <div class="card-body">
          <h5 class="mb-2"><i class="fas fa-file-signature me-1"></i> Dynamic Charter &amp; Specialty Mission Brief</h5>
          <p class="small text-muted mb-3">
            Generate a realistic dispatch mission brief (payload, priority, and FBO handling notes) and attach it directly to your Route Request remarks.
          </p>
          <div class="mb-2">
            <label class="form-label small fw-bold mb-1">Mission Specialty</label>
            <select id="rr_brief_spec" class="form-select form-select-sm">
              <option value="cargo">Cargo Express / AOG Spares</option>
              <option value="air_ambulance">Air Ambulance / Medevac</option>
              <option value="helicopter">Helicopter / Offshore / VIP Shuttle</option>
              <option value="vip_charter">VIP Executive / Sports Charter</option>
            </select>
          </div>
          <div class="d-flex gap-2 mb-3">
            <button type="button" class="btn btn-sm btn-info text-white" onclick="rrGenerateCharterBrief()">
              <i class="fas fa-dice me-1"></i> Generate Mission Brief
            </button>
            <button type="button" id="rr_brief_attach_btn" class="btn btn-sm btn-outline-primary" style="display:none;" onclick="rrAttachCharterBrief()">
              Attach to Route Request &rarr;
            </button>
          </div>
          <div id="rr_brief_output" class="small text-muted">Pick a specialty and generate a dispatch mission brief.</div>
        </div>
      </div>
    </div>
  </div>
</div>
<script>
window._rrLastPairing = null;
window._rrLastBriefText = '';
window.rrBuildCrewPairing = function() {
  var st = document.getElementById('rr_pair_status');
  var box = document.getElementById('rr_pair_results');
  var subBtn = document.getElementById('rr_pair_submit_btn');
  if (!st || !box) return;
  st.textContent = 'Building crew pairing...';
  box.innerHTML = '';
  if (subBtn) subBtn.style.display = 'none';
  fetch('{{ route("afterburner.dispatch.crew_pairing") }}', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
    body: JSON.stringify({
      origin: (document.getElementById('rr_pair_origin') || {}).value || '',
      legs: parseInt((document.getElementById('rr_pair_legs') || {}).value || '3', 10),
      max_hours: parseFloat((document.getElementById('rr_pair_hours') || {}).value || '4'),
      return_to_origin: !!(document.getElementById('rr_pair_return') || {}).checked
    })
  })
  .then(function(r){ return r.json(); })
  .then(function(data){
    if (!data || !data.success) {
      st.textContent = (data && data.message) ? data.message : 'Unable to generate pairing.';
      return;
    }
    window._rrLastPairing = data;
    st.innerHTML = '<strong>' + data.pairing_code + '</strong> • ' + data.legs_count + ' legs • ' + data.total_distance_nm + ' NM • Total Block: <strong>' + data.total_block_text + '</strong>';
    var html = '<div class="list-group list-group-flush">';
    (data.legs || []).forEach(function(l){
      var wxBadge = l.arr_flt_cat ? (' <span class="badge bg-secondary">' + l.arr_flt_cat + (l.arr_wind ? (' ' + l.arr_wind) : '') + '</span>') : '';
      html += '<div class="list-group-item px-2 py-2 d-flex justify-content-between align-items-center">'
        + '<div><strong>Leg ' + l.leg_number + ': ' + l.dpt_airport_id + ' &rarr; ' + l.arr_airport_id + '</strong>'
        + ' <span class="text-muted small">(' + l.ident + ' • ' + l.distance_nm + ' NM • ' + l.flight_time_min + ' min)</span></div>'
        + '<div>' + wxBadge + '</div></div>';
    });
    html += '</div>';
    box.innerHTML = html;
    if (subBtn) subBtn.style.display = '';
  })
  .catch(function(){ st.textContent = 'Error contacting Crew Pairing Builder.'; });
};
window.rrSubmitCrewPairing = function() {
  if (!window._rrLastPairing || !window._rrLastPairing.legs) return;
  var st = document.getElementById('rr_pair_status');
  fetch('{{ route("afterburner.dispatch.crew_pairing.submit") }}', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
    body: JSON.stringify({
      pairing_code: window._rrLastPairing.pairing_code,
      legs: window._rrLastPairing.legs
    })
  })
  .then(function(r){ return r.json(); })
  .then(function(res){
    if (st) st.textContent = (res && res.message) ? res.message : 'Submitted.';
  })
  .catch(function(){ if (st) st.textContent = 'Failed to submit pairing legs.'; });
};
window.rrGenerateCharterBrief = function() {
  var out = document.getElementById('rr_brief_output');
  var btn = document.getElementById('rr_brief_attach_btn');
  var depEl = document.querySelector('input[name="dep_airport_id"], select[name="dep_airport_id"]');
  var arrEl = document.querySelector('input[name="arr_airport_id"], select[name="arr_airport_id"]');
  fetch('{{ route("afterburner.dispatch.charter_brief") }}', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
    body: JSON.stringify({
      specialty: (document.getElementById('rr_brief_spec') || {}).value || 'cargo',
      dep_airport_id: depEl ? depEl.value : '',
      arr_airport_id: arrEl ? arrEl.value : ''
    })
  })
  .then(function(r){ return r.json(); })
  .then(function(b){
    if (!b || !b.success) return;
    window._rrLastBriefText = b.remarks_text || '';
    if (out) {
      out.innerHTML = '<div class="border rounded p-2 bg-light">'
        + '<div><strong>' + b.title + '</strong> <span class="badge bg-info text-dark">' + b.priority + '</span></div>'
        + '<div class="small mt-1"><strong>Payload:</strong> ' + b.payload + '</div>'
        + '<div class="small"><strong>Handling:</strong> ' + b.handling + '</div>'
        + '<code class="d-block small mt-2" style="white-space:normal;">' + b.remarks_text + '</code>'
        + '</div>';
    }
    if (btn) btn.style.display = '';
  });
};
window.rrAttachCharterBrief = function() {
  if (!window._rrLastBriefText) return;
  if (typeof rrSwitchPilotTab === 'function') rrSwitchPilotTab('fe_request');
  var notesEl = document.querySelector('textarea[name="notes"], input[name="notes"]');
  if (notesEl) {
    notesEl.value = notesEl.value ? (notesEl.value.trim() + '\n' + window._rrLastBriefText) : window._rrLastBriefText;
    notesEl.focus();
  }
};
</script>

{{-- Afterburner v5.0.0-beta.17.3: Live Weather Scout (Cached AviationWeather.gov Bulk Feed) --}}
<div id="rr_tab_pane_fe_weather" class="rr-tab-pane">
  <div class="card shadow-sm mb-3" style="border-left:4px solid #0284c7;">
    <div class="card-body">
      <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
        <h5 class="mb-0"><i class="fas fa-cloud-sun-rain me-1"></i> Live Weather Scout (Storm Chaser)</h5>
        <span class="badge bg-info text-dark">AviationWeather.gov Bulk Cache</span>
      </div>
      <p class="small text-muted mb-3">
        Discover live crosswind challenges, IMC approaches, snow/icing storms, or smooth VFR across your Virtual Airline's airports. Click any airport to pre-fill your Route Request.
      </p>
      <div class="d-flex flex-wrap gap-2 mb-3">
        <button type="button" class="btn btn-sm btn-primary" onclick="rrLoadWeatherScout('all')">All Active Weather</button>
        <button type="button" class="btn btn-sm btn-outline-warning" onclick="rrLoadWeatherScout('crosswind')">Crosswind (&ge;18kt)</button>
        <button type="button" class="btn btn-sm btn-outline-danger" onclick="rrLoadWeatherScout('imc')">IMC / Low Vis</button>
        <button type="button" class="btn btn-sm fw-semibold text-white" style="background:#0e7490;border-color:#155e75;" onclick="rrLoadWeatherScout('snow_icing')">Snow / Storm</button>
        <button type="button" class="btn btn-sm btn-outline-success" onclick="rrLoadWeatherScout('vfr')">Smooth VFR</button>
      </div>
      <div id="rr_weather_scout_status" class="small text-muted mb-2">Select a weather category to scan VA airports...</div>
      <div id="rr_weather_scout_grid" class="row g-2"></div>
    </div>
  </div>
</div>
<script>
window.rrLoadWeatherScout = function(cat) {
  var st = document.getElementById('rr_weather_scout_status');
  var grid = document.getElementById('rr_weather_scout_grid');
  if (!st || !grid) return;
  st.textContent = 'Scanning VA airports (' + cat + ')...';
  grid.innerHTML = '';
  fetch('{{ route("afterburner.weather.scout") }}?category=' + encodeURIComponent(cat || 'all') + '&limit=24', {
    headers: { 'Accept': 'application/json' }
  })
  .then(function(r){ return r.json(); })
  .then(function(data){
    var items = (data && data.items) ? data.items : [];
    st.textContent = 'Showing ' + items.length + ' of ' + (data.matched_total || items.length) + ' matching airports (scanned ' + (data.scanned_total || 0) + ' VA airports).';
    if (!items.length) {
      grid.innerHTML = '<div class="col-12 small text-muted">No matching weather stations right now.</div>';
      return;
    }
    var html = '';
    items.forEach(function(m){
      var catColor = m.flt_cat === 'LIFR' ? '#ec4899' : (m.flt_cat === 'IFR' ? '#dc2626' : (m.flt_cat === 'MVFR' ? '#2563eb' : '#16a34a'));
      html += '<div class="col-md-6 col-lg-4"><div class="border rounded p-2 h-100" style="background:#f8fafc;">'
        + '<div class="d-flex justify-content-between align-items-center mb-1">'
        + '<strong>' + m.icao + '</strong>'
        + '<span class="badge" style="background:' + catColor + ';color:#fff;">' + m.flt_cat + '</span>'
        + '</div>'
        + '<div class="small text-truncate mb-1">' + (m.airport_name || m.icao) + '</div>'
        + '<div class="small text-muted mb-1">' + (m.summary || '') + '</div>'
        + '<code class="d-block small mb-2" style="font-size:11px;white-space:normal;">' + (m.raw || '') + '</code>'
        + '<button type="button" class="btn btn-xs btn-sm btn-outline-primary" onclick="rrPrefillWeatherDest(\'' + m.icao + '\')">Request Route Here &rarr;</button>'
        + '</div></div>';
    });
    grid.innerHTML = html;
  })
  .catch(function(){
    st.textContent = 'Unable to load Weather Scout feed right now.';
  });
};
window.rrPrefillWeatherDest = function(icao) {
  if (typeof rrSwitchPilotTab === 'function') rrSwitchPilotTab('fe_request');
  var arrEl = document.querySelector('input[name="arr_airport_id"], select[name="arr_airport_id"]');
  if (arrEl) {
    arrEl.value = icao;
    arrEl.dispatchEvent(new Event('change', { bubbles: true }));
  }
};
</script>

{{-- Afterburner v5.0.0-beta.17.3: SayIntentions.AI (SAPI) & RavenEFB Tab (Free Tier • Under Construction — Waiting Approval) --}}
<div id="rr_tab_pane_fe_sayintentions" class="rr-tab-pane">
  <div class="card shadow-sm mb-3" style="border-left:4px solid #d97706;">
    <div class="card-body">
      <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
        <h5 class="mb-0"><i class="fas fa-headset me-1"></i> SayIntentions.AI (SAPI) &amp; RavenEFB</h5>
        <span class="badge bg-warning text-dark">&#128679; UNDER CONSTRUCTION &mdash; WAITING APPROVAL</span>
      </div>
      <div class="alert alert-warning py-2 px-3 mb-3" style="font-size:13px;">
        <strong>Status:</strong> Awaiting official <strong>SayIntentions.AI Distribution Key</strong> approval from SayAgain Solutions, LLC. Live SAPI endpoints (COM/Transponder remote, ATIS/gate briefing, and comms log) are locked until approval is granted.
      </div>
      <ul class="small mb-3" style="color:#475569;">
        <li><strong>Free Tier Included:</strong> Available to all VAs and pilots at no extra Afterburner tier cost.</li>
        <li><strong>Per-Pilot Personal API Key:</strong> Once active, each pilot connects with their own personal SayIntentions.AI <code>api_key</code> (never shared across pilots, zero cross-pilot caching).</li>
        <li><strong>RavenEFB Direct Launch:</strong> You can open RavenEFB directly right now without an API key.</li>
      </ul>
      <div class="row g-2 align-items-end mb-3">
        <div class="col-md-8">
          <label class="form-label small fw-bold mb-1">Personal SayIntentions.AI API Key <span class="text-muted fw-normal">(Disabled — Waiting Approval)</span></label>
          <input type="password" class="form-control form-control-sm" placeholder="Unlocks automatically once SayIntentions.AI Distribution Key is approved" disabled>
        </div>
        <div class="col-md-4 d-flex gap-2">
          <button type="button" class="btn btn-sm btn-secondary" disabled>Save Key (Locked)</button>
          <a href="https://raven.sayintentions.ai/" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-primary">
            <i class="fas fa-external-link-alt me-1"></i> Open RavenEFB
          </a>
        </div>
      </div>
    </div>
  </div>
</div>

<div id="rr_tab_pane_fe_scenery" class="col-12 mb-3 rr-tab-pane">
    @php
      $scTier = (string) ($drmEntitlements['tier'] ?? 'basic');
      $canSceneryLookupTab = $scTier !== 'basic' || !empty($drmEntitlements['features']['fa_auto_matcher']);
      $pilotHeliOk = !empty($pilotSupportsHeliports);
      $scMaxIcao = $pilotHeliOk ? 8 : 5;
      $savedSims = (array) (($pilotPrefs['simulators'] ?? []) ?: ['msfs2024_pc']);
      $savedScPref = (string) ($pilotPrefs['scenery_pref'] ?? 'both');
    @endphp
    <div class="card shadow-sm border-0">
      <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h5 class="mb-0"><i class="fas fa-map-marked-alt me-1"></i> On-Demand Scenery Lookup (Gateway API + Direct Storefront Links + GSX Pro) <span class="badge bg-warning text-dark ms-1">&#128679; Work in Progress (Functional)</span></h5>
        <span class="badge bg-info text-dark">
          {{ $pilotHeliOk ? 'Heliports & Air Ambulance Enabled (3–8 chars)' : 'Legacy Sim Mode (3–5 chars)' }}
        </span>
      </div>
      <div class="card-body">
        @if(!$canSceneryLookupTab)
          <div class="alert alert-warning mb-0">
            <strong>Tier 2 (Executive) / Tier 3 (Flagship) Feature:</strong> Standalone Pilot Scenery Lookup unlocks on Executive &amp; Flagship licenses.
          </div>
        @else
          <div class="alert alert-warning py-2 px-3 mb-3 small" style="border-left: 4px solid #d97706;">
            <strong>&#128679; Work in Progress (Fully Functional):</strong> Scenery Lookup is actively being upgraded with official partner storefront APIs. Today it runs in fast, zero-scrape mode using the official <strong>X-Plane Scenery Gateway API</strong>, built-in handcrafted/environment packs, <strong>VA Admin Pins</strong>, and direct outbound search links to all major storefronts &amp; GSX Pro profiles.
          </div>
          <div class="row g-2 align-items-end mb-3">
            <div class="col-md-3">
              <label class="form-label small fw-bold mb-1">Airport / Heliport Code (1 at a time)</label>
              <input type="text" id="rr_sl_icao" class="form-control form-control-sm text-uppercase" maxlength="{{ $scMaxIcao }}" placeholder="{{ $pilotHeliOk ? 'e.g. KLAX, EGLL, 58CA' : 'e.g. KLAX, EGLL' }}">
            </div>
            <div class="col-md-3">
              <label class="form-label small fw-bold mb-1">Scenery Type</label>
              <select id="rr_sl_pref" class="form-select form-select-sm">
                <option value="both" {{ $savedScPref === 'both' ? 'selected' : '' }}>Both (Payware &amp; Freeware)</option>
                <option value="freeware_only" {{ $savedScPref === 'freeware_only' ? 'selected' : '' }}>Freeware Only</option>
                <option value="payware_only" {{ $savedScPref === 'payware_only' ? 'selected' : '' }}>Payware Only</option>
              </select>
            </div>
            <div class="col-md-3">
              <div class="form-check form-switch mb-1">
                <input class="form-check-input" type="checkbox" id="rr_sl_gsx" checked>
                <label class="form-check-label small" for="rr_sl_gsx">Include GSX Pro Profiles (MSFS)</label>
              </div>
              <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" id="rr_sl_force">
                <label class="form-check-label small" for="rr_sl_force">Force Live Refresh</label>
              </div>
            </div>
            <div class="col-md-3 d-grid">
              <button type="button" id="rr_sl_go_btn" class="btn btn-primary btn-sm" onclick="rrRunPilotSceneryLookup()">
                <i class="fas fa-search me-1"></i> Lookup Scenery
              </button>
            </div>
          </div>

          <div class="mb-3 p-2 bg-light border rounded small">
            <strong class="me-2">Simulators (Auto-loaded from Preferences — toggle to override):</strong>
            @foreach(($supportedSimulators ?? []) as $sk => $sl)
              <label class="me-2" style="cursor:pointer;">
                <input type="checkbox" class="rr-sl-sim-cb" value="{{ $sk }}" {{ in_array($sk, $savedSims, true) ? 'checked' : '' }}> {{ $sl }}
              </label>
            @endforeach
          </div>

          <div id="rr_sl_status" class="small text-muted mb-2" style="display:none;"></div>
          <div id="rr_sl_quick_actions" class="mb-3" style="display:none;"></div>
          <div id="rr_sl_overrides_box" class="mb-3" style="display:none;"></div>
          <div id="rr_sl_results_box"></div>

          <hr class="my-3">
          <div>
            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="var f=document.getElementById('rr_sl_submit_form'); f.style.display = f.style.display === 'none' ? 'block' : 'none';">
              <i class="fas fa-plus-circle me-1"></i> Submit Missing Scenery Link for Staff Review
            </button>
            <div id="rr_sl_submit_form" class="mt-2 p-3 border rounded bg-light" style="display:none;">
              <div class="small text-muted mb-2">Found a scenery on another storefront (Flight1, Aerosoft, Just Flight, etc.)? Submit it here — Staff will review and pin it as a VA Override, and the storefront host is also sent to AfterburnerServer for future storefront indexing.</div>
              <div class="row g-2">
                <div class="col-md-2"><input type="text" id="rr_sub_icao" class="form-control form-control-sm text-uppercase" maxlength="{{ $scMaxIcao }}" placeholder="ICAO"></div>
                <div class="col-md-2">
                  <select id="rr_sub_sim" class="form-select form-select-sm">
                    <option value="all">All Simulators</option>
                    @foreach(($supportedSimulators ?? []) as $sk => $sl)
                      <option value="{{ $sk }}">{{ $sl }}</option>
                    @endforeach
                  </select>
                </div>
                <div class="col-md-2">
                  <select id="rr_sub_tier" class="form-select form-select-sm">
                    <option value="freeware">Freeware</option>
                    <option value="payware">Payware</option>
                  </select>
                </div>
                <div class="col-md-3"><input type="text" id="rr_sub_title" class="form-control form-control-sm" placeholder="Scenery Title (e.g. Flight1 KLAX)"></div>
                <div class="col-md-3"><input type="url" id="rr_sub_url" class="form-control form-control-sm" placeholder="https://storefront-link..."></div>
                <div class="col-md-9"><input type="text" id="rr_sub_notes" class="form-control form-control-sm" placeholder="Optional install / compatibility notes"></div>
                <div class="col-md-3 d-grid"><button type="button" class="btn btn-success btn-sm" onclick="rrSubmitMissingScenery()">Submit for Review</button></div>
              </div>
              <div id="rr_sub_msg" class="small mt-2"></div>
            </div>
          </div>
        @endif
      </div>
    </div>
  </div>

  <div id="rr_tab_pane_fe_ratings" class="col-12 mb-3 rr-tab-pane">
    <div class="card mb-3 rr-card-clean">
      <div class="card-header p-2">
        <h5 class="m-0">
          <i class="fas fa-certificate float-end"></i>
          My Signed-Off Type Ratings ({{ $pilotTypeRatings->count() }})
        </h5>
      </div>
      <div class="card-body p-2 small">
        @if($pilotTypeRatings->isEmpty())
          <span class="text-muted">No active Type Ratings assigned to your pilot profile.</span>
        @else
          <div class="d-flex flex-wrap gap-1">
            @foreach($pilotTypeRatings as $tr)
              <span class="badge bg-info text-dark p-1">
                <i class="fas fa-check-circle me-1"></i>{{ $tr->type }} — {{ $tr->name }}
              </span>
            @endforeach
          </div>
        @endif
      </div>
    </div>

    <!-- Request a New Type Rating -->
    <div class="card mb-3 rr-card-clean">
      <div class="card-header p-2">
        <h5 class="m-0">
          <i class="fas fa-plus-circle float-end"></i>
          Request a Type Rating
        </h5>
      </div>
      <div class="card-body p-3">
        @if(isset($availableTypeRatings) && $availableTypeRatings->isEmpty())
          <div class="text-muted small">
            <i class="fas fa-check-circle text-success me-1"></i> You already hold all active Type Ratings in this Virtual Airline!
          </div>
        @else
          <form method="POST" action="{{ route('afterburner.typerating_requests.store') }}">
            @csrf
            <div class="row g-2 align-items-end">
              <div class="col-md-5">
                <label class="form-label small fw-bold mb-1">Select Type Rating</label>
                <select name="typerating_id" class="form-control form-control-sm" required>
                  <option value="">-- Choose a Type Rating --</option>
                  @foreach(($availableTypeRatings ?? []) as $atr)
                    <option value="{{ $atr->id }}">{{ $atr->type }} — {{ $atr->name }}</option>
                  @endforeach
                </select>
              </div>
              <div class="col-md-5">
                <label class="form-label small fw-bold mb-1">Notes (Optional)</label>
                <input type="text" name="notes" class="form-control form-control-sm" maxlength="500" placeholder="e.g., Ready for transition / aircraft experience">
              </div>
              <div class="col-md-2">
                <button type="submit" class="btn btn-sm btn-primary w-100">
                  <i class="fas fa-paper-plane me-1"></i> Submit
                </button>
              </div>
            </div>
          </form>
        @endif

        @if(isset($myTypeRatingRequests) && $myTypeRatingRequests->count() > 0)
          <hr class="my-3">
          <h6 class="fw-bold small mb-2">My Type Rating Requests ({{ $myTypeRatingRequests->count() }})</h6>
          <div class="table-responsive">
            <table class="table table-sm table-striped align-middle mb-0 small">
              <thead>
                <tr>
                  <th>Type Rating</th>
                  <th>Status</th>
                  <th>Notes</th>
                  <th class="text-end">Action</th>
                </tr>
              </thead>
              <tbody>
                @foreach($myTypeRatingRequests as $trr)
                  <tr>
                    <td><strong>{{ $trr->tr_type ?: ('TR #' . $trr->typerating_id) }}</strong> — {{ $trr->tr_name }}</td>
                    <td>
                      @if($trr->status === 'approved')
                        <span class="badge bg-success">Approved</span>
                      @elseif($trr->status === 'denied')
                        <span class="badge bg-danger">Denied</span>
                      @else
                        <span class="badge bg-warning text-dark">Pending</span>
                      @endif
                    </td>
                    <td>
                      @if($trr->notes)
                        <div>{{ $trr->notes }}</div>
                      @endif
                      @if($trr->admin_notes)
                        <div class="text-primary"><strong>Staff:</strong> {{ $trr->admin_notes }}</div>
                      @endif
                    </td>
                    <td class="text-end">
                      @if($trr->status === 'pending')
                        <form method="POST" action="{{ route('afterburner.typerating_requests.cancel', $trr->id) }}" onsubmit="return confirm('Cancel this Type Rating request?');">
                          @csrf
                          <button type="submit" class="btn btn-xs btn-outline-danger">Cancel</button>
                        </form>
                      @else
                        <span class="text-muted">—</span>
                      @endif
                    </td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
        @endif
      </div>
    </div>
  </div>

  <!-- Tab 2b: Community Route Queue & Pilot Upvoting (v4.0.0) -->
  @if(!empty($drmEntitlements['features']['community_queue']))
    <div id="rr_tab_pane_fe_community" class="col-12 rr-tab-pane">
      <div class="card mb-3 rr-card-clean">
        <div class="card-header p-2 d-flex justify-content-between align-items-center flex-wrap gap-2">
          <h5 class="m-0">
            <i class="fas fa-fire me-1"></i> Community Route Queue &amp; Pilot Upvoting
          </h5>
          <span class="small text-muted">Upvote open crew requests so dispatchers can prioritize high-demand routes</span>
        </div>
        <div class="card-body p-0">
          @if(!isset($communityQueue) || count($communityQueue) === 0)
            <div class="p-4 text-center text-muted small">
              <i class="fas fa-check-circle me-1"></i> No open community route requests right now. Submit one in the Request tab!
            </div>
          @else
            <div class="table-responsive mb-0">
              <table class="table table-sm table-striped align-middle mb-0">
                <thead>
                  <tr>
                    <th class="ps-3">Route &amp; Trip</th>
                    <th>Type Rating</th>
                    <th>Operator</th>
                    <th>Requested By</th>
                    <th class="text-end pe-3">Demand / Upvote</th>
                  </tr>
                </thead>
                <tbody>
                  @foreach($communityQueue as $cq)
                    @php
                      $isOwn = (int) $cq->user_id === (int) $user->id;
                      $hasUpvoted = in_array((int) $cq->id, $myUpvotedIds ?? [], true);
                      $upvCount = (int) ($cq->upvotes_count ?? 0);
                    @endphp
                    <tr>
                      <td class="ps-3">
                        <strong>{{ $cq->dep_airport_id }} &rarr; {{ $cq->arr_airport_id ?: 'ANY' }}</strong>
                        @if($cq->request_return)
                          <span class="badge bg-info text-dark ms-1">Round-Trip</span>
                        @endif
                        @if($cq->multiple_destinations)
                          <span class="badge bg-secondary ms-1">Multi-Dest</span>
                        @endif
                        @if(!empty($cq->notes))
                          <div class="small text-muted text-truncate" style="max-width: 280px;" title="{{ $cq->notes }}">{{ $cq->notes }}</div>
                        @endif
                      </td>
                      <td>
                        <span class="badge bg-light text-dark border">{{ $cq->typerating ? $cq->typerating->type : ($cq->aircraft_type ?: 'Any') }}</span>
                      </td>
                      <td class="small">{{ $cq->realworld_airline ?: 'Virtual / Charter' }}</td>
                      <td class="small text-muted">
                        {{ $cq->user ? $cq->user->ident : ('Pilot #' . $cq->user_id) }}
                        @if($isOwn) <span class="badge bg-secondary ms-1">Yours</span> @endif
                      </td>
                      <td class="text-end pe-3">
                        @if($isOwn)
                          <span class="badge bg-light text-dark border" title="Your own request">&#9650; {{ $upvCount }} {{ $upvCount === 1 ? 'Upvote' : 'Upvotes' }}</span>
                        @else
                          <button
                            type="button"
                            class="rr-upvote-btn {{ $hasUpvoted ? 'rr-upvoted' : '' }}"
                            id="rr_upvote_btn_{{ $cq->id }}"
                            onclick="rrToggleCommunityUpvote({{ $cq->id }}, this)"
                          >
                            <span>&#9650;</span>
                            <span class="rr-upv-label">{{ $hasUpvoted ? 'Upvoted' : 'Upvote' }}</span>
                            <span class="rr-upv-count">({{ $upvCount }})</span>
                          </button>
                        @endif
                      </td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            </div>
          @endif
        </div>
      </div>
    </div>
  @endif

  <!-- Tab 2: Pilot's Submitted Route Requests -->
  <div id="rr_tab_pane_fe_history" class="col-12 rr-tab-pane">
    <div class="card mb-3 rr-card-clean">
      <div class="card-header p-2">
        <h5 class="m-0">
          <i class="fas fa-history float-end"></i>
          My Requested Routes
        </h5>
      </div>
      <div class="card-body p-0">
        @if(isset($myMoveRequests) && count($myMoveRequests) > 0)
          <div class="p-2 border-bottom">
            <div class="small fw-bold mb-1">
              <i class="fas fa-suitcase-rolling me-1"></i> Recent Admin Move Requests
            </div>
            @foreach($myMoveRequests as $mr)
              <div class="small d-flex justify-content-between align-items-center flex-wrap gap-1 py-1 border-top">
                <span>
                  To <strong>{{ $mr->to_airport_id }}</strong>
                  @if($mr->pilot_from_airport) (from {{ $mr->pilot_from_airport }}) @endif
                  &bull; Est. ${{ number_format((float) $mr->total_cost, 2) }}
                  @if($mr->admin_notes) — <em>{{ $mr->admin_notes }}</em> @endif
                </span>
                <span>
                  @if($mr->status === 'approved')
                    <span class="badge bg-success">Allowed &amp; Moved</span>
                  @elseif($mr->status === 'denied')
                    <span class="badge bg-danger">Denied</span>
                  @else
                    <span class="badge bg-warning text-dark">Pending Admin Review</span>
                  @endif
                </span>
              </div>
            @endforeach
          </div>
        @endif
        @if(count($myRequests) === 0)
          <div class="p-3 text-center text-muted small">
            <i class="fas fa-info-circle me-1"></i> You have not submitted any route requests yet.
          </div>
        @else
          {{-- Desktop Table View --}}
          <div class="table-responsive rr-desktop-table mb-0">
            <table class="table table-sm table-borderless table-striped text-center align-middle mb-0">
              <thead>
                <tr>
                  <th class="text-start ps-3">Route &amp; Trip Type</th>
                  <th>Type Rating</th>
                  <th>Real-World Operator</th>
                  <th>Status / Action</th>
                  <th class="text-end pe-3">Submitted</th>
                </tr>
              </thead>
              <tbody>
                @foreach($myRequests as $req)
                  @php $genFlights = $req->generated_flight_models; @endphp
                  <tr>
                    <td class="text-start ps-3">
                      <a href="{{ route('frontend.airports.show', [$req->dep_airport_id]) }}" class="fw-bold">
                        {{ $req->dep_airport_id }}
                      </a>
                      <i class="fas fa-angle-double-right mx-1 text-muted"></i>
                      @if($req->multiple_destinations || $genFlights->count() > 2)
                        <span class="badge bg-primary" title="Multiple destinations requested">
                          MULTI-DEST ({{ $genFlights->count() > 0 ? $genFlights->count() . ' Flights' : 'ANY' }})
                        </span>
                      @elseif($req->arr_airport_id)
                        <a href="{{ route('frontend.airports.show', [$req->arr_airport_id]) }}" class="fw-bold">
                          {{ $req->arr_airport_id }}
                        </a>
                      @else
                        <span class="badge bg-secondary">ANY / OPEN</span>
                      @endif
                      <div class="mt-1">
                        @if($req->request_return)
                          <span class="badge bg-success bg-opacity-75"><i class="fas fa-exchange-alt me-1"></i>Round-Trip</span>
                        @else
                          <span class="badge bg-secondary bg-opacity-75"><i class="fas fa-long-arrow-alt-right me-1"></i>One-Way</span>
                        @endif
                        @php
                          $reqScIcaos = array_filter(array_unique(array_merge(
                            [(string) ($req->dep_airport_id ?? ''), (string) ($req->arr_airport_id ?? '')],
                            $genFlights->pluck('dpt_airport_id')->all(),
                            $genFlights->pluck('arr_airport_id')->all()
                          )));
                        @endphp
                        @if(!empty($reqScIcaos))
                          <button type="button" class="btn btn-xs fw-semibold text-white py-0 px-2 ms-1" style="background:#0e7490;border-color:#155e75;" onclick="rrOpenRouteSceneryModal({{ json_encode(array_values($reqScIcaos)) }}, '{{ $req->dep_airport_id }} &rarr; {{ $req->arr_airport_id ?: 'Multi-Dest' }}')">
                            &#127758; Scenery
                          </button>
                        @endif
                      </div>
                    </td>
                    <td>
                      <span class="badge bg-info text-dark">{{ $req->aircraft_type }}</span>
                    </td>
                    <td>
                      <strong>{{ $req->realworld_airline }}</strong>
                    </td>
                    <td>
                      @if($req->status === 'completed')
                        <span class="badge bg-success"><i class="fas fa-check-circle me-1"></i>Completed</span>
                      @elseif($req->status === 'approved' || $req->status === 'in_progress')
                        <span class="badge bg-primary"><i class="fas fa-spinner fa-spin me-1"></i>Accepted</span>
                      @elseif($req->status === 'cancelled')
                        <span class="badge bg-secondary"><i class="fas fa-ban me-1"></i>Cancelled</span>
                      @elseif($req->status === 'rejected')
                        <span class="badge bg-danger"><i class="fas fa-times-circle me-1"></i>Rejected</span>
                      @else
                        <span class="badge bg-warning text-dark"><i class="fas fa-clock me-1"></i>Pending</span>
                        <div class="mt-1">
                          <form method="POST" action="{{ route('afterburner.cancel', $req->id) }}" onsubmit="return confirm('Cancel this pending route request?');">
                            @csrf
                            <button type="submit" class="btn btn-xs btn-danger p-1 fs-7">Cancel Request</button>
                          </form>
                        </div>
                      @endif

                      @if($genFlights->count() > 0)
                        @php
                          $hasPaxLink = !empty($drmEntitlements['features']['pax_studio']) && !empty($drmEntitlements['paxstudio_installed']);
                          $showSbWithPax = !empty($clientSettings['show_simbrief_with_paxstudio']) && (string) $clientSettings['show_simbrief_with_paxstudio'] === '1';
                          $hasSbLink = !empty($drmEntitlements['features']['simbrief_bridge']) && (!$hasPaxLink || $showSbWithPax);
                          $visibleCount = 4;
                          $extraCount = max(0, $genFlights->count() - $visibleCount);
                        @endphp
                        <div class="rr-flight-chips-wrap">
                          @foreach($genFlights->take($visibleCount) as $gf)
                            @php
                              $gfCode = optional($gf->airline)->icao ?? optional($gf->airline)->iata ?? '';
                              $sbUrl = 'https://dispatch.simbrief.com/options/custom?airline=' . urlencode($gfCode) . '&fltnum=' . urlencode((string) $gf->flight_number) . '&orig=' . urlencode((string) $gf->dpt_airport_id) . '&dest=' . urlencode((string) $gf->arr_airport_id) . ($gf->route ? '&route=' . urlencode((string) $gf->route) : '');
                            @endphp
                            <span class="rr-flight-chip">
                              <a href="{{ route('frontend.flights.show', [$gf->id]) }}" class="rr-flight-chip-bid" data-rr-travel-flight="{{ $gf->id }}" onclick="return rrHandleFlightLaunch(event, '{{ $gf->id }}', this.href);" title="View / Bid Flight">
                                <i class="fas fa-plane-departure me-1"></i>{{ $gfCode }}{{ $gf->flight_number }} ({{ $gf->dpt_airport_id }}&rarr;{{ $gf->arr_airport_id }})
                              </a>
                              @if($hasPaxLink)
                                <a href="{{ url('/paxstudio/loadsheet?flight_id=' . $gf->id) }}" class="rr-flight-chip-pax" data-rr-travel-flight="{{ $gf->id }}" onclick="return rrHandleFlightLaunch(event, '{{ $gf->id }}', this.href);" title="Open in PaxStudio Loadsheet &amp; OFP Planner">
                                  &#10022; PaxStudio
                                </a>
                              @endif
                              @if($hasSbLink)
                                <a href="{{ $sbUrl }}" target="_blank" rel="noopener" class="rr-flight-chip-sb" title="Dispatch Instant OFP on SimBrief">
                                  &#128506; SimBrief
                                </a>
                              @endif
                            </span>
                          @endforeach
                        </div>

                        @if($extraCount > 0)
                          <div id="rr_extra_flights_{{ $req->id }}" class="rr-flight-chips-wrap" style="display: none; margin-top: 5px;">
                            @foreach($genFlights->slice($visibleCount) as $gf)
                              @php
                                $gfCode = optional($gf->airline)->icao ?? optional($gf->airline)->iata ?? '';
                                $sbUrl = 'https://dispatch.simbrief.com/options/custom?airline=' . urlencode($gfCode) . '&fltnum=' . urlencode((string) $gf->flight_number) . '&orig=' . urlencode((string) $gf->dpt_airport_id) . '&dest=' . urlencode((string) $gf->arr_airport_id) . ($gf->route ? '&route=' . urlencode((string) $gf->route) : '');
                              @endphp
                              <span class="rr-flight-chip">
                                <a href="{{ route('frontend.flights.show', [$gf->id]) }}" class="rr-flight-chip-bid" data-rr-travel-flight="{{ $gf->id }}" onclick="return rrHandleFlightLaunch(event, '{{ $gf->id }}', this.href);" title="View / Bid Flight">
                                  <i class="fas fa-plane-departure me-1"></i>{{ $gfCode }}{{ $gf->flight_number }} ({{ $gf->dpt_airport_id }}&rarr;{{ $gf->arr_airport_id }})
                                </a>
                                @if($hasPaxLink)
                                  <a href="{{ url('/paxstudio/loadsheet?flight_id=' . $gf->id) }}" class="rr-flight-chip-pax" data-rr-travel-flight="{{ $gf->id }}" onclick="return rrHandleFlightLaunch(event, '{{ $gf->id }}', this.href);" title="Open in PaxStudio Loadsheet &amp; OFP Planner">
                                    &#10022; PaxStudio
                                  </a>
                                @endif
                                @if($hasSbLink)
                                  <a href="{{ $sbUrl }}" target="_blank" rel="noopener" class="rr-flight-chip-sb" title="Dispatch Instant OFP on SimBrief">
                                    &#128506; SimBrief
                                  </a>
                                @endif
                              </span>
                            @endforeach
                          </div>
                          <div class="mt-1">
                            <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2" style="font-size: 0.78em;" onclick="var el=document.getElementById('rr_extra_flights_{{ $req->id }}'); var open=(el.style.display==='none'); el.style.display=open?'flex':'none'; this.innerHTML=open?'&#9652; Hide Extra Flights':'&#9662; Show All {{ $genFlights->count() }} Flights ({{ $extraCount }} more)';">
                              &#9662; Show All {{ $genFlights->count() }} Flights ({{ $extraCount }} more)
                            </button>
                          </div>
                        @endif
                      @endif
                    </td>
                    <td class="text-end pe-3 small text-muted">
                      {{ $req->created_at->format('d.M.Y H:i') }}
                    </td>
                  </tr>
                  @if($req->admin_notes || $req->notes)
                    <tr>
                      <td colspan="5" class="text-start ps-3 pe-2 py-1 small bg-transparent">
                        @if($req->notes)
                          <div class="text-muted"><i class="fas fa-sticky-note me-1"></i><strong>Your Note:</strong> {{ $req->notes }}</div>
                        @endif
                        @if($req->admin_notes)
                          <div class="text-success"><i class="fas fa-user-shield me-1"></i><strong>Dispatch Response:</strong> {{ $req->admin_notes }}</div>
                        @endif
                      </td>
                    </tr>
                  @endif
                @endforeach
              </tbody>
            </table>
          </div>

          {{-- Mobile Card View for Smaller Screens (< 768px) --}}
          <div class="rr-mobile-card p-2">
            @foreach($myRequests as $req)
              @php $genFlights = $req->generated_flight_models; @endphp
              <div class="card mb-2 p-2 border shadow-sm">
                <div class="d-flex justify-content-between align-items-center mb-1">
                  <div>
                    <span class="fw-bold fs-6">{{ $req->dep_airport_id }}</span>
                    <i class="fas fa-arrow-right mx-1 text-muted"></i>
                    @if($req->multiple_destinations || $genFlights->count() > 2)
                      <span class="badge bg-primary">MULTI-DEST</span>
                    @elseif($req->arr_airport_id)
                      <span class="fw-bold fs-6">{{ $req->arr_airport_id }}</span>
                    @else
                      <span class="badge bg-secondary">ANY</span>
                    @endif
                    @if($req->request_return)
                      <span class="badge bg-success ms-1">Round-Trip</span>
                    @else
                      <span class="badge bg-secondary ms-1">One-Way</span>
                    @endif
                  </div>
                  <div>
                    @if($req->status === 'completed')
                      <span class="badge bg-success">Completed</span>
                    @elseif($req->status === 'approved' || $req->status === 'in_progress')
                      <span class="badge bg-primary">Accepted</span>
                    @elseif($req->status === 'cancelled')
                      <span class="badge bg-secondary">Cancelled</span>
                    @elseif($req->status === 'rejected')
                      <span class="badge bg-danger">Rejected</span>
                    @else
                      <span class="badge bg-warning text-dark">Pending</span>
                    @endif
                  </div>
                </div>

                <div class="small text-muted mb-1">
                  <strong>Type Rating:</strong> {{ $req->aircraft_type }}<br>
                  <strong>Operator:</strong> {{ $req->realworld_airline }}<br>
                  <strong>Submitted:</strong> {{ $req->created_at->format('d.M.Y H:i') }}
                </div>

                @if($req->status === 'pending')
                  <div class="mb-2">
                    <form method="POST" action="{{ route('afterburner.cancel', $req->id) }}" onsubmit="return confirm('Cancel this pending route request?');">
                      @csrf
                      <button type="submit" class="btn btn-xs btn-danger w-100">Cancel Request</button>
                    </form>
                  </div>
                @endif

                @if($genFlights->count() > 0)
                  <div class="mb-1 d-flex flex-column gap-1">
                    @foreach($genFlights as $gf)
                      @php $gfCode = optional($gf->airline)->icao ?? optional($gf->airline)->iata ?? ''; @endphp
                      <a href="{{ route('frontend.flights.show', [$gf->id]) }}" class="btn btn-xs btn-primary text-white w-100" data-rr-travel-flight="{{ $gf->id }}" onclick="return rrHandleFlightLaunch(event, '{{ $gf->id }}', this.href);">
                        <i class="fas fa-plane-departure me-1"></i>Fly / Bid: {{ $gfCode }}{{ $gf->flight_number }} ({{ $gf->dpt_airport_id }}&rarr;{{ $gf->arr_airport_id }})
                      </a>
                      @if(!empty($drmEntitlements['features']['pax_studio']) && !empty($drmEntitlements['paxstudio_installed']))
                        <a href="{{ url('/paxstudio/loadsheet?flight_id=' . $gf->id) }}" class="btn btn-xs text-white w-100" style="background: linear-gradient(90deg, #7c3aed, #2563eb);" data-rr-travel-flight="{{ $gf->id }}" onclick="return rrHandleFlightLaunch(event, '{{ $gf->id }}', this.href);">
                          &#10022; PaxStudio Loadsheet: {{ $gfCode }}{{ $gf->flight_number }}
                        </a>
                      @endif
                    @endforeach
                  </div>
                @endif

                @php
                  $mobScIcaos = array_filter(array_unique(array_merge(
                    [(string) ($req->dep_airport_id ?? ''), (string) ($req->arr_airport_id ?? '')],
                    $genFlights->pluck('dpt_airport_id')->all(),
                    $genFlights->pluck('arr_airport_id')->all()
                  )));
                @endphp
                @if(!empty($mobScIcaos))
                  <div class="mb-1">
                    <button type="button" class="btn btn-sm fw-semibold text-white w-100" style="background:#0e7490;border-color:#155e75;" onclick="rrOpenRouteSceneryModal({{ json_encode(array_values($mobScIcaos)) }}, '{{ $req->dep_airport_id }} &rarr; {{ $req->arr_airport_id ?: 'Multi-Dest' }}')">
                      &#127758; Check Route Scenery ({{ implode(', ', array_slice(array_values($mobScIcaos), 0, 4)) }}{{ count($mobScIcaos) > 4 ? '…' : '' }})
                    </button>
                  </div>
                @endif

                @if($req->notes || $req->admin_notes)
                  <div class="border-top pt-1 mt-1 small">
                    @if($req->notes)
                      <div class="text-muted"><strong>Note:</strong> {{ $req->notes }}</div>
                    @endif
                    @if($req->admin_notes)
                      <div class="text-success"><strong>Dispatch:</strong> {{ $req->admin_notes }}</div>
                    @endif
                  </div>
                @endif
              </div>
            @endforeach
          </div>
        @endif
      </div>
      <div class="card-footer p-2 d-flex justify-content-between align-items-center flex-wrap small text-muted">
        <span>Afterburner Dispatch Suite v5.0.0-beta.17.3 &bull; Made by Alexander Leard of Fantasy Air VA &amp; Regal Artistic Avenue</span>
        <span>Total Requests: {{ count($myRequests) }}</span>
      </div>
    </div>
  </div>
</div>

{{-- v4.0.0: PaxStudio + Flagship + DisposableBasic Guided Travel & Aircraft Repositioning Modal --}}
<div id="rr_travel_modal_backdrop">
  <div id="rr_travel_modal_card">
    <div style="background: linear-gradient(90deg, #0284c7, #7c3aed); color: #fff; padding: 14px 18px; display: flex; justify-content: space-between; align-items: center;">
      <div>
        <h5 style="margin: 0; font-weight: 700; font-size: 16px;">&#9992; Travel &amp; Aircraft Repositioning Required</h5>
        <div id="rr_tm_subtitle" style="font-size: 12px; opacity: 0.92;">Checking pilot location, eligible aircraft &amp; Pilot Pay...</div>
      </div>
      <button type="button" onclick="rrCloseTravelModal()" style="background: rgba(255,255,255,0.2); border: none; color: #fff; border-radius: 5px; padding: 4px 10px; font-weight: 700; cursor: pointer;">&times;</button>
    </div>
    <div style="padding: 16px 18px;">
      <div id="rr_tm_summary_bar" style="background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 6px; padding: 10px 12px; margin-bottom: 12px; font-size: 13px;"></div>

      <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; margin-bottom: 8px;">
        <label style="font-weight: 700; font-size: 13px; margin: 0;">Select Eligible Aircraft to Reposition:</label>
        <select id="rr_tm_sort" class="form-select form-select-sm" style="width: auto; font-size: 12px;" onchange="rrReloadTravelOptions()">
          <option value="cheapest" selected>Cheapest / Closest First</option>
          <option value="last_used">Last Used By Me First</option>
          <option value="least_recent">Not In Use Recently (Idle First)</option>
        </select>
      </div>

      <div id="rr_tm_aircraft_list" style="max-height: 240px; overflow-y: auto; border: 1px solid #e2e8f0; border-radius: 6px; padding: 6px; margin-bottom: 12px;"></div>

      <div id="rr_tm_pay_status" style="display: none; border-radius: 6px; padding: 10px 12px; margin-bottom: 12px; font-size: 13px;"></div>

      <div style="display: flex; justify-content: flex-end; flex-wrap: wrap; gap: 8px;">
        <button type="button" class="btn btn-sm btn-secondary" onclick="rrCloseTravelModal()">Cancel</button>
        <button type="button" id="rr_tm_pay_btn" class="btn btn-sm btn-success" style="display: none;" onclick="rrExecuteSelfTravel()">
          &#9889; Pay &amp; Travel to Airport
        </button>
        <button type="button" id="rr_tm_ask_admin_btn" class="btn btn-sm btn-warning text-dark fw-bold" style="display: none;" onclick="rrRequestAdminMove()">
          &#128232; Ask Admin to Move Me
        </button>
      </div>
    </div>
  </div>
</div>

@endsection

@section('scripts')
@parent
<script>
  var RR_MODULE_VERSION = '5.0.0-beta.17.3';
  var RR_AIRPORTS_HASH  = '{{ $cacheHash ?? "v2.0.0_default" }}';
  var RR_BUNDLE_URL     = '{{ route("afterburner.cache.bundle") }}';
  var RR_SEARCH_URL     = '{{ route("afterburner.airports.search") }}';

  /**
   * RouteRequest v2.0.0 — Afterburner Edition IndexedDB Local Cache Engine
   * Stores the entire phpVMS `airports` table in IndexedDB (`RouteRequestAfterburnerDB`)
   * and requests Persistent Storage (`navigator.storage.persist()`) so searches run in < 1 ms locally!
   * Automatically refreshes whenever `RR_MODULE_VERSION` or `RR_AIRPORTS_HASH` changes.
   */
  window.RRAfterburnerCache = (function () {
    var dbName = 'RouteRequestAfterburnerDB';
    var storeName = 'bundle';
    var memoryAirports = null;

    function updateBadge(text, bgClass) {
      var el = document.getElementById('rr_cache_status_badge');
      if (!el) return;
      el.className = 'badge ' + (bgClass || 'bg-success') + ' text-white';
      el.innerHTML = '<i class="fas fa-bolt me-1"></i>' + text;
    }

    function requestPersistentStorage() {
      if (navigator.storage && navigator.storage.persist) {
        navigator.storage.persist().catch(function () {});
      }
    }

    function openDB(cb) {
      if (!window.indexedDB) {
        cb(null);
        return;
      }
      try {
        var req = indexedDB.open(dbName, 1);
        req.onupgradeneeded = function (e) {
          var db = e.target.result;
          if (!db.objectStoreNames.contains(storeName)) {
            db.createObjectStore(storeName, { keyPath: 'key' });
          }
        };
        req.onsuccess = function (e) { cb(e.target.result); };
        req.onerror = function () { cb(null); };
      } catch (err) {
        cb(null);
      }
    }

    function getStoredBundle(cb) {
      openDB(function (db) {
        if (!db) { cb(null); return; }
        try {
          var tx = db.transaction([storeName], 'readonly');
          var st = tx.objectStore(storeName);
          var getReq = st.get('main_bundle');
          getReq.onsuccess = function () { cb(getReq.result || null); };
          getReq.onerror = function () { cb(null); };
        } catch (e) {
          cb(null);
        }
      });
    }

    function saveBundle(bundleData, cb) {
      openDB(function (db) {
        if (!db) { if (cb) cb(); return; }
        try {
          var tx = db.transaction([storeName], 'readwrite');
          var st = tx.objectStore(storeName);
          st.put({
            key: 'main_bundle',
            version: bundleData.version,
            hash: bundleData.hash,
            airports: bundleData.airports || []
          });
          tx.oncomplete = function () { if (cb) cb(); };
          tx.onerror = function () { if (cb) cb(); };
        } catch (e) {
          if (cb) cb();
        }
      });
    }

    function fetchFromServer(cb) {
      updateBadge('Downloading Local Airport DB...', 'bg-info');
      fetch(RR_BUNDLE_URL, { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (data) {
          if (data && Array.isArray(data.airports)) {
            memoryAirports = data.airports;
            saveBundle(data, function () {
              requestPersistentStorage();
              updateBadge('Afterburner Cache: ' + memoryAirports.length + ' Airports Local', 'bg-success');
              try { window.dispatchEvent(new CustomEvent('rr-cache-ready')); } catch (e) {}
              if (cb) cb(memoryAirports);
            });
          } else {
            updateBadge('Live Server Search Active', 'bg-secondary');
            if (cb) cb(null);
          }
        })
        .catch(function () {
          updateBadge('Live Server Search Active', 'bg-secondary');
          if (cb) cb(null);
        });
    }

    function init(cb) {
      getStoredBundle(function (cached) {
        if (cached && cached.version === RR_MODULE_VERSION && cached.hash === RR_AIRPORTS_HASH && Array.isArray(cached.airports)) {
          memoryAirports = cached.airports;
          requestPersistentStorage();
          updateBadge('Afterburner Cache: ' + memoryAirports.length + ' Airports Local', 'bg-success');
          try { window.dispatchEvent(new CustomEvent('rr-cache-ready')); } catch (e) {}
              if (cb) cb(memoryAirports);
        } else {
          fetchFromServer(cb);
        }
      });
    }

    function searchLocal(term) {
      if (!memoryAirports) return null;
      var q = (term || '').trim().toUpperCase();
      if (q === '') {
        return memoryAirports.slice(0, 75).map(function (a) {
          return { id: a.id, text: a.text };
        });
      }
      var exact = [];
      var starts = [];
      var contains = [];
      for (var i = 0; i < memoryAirports.length; i++) {
        var a = memoryAirports[i];
        if (a.id === q || a.iata === q) {
          exact.push({ id: a.id, text: a.text });
        } else if (a.id.indexOf(q) === 0 || (a.iata && a.iata.indexOf(q) === 0)) {
          starts.push({ id: a.id, text: a.text });
        } else if (a.search.indexOf(q) !== -1) {
          contains.push({ id: a.id, text: a.text });
        }
        if (exact.length + starts.length + contains.length >= 120) break;
      }
      return exact.concat(starts, contains).slice(0, 75);
    }

    function getAirportById(icao) {
      if (!icao || !Array.isArray(memoryAirports)) return null;
      var up = String(icao).trim().toUpperCase();
      for (var i = 0; i < memoryAirports.length; i++) {
        if (memoryAirports[i].id === up) return memoryAirports[i];
      }
      return null;
    }

    return {
      init: init,
      searchLocal: searchLocal,
      getAirportById: getAirportById,
      forceRefresh: function () { fetchFromServer(); }
    };
  })();

  function toggleOtherAirline(val) {
    var wrapper = document.getElementById('other_airline_wrapper');
    var input = document.getElementById('realworld_airline_other');
    if (!wrapper) return;
    if (val === 'OTHER') {
      wrapper.style.display = '';
      if (input) input.required = true;
    } else {
      wrapper.style.display = 'none';
      if (input) input.required = false;
    }
  }

  function toggleMultipleDestinations(isChecked) {
    if (!window.jQuery) return;
    var $arr = jQuery('#arr_airport_id');
    if (isChecked) {
      $arr.val(null).trigger('change');
      $arr.prop('disabled', true);
    } else {
      $arr.prop('disabled', false);
    }
  }

  function buildAfterburnerSelect2Config(placeholderText) {
    return {
      width: '100%',
      placeholder: placeholderText,
      allowClear: true,
      tags: false,
      minimumInputLength: 0,
      ajax: {
        transport: function (params, success, failure) {
          var q = (params.data && params.data.q) ? params.data.q : '';
          var localRes = window.RRAfterburnerCache ? window.RRAfterburnerCache.searchLocal(q) : null;
          if (localRes !== null) {
            success({ results: localRes });
            return { abort: function () {} };
          }
          var $request = jQuery.ajax(params);
          $request.then(success);
          $request.fail(failure);
          return $request;
        },
        url: RR_SEARCH_URL,
        dataType: 'json',
        delay: 20,
        data: function (params) {
          return { q: params.term || '' };
        },
        processResults: function (data) {
          return { results: data.results || [] };
        },
        cache: true
      }
    };
  }

  document.addEventListener('DOMContentLoaded', function () {
    rrSyncGsxCheckboxState();
    document.querySelectorAll('.rr-sim-cb').forEach(function (cb) {
      cb.addEventListener('change', function () { rrSyncGsxCheckboxState(); });
    });
    window.RRAfterburnerCache.init();

    try {
      var rwSelect = document.getElementById('realworld_airline');
      if (rwSelect && !rwSelect.value) {
        var savedAirline = localStorage.getItem('rr_last_realworld_airline');
        if (savedAirline) {
          rwSelect.value = savedAirline;
          toggleOtherAirline(savedAirline);
        }
      }
    } catch (e) {}

    if (window.jQuery && jQuery.fn.select2) {
      jQuery('#typerating_id, #realworld_airline').select2({
        width: '100%'
      });

      jQuery('#realworld_airline').on('change', function () {
        toggleOtherAirline(this.value);
        try {
          if (this.value) {
            localStorage.setItem('rr_last_realworld_airline', this.value);
          }
        } catch (e) {}
      });

      jQuery('#dep_airport_id').select2(
        buildAfterburnerSelect2Config('-- Type ICAO (KLAX), IATA (LAX), or City --')
      );

      jQuery('#arr_airport_id').select2(
        buildAfterburnerSelect2Config('-- Optional: Leave Blank for ANY Destination --')
      );

      var multiCheck = document.getElementById('multiple_destinations');
      if (multiCheck && multiCheck.checked) {
        toggleMultipleDestinations(true);
      }
    }
  });

  
(function() {
  function initRrTabStrip_rr_pilot_tabs() {
    var nav = document.getElementById('rr_pilot_tabs');
    var btnL = document.getElementById('rr_fe_tab_left');
    var btnR = document.getElementById('rr_fe_tab_right');
    if (!nav || !btnL || !btnR) return;
    function syncArrows() {
      var maxScroll = nav.scrollWidth - nav.clientWidth;
      if (maxScroll <= 4) {
        btnL.classList.add('rr-scroll-hidden');
        btnR.classList.add('rr-scroll-hidden');
      } else {
        btnL.classList.toggle('rr-scroll-hidden', nav.scrollLeft <= 4);
        btnR.classList.toggle('rr-scroll-hidden', nav.scrollLeft >= maxScroll - 4);
      }
    }
    btnL.addEventListener('click', function() { nav.scrollBy({ left: -240, behavior: 'smooth' }); });
    btnR.addEventListener('click', function() { nav.scrollBy({ left: 240, behavior: 'smooth' }); });
    nav.addEventListener('scroll', syncArrows, { passive: true });
    nav.addEventListener('wheel', function(e) {
      if (nav.scrollWidth > nav.clientWidth && Math.abs(e.deltaY) > Math.abs(e.deltaX)) {
        e.preventDefault();
        nav.scrollLeft += e.deltaY;
      }
    }, { passive: false });
    window.addEventListener('resize', syncArrows);
    setTimeout(syncArrows, 60);
    setTimeout(syncArrows, 350);
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initRrTabStrip_rr_pilot_tabs);
  } else {
    initRrTabStrip_rr_pilot_tabs();
  }
})();

function rrSwitchPilotTab(tabId) {
    var panes = document.querySelectorAll('[id^="rr_tab_pane_fe_"]');
    panes.forEach(function (p) { p.classList.remove('rr-tab-pane-active'); });
    var btns = document.querySelectorAll('#rr_pilot_tabs .rr-tab-btn');
    btns.forEach(function (b) { b.classList.remove('rr-tab-active'); });

    var targetPane = document.getElementById('rr_tab_pane_' + tabId);
    var targetBtn = document.querySelector('#rr_pilot_tabs .rr-tab-btn[data-rr-tab="' + tabId + '"]');
    if (targetPane) targetPane.classList.add('rr-tab-pane-active');
    if (targetBtn) targetBtn.classList.add('rr-tab-active');

    try { localStorage.setItem('rr_pilot_active_tab', tabId); } catch (e) {}
  }

  document.addEventListener('DOMContentLoaded', function () {
    var saved = null;
    try { saved = localStorage.getItem('rr_pilot_active_tab'); } catch (e) {}
    if (saved && document.getElementById('rr_tab_pane_' + saved)) {
      rrSwitchPilotTab(saved);
    }
  });
</script>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script>
  (function () {
    var RR_RANGE_TABLE = @json($rangeTable ?? []);
    var RR_CAN_GC_MAP = true;
    var RR_CAN_BLOCK_TIME = {{ !empty($drmEntitlements['features']['gc_map_pilot']) ? 'true' : 'false' }};
    var RR_CAN_RANGE_BASIC = {{ !empty($drmEntitlements['features']['range_guardrail_basic']) ? 'true' : 'false' }};
    var RR_CAN_RANGE_LIVE = {{ !empty($drmEntitlements['features']['range_guardrail_live_check']) ? 'true' : 'false' }};
    var RR_VERIFY_RANGE_URL = '{{ route("afterburner.verify_range") }}';
    var RR_CSRF = '{{ csrf_token() }}';
    var RR_INITIAL_COORDS = {
      @if($defaultDepAirport && $defaultDepAirport->lat)
      '{{ strtoupper($defaultDepAirport->id) }}': { lat: {{ (float) $defaultDepAirport->lat }}, lon: {{ (float) $defaultDepAirport->lon }}, name: @json($defaultDepAirport->name) },
      @endif
      @if($defaultArrAirport && $defaultArrAirport->lat)
      '{{ strtoupper($defaultArrAirport->id) }}': { lat: {{ (float) $defaultArrAirport->lat }}, lon: {{ (float) $defaultArrAirport->lon }}, name: @json($defaultArrAirport->name) },
      @endif
    };

    var pilotMap = null;
    var mapLayerGroup = null;
    var lastRangeCheckKey = '';
    var rangeCheckFailed = false;
    var rangeVerifiedRealWorld = false;

    function toRad(d) { return d * Math.PI / 180; }
    function toDeg(r) { return r * 180 / Math.PI; }

    function calcGreatCircleNm(lat1, lon1, lat2, lon2) {
      var R = 3440.065;
      var dLat = toRad(lat2 - lat1);
      var dLon = toRad(lon2 - lon1);
      var a = Math.sin(dLat / 2) * Math.sin(dLat / 2) +
              Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) *
              Math.sin(dLon / 2) * Math.sin(dLon / 2);
      return Math.round(R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(Math.max(0, 1 - a))));
    }

    function generateGreatCirclePoints(lat1, lon1, lat2, lon2, steps) {
      var f1 = toRad(lat1), l1 = toRad(lon1), f2 = toRad(lat2), l2 = toRad(lon2);
      var d = 2 * Math.asin(Math.sqrt(Math.pow(Math.sin((f2 - f1) / 2), 2) + Math.cos(f1) * Math.cos(f2) * Math.pow(Math.sin((l2 - l1) / 2), 2)));
      if (d < 0.0001) return [[lat1, lon1], [lat2, lon2]];
      var pts = [];
      for (var i = 0; i <= steps; i++) {
        var f = i / steps;
        var A = Math.sin((1 - f) * d) / Math.sin(d);
        var B = Math.sin(f * d) / Math.sin(d);
        var x = A * Math.cos(f1) * Math.cos(l1) + B * Math.cos(f2) * Math.cos(l2);
        var y = A * Math.cos(f1) * Math.sin(l1) + B * Math.cos(f2) * Math.sin(l2);
        var z = A * Math.sin(f1) + B * Math.sin(f2);
        var pLat = toDeg(Math.atan2(z, Math.sqrt(x * x + y * y)));
        var pLon = toDeg(Math.atan2(y, x));
        if (pts.length > 0) {
          var prevLon = pts[pts.length - 1][1];
          while (pLon - prevLon > 180) pLon -= 360;
          while (pLon - prevLon < -180) pLon += 360;
        }
        pts.push([pLat, pLon]);
      }
      return pts;
    }

    function estimateBlockTime(distNm, acText) {
      var up = (acText || '').toUpperCase();
      var kts = 450;
      if (/(A109|A139|A169|A189|AS32|AS50|AS55|AS65|B06|B105|B212|B407|B412|B429|EC20|EC25|EC30|EC35|EC45|EC55|EC75|EXPL|H160|H47|H60|MI26|MI8|R44|R66|S61|S76|S92)/.test(up)) kts = 135;
      else if (/(C172|C182|C206|C207|C208|C210|P28A|PA31|SR22|BN2P|DHC2|DHC6|DH3T|GA8|DA62|P212|P68|TWEN|TRIS)/.test(up)) kts = 150;
      else if (/(DH8|AT4|AT7|PC12|PC6T|B190|B350|BE10|BE20|BE99|BE9L|TBM|SF34|SB20|SW3|SW4|D228|D328|E110|E120|F50|JS32|JS41|L410|MA60|C408|AN24|AN26|AN32|P180)/.test(up)) kts = 285;
      else if (/(CRJ|E135|E145|E170|E75L|E75S|E190|E195|E290|E295|AJ27|BCS|SU95|B462|B463|RJ85|RJ1H|F70|F100|J328)/.test(up)) kts = 435;
      else if (/(B74|B77|B78|A33|A34|A35|A38|MD11|GLF5|GLF6|GA5C|GA6C|GA7C|GA8C|GLEX|GL5T|GL7T|FA6X|FA7X|FA8X)/.test(up)) kts = 485;
      var buf = distNm < 120 ? 18 : 25;
      var mins = Math.max(20, Math.round((distNm / kts) * 60) + buf);
      return { total: mins, h: Math.floor(mins / 60), m: mins % 60 };
    }

    function resolveMaxRange(acText) {
      var up = (acText || '').toUpperCase();
      var keys = Object.keys(RR_RANGE_TABLE);
      for (var i = 0; i < keys.length; i++) {
        if (up.indexOf(keys[i]) !== -1) return Number(RR_RANGE_TABLE[keys[i]]);
      }
      if (up.indexOf('737') !== -1) return 3000;
      if (up.indexOf('777') !== -1) return 7370;
      if (up.indexOf('787') !== -1) return 7500;
      if (up.indexOf('320') !== -1 || up.indexOf('321') !== -1) return 3400;
      if (up.indexOf('330') !== -1) return 6800;
      if (up.indexOf('350') !== -1) return 8100;
      return 3500;
    }

    function getAirportCoords(icao) {
      if (!icao) return null;
      var up = String(icao).trim().toUpperCase();
      if (window.RRAfterburnerCache && window.RRAfterburnerCache.getAirportById) {
        var found = window.RRAfterburnerCache.getAirportById(up);
        if (found && (found.lat || found.lon)) return found;
      }
      if (RR_INITIAL_COORDS[up]) return RR_INITIAL_COORDS[up];
      return null;
    }

    function updatePilotMapAndGuardrail() {
      var depEl = document.getElementById('dep_airport_id');
      var arrEl = document.getElementById('arr_airport_id');
      var trEl  = document.getElementById('typerating_id');
      var panel = document.getElementById('rr_gc_map_panel');
      var guardBox = document.getElementById('rr_range_guardrail_box');
      if (!depEl || !arrEl || !panel) return;

      var depId = (depEl.value || '').trim().toUpperCase();
      var arrId = (arrEl.value || '').trim().toUpperCase();
      var depC = getAirportCoords(depId);
      var arrC = getAirportCoords(arrId);

      if (!RR_CAN_GC_MAP || !depId || !arrId || !depC || !arrC || (depC.lat === 0 && depC.lon === 0) || (arrC.lat === 0 && arrC.lon === 0)) {
        panel.style.display = 'none';
        rangeCheckFailed = false;
        rangeVerifiedRealWorld = false;
        return;
      }

      var trText = trEl && trEl.selectedIndex >= 0 ? trEl.options[trEl.selectedIndex].text : '';
      var distNm = calcGreatCircleNm(depC.lat, depC.lon, arrC.lat, arrC.lon);
      var est = estimateBlockTime(distNm, trText);
      var maxRange = resolveMaxRange(trText);

      panel.style.display = 'block';
      document.getElementById('rr_gc_route_title').textContent = depId + ' ➔ ' + arrId;
      document.getElementById('rr_gc_dist_badge').textContent = distNm.toLocaleString() + ' NM';
      var timeBadgeEl = document.getElementById('rr_gc_time_badge');
      if (timeBadgeEl) {
        if (RR_CAN_BLOCK_TIME) {
          timeBadgeEl.className = 'badge bg-success';
          timeBadgeEl.textContent = 'Est. Block: ' + est.h + 'h ' + (est.m < 10 ? '0' : '') + est.m + 'm';
        } else {
          timeBadgeEl.className = 'badge bg-secondary';
          timeBadgeEl.textContent = 'Est. Block: Unlocks Jan 6, 2027 00:00 UTC';
        }
      }
      document.getElementById('rr_gc_range_badge').textContent = 'Max Range: ' + maxRange.toLocaleString() + ' NM';

      if (window.L) {
        if (!pilotMap) {
          pilotMap = L.map('rr_pilot_leaflet_map', { scrollWheelZoom: false });
          window.rrPilotMapInstance = pilotMap;
          L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap',
            maxZoom: 12
          }).addTo(pilotMap);
          mapLayerGroup = L.layerGroup().addTo(pilotMap);
        }
        mapLayerGroup.clearLayers();
        var pts = generateGreatCirclePoints(depC.lat, depC.lon, arrC.lat, arrC.lon, 40);
        var isOverRange = RR_CAN_RANGE_BASIC && distNm > maxRange;
        var lineColor = isOverRange ? '#dc2626' : '#0284c7';
        var poly = L.polyline(pts, { color: lineColor, weight: 3, dashArray: isOverRange ? '6,6' : null }).addTo(mapLayerGroup);
        var startPt = pts[0] || [depC.lat, depC.lon];
        var endPt = pts[pts.length - 1] || [arrC.lat, arrC.lon];
        L.circleMarker(startPt, { radius: 6, color: '#16a34a', fillColor: '#16a34a', fillOpacity: 0.9 }).bindPopup(depId).addTo(mapLayerGroup);
        L.circleMarker(endPt, { radius: 6, color: '#dc2626', fillColor: '#dc2626', fillOpacity: 0.9 }).bindPopup(arrId).addTo(mapLayerGroup);
        setTimeout(function () {
          pilotMap.invalidateSize();
          pilotMap.fitBounds(poly.getBounds(), { padding: [25, 25] });
        }, 80);
      }

      if (RR_CAN_RANGE_BASIC && distNm > maxRange) {
        rangeCheckFailed = true;
        guardBox.style.display = 'block';
        document.getElementById('rr_range_guardrail_title').textContent =
          '\u26A0 Range Guardrail Exceeded: ' + distNm.toLocaleString() + ' NM exceeds ' + (trText || 'Aircraft') + ' typical range (' + maxRange.toLocaleString() + ' NM).';

        var checkKey = depId + '_' + arrId + '_' + maxRange;
        if (lastRangeCheckKey !== checkKey) {
          lastRangeCheckKey = checkKey;
          rangeVerifiedRealWorld = false;
          var statusEl = document.getElementById('rr_range_fr24_status');
          var ovWrap = document.getElementById('rr_range_override_wrap');
          var ovCb = document.getElementById('rr_range_override_cb');
          if (ovCb) ovCb.checked = false;
          if (ovWrap) ovWrap.style.display = 'none';
          if (statusEl) statusEl.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Checking FlightAware &amp; Flightradar24 for real-world flights on ' + depId + ' ➔ ' + arrId + '...';

          if (!RR_CAN_RANGE_LIVE) {
            rangeVerifiedRealWorld = false;
            if (statusEl) statusEl.innerHTML = '<span class="badge bg-warning text-dark me-1">Range Warning</span> Exceeds standard ICAO range for this Type Rating. Confirm override below to submit.';
            if (ovWrap) ovWrap.style.display = 'block';
            return;
          }
          fetch(RR_VERIFY_RANGE_URL, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': RR_CSRF, 'Accept': 'application/json' },
            body: JSON.stringify({ dep_airport_id: depId, arr_airport_id: arrId })
          })
          .then(function (r) { return r.json(); })
          .then(function (res) {
            if (res && res.verified) {
              rangeVerifiedRealWorld = true;
              if (statusEl) statusEl.innerHTML = '<span class="badge bg-success me-1">&#10003; Real-World Verified</span> ' + res.message;
              if (ovWrap) ovWrap.style.display = 'none';
            } else {
              rangeVerifiedRealWorld = false;
              if (statusEl) statusEl.innerHTML = '<span class="badge bg-warning text-dark me-1">Unverified</span> ' + ((res && res.message) ? res.message : 'No real-world flights found on FR24/FA.');
              if (ovWrap) ovWrap.style.display = 'block';
            }
          })
          .catch(function () {
            rangeVerifiedRealWorld = false;
            if (statusEl) statusEl.innerHTML = 'Could not reach FlightAware/FR24 right now. You may confirm an extended-range override below.';
            if (ovWrap) ovWrap.style.display = 'block';
          });
        }
      } else {
        rangeCheckFailed = false;
        rangeVerifiedRealWorld = false;
        lastRangeCheckKey = '';
        guardBox.style.display = 'none';
      }
    }

    document.addEventListener('DOMContentLoaded', function () {
      var form = document.getElementById('rr_pilot_form');
      if (form) {
        form.addEventListener('submit', function (e) {
          var ovCb = document.getElementById('rr_range_override_cb');
          if (rangeCheckFailed && !rangeVerifiedRealWorld && (!ovCb || !ovCb.checked)) {
            e.preventDefault();
            alert('This route exceeds the selected Type Rating max range and was not verified on FlightAware/FR24. Please select a longer-range Type Rating or check the Range Override confirmation box.');
          }
        });
      }
      if (window.jQuery) {
        jQuery('#dep_airport_id, #arr_airport_id, #typerating_id').on('change select2:select', function (e) {
          if (e && e.params && e.params.data && e.params.data.id && (e.params.data.lat || e.params.data.lon)) {
            RR_INITIAL_COORDS[String(e.params.data.id).trim().toUpperCase()] = {
              lat: Number(e.params.data.lat),
              lon: Number(e.params.data.lon),
              name: e.params.data.text || e.params.data.id
            };
          }
          setTimeout(updatePilotMapAndGuardrail, 120);
        });
      }
      window.addEventListener('rr-cache-ready', function () {
        setTimeout(updatePilotMapAndGuardrail, 80);
      });
      setTimeout(updatePilotMapAndGuardrail, 900);
    });
  })();
</script>

<script>
  (function () {
    var RR_TRAVEL_ACTIVE = {{ !empty($travelFeatureActive) ? 'true' : 'false' }};
    var RR_TRAVEL_OPTS_URL = '{{ route("afterburner.travel.options") }}';
    var RR_TRAVEL_EXEC_URL = '{{ route("afterburner.travel.execute") }}';
    var RR_TRAVEL_ADMIN_URL = '{{ route("afterburner.travel.request_admin_move") }}';
    var RR_TRAVEL_CSRF = '{{ csrf_token() }}';

    var currentFlightId = null;
    var currentTargetHref = null;
    var currentTravelData = null;
    var selectedAircraftId = null;

    window.rrCloseTravelModal = function () {
      var bg = document.getElementById('rr_travel_modal_backdrop');
      if (bg) bg.style.display = 'none';
    };

    window.rrHandleFlightLaunch = function (ev, flightId, targetHref) {
      if (!RR_TRAVEL_ACTIVE) return true;
      ev.preventDefault();
      currentFlightId = flightId;
      currentTargetHref = targetHref;
      rrFetchTravelOptions('cheapest', true);
      return false;
    };

    window.rrReloadTravelOptions = function () {
      var sortEl = document.getElementById('rr_tm_sort');
      rrFetchTravelOptions(sortEl ? sortEl.value : 'cheapest', false);
    };

    function rrFetchTravelOptions(sortBy, autoNavigateIfReady) {
      fetch(RR_TRAVEL_OPTS_URL, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': RR_TRAVEL_CSRF, 'Accept': 'application/json' },
        body: JSON.stringify({ flight_id: currentFlightId, sort_by: sortBy })
      })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!res || !res.success) {
          alert((res && res.message) ? res.message : 'Unable to check aircraft availability.');
          return;
        }
        if (!res.needs_reposition && autoNavigateIfReady) {
          window.location.href = currentTargetHref;
          return;
        }
        currentTravelData = res;
        rrRenderTravelModal(res);
        var bg = document.getElementById('rr_travel_modal_backdrop');
        if (bg) bg.style.display = 'flex';
      })
      .catch(function () {
        window.location.href = currentTargetHref;
      });
    }

    function rrRenderTravelModal(data) {
      document.getElementById('rr_tm_subtitle').textContent =
        'Flight ' + data.flight_ident + ' (' + data.dep_airport_id + ' ➔ ' + data.arr_airport_id + ') • Rates via ' + data.rates_source;

      document.getElementById('rr_tm_summary_bar').innerHTML =
        '<div><strong>Your Location:</strong> ' + data.pilot_curr_airport +
        (data.pilot_needs_travel ? (' <span class="badge bg-warning text-dark">Travel to ' + data.dep_airport_id + ' (' + data.pilot_dist_nm + ' NM — $' + Number(data.pilot_cost).toFixed(2) + ')</span>') : ' <span class="badge bg-success">Already at ' + data.dep_airport_id + '</span>') +
        '</div><div style="margin-top: 4px;"><strong>Your Pilot Pay Balance:</strong> <span style="color: #16a34a; font-weight: 700;">$' + Number(data.pilot_balance).toFixed(2) + '</span></div>';

      var listEl = document.getElementById('rr_tm_aircraft_list');
      var opts = data.aircraft_options || [];
      if (!opts.length) {
        listEl.innerHTML = '<div class="text-danger small p-2">No eligible idle aircraft found for this flight.</div>';
        return;
      }

      selectedAircraftId = opts[0].aircraft_id;
      var html = '';
      opts.forEach(function (o, idx) {
        var checked = idx === 0 ? 'checked' : '';
        var affordBadge = o.can_afford
          ? '<span class="badge bg-success">Affordable</span>'
          : '<span class="badge bg-danger">Insufficient Pilot Pay</span>';
        html += '<label style="display: flex; justify-content: space-between; align-items: center; gap: 8px; padding: 8px; border-bottom: 1px solid #f1f5f9; cursor: pointer; font-size: 12.5px;">' +
          '<div><input type="radio" name="rr_tm_ac" value="' + o.aircraft_id + '" ' + checked + ' onchange="rrSelectTravelAircraft(' + o.aircraft_id + ')"> ' +
          '<strong>' + o.registration + '</strong> (' + o.icao + ') — Parked at <code>' + o.airport_id + '</code>' +
          (o.needs_move ? (' (' + o.distance_nm + ' NM • Ferry $' + Number(o.aircraft_cost).toFixed(2) + ')') : ' <span class="badge bg-success">At ' + data.dep_airport_id + '</span>') +
          '<div style="font-size: 11px; color: #64748b; margin-left: 18px;">Your Last Use: ' + o.pilot_last_used + ' &bull; Fleet Last Use: ' + o.global_last_used + '</div></div>' +
          '<div style="text-align: right; white-space: nowrap;"><strong>Total: $' + Number(o.total_cost).toFixed(2) + '</strong><br>' + affordBadge + '</div></label>';
      });
      listEl.innerHTML = html;
      rrSelectTravelAircraft(selectedAircraftId);
    }

    window.rrSelectTravelAircraft = function (acId) {
      selectedAircraftId = acId;
      if (!currentTravelData) return;
      var chosen = (currentTravelData.aircraft_options || []).find(function (o) { return Number(o.aircraft_id) === Number(acId); });
      if (!chosen) return;

      var payBox = document.getElementById('rr_tm_pay_status');
      var payBtn = document.getElementById('rr_tm_pay_btn');
      var askBtn = document.getElementById('rr_tm_ask_admin_btn');

      payBox.style.display = 'block';
      if (chosen.can_afford) {
        payBox.style.background = '#f0fdf4';
        payBox.style.border = '1px solid #16a34a';
        payBox.style.color = '#166534';
        payBox.innerHTML = '<strong>&#10003; Ready to Travel:</strong> Total combined cost is <strong>$' + Number(chosen.total_cost).toFixed(2) + '</strong> (Pilot: $' + Number(chosen.pilot_cost).toFixed(2) + ' + Aircraft ' + chosen.registration + ': $' + Number(chosen.aircraft_cost).toFixed(2) + ').';
        payBtn.style.display = 'inline-block';
        askBtn.style.display = 'none';
      } else {
        payBox.style.background = '#fef2f2';
        payBox.style.border = '1px solid #dc2626';
        payBox.style.color = '#7f1d1d';
        payBox.innerHTML = '<strong>&#9888; Travel Blocked — Insufficient Pilot Pay:</strong> You need <strong>$' + Number(chosen.total_cost).toFixed(2) + '</strong> to move both yourself and aircraft <strong>' + chosen.registration + '</strong>, but your Pilot Pay balance is only <strong>$' + Number(currentTravelData.pilot_balance).toFixed(2) + '</strong>. Please ask an Admin to move you.';
        payBtn.style.display = 'none';
        askBtn.style.display = 'inline-block';
      }
    };

    window.rrExecuteSelfTravel = function () {
      if (!selectedAircraftId || !currentFlightId) return;
      var btn = document.getElementById('rr_tm_pay_btn');
      btn.disabled = true;
      btn.innerHTML = '&#9889; Moving Pilot &amp; Aircraft...';
      fetch(RR_TRAVEL_EXEC_URL, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': RR_TRAVEL_CSRF, 'Accept': 'application/json' },
        body: JSON.stringify({ flight_id: currentFlightId, aircraft_id: selectedAircraftId })
      })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        btn.disabled = false;
        btn.innerHTML = '&#9889; Pay &amp; Travel to Airport';
        if (res && res.success) {
          alert(res.message);
          window.location.href = currentTargetHref;
        } else {
          alert((res && res.message) ? res.message : 'Travel failed.');
        }
      });
    };

    window.rrRequestAdminMove = function () {
      if (!selectedAircraftId || !currentFlightId) return;
      var btn = document.getElementById('rr_tm_ask_admin_btn');
      btn.disabled = true;
      btn.innerHTML = '&#128232; Sending Request...';
      fetch(RR_TRAVEL_ADMIN_URL, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': RR_TRAVEL_CSRF, 'Accept': 'application/json' },
        body: JSON.stringify({ flight_id: currentFlightId, aircraft_id: selectedAircraftId })
      })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        btn.disabled = false;
        btn.innerHTML = '&#128232; Ask Admin to Move Me';
        alert((res && res.message) ? res.message : 'Request processed.');
        if (res && res.success) {
          rrCloseTravelModal();
          window.location.reload();
        }
      });
    };
  })();
</script>

<script>
  (function () {
    var atcLayers = { vatsim: null, ivao: null };
    var atcCache = null;

    function updateAtcStatus() {
      var map = window.rrPilotMapInstance;
      var statusEl = document.getElementById('rr_vatsim_status');
      if (!statusEl || !map) return;
      var parts = [];
      if (atcLayers.vatsim && map.hasLayer(atcLayers.vatsim)) {
        parts.push('VATSIM (' + ((atcCache && atcCache.vatsim) ? atcCache.vatsim.length : 0) + ')');
      }
      if (atcLayers.ivao && map.hasLayer(atcLayers.ivao)) {
        parts.push('IVAO (' + ((atcCache && atcCache.ivao) ? atcCache.ivao.length : 0) + ')');
      }
      statusEl.textContent = parts.length ? ('Active ATC: ' + parts.join(' + ')) : 'Live Human-Controlled ATC Overlays hidden';
    }

    function buildNetworkLayer(list, net) {
      var grp = L.layerGroup();
      var color = net === 'ivao' ? '#1d4ed8' : '#15803d';
      var fill = net === 'ivao' ? '#3b82f6' : '#22c55e';
      var badge = net === 'ivao' ? 'IVAO' : 'VATSIM';
      (list || []).forEach(function (a) {
        var st = (a.stations || []).join('<br>');
        L.circleMarker([a.lat, a.lon], { radius: 5, color: color, fillColor: fill, fillOpacity: 0.85 })
          .bindPopup('<strong>[' + badge + '] ' + a.icao + ' — ' + a.name + '</strong><br><small>' + st + '</small>')
          .addTo(grp);
      });
      return grp;
    }

    window.rrToggleAtcNetwork = function (net) {
      var map = window.rrPilotMapInstance;
      var statusEl = document.getElementById('rr_vatsim_status');
      if (!map || !window.L) return;
      if (net !== 'vatsim' && net !== 'ivao') return;

      if (atcLayers[net] && map.hasLayer(atcLayers[net])) {
        map.removeLayer(atcLayers[net]);
        updateAtcStatus();
        return;
      }
      if (atcCache && atcLayers[net]) {
        atcLayers[net].addTo(map);
        updateAtcStatus();
        return;
      }

      if (statusEl) statusEl.textContent = 'Loading live ' + net.toUpperCase() + ' ATC...';
      fetch('{{ route("afterburner.vatsim_atc") }}')
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (!res || res.success === false) {
            if (statusEl) statusEl.textContent = (res && res.message) ? res.message : 'ATC overlay requires a paid license';
            return;
          }
          atcCache = {
            vatsim: Array.isArray(res.vatsim) ? res.vatsim : (Array.isArray(res.airports) ? res.airports : []),
            ivao: Array.isArray(res.ivao) ? res.ivao : []
          };
          atcLayers.vatsim = buildNetworkLayer(atcCache.vatsim, 'vatsim');
          atcLayers.ivao = buildNetworkLayer(atcCache.ivao, 'ivao');
          atcLayers[net].addTo(map);
          updateAtcStatus();
        })
        .catch(function () {
          if (statusEl) statusEl.textContent = 'Could not load live ATC feed';
        });
    };
    window.rrToggleVatsimOverlay = function () { window.rrToggleAtcNetwork('vatsim'); };
  })();
</script>

<script>
  window.rrToggleCommunityUpvote = function (reqId, btn) {
    if (!btn || btn.disabled) return;
    btn.disabled = true;
    fetch('{{ url("/afterburner") }}/' + reqId + '/upvote', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': '{{ csrf_token() }}',
        'Accept': 'application/json'
      },
      body: JSON.stringify({})
    })
    .then(function (r) { return r.json(); })
    .then(function (res) {
      btn.disabled = false;
      if (!res || !res.success) {
        alert((res && res.message) ? res.message : 'Unable to update upvote.');
        return;
      }
      btn.classList.toggle('rr-upvoted', !!res.upvoted);
      var lbl = btn.querySelector('.rr-upv-label');
      var cnt = btn.querySelector('.rr-upv-count');
      if (lbl) lbl.textContent = res.upvoted ? 'Upvoted' : 'Upvote';
      if (cnt) cnt.textContent = '(' + res.count + ')';
    })
    .catch(function () { btn.disabled = false; });
  };
</script>

<script>
  (function () {
    var depEl = document.getElementById('dep_airport_id');
    var arrEl = document.getElementById('arr_airport_id');
    var box = document.getElementById('rr_duplicate_guard_box');
    if (!depEl || !arrEl || !box) return;

    var timer = null;
    function checkDup() {
      var dep = (depEl.value || '').trim().toUpperCase();
      var arr = (arrEl.value || '').trim().toUpperCase();
      if (dep.length < 3 || arr.length < 3) {
        box.style.display = 'none';
        return;
      }
      fetch('{{ route("afterburner.check_duplicate") }}?dep=' + encodeURIComponent(dep) + '&arr=' + encodeURIComponent(arr), {
        headers: { 'Accept': 'application/json' }
      })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!res || !res.enabled || ((!res.flights || !res.flights.length) && (!res.open_requests || !res.open_requests.length))) {
          box.style.display = 'none';
          return;
        }
        var html = '<div class="fw-bold mb-1">&#9888; Existing Schedule / Open Request Found for ' + res.dep + ' &rarr; ' + res.arr + '</div>';
        if (res.flights && res.flights.length) {
          html += '<div class="mb-1"><strong>Already in Schedule:</strong> ';
          html += res.flights.map(function (fl) {
            return '<a href="' + fl.url + '" target="_blank" class="badge bg-success text-decoration-none me-1">&#9992; ' + fl.ident + ' (Fly/Bid)</a>';
          }).join(' ');
          html += '</div>';
        }
        if (res.open_requests && res.open_requests.length) {
          html += '<div><strong>Open Crew Requests:</strong> ';
          html += res.open_requests.map(function (oq) {
            if (oq.is_own) {
              return '<span class="badge bg-secondary me-1">#' + oq.id + ' (Your open request)</span>';
            }
            return '<button type="button" class="btn btn-xs btn-outline-primary py-0 px-2 me-1" onclick="rrToggleCommunityUpvote(' + oq.id + ', this)">&#9650; Upvote #' + oq.id + ' (' + oq.pilot + ') <span class="rr-upv-count">(' + oq.upvotes + ')</span></button>';
          }).join(' ');
          html += '</div>';
        }
        box.innerHTML = html;
        box.style.display = 'block';
      })
      .catch(function () {});
    }

    function scheduleCheck() {
      clearTimeout(timer);
      timer = setTimeout(checkDup, 250);
    }

    depEl.addEventListener('change', scheduleCheck);
    arrEl.addEventListener('change', scheduleCheck);
    if (window.jQuery) {
      window.jQuery(depEl).on('select2:select change', scheduleCheck);
      window.jQuery(arrEl).on('select2:select change', scheduleCheck);
    }
  })();
</script>

<script>
(function () {
  var saveUrl = "{{ route('afterburner.pilot_prefs.save') }}";
  var lookupUrl = "{{ route('afterburner.scenery.lookup') }}";
  var lookupStepUrl = "{{ route('afterburner.scenery.lookup_step') }}";
  var csrf = "{{ csrf_token() }}";

  var RR_GSX_COMPATIBLE_SIMS = ['msfs2024_pc', 'msfs2020_pc', 'p3dv6', 'p3dv5'];

  function getSelectedSims() {
    var out = [];
    document.querySelectorAll('.rr-sim-cb:checked').forEach(function (cb) { out.push(cb.value); });
    return out;
  }

  function rrHasGsxCompatibleSim() {
    var sims = getSelectedSims();
    return sims.some(function (s) { return RR_GSX_COMPATIBLE_SIMS.indexOf(s) !== -1; });
  }

  function rrIsGsxChecked() {
    var cb = document.getElementById('rr_gsx_profile_cb');
    return !!(cb && !cb.disabled && cb.checked);
  }

  window.rrSyncGsxCheckboxState = function () {
    var cb = document.getElementById('rr_gsx_profile_cb');
    var wrap = document.getElementById('rr_gsx_profile_wrap');
    if (!cb || !wrap) return;
    var compat = rrHasGsxCompatibleSim();
    if (!compat) {
      cb.checked = false;
      cb.disabled = true;
      wrap.style.opacity = '0.45';
      wrap.style.cursor = 'not-allowed';
      wrap.style.color = '#64748b';
      wrap.title = 'Unavailable — Select a GSX-compatible simulator (MSFS 2024 PC, MSFS 2020 PC, Prepar3D v6, or Prepar3D v5) to check GSX profiles.';
    } else {
      cb.disabled = false;
      wrap.style.opacity = '1';
      wrap.style.cursor = 'pointer';
      wrap.style.color = '';
      wrap.title = 'Check for GSX / GSX Pro airport profiles for your selected compatible simulator(s).';
      try {
        if (localStorage.getItem('rr_check_gsx') === '1') cb.checked = true;
      } catch (e) {}
    }
  };

  window.rrOnGsxToggle = function () {
    var cb = document.getElementById('rr_gsx_profile_cb');
    try { localStorage.setItem('rr_check_gsx', (cb && cb.checked) ? '1' : '0'); } catch (e) {}
    rrRefreshSceneryPanel();
  };

  window.rrSavePilotSimPrefs = function () {
    var sims = getSelectedSims();
    if (!sims.length) { alert('Please select at least one simulator.'); return; }
    var pref = (document.getElementById('rr_scenery_pref_sel') || {}).value || 'both';
    fetch(saveUrl, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
      body: JSON.stringify({ simulators: sims, scenery_pref: pref })
    }).then(function (r) { return r.json(); }).then(function (d) {
      var m = document.getElementById('rr_sim_prefs_msg');
      if (m) m.textContent = d.success ? '✓ Saved!' : 'Error saving.';
      rrRefreshSceneryPanel();
    }).catch(function () {});
  };

  window.rrPrefillSkyAdventureLeg = function (dep, arr) {
    var dEl = document.getElementById('dep_airport_id');
    var aEl = document.getElementById('arr_airport_id');
    if (dEl) { dEl.value = dep; dEl.dispatchEvent(new Event('change')); }
    if (aEl) { aEl.value = arr; aEl.dispatchEvent(new Event('change')); }
    rrRefreshSceneryPanel([dep, arr]);
  };


  window.rrOwnedScenerySet = {};
  (function() {
    fetch('{{ route("afterburner.scenery.owned") }}', { headers: { 'Accept': 'application/json' } })
      .then(function(r){ return r.json(); })
      .then(function(d){
        (d.owned || []).forEach(function(ic){ window.rrOwnedScenerySet[String(ic).toUpperCase()] = true; });
      }).catch(function(){});
  })();
  window.rrToggleOwnedScenery = function(icao, btn) {
    fetch('{{ route("afterburner.scenery.owned.toggle") }}', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
      body: JSON.stringify({ icao: icao })
    }).then(function(r){ return r.json(); }).then(function(d){
      if (!d.success) return;
      if (d.owned) window.rrOwnedScenerySet[icao] = true; else delete window.rrOwnedScenerySet[icao];
      if (btn) {
        btn.className = d.owned ? 'btn btn-xs btn-success py-0 px-2 ms-2' : 'btn btn-xs btn-outline-secondary py-0 px-2 ms-2';
        btn.innerHTML = d.owned ? '&#10003; Owned' : '+ Mark Owned';
      }
    });
  };
  window.rrTrackSceneryClick = function(store, icao, sim) {
    try {
      fetch('{{ route("afterburner.scenery.click") }}', {
        method: 'POST',
        keepalive: true,
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
        body: JSON.stringify({ store: store || '', icao: icao || '', sim: sim || '' })
      });
    } catch (e) {}
  };
  window.rrReportSceneryIssue = function(icao) {
    var note = prompt('Report a dead link or submit missing scenery for ' + icao + ' (include store/URL if known):');
    if (!note || !note.trim()) return;
    var isDead = note.toLowerCase().indexOf('dead') !== -1 || note.toLowerCase().indexOf('broken') !== -1;
    fetch('{{ route("afterburner.scenery.report") }}', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
      body: JSON.stringify({ icao: icao, report_type: isDead ? 'dead_link' : 'missing_scenery', note: note.trim() })
    }).then(function(r){ return r.json(); }).then(function(d){
      alert(d.message || 'Report submitted.');
    });
  };
  window.rrOpenTripScenery = function(dep, arr) {
    var icaos = [dep, arr].filter(function(x){ return x && x !== 'OPEN' && x.length >= 3; });
    if (!icaos.length) return;
    if (typeof rrSwitchPilotTab === 'function') rrSwitchPilotTab('fe_scenery');
    var inp = document.getElementById('rr_scenery_icaos_input') || document.querySelector('#rr_tab_pane_fe_scenery input[type="text"]');
    if (inp) inp.value = icaos.join(', ');
    var btn = document.getElementById('rr_scenery_search_btn') || document.querySelector('#rr_tab_pane_fe_scenery button[onclick*="Scenery"]');
    if (btn) btn.click();
  };

  window.rrRenderSceneryAirportsHtml = function rrRenderSceneryAirportsHtml(airports) {
    var html = '';
    Object.keys(airports || {}).forEach(function (icao) {
      var ap = airports[icao];
      var refTime = ap.reviews_refreshed_at ? (' <span class="text-muted" style="font-size:10px;font-weight:400;">(cached ' + String(ap.reviews_refreshed_at).slice(0, 10) + ')</span>') : '';
      html += '<div style="border:1px solid #cbd5e1;background:#fff;border-radius:5px;padding:8px;margin-bottom:8px;">';
      var isOwned = !!window.rrOwnedScenerySet[String(icao).toUpperCase()];
      html += '<div class="d-flex justify-content-between align-items-center flex-wrap gap-1" style="font-weight:700;margin-bottom:4px;">' + '<div>' + icao + ' — ' + (ap.airport_name || icao) + refTime + '<button type="button" class="btn btn-xs ' + (isOwned ? 'btn-success' : 'btn-outline-secondary') + ' py-0 px-2 ms-2" onclick="rrToggleOwnedScenery(\'' + icao + '\', this)">' + (isOwned ? '&#10003; Owned' : '+ Mark Owned') + '</button></div>' + '<button type="button" class="btn btn-xs btn-outline-warning text-dark py-0 px-1" onclick="rrReportSceneryIssue(\'' + icao + '\')">&#9873; Report / Submit</button></div>';
      Object.keys(ap.simulators || {}).forEach(function (sk) {
        var sObj = ap.simulators[sk];
        html += '<div style="margin-top:5px;padding-left:8px;border-left:3px solid #3b82f6;"><strong>' + sObj.label + '</strong>';
        if (sObj.default_sim) {
          var ds = sObj.default_sim;
          var dsBadge = ds.handcrafted ? '<span class="badge bg-primary">DEFAULT HANDCRAFTED</span>' : '<span class="badge bg-secondary">DEFAULT SIM</span>';
          html += '<div style="margin:3px 0;font-size:11px;">' + dsBadge + ' <strong>' + (ds.edition || '') + '</strong>'
            + (ds.url ? ' <a href="' + ds.url + '" target="_blank" rel="noopener" class="btn btn-xs btn-outline-secondary py-0 px-1">Gateway &#8599;</a>' : '')
            + '<div class="text-muted">' + (ds.note || '') + '</div></div>';
        }
        var opts = sObj.options || [];
        if (!opts.length || sObj.not_available) {
          html += '<div style="margin:4px 0;font-size:11px;color:#64748b;"><em>&#9888; ' + (sObj.not_available_note || ('Not Available — No verified third-party scenery found for ' + icao + '.')) + '</em></div>';
        } else {
          opts.forEach(function (opt) {
            var badge = opt.compat_type === 'direct_link' ? '<span class="badge bg-primary">DIRECT STORE SEARCH</span>' : (opt.compat_type === 'native' ? '<span class="badge bg-success">NATIVE</span>' : '<span class="badge bg-warning text-dark">COMPATIBLE: ' + (opt.compat_label || '') + '</span>');
            var saleHtml = opt.on_sale ? (' <span class="badge bg-danger">ON SALE' + (opt.sale_percent ? (' -' + opt.sale_percent + '%') : '') + '</span>') : '';
            var priceTxt = opt.price ? (' $' + opt.price + (opt.regular_price ? (' <del style="opacity:.7">$' + opt.regular_price + '</del>') : '')) : '';
            var tierBadge = (opt.tier === 'freeware' ? '<span class="badge bg-info text-dark">FREEWARE</span>' : '<span class="badge bg-dark">PAYWARE' + priceTxt + '</span>') + saleHtml;
            var rev = opt.review || {};
            var rateBadge = opt.compat_type === 'direct_link' ? '' : (rev.rating ? ('<span class="badge bg-success">&#9733; ' + rev.rating + ' / 5' + (rev.count ? ' (' + rev.count + ')' : '') + '</span>') : '<span class="badge bg-light text-dark border">Rating: N/A</span>');
            var primaryLbl = (opt.is_official_link ? 'Official: ' : '') + (opt.store_name || 'Get Scenery') + ' &#8599;';
            var thirdHtml = '';
            (opt.third_party_links || []).forEach(function (tp) {
              if (tp.url && tp.url !== opt.url) {
                thirdHtml += ' <a href="' + tp.url + '" target="_blank" rel="noopener" onclick="rrTrackSceneryClick(\'' + String(tp.store || '').replace(/'/g,'') + '\',\'' + icao + '\',\'' + sk + '\')" class="btn btn-xs btn-outline-secondary py-0 px-1">' + tp.store + ' &#8599;</a>';
              }
            });
            html += '<div style="margin:4px 0 6px 0;">' + badge + ' ' + tierBadge + ' ' + rateBadge + ' <strong>' + opt.title + '</strong> '
              + '<a href="' + opt.url + '" target="_blank" rel="noopener" onclick="rrTrackSceneryClick(\'' + String(opt.store_name || '').replace(/'/g,'') + '\',\'' + icao + '\',\'' + sk + '\')" class="btn btn-xs btn-outline-primary py-0 px-1">' + primaryLbl + '</a>'
              + thirdHtml
              + '<div class="text-muted" style="font-size:11px;">' + (opt.instructions || '') + '</div></div>';
          });
        }
        var extras = sObj.extra_scenery || [];
        if (extras.length) {
          html += '<div style="margin-top:6px;padding:6px 8px;background:#f8fafc;border:1px dashed #94a3b8;border-radius:4px;">'
            + '<div style="font-size:11px;font-weight:700;color:#334155;margin-bottom:4px;">&#10024; Extra Scenery (City, Area &amp; Environment)</div>';
          extras.forEach(function (ex) {
            var catBadge = '<span class="badge bg-info text-dark">' + (ex.category || 'Extra Scenery') + '</span>';
            var priceBadge = ex.tier === 'freeware' ? '<span class="badge bg-success">FREEWARE</span>' : (ex.price ? '<span class="badge bg-dark">PAYWARE $' + ex.price + '</span>' : '<span class="badge bg-dark">PAYWARE</span>');
            html += '<div style="margin:3px 0 5px 0;font-size:11px;">'
              + '<span class="badge bg-secondary">EXTRA SCENERY</span> ' + catBadge + ' ' + priceBadge + ' <strong>' + ex.title + '</strong> '
              + '<a href="' + ex.url + '" target="_blank" rel="noopener" class="btn btn-xs btn-outline-primary py-0 px-1">' + (ex.store_name || 'View') + ' &#8599;</a>'
              + '<div class="text-muted">' + (ex.note || '') + '</div></div>';
          });
          html += '</div>';
        }
        if (sObj.gsx_checked) {
          var gsxList = sObj.gsx_profiles || [];
          html += '<div style="margin-top:6px;padding:6px 8px;background:#eff6ff;border:1px dashed #60a5fa;border-radius:4px;">'
            + '<div style="font-size:11px;font-weight:700;color:#1e3a8a;margin-bottom:4px;">&#128666; GSX Profiles</div>';
          if (!gsxList.length) {
            html += '<div class="text-muted" style="font-size:11px;"><em>No verified GSX profiles found for ' + icao + ' (' + sObj.label + ').</em></div>';
          } else {
            gsxList.forEach(function (gp) {
              var gTier = gp.tier === 'freeware' ? '<span class="badge bg-success">FREEWARE</span>' : (gp.price ? '<span class="badge bg-dark">PAYWARE $' + gp.price + '</span>' : '<span class="badge bg-dark">PAYWARE</span>');
              html += '<div style="margin:3px 0 5px 0;font-size:11px;">'
                + '<span class="badge bg-primary">GSX PROFILE</span> ' + gTier + ' <strong>' + gp.title + '</strong> '
                + '<a href="' + gp.url + '" target="_blank" rel="noopener" class="btn btn-xs btn-outline-primary py-0 px-1">' + (gp.store_name || 'Get Profile') + ' &#8599;</a>'
                + '<div class="text-muted">' + (gp.note || '') + '</div></div>';
            });
          }
          html += '</div>';
        }
        html += '</div>';
      });
      html += '</div>';
    });
    return html || 'No scenery data found.';
  }

  window.rrLastRouteModalIcaos = [];
  window.rrLastRouteModalLabel = '';

  var rrActiveQueueToken = 0;

  function rrRenderProgressHtml(pct, statusText, subText) {
    return '<div style="padding:10px 4px;">'
      + '<div style="display:flex;justify-content:space-between;font-size:12px;font-weight:600;margin-bottom:5px;color:#1e293b;">'
      + '<span>' + statusText + '</span><span>' + pct + '%</span></div>'
      + '<div class="progress" style="height:12px;background:#e2e8f0;border-radius:6px;overflow:hidden;">'
      + '<div class="progress-bar progress-bar-striped progress-bar-animated bg-primary" role="progressbar" style="width:' + pct + '%;transition:width 0.25s ease;"></div>'
      + '</div>'
      + '<div class="text-muted" style="font-size:11px;margin-top:5px;">' + subText + '</div>'
      + '</div>';
  }

  function rrRunQueuedSceneryLookup(icaos, targetEl, forceRefresh) {
    var token = ++rrActiveQueueToken;
    var checkGsx = rrIsGsxChecked();
    var sims = getSelectedSims();
    var pref = (document.getElementById('rr_scenery_pref_sel') || {}).value || 'both';
    var stepsPerAirport = checkGsx
      ? [{ key: 'airports', label: 'Airport Scenery' }, { key: 'extra', label: 'Extra Scenery' }, { key: 'gsx', label: 'GSX Profiles' }]
      : [{ key: 'airports', label: 'Airport Scenery' }, { key: 'extra', label: 'Extra Scenery' }];

    var queue = [];
    icaos.forEach(function (ic) {
      stepsPerAirport.forEach(function (st, idx) {
        queue.push({ icao: ic, step: st.key, label: st.label, stepNum: idx + 1, stepTotal: stepsPerAirport.length });
      });
    });

    var collected = {};
    var done = 0;
    var total = queue.length;

    function runNext(idx) {
      if (token !== rrActiveQueueToken) return;
      if (idx >= total) {
        targetEl.innerHTML = rrRenderProgressHtml(100, '&#10003; Scenery scan complete!', 'Rendering verified results...');
        setTimeout(function () {
          if (token !== rrActiveQueueToken) return;
          targetEl.innerHTML = rrRenderSceneryAirportsHtml(collected);
        }, 180);
        return;
      }

      var item = queue[idx];
      var pct = Math.min(99, Math.round((done / total) * 100));
      targetEl.innerHTML = rrRenderProgressHtml(
        pct,
        'Scanning ' + item.icao + ' — ' + item.label + ' (' + item.stepNum + '/' + item.stepTotal + ')',
        'Queued step ' + (idx + 1) + ' of ' + total + ' &bull; Results appear at 100% completion.'
      );

      fetch(lookupStepUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
        body: JSON.stringify({
          icao: item.icao,
          step: item.step,
          simulators: sims,
          scenery_pref: pref,
          check_gsx: checkGsx,
          force_refresh: !!forceRefresh
        })
      }).then(function (r) {
        return r.json().then(function (d) { return { status: r.status, data: d }; });
      }).then(function (res) {
        if (token !== rrActiveQueueToken) return;
        var d = res.data || {};
        if (res.status === 429) {
          if (d.queued) {
            var waitMs = Math.max(350, Number(d.retry_after_ms) || 600);
            targetEl.innerHTML = rrRenderProgressHtml(pct, 'Queued — ' + (d.message || 'Waiting for shared-hosting slot...'), 'Auto-retrying in ' + (waitMs / 1000).toFixed(1) + 's...');
            setTimeout(function () { runNext(idx); }, waitMs);
            return;
          }
          targetEl.innerHTML = '<div class="alert alert-warning mb-0" style="font-size:12px;">&#9888; ' + (d.message || 'Rate limit reached. Please try again shortly.') + '</div>';
          return;
        }
        if (res.status >= 400) {
          targetEl.innerHTML = '<div class="alert alert-danger mb-0" style="font-size:12px;">&#9888; Scenery lookup error (HTTP ' + res.status + '): ' + (d.message || 'Server error while scanning ' + item.icao + '.') + '</div>';
          return;
        }
        if (d.airport_data) {
          collected[item.icao] = d.airport_data;
        }
        done++;
        // Cached: up to 6 steps/sec (~170ms); Non-cached live scrape: up to 3 steps/sec (~340ms)
        var paceMs = d.cached ? 170 : 340;
        setTimeout(function () { runNext(idx + 1); }, paceMs);
      }).catch(function () {
        if (token !== rrActiveQueueToken) return;
        targetEl.innerHTML = 'Unable to load scenery right now.';
      });
    }

    runNext(0);
  }

  window.rrOpenRouteSceneryModal = function (icaos, routeLabel, forceRefresh) {
    window.rrLastRouteModalIcaos = icaos || [];
    window.rrLastRouteModalLabel = routeLabel || '';
    var m = document.getElementById('rr_route_scenery_modal');
    var titleEl = document.getElementById('rr_route_scenery_title');
    var bodyEl = document.getElementById('rr_route_scenery_body');
    if (!m || !bodyEl) return;
    if (titleEl) titleEl.innerHTML = '&#127758; Scenery Availability — ' + routeLabel;
    m.style.display = 'flex';
    rrRunQueuedSceneryLookup(icaos || [], bodyEl, !!forceRefresh);
  };

  window.rrRefreshSceneryPanel = function (forcedIcaos, forceRefresh) {
    var icaos = forcedIcaos || [];
    if (!icaos.length) {
      var dEl = document.getElementById('dep_airport_id');
      var aEl = document.getElementById('arr_airport_id');
      if (dEl && dEl.value) icaos.push(dEl.value.trim().toUpperCase());
      if (aEl && aEl.value) icaos.push(aEl.value.trim().toUpperCase());
    }
    icaos = icaos.filter(function (v, i, a) { return v && v.length >= 3 && a.indexOf(v) === i; });
    var panel = document.getElementById('rr_scenery_panel');
    var body = document.getElementById('rr_scenery_body');
    if (!panel || !body || !icaos.length) return;
    panel.style.display = 'block';
    rrRunQueuedSceneryLookup(icaos, body, !!forceRefresh);
  };

  document.addEventListener('DOMContentLoaded', function () {
    var dEl = document.getElementById('dep_airport_id');
    var aEl = document.getElementById('arr_airport_id');
    if (dEl) dEl.addEventListener('change', function () { rrRefreshSceneryPanel(); });
    if (aEl) aEl.addEventListener('change', function () { rrRefreshSceneryPanel(); });
    if (window.jQuery) {
      if (dEl) window.jQuery(dEl).on('select2:select change', function () { rrRefreshSceneryPanel(); });
      if (aEl) window.jQuery(aEl).on('select2:select change', function () { rrRefreshSceneryPanel(); });
    }
  });
})();
</script>


<div id="rr_route_scenery_modal" role="dialog" aria-modal="true" aria-label="Route Scenery Availability" style="display:none;position:fixed;inset:0;z-index:9999;background:rgba(15,23,42,0.65);align-items:center;justify-content:center;padding:16px;">
  <div style="background:#f8fafc;border-radius:8px;max-width:860px;width:100%;max-height:86vh;display:flex;flex-direction:column;overflow:hidden;box-shadow:0 20px 50px rgba(0,0,0,0.35);">
    <div style="display:flex;justify-content:space-between;align-items:center;padding:12px 16px;background:#1e3a8a;color:#fff;">
      <strong id="rr_route_scenery_title">&#127758; Route Scenery Availability</strong>
      <div style="display:flex;gap:8px;align-items:center;">
        <button type="button" class="btn btn-xs btn-light" onclick="rrOpenRouteSceneryModal(window.rrLastRouteModalIcaos, window.rrLastRouteModalLabel, true)">&#8635; Refresh Cache</button>
        <button type="button" class="btn btn-xs btn-danger" onclick="document.getElementById('rr_route_scenery_modal').style.display='none';">&times; Close</button>
      </div>
    </div>
    <div id="rr_route_scenery_body" aria-live="polite" style="padding:14px;overflow-y:auto;font-size:12px;"></div>
  </div>
</div>


<script>
(function() {
  var rrOpMasterGroups = null;
  function rrCacheOpGroups() {
    if (rrOpMasterGroups) return rrOpMasterGroups;
    var sel = document.getElementById('realworld_airline');
    if (!sel) return [];
    rrOpMasterGroups = [];
    Array.prototype.slice.call(sel.querySelectorAll('optgroup')).forEach(function(og) {
      var opts = [];
      Array.prototype.slice.call(og.querySelectorAll('option')).forEach(function(o) {
        opts.push({ value: o.value, text: o.textContent.trim() });
      });
      rrOpMasterGroups.push({ label: og.label, options: opts });
    });
    return rrOpMasterGroups;
  }
  function rrClassifyOp(label) {
    var up = String(label || '').toUpperCase();
    return {
      cargo: up.indexOf('[CARGO-ONLY]') !== -1 || up.indexOf('[CARGO HELICOPTER-ONLY]') !== -1,
      heli: up.indexOf('HELICOPTER-ONLY]') !== -1,
      amb: up.indexOf('[AIR AMBULANCE-ONLY]') !== -1 || up.indexOf('[AIR AMBULANCE HELICOPTER-ONLY]') !== -1
    };
  }
  window.rrApplyOpSpecFilters = function() {
    var groups = rrCacheOpGroups();
    var sel = document.getElementById('realworld_airline');
    if (!sel || !groups.length) return;
    var states = { cargo: 'any', heli: 'any', amb: 'any' };
    document.querySelectorAll('#rr_op_specialty_filters button[data-spec]').forEach(function(b) {
      states[b.getAttribute('data-spec')] = b.getAttribute('data-state') || 'any';
    });
    var hasOnly = (states.cargo === 'only' || states.heli === 'only' || states.amb === 'only');
    var prevVal = sel.value;
    sel.innerHTML = '<option value="">-- Select Real-World or Charter Operator --</option>';
    groups.forEach(function(g) {
      var og = document.createElement('optgroup');
      og.label = g.label;
      var count = 0;
      g.options.forEach(function(o) {
        if (o.value === 'OTHER') {
          var opt = document.createElement('option');
          opt.value = o.value; opt.textContent = o.text;
          og.appendChild(opt); count++; return;
        }
        var c = rrClassifyOp(o.text);
        if (states.cargo === 'hide' && c.cargo) return;
        if (states.heli === 'hide' && c.heli) return;
        if (states.amb === 'hide' && c.amb) return;
        if (hasOnly) {
          var matchOnly = (states.cargo === 'only' && c.cargo) || (states.heli === 'only' && c.heli) || (states.amb === 'only' && c.amb);
          if (!matchOnly) return;
        }
        var opt = document.createElement('option');
        opt.value = o.value; opt.textContent = o.text;
        if (o.value === prevVal) opt.selected = true;
        og.appendChild(opt); count++;
      });
      if (count > 0) sel.appendChild(og);
    });
    if (window.jQuery && jQuery(sel).data('select2')) {
      jQuery(sel).trigger('change.select2');
    }
  };
  window.rrCycleOpSpecFilter = function(btn) {
    var cur = btn.getAttribute('data-state') || 'any';
    var next = cur === 'any' ? 'only' : (cur === 'only' ? 'hide' : 'any');
    btn.setAttribute('data-state', next);
    var spec = btn.getAttribute('data-spec');
    var icon = spec === 'cargo' ? '&#128230; Cargo' : (spec === 'heli' ? '&#128641; Helicopter' : '&#128657; Air Ambulance');
    var lbl = next === 'any' ? 'Any' : (next === 'only' ? 'ONLY' : 'HIDDEN');
    btn.innerHTML = icon + ': ' + lbl;
    btn.className = 'btn btn-xs py-0 px-2 ' + (next === 'only' ? 'btn-success' : (next === 'hide' ? 'btn-danger' : 'btn-outline-secondary'));
    window.rrApplyOpSpecFilters();
  };
  window.rrResetOpSpecFilters = function() {
    document.querySelectorAll('#rr_op_specialty_filters button[data-spec]').forEach(function(btn) {
      btn.setAttribute('data-state', 'any');
      var spec = btn.getAttribute('data-spec');
      var icon = spec === 'cargo' ? '&#128230; Cargo' : (spec === 'heli' ? '&#128641; Helicopter' : '&#128657; Air Ambulance');
      btn.innerHTML = icon + ': Any';
      btn.className = 'btn btn-xs btn-outline-secondary py-0 px-2';
    });
    window.rrApplyOpSpecFilters();
  };
})();
</script>

<script>
(function() {
  var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
  var stepUrl = @json(route('afterburner.scenery.lookup_step'));
  var metaUrl = @json(route('afterburner.scenery.override_meta'));
  var ownedUrl = @json(route('afterburner.scenery.override_owned'));
  var upvoteUrl = @json(route('afterburner.scenery.override_upvote'));
  var submitUrl = @json(route('afterburner.scenery.submit_link'));

  window.rrJumpToRouteWithAirport = function(icao, direction) {
    if (typeof window.rrSwitchPilotTab === 'function') window.rrSwitchPilotTab('fe_request');
    var selId = direction === 'from' ? 'dep_airport_id' : 'arr_airport_id';
    var sel = document.getElementById(selId);
    if (!sel) return;
    var opt = new Option(icao + ' — Selected from Scenery Lookup', icao, true, true);
    sel.appendChild(opt);
    sel.value = icao;
    if (window.jQuery && jQuery(sel).data('select2')) {
      jQuery(sel).trigger('change');
    }
  };

  window.rrToggleSceneryOwned = function(ovId, btn) {
    fetch(ownedUrl, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
      body: JSON.stringify({ override_id: ovId })
    }).then(function(r){ return r.json(); }).then(function(d){
      if (!d.success) return;
      btn.className = 'btn btn-xs ' + (d.owned ? 'btn-success' : 'btn-outline-secondary');
      btn.innerHTML = d.owned ? '&#10003; Installed' : 'Mark Installed';
    });
  };

  window.rrToggleSceneryUpvote = function(ovId, btn) {
    fetch(upvoteUrl, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
      body: JSON.stringify({ override_id: ovId })
    }).then(function(r){ return r.json(); }).then(function(d){
      if (!d.success) return;
      btn.className = 'btn btn-xs ms-1 ' + (d.upvoted ? 'btn-primary' : 'btn-outline-primary');
      btn.innerHTML = '&#128077; ' + (d.votes || 0);
    });
  };

  function rrLoadOverridesMeta(icao) {
    var box = document.getElementById('rr_sl_overrides_box');
    if (!box) return;
    fetch(metaUrl + '?icao=' + encodeURIComponent(icao), { headers: { 'Accept': 'application/json' } })
      .then(function(r){ return r.json(); })
      .then(function(d){
        var list = (d && d.overrides) ? d.overrides : [];
        if (!list.length) { box.style.display = 'none'; box.innerHTML = ''; return; }
        var h = '<div class="border rounded p-2" style="background:#f0fdf4;border-color:#86efac!important;">';
        h += '<div class="small fw-bold text-success mb-1">&#128204; VA Pinned / Approved Scenery Overrides (' + list.length + ') — Mark Installed or Upvote</div>';
        list.forEach(function(ov){
          h += '<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 py-1 border-top small">';
          h += '<div><strong>' + ov.title + '</strong> <span class="badge bg-secondary">' + ov.simulator + '</span> <span class="badge bg-info text-dark">' + ov.tier + '</span> ';
          h += '<a href="' + ov.url + '" target="_blank" rel="noopener">Open Link &rarr;</a>';
          if (ov.instructions) h += '<div class="text-muted">' + ov.instructions + '</div>';
          h += '</div><div>';
          h += '<button type="button" class="btn btn-xs ' + (ov.owned ? 'btn-success' : 'btn-outline-secondary') + '" onclick="rrToggleSceneryOwned(' + ov.id + ', this)">' + (ov.owned ? '&#10003; Installed' : 'Mark Installed') + '</button>';
          h += '<button type="button" class="btn btn-xs ms-1 ' + (ov.upvoted ? 'btn-primary' : 'btn-outline-primary') + '" onclick="rrToggleSceneryUpvote(' + ov.id + ', this)">&#128077; ' + (ov.votes || 0) + '</button>';
          h += '</div></div>';
        });
        h += '</div>';
        box.innerHTML = h;
        box.style.display = 'block';
      });
  }

  window.rrRunPilotSceneryLookup = async function() {
    var icaoEl = document.getElementById('rr_sl_icao');
    var icao = String((icaoEl && icaoEl.value) || '').trim().toUpperCase().replace(/[^A-Z0-9]/g, '');
    if (icao.length < 3) { alert('Enter a valid 3–8 character airport/heliport code.'); return; }
    var sims = [];
    document.querySelectorAll('.rr-sl-sim-cb:checked').forEach(function(cb){ sims.push(cb.value); });
    if (!sims.length) sims = ['msfs2024_pc'];
    var pref = (document.getElementById('rr_sl_pref') || {}).value || 'both';
    var checkGsx = !!(document.getElementById('rr_sl_gsx') && document.getElementById('rr_sl_gsx').checked);
    var force = !!(document.getElementById('rr_sl_force') && document.getElementById('rr_sl_force').checked);

    var st = document.getElementById('rr_sl_status');
    var qa = document.getElementById('rr_sl_quick_actions');
    var rb = document.getElementById('rr_sl_results_box');
    var subIcao = document.getElementById('rr_sub_icao');
    if (subIcao) subIcao.value = icao;

    st.style.display = 'block';
    qa.style.display = 'flex';
    qa.className = 'd-flex flex-wrap gap-2 mb-3';
    qa.innerHTML = '<button type="button" class="btn btn-sm btn-success" onclick="rrJumpToRouteWithAirport(\'' + icao + '\', \'from\')">&#128747; Request Route From ' + icao + '</button>'
      + '<button type="button" class="btn btn-sm btn-info text-white" onclick="rrJumpToRouteWithAirport(\'' + icao + '\', \'to\')">&#128748; Request Route To ' + icao + '</button>';
    rb.innerHTML = '';
    rrLoadOverridesMeta(icao);

    var steps = checkGsx ? ['airports', 'extra', 'gsx'] : ['airports', 'extra'];
    var lastData = null;
    for (var i = 0; i < steps.length; i++) {
      var step = steps[i];
      st.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Checking ' + icao + ' (' + (i+1) + '/' + steps.length + ': ' + step + ')...';
      var res = await fetch(stepUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
        body: JSON.stringify({ icao: icao, step: step, simulators: sims, scenery_pref: pref, force_refresh: force, check_gsx: checkGsx })
      });
      var data = await res.json();
      if (!res.ok || !data.success) {
        st.innerHTML = '<span class="text-danger">' + (data.message || 'Lookup throttled or failed. Please try again shortly.') + '</span>';
        return;
      }
      if (data.airport_data) lastData = data.airport_data;
    }
    st.innerHTML = '<span class="text-success">&#10003; Completed scenery lookup for <strong>' + icao + '</strong> across 11 storefronts.</span>';
    if (!lastData) { rb.innerHTML = '<div class="alert alert-secondary small">No cached or live storefront matches found for ' + icao + '.</div>'; return; }

    var html = '';
    if (lastData.xplane_gateway && lastData.xplane_gateway.icao) {
      html += '<div class="alert alert-info py-2 small mb-2"><strong>X-Plane Scenery Gateway:</strong> ' + (lastData.xplane_gateway.name || icao) + ' — <a href="' + (lastData.xplane_gateway.url || 'https://gateway.x-plane.com') + '" target="_blank" rel="noopener">View Gateway Status &rarr;</a></div>';
    }
    var airportMap = {};
    airportMap[icao] = lastData;
    html += rrRenderSceneryAirportsHtml(airportMap);
    if (checkGsx && Array.isArray(lastData.gsx_profiles) && lastData.gsx_profiles.length) {
      html += '<div class="card mb-2"><div class="card-header py-1 small fw-bold bg-warning-subtle">GSX Pro Profiles (' + lastData.gsx_profiles.length + ')</div><div class="card-body py-2 small">';
      lastData.gsx_profiles.forEach(function(g){
        html += '<div class="d-flex justify-content-between py-1 border-bottom"><div><strong>' + g.title + '</strong> (' + (g.store_name || 'GSX') + ')</div><a href="' + g.url + '" target="_blank" rel="noopener" class="btn btn-xs btn-outline-dark">Download &rarr;</a></div>';
      });
      html += '</div></div>';
    }
    rb.innerHTML = html || '<div class="alert alert-secondary small">No matching sceneries found for ' + icao + '.</div>';
  };

  window.rrSubmitMissingScenery = function() {
    var msg = document.getElementById('rr_sub_msg');
    var payload = {
      icao: (document.getElementById('rr_sub_icao') || {}).value || '',
      simulator: (document.getElementById('rr_sub_sim') || {}).value || 'all',
      tier: (document.getElementById('rr_sub_tier') || {}).value || 'freeware',
      title: (document.getElementById('rr_sub_title') || {}).value || '',
      url: (document.getElementById('rr_sub_url') || {}).value || '',
      instructions: (document.getElementById('rr_sub_notes') || {}).value || ''
    };
    fetch(submitUrl, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
      body: JSON.stringify(payload)
    }).then(function(r){ return r.json(); }).then(function(d){
      msg.innerHTML = d.success ? ('<span class="text-success">&#10003; ' + d.message + '</span>') : ('<span class="text-danger">' + (d.message || 'Error') + '</span>');
    });
  };
})();
</script>

{{-- Afterburner v5.0.0-beta.17.3: Pair Mobile App QR Modal (100% client-side QR rendering, on-demand CSRF fetch) --}}
<div id="rr_mobile_pair_modal" role="dialog" aria-modal="true" aria-label="Pair Mobile App" style="display:none;position:fixed;inset:0;z-index:9999;background:rgba(15,23,42,0.72);align-items:center;justify-content:center;padding:16px;" onclick="if(event.target===this){rrCloseMobilePairModal();}">
  <div style="background:#fff;color:#0f172a;border-radius:12px;max-width:440px;width:100%;box-shadow:0 20px 50px rgba(0,0,0,0.35);overflow:hidden;">
    <div style="display:flex;justify-content:space-between;align-items:center;padding:14px 18px;background:#0f172a;color:#fff;">
      <div style="font-weight:700;font-size:15px;"><i class="fas fa-qrcode me-1"></i> Pair Mobile App (Afterburner API v1)</div>
      <button type="button" onclick="rrCloseMobilePairModal()" style="background:none;border:none;color:#cbd5e1;font-size:20px;line-height:1;cursor:pointer;" aria-label="Close">&times;</button>
    </div>
    <div style="padding:18px;">
      <div class="alert alert-info py-2 px-3 mb-3" style="font-size:12px;border-left:4px solid #0284c7;background:#f0f9ff;color:#0c4a6e;">
        <strong>&#128737; Zero-Key One-Time Crew Pass:</strong> Your permanent phpVMS <code>X-API-Key</code> is <strong>never embedded</strong> in this Aztec/QR code. It encodes a single-use token that expires in <strong>3 minutes</strong> (or immediately after one scan) and is exchanged over HTTPS.
      </div>
      <div id="rr_qr_status" aria-live="polite" style="text-align:center;font-size:13px;color:#475569;margin-bottom:10px;">Loading pairing code...</div>
      <div style="display:flex;justify-content:center;gap:6px;margin-bottom:10px;" role="group" aria-label="Barcode Format">
        <button type="button" id="rr_fmt_aztec_btn" class="btn btn-xs btn-primary fw-semibold" onclick="rrSetPairBarcodeFormat('aztec')">&#9992; Aztec (Airline Pass)</button>
        <button type="button" id="rr_fmt_qr_btn" class="btn btn-xs btn-outline-secondary" onclick="rrSetPairBarcodeFormat('qr')">QR Code (Fallback)</button>
      </div>
      <div id="rr_qr_box" style="display:flex;justify-content:center;align-items:center;min-height:220px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:12px;margin-bottom:12px;"></div>
      <div id="rr_qr_meta" style="display:none;font-size:12px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:10px 12px;margin-bottom:12px;">
        <div><strong>VA:</strong> <span id="rr_qr_va_name"></span></div>
        <div><strong>Endpoint:</strong> <code id="rr_qr_va_url"></code></div>
        <div><strong>Pilot:</strong> <code id="rr_qr_pilot"></code></div>
        <div style="margin-top:6px;display:flex;align-items:center;justify-content:space-between;gap:6px;flex-wrap:wrap;">
          <span><strong>One-Time Pass TTL:</strong> <code id="rr_qr_countdown" style="color:#0369a1;font-weight:700;">3:00</code> <span class="text-muted">(single-use, no API key in code)</span></span>
          <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2" onclick="rrOpenMobilePairModal()">&#8635; New Pass</button>
        </div>
      </div>
      <div style="display:flex;gap:8px;justify-content:space-between;align-items:center;flex-wrap:wrap;">
        <button type="button" id="rr_qr_copy_btn" class="btn btn-sm btn-outline-primary" style="display:none;" onclick="rrCopyMobilePairJson()">
          <i class="fas fa-copy"></i> Copy Pairing JSON
        </button>
        <button type="button" class="btn btn-sm btn-secondary ms-auto" onclick="rrCloseMobilePairModal()">Close &amp; Clear</button>
      </div>
    </div>
  </div>
</div>
<script>
(function () {
  var pairUrl = "{{ route('afterburner.mobile_pair_payload') }}";
  var csrfToken = "{{ csrf_token() }}";
  var activeCompactText = '';
  var activeQrText = '';
  var activeApiKey = '';
  var activeVaName = '';
  var activePilotId = '';
  var activeBarcodeFmt = 'aztec';
  var keyVisible = false;
  var qrLibPromise = null;
  var bwipLibPromise = null;

  function loadQrLib() {
    if (typeof window.qrcode === 'function') return Promise.resolve();
    if (qrLibPromise) return qrLibPromise;
    qrLibPromise = new Promise(function (resolve, reject) {
      var s = document.createElement('script');
      s.src = 'https://cdnjs.cloudflare.com/ajax/libs/qrcode-generator/2.0.4/qrcode.min.js';
      s.async = true;
      s.onload = function () { resolve(); };
      s.onerror = function () { reject(new Error('QR library blocked or offline')); };
      document.head.appendChild(s);
    });
    return qrLibPromise;
  }

  function loadBwipLib() {
    if (window.bwipjs && typeof window.bwipjs.toSVG === 'function') return Promise.resolve();
    if (bwipLibPromise) return bwipLibPromise;
    bwipLibPromise = new Promise(function (resolve, reject) {
      var s = document.createElement('script');
      s.src = 'https://cdn.jsdelivr.net/npm/bwip-js@4.11.4/dist/bwip-js-min.js';
      s.async = true;
      s.onload = function () { resolve(); };
      s.onerror = function () { reject(new Error('Aztec library blocked or offline')); };
      document.head.appendChild(s);
    });
    return bwipLibPromise;
  }

  function renderPairingBarcode() {
    var status = document.getElementById('rr_qr_status');
    var box = document.getElementById('rr_qr_box');
    var azBtn = document.getElementById('rr_fmt_aztec_btn');
    var qrBtn = document.getElementById('rr_fmt_qr_btn');
    if (!box || !activeCompactText) return;

    if (azBtn && qrBtn) {
      azBtn.className = activeBarcodeFmt === 'aztec' ? 'btn btn-xs btn-primary fw-semibold' : 'btn btn-xs btn-outline-secondary';
      qrBtn.className = activeBarcodeFmt === 'qr' ? 'btn btn-xs btn-primary fw-semibold' : 'btn btn-xs btn-outline-secondary';
    }

    function wrapBoardingPassFrame(svgMarkup, badgeLabel, ariaLabel) {
      var safeVa = (activeVaName || 'AFTERBURNER').replace(/</g, '&lt;').toUpperCase();
      var safePilot = (activePilotId || 'CREW').replace(/</g, '&lt;').toUpperCase();
      box.innerHTML = '<div style="padding:10px 12px;background:linear-gradient(135deg,#0f172a,#1e3a8a);border-radius:12px;display:inline-block;box-shadow:0 8px 22px rgba(15,23,42,0.22);min-width:252px;">'
        + '<div style="display:flex;justify-content:space-between;align-items:center;color:#bae6fd;font-size:10px;font-weight:700;letter-spacing:0.6px;margin-bottom:6px;gap:8px;">'
        + '<span>&#9992; ' + safeVa + '</span><span>CREW ' + safePilot + '</span>'
        + '</div>'
        + '<div style="background:#ffffff;border-radius:8px;padding:8px;line-height:0;display:flex;justify-content:center;align-items:center;">' + svgMarkup + '</div>'
        + '<div style="color:#e0f2fe;font-size:10px;font-weight:700;text-align:center;margin-top:6px;letter-spacing:0.7px;">' + badgeLabel + '</div>'
        + '</div>';
      var svg = box.querySelector('svg');
      if (svg) {
        svg.style.width = '220px';
        svg.style.height = '220px';
        svg.setAttribute('role', 'img');
        svg.setAttribute('aria-label', ariaLabel);
      }
    }

    function renderQrFallback() {
      loadQrLib().then(function () {
        var qr = window.qrcode(0, 'M');
        qr.addData(activeCompactText);
        qr.make();
        var rawSvg = qr.createSvgTag({ cellSize: 6, margin: 4, scalable: true })
          .replace(/fill="black"|fill="#000000"|fill="#000"/gi, 'fill="#0f172a"')
          .replace(/fill="white"|fill="#ffffff"|fill="#fff"/gi, 'fill="#ffffff"');
        wrapBoardingPassFrame(rawSvg, 'CREW EFB PAIRING PASS &bull; QR CODE', 'Afterburner Companion Pairing QR Code');
        if (status) status.textContent = 'Compact high-contrast QR Pass ready — scan with Afterburner Companion:';
      }).catch(function () {
        if (status) status.innerHTML = '<span style="color:#b45309;">Barcode renderer unavailable offline — use <strong>Copy Pairing JSON</strong> below to pair manually.</span>';
        box.innerHTML = '<code style="word-break:break-all;font-size:11px;color:#334155;">' + activeQrText.replace(/</g, '&lt;') + '</code>';
      });
    }

    if (activeBarcodeFmt === 'aztec') {
      loadBwipLib().then(function () {
        var svg = window.bwipjs.toSVG({
          bcid: 'azteccode',
          text: activeCompactText,
          scale: 4,
          barcolor: '0f172a',
          backgroundcolor: 'ffffff',
          padding: 4
        });
        wrapBoardingPassFrame(svg, 'IATA BCBP-STYLE CREW PASS &bull; AZTEC', 'Afterburner Companion Aztec Pairing Pass');
        if (status) status.textContent = 'Airline Aztec Crew Pass ready — align the central bullseye with Afterburner Companion:';
      }).catch(function () {
        activeBarcodeFmt = 'qr';
        renderQrFallback();
      });
    } else {
      renderQrFallback();
    }
  }

  window.rrSetPairBarcodeFormat = function (fmt) {
    activeBarcodeFmt = (fmt === 'qr') ? 'qr' : 'aztec';
    renderPairingBarcode();
  };

  window.rrOpenMobilePairModal = function () {
    var modal = document.getElementById('rr_mobile_pair_modal');
    var status = document.getElementById('rr_qr_status');
    var box = document.getElementById('rr_qr_box');
    var meta = document.getElementById('rr_qr_meta');
    var copyBtn = document.getElementById('rr_qr_copy_btn');
    if (!modal) return;
    modal.style.display = 'flex';
    status.textContent = 'Generating secure pairing payload...';
    box.innerHTML = '<div style="color:#64748b;font-size:12px;">Loading...</div>';
    meta.style.display = 'none';
    copyBtn.style.display = 'none';
    activeQrText = '';
    activeApiKey = '';
    keyVisible = false;

    fetch(pairUrl, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
      body: '{}'
    }).then(function (r) {
      return r.json().then(function (d) { return { ok: r.ok, data: d }; });
    }).then(function (res) {
      if (!res.ok || !res.data || !res.data.success) {
        status.innerHTML = '<span style="color:#dc2626;">' + ((res.data && res.data.message) ? res.data.message : 'Unable to fetch pairing payload.') + '</span>';
        box.innerHTML = '';
        return;
      }
      var p = res.data.payload || {};
      activeCompactText = res.data.qr_text || JSON.stringify(p);
      activeQrText = res.data.copy_json || JSON.stringify(p);
      activeApiKey = '';
      activeVaName = p.va_name || '';
      activePilotId = p.pilot_id || '';
      document.getElementById('rr_qr_va_name').textContent = activeVaName;
      document.getElementById('rr_qr_va_url').textContent = (p.va_url || '') + (p.api_base || '/api/afterburner/v1');
      document.getElementById('rr_qr_pilot').textContent = activePilotId;
      meta.style.display = 'block';
      copyBtn.style.display = 'inline-block';
      if (window.rrPairCountdownTimer) { clearInterval(window.rrPairCountdownTimer); }
      var secsLeft = Number(res.data.expires_in || p.expires_in || 180);
      var cdEl = document.getElementById('rr_qr_countdown');
      function updateCd() {
        if (!cdEl) return;
        if (secsLeft <= 0) {
          clearInterval(window.rrPairCountdownTimer);
          cdEl.textContent = 'EXPIRED';
          cdEl.style.color = '#dc2626';
          activeCompactText = '';
          activeQrText = '';
          box.innerHTML = '<div style="text-align:center;color:#b91c1c;font-size:12px;padding:16px;"><strong>One-time pass expired.</strong><br>Click <strong>New Pass</strong> below to generate a fresh code.</div>';
          return;
        }
        var m = Math.floor(secsLeft / 60);
        var s = secsLeft % 60;
        cdEl.textContent = m + ':' + (s < 10 ? '0' : '') + s;
        cdEl.style.color = secsLeft <= 30 ? '#d97706' : '#0369a1';
        secsLeft--;
      }
      updateCd();
      window.rrPairCountdownTimer = setInterval(updateCd, 1000);
      renderPairingBarcode();
    }).catch(function () {
      status.innerHTML = '<span style="color:#dc2626;">Network error fetching pairing payload.</span>';
      box.innerHTML = '';
    });
  };

  window.rrTogglePairKeyVisibility = function () {
    var el = document.getElementById('rr_qr_key_masked');
    if (!el || !activeApiKey) return;
    keyVisible = !keyVisible;
    el.textContent = keyVisible ? activeApiKey : '••••••••••••••••';
  };

  window.rrCopyMobilePairJson = function () {
    if (!activeQrText) return;
    var btn = document.getElementById('rr_qr_copy_btn');
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(activeQrText).then(function () {
        if (btn) {
          var orig = btn.innerHTML;
          btn.innerHTML = '&#10003; Copied!';
          setTimeout(function () { btn.innerHTML = orig; }, 1800);
        }
      });
    }
  };

  window.rrCloseMobilePairModal = function () {
    if (window.rrPairCountdownTimer) { clearInterval(window.rrPairCountdownTimer); window.rrPairCountdownTimer = null; }
    var modal = document.getElementById('rr_mobile_pair_modal');
    if (modal) modal.style.display = 'none';
    var box = document.getElementById('rr_qr_box');
    if (box) box.innerHTML = '';
    var masked = document.getElementById('rr_qr_key_masked');
    if (masked) masked.textContent = '••••••••••••••••';
    activeQrText = '';
    activeApiKey = '';
    keyVisible = false;
  };
})();
</script>

<script>
(function () {
  // WCAG 2.2 AA: ARIA tablists, arrow-key navigation, Escape-to-close modals, and Pilot Accessibility Toggles
  function wireAriaTabs(navId) {
    var nav = document.getElementById(navId);
    if (!nav) return;
    nav.setAttribute('role', 'tablist');
    var btns = Array.prototype.slice.call(nav.querySelectorAll('.rr-tab-btn'));
    function syncSelected() {
      btns.forEach(function (b) {
        b.setAttribute('role', 'tab');
        var active = b.classList.contains('rr-tab-active');
        b.setAttribute('aria-selected', active ? 'true' : 'false');
        b.setAttribute('tabindex', active ? '0' : '-1');
      });
    }
    syncSelected();
    nav.addEventListener('click', function () { setTimeout(syncSelected, 20); });
    nav.addEventListener('keydown', function (e) {
      if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
      var idx = btns.indexOf(document.activeElement);
      if (idx === -1) return;
      e.preventDefault();
      var next = btns[(idx + (e.key === 'ArrowRight' ? 1 : btns.length - 1)) % btns.length];
      if (next) { next.focus(); next.click(); }
    });
  }
  document.addEventListener('DOMContentLoaded', function () {
    wireAriaTabs('rr_pilot_tabs');
    wireAriaTabs('rr_admin_tabs');
    // Restore pilot accessibility toggles
    try {
      if (localStorage.getItem('rr_a11y_solid') === '1') document.body.classList.add('rr-a11y-solid');
      if (localStorage.getItem('rr_a11y_large') === '1') document.body.classList.add('rr-a11y-large');
    } catch (e) {}
  });
  // Global Escape key closes any open Afterburner modal
  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    if (typeof window.rrCloseMobilePairModal === 'function') {
      var mp = document.getElementById('rr_mobile_pair_modal');
      if (mp && mp.style.display !== 'none') window.rrCloseMobilePairModal();
    }
    ['rr_route_scenery_modal', 'rr_scenery_report_modal', 'rr_bpass_modal'].forEach(function (id) {
      var el = document.getElementById(id);
      if (el && el.style.display !== 'none') el.style.display = 'none';
    });
  });
  window.rrToggleA11ySolid = function () {
    var on = document.body.classList.toggle('rr-a11y-solid');
    try { localStorage.setItem('rr_a11y_solid', on ? '1' : '0'); } catch (e) {}
  };
  window.rrToggleA11yLarge = function () {
    var on = document.body.classList.toggle('rr-a11y-large');
    try { localStorage.setItem('rr_a11y_large', on ? '1' : '0'); } catch (e) {}
  };
})();
</script>


{{-- Thermal Boarding Pass Generator Modal (v5.0.0-beta.17.3) --}}
<div id="rr_bpass_modal" role="dialog" aria-modal="true" aria-label="Generate Thermal Boarding Pass" style="display:none;position:fixed;inset:0;z-index:9999;background:rgba(15,23,42,0.72);align-items:center;justify-content:center;padding:16px;" onclick="if(event.target===this){this.style.display='none';}">
  <div style="background:#fff;color:#0f172a;border-radius:12px;max-width:480px;width:100%;box-shadow:0 20px 50px rgba(0,0,0,0.35);overflow:hidden;">
    <div style="display:flex;justify-content:space-between;align-items:center;padding:14px 18px;background:#0f172a;color:#fff;">
      <div style="font-weight:700;font-size:15px;"><i class="fas fa-ticket-alt me-1"></i> Issue Thermal Boarding Pass</div>
      <button type="button" onclick="document.getElementById('rr_bpass_modal').style.display='none'" style="background:none;border:none;color:#cbd5e1;font-size:20px;line-height:1;cursor:pointer;" aria-label="Close">&times;</button>
    </div>
    <div style="padding:16px;">
      <div class="small text-muted mb-2">
        Generates a shareable <strong>Thermal Kiosk Boarding Pass</strong> (PDF417 / Aztec IATA BCBP) for others to view, and syncs to your Companion App's <strong>Modern Mobile Wallet</strong>. Leave fields blank to auto-fill from your active bid.
      </div>
      <div class="row g-2 mb-2">
        <div class="col-6"><label class="small fw-bold">Airline ICAO (Opt)</label><input type="text" id="rr_bp_al_icao" maxlength="4" class="form-control form-control-sm" placeholder="e.g. FVA, SKY, JET"></div>
        <div class="col-6"><label class="small fw-bold">Flight #</label><input type="text" id="rr_bp_flt" maxlength="12" class="form-control form-control-sm" placeholder="e.g. 402"></div>
        <div class="col-6"><label class="small fw-bold">Departure ICAO</label><input type="text" id="rr_bp_dpt" maxlength="4" class="form-control form-control-sm" placeholder="e.g. KJFK"></div>
        <div class="col-6"><label class="small fw-bold">Arrival ICAO</label><input type="text" id="rr_bp_arr" maxlength="4" class="form-control form-control-sm" placeholder="e.g. LFPG"></div>
        <div class="col-4"><label class="small fw-bold">Gate</label><input type="text" id="rr_bp_gate" maxlength="8" class="form-control form-control-sm" value="B12"></div>
        <div class="col-4"><label class="small fw-bold">Seat</label><input type="text" id="rr_bp_seat" maxlength="5" class="form-control form-control-sm" value="3A"></div>
        <div class="col-4">
          <label class="small fw-bold">Cabin</label>
          <select id="rr_bp_cabin" class="form-control form-control-sm no-select2">
            <option value="F">First (F)</option>
            <option value="C" selected>Business (C)</option>
            <option value="W">Prem Econ (W)</option>
            <option value="Y">Economy (Y)</option>
          </select>
        </div>
      </div>
      <div id="rr_bp_result" aria-live="polite" style="font-size:12px;margin-bottom:10px;"></div>
      <div style="display:flex;gap:8px;justify-content:flex-end;">
        <button type="button" class="btn btn-sm btn-primary fw-semibold" onclick="rrGenerateThermalPass()">Issue Boarding Pass</button>
        <button type="button" class="btn btn-sm btn-secondary" onclick="document.getElementById('rr_bpass_modal').style.display='none'">Close</button>
      </div>
    </div>
  </div>
</div>
<script>
window.rrOpenBoardingPassModal = function() {
  var m = document.getElementById('rr_bpass_modal');
  if (m) m.style.display = 'flex';
};
window.rrGenerateThermalPass = function() {
  var resBox = document.getElementById('rr_bp_result');
  if (resBox) resBox.innerHTML = '<span style="color:#475569;">Issuing thermal pass...</span>';
  fetch("{{ route('afterburner.boarding_pass.create') }}", {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': "{{ csrf_token() }}", 'Accept': 'application/json' },
    body: JSON.stringify({
      airline_icao:  (document.getElementById('rr_bp_al_icao') || {}).value || '',
      flight_number: (document.getElementById('rr_bp_flt') || {}).value || '',
      dpt_icao:      (document.getElementById('rr_bp_dpt') || {}).value || '',
      arr_icao:      (document.getElementById('rr_bp_arr') || {}).value || '',
      gate:          (document.getElementById('rr_bp_gate') || {}).value || 'B12',
      seat:          (document.getElementById('rr_bp_seat') || {}).value || '3A',
      cabin_code:    (document.getElementById('rr_bp_cabin') || {}).value || 'C'
    })
  }).then(function(r){ return r.json(); }).then(function(d) {
    if (!d || !d.success || !d.pass) {
      if (resBox) resBox.innerHTML = '<span style="color:#dc2626;">Could not issue boarding pass.</span>';
      return;
    }
    var p = d.pass;
    var warnHtml = (p.template && !p.template.in_system && p.template.template_error)
      ? '<div class="alert alert-warning py-1 px-2 mb-2" style="font-size:11px;">&#9888; ' + p.template.template_error + '</div>' : '';
    if (resBox) {
      resBox.innerHTML = warnHtml
        + '<div style="background:#f0fdf4;border:1px solid #86efac;border-radius:6px;padding:8px;">'
        + '<strong>Issued: ' + p.pass_code + '</strong> (' + p.dpt_icao + ' &rarr; ' + p.arr_icao + ')<br>'
        + '<a href="' + p.public_url + '" target="_blank" rel="noopener" class="btn btn-xs btn-success mt-1 me-1">Open Thermal Ticket</a>'
        + '<button type="button" class="btn btn-xs btn-outline-secondary mt-1" onclick="navigator.clipboard&&navigator.clipboard.writeText(\'' + p.public_url + '\')">Copy Share Link</button>'
        + '</div>';
    }
  }).catch(function() {
    if (resBox) resBox.innerHTML = '<span style="color:#dc2626;">Network error issuing boarding pass.</span>';
  });
};
</script>

@endsection
