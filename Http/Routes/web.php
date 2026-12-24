<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::get('/', 'RouteRequestController@index')->name('index');
Route::post('/', 'RouteRequestController@store')->name('store');
Route::post('/{id}/cancel', 'RouteRequestController@cancel')->name('cancel');
Route::get('/airports/search', 'RouteRequestController@searchAirports')->name('airports.search');
Route::get('/local-cache-bundle', 'RouteRequestController@localCacheBundle')->name('cache.bundle');
Route::post('/verify-range-override', 'RouteRequestController@verifyRangeOverride')->name('verify_range');
Route::post('/travel/options', 'RouteRequestController@travelOptions')->name('travel.options');
Route::post('/travel/execute', 'RouteRequestController@executeTravel')->name('travel.execute');
Route::post('/travel/request-admin-move', 'RouteRequestController@requestAdminMove')->name('travel.request_admin_move');
Route::get('/vatsim-atc', 'RouteRequestController@vatsimAtcOverlay')->name('vatsim_atc');
Route::post('/{id}/upvote', 'RouteRequestController@toggleUpvote')->name('upvote');
Route::get('/check-duplicate', 'RouteRequestController@checkDuplicate')->name('check_duplicate');
Route::post('/pilot-prefs', 'RouteRequestController@savePilotPrefs')->name('pilot_prefs.save');
Route::post('/scenery/lookup', 'RouteRequestController@lookupScenery')->name('scenery.lookup');
Route::post('/scenery/lookup-step', 'RouteRequestController@lookupSceneryStep')->name('scenery.lookup_step');
Route::post('/typerating-requests', 'RouteRequestController@storeTypeRatingRequest')->name('typerating_requests.store');
Route::post('/typerating-requests/{id}/cancel', 'RouteRequestController@cancelTypeRatingRequest')->name('typerating_requests.cancel');
Route::post('/scenery/override-owned', 'RouteRequestController@toggleSceneryOwned')->name('scenery.override_owned');
Route::post('/scenery/override-upvote', 'RouteRequestController@toggleSceneryUpvote')->name('scenery.override_upvote');
Route::post('/scenery/submit-link', 'RouteRequestController@submitSceneryLink')->name('scenery.submit_link');
Route::get('/scenery/override-meta', 'RouteRequestController@sceneryOverrideMeta')->name('scenery.override_meta');
Route::post('/mobile-pair-payload', 'RouteRequestController@mobilePairPayload')->name('mobile_pair_payload');
Route::get('/weather/metar', 'RouteRequestController@weatherMetar')->name('weather.metar');
Route::get('/weather/scout', 'RouteRequestController@weatherScout')->name('weather.scout');
Route::post('/dispatch/crew-pairing', 'RouteRequestController@buildCrewPairing')->name('dispatch.crew_pairing');
Route::post('/dispatch/crew-pairing/submit', 'RouteRequestController@submitCrewPairing')->name('dispatch.crew_pairing.submit');
Route::post('/dispatch/charter-brief', 'RouteRequestController@generateCharterBrief')->name('dispatch.charter_brief');
Route::get('/multiplayer/lobbies', 'RouteRequestController@listMultiplayerLobbies')->name('multiplayer.lobbies.index');
Route::post('/multiplayer/lobbies', 'RouteRequestController@createMultiplayerLobby')->name('multiplayer.lobbies.store');
Route::post('/multiplayer/lobbies/{code}/join', 'RouteRequestController@joinMultiplayerLobby')->name('multiplayer.lobbies.join');
Route::post('/multiplayer/lobbies/{code}/leave', 'RouteRequestController@leaveMultiplayerLobby')->name('multiplayer.lobbies.leave');
Route::post('/multiplayer/lobbies/{code}/close', 'RouteRequestController@closeMultiplayerLobby')->name('multiplayer.lobbies.close');
Route::post('/multiplayer/lobbies/{code}/report', 'RouteRequestController@reportMultiplayerLobby')->name('multiplayer.lobbies.report');
Route::get('/companion-hub', 'RouteRequestController@companionHubFeed')->name('companion_hub.index');
Route::post('/companion-hub/interest', 'RouteRequestController@toggleCompanionHubInterest')->name('companion_hub.interest');
Route::get('/pilot/recap', 'RouteRequestController@pilotRecap')->name('pilot.recap');
Route::post('/multiplayer/lobbies/{code}/ready', 'RouteRequestController@toggleWingmanReady')->name('multiplayer.lobbies.ready');
Route::post('/multiplayer/lobbies/{code}/free-transfer', 'RouteRequestController@wingmanFreeTransfer')->name('multiplayer.lobbies.free_transfer');
Route::post('/multiplayer/slot-preview', 'RouteRequestController@wingmanSlotPreview')->name('multiplayer.slot_preview');
Route::get('/scenery/owned', 'RouteRequestController@getOwnedScenery')->name('scenery.owned');
Route::post('/scenery/owned/toggle', 'RouteRequestController@toggleOwnedScenery')->name('scenery.owned.toggle');
Route::post('/scenery/click', 'RouteRequestController@recordSceneryClick')->name('scenery.click');
Route::post('/scenery/report', 'RouteRequestController@reportSceneryIssue')->name('scenery.report');

Route::post('/boarding-pass/create', 'RouteRequestController@createBoardingPass')->name('boarding_pass.create');
Route::get('/boarding-pass/mine', 'RouteRequestController@myBoardingPasses')->name('boarding_pass.mine');
Route::get('/boarding-pass/auto-gate', 'RouteRequestController@autoPickBoardingGate')->name('boarding_pass.auto_gate');
