<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Afterburner Dispatch REST API v1 (/api/afterburner/v1/...)
|--------------------------------------------------------------------------
| Public handshake endpoint for mobile/desktop client discovery, followed by
| phpVMS v7 X-API-Key authenticated pilot & staff dispatch endpoints.
*/

Route::get('/status', 'ApiController@status')->name('status');
Route::post('/pair/exchange', 'ApiController@exchangePairToken')->middleware('throttle:15,1')->name('pair.exchange');

Route::group(['middleware' => ['api.auth']], function () {
    // Pilot profile, VA capabilities & offline airport cache
    Route::get('/me', 'ApiController@me')->name('me');
    Route::get('/pilot/live-flight', 'ApiController@liveFlight')->name('pilot.live_flight');
    Route::get('/boarding-pass/current', 'ApiController@currentBoardingPass')->name('boarding_pass.current');
    Route::post('/boarding-pass', 'ApiController@createBoardingPass')->name('boarding_pass.create');
    Route::get('/integrations/sayintentions/status', 'ApiController@sayIntentionsStatus')->name('integrations.sayintentions.status');
    Route::get('/airports/bundle', 'ApiController@airportBundle')->name('airports.bundle');
    Route::get('/operators/bundle', 'ApiController@operatorBundle')->name('operators.bundle');
    Route::post('/pilot/prefs', 'ApiController@savePilotPrefs')->name('pilot.prefs');
    Route::post('/telemetry/heartbeat', 'ApiController@companionTelemetryHeartbeat')->name('telemetry.heartbeat');

    // Pilot route requests & community queue
    Route::get('/requests', 'ApiController@listRequests')->name('requests.index');
    Route::post('/requests', 'ApiController@createRequest')->name('requests.store');
    Route::delete('/requests/{id}', 'ApiController@cancelRequest')->name('requests.cancel');
    Route::post('/requests/{id}/upvote', 'ApiController@toggleUpvote')->name('requests.upvote');

    // Route estimator, range guardrail & duplicate route check
    Route::get('/routes/estimate', 'ApiController@estimateRoute')->name('routes.estimate');
    Route::get('/routes/check-duplicate', 'ApiController@checkDuplicate')->name('routes.check_duplicate');

    // Zero-scrape scenery lookup & live VATSIM/IVAO ATC overlay
    Route::post('/scenery/lookup', 'ApiController@lookupScenery')->name('scenery.lookup');
    Route::get('/atc/overlay', 'ApiController@atcOverlay')->name('atc.overlay');
    Route::get('/weather/metar', 'ApiController@weatherMetar')->name('weather.metar');
    Route::get('/weather/scout', 'ApiController@weatherScout')->name('weather.scout');
    Route::post('/dispatch/crew-pairing', 'ApiController@buildCrewPairing')->name('dispatch.crew_pairing');
    Route::post('/dispatch/charter-brief', 'ApiController@generateCharterBrief')->name('dispatch.charter_brief');
    Route::get('/multiplayer/lobbies', 'ApiController@listMultiplayerLobbies')->name('multiplayer.lobbies.index');
    Route::post('/multiplayer/lobbies', 'ApiController@createMultiplayerLobby')->name('multiplayer.lobbies.store');
    Route::post('/multiplayer/lobbies/{code}/join', 'ApiController@joinMultiplayerLobby')->name('multiplayer.lobbies.join');
    Route::post('/multiplayer/lobbies/{code}/leave', 'ApiController@leaveMultiplayerLobby')->name('multiplayer.lobbies.leave');
    Route::post('/multiplayer/lobbies/{code}/link-pirep', 'ApiController@linkMultiplayerPirep')->name('multiplayer.lobbies.link_pirep');
    Route::post('/multiplayer/lobbies/{code}/close', 'ApiController@closeMultiplayerLobby')->name('multiplayer.lobbies.close');
    Route::post('/multiplayer/lobbies/{code}/report', 'ApiController@reportMultiplayerLobby')->middleware('throttle:10,1')->name('multiplayer.lobbies.report');
    Route::get('/companion-hub', 'ApiController@companionHubFeed')->name('companion_hub.index');
    Route::post('/companion-hub/interest', 'ApiController@toggleCompanionHubInterest')->middleware('throttle:30,1')->name('companion_hub.interest');
    Route::get('/pilot/recap', 'ApiController@pilotRecap')->name('pilot.recap');
    Route::post('/multiplayer/lobbies/{code}/ready', 'ApiController@toggleWingmanReady')->name('multiplayer.lobbies.ready');
    Route::post('/multiplayer/lobbies/{code}/free-transfer', 'ApiController@wingmanFreeTransfer')->name('multiplayer.lobbies.free_transfer');
    Route::post('/multiplayer/slot-preview', 'ApiController@wingmanSlotPreview')->name('multiplayer.slot_preview');
    Route::get('/scenery/owned', 'ApiController@getOwnedScenery')->name('scenery.owned');
    Route::post('/scenery/owned/toggle', 'ApiController@toggleOwnedScenery')->name('scenery.owned.toggle');
    Route::post('/scenery/click', 'ApiController@recordSceneryClick')->name('scenery.click');
    Route::post('/scenery/report', 'ApiController@reportSceneryIssue')->name('scenery.report');

    // Guided pilot & aircraft travel
    Route::post('/travel/options', 'ApiController@travelOptions')->name('travel.options');
    Route::post('/travel/execute', 'ApiController@executeTravel')->name('travel.execute');

    // Staff / Admin quick-dispatch endpoints (admin role verified inside controller)
    Route::get('/admin/queue', 'ApiController@adminQueue')->name('admin.queue');
    Route::post('/admin/requests/{id}/status', 'ApiController@adminUpdateStatus')->name('admin.requests.status');
    Route::post('/admin/requests/{id}/quick-generate', 'ApiController@adminQuickGenerate')->name('admin.requests.quick_generate');
    Route::delete('/admin/requests/{id}', 'ApiController@adminDeleteRequest')->name('admin.requests.destroy');
    Route::get('/admin/typerating-requests', 'ApiController@adminTypeRatingRequests')->name('admin.typerating_requests.index');
    Route::post('/admin/typerating-requests/{id}/decide', 'ApiController@adminDecideTypeRatingRequest')->name('admin.typerating_requests.decide');
    Route::get('/admin/scenery-submissions', 'ApiController@adminScenerySubmissions')->name('admin.scenery_submissions.index');
    Route::post('/admin/scenery-submissions/{id}/decide', 'ApiController@adminDecideScenerySubmission')->name('admin.scenery_submissions.decide');
});
