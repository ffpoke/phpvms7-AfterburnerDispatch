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

Route::group(['middleware' => ['api.auth']], function () {
    // Pilot profile, VA capabilities & offline airport cache
    Route::get('/me', 'ApiController@me')->name('me');
    Route::get('/integrations/sayintentions/status', 'ApiController@sayIntentionsStatus')->name('integrations.sayintentions.status');
    Route::get('/airports/bundle', 'ApiController@airportBundle')->name('airports.bundle');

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

    // Guided pilot & aircraft travel
    Route::post('/travel/options', 'ApiController@travelOptions')->name('travel.options');
    Route::post('/travel/execute', 'ApiController@executeTravel')->name('travel.execute');

    // Staff / Admin quick-dispatch endpoints (admin role verified inside controller)
    Route::get('/admin/queue', 'ApiController@adminQueue')->name('admin.queue');
    Route::post('/admin/requests/{id}/status', 'ApiController@adminUpdateStatus')->name('admin.requests.status');
});
