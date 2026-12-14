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
