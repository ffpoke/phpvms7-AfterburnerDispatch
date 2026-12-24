<?php

declare(strict_types=1);

namespace Modules\AfterburnerDispatch\Providers;

use Illuminate\Routing\Router;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    protected $namespace = 'Modules\AfterburnerDispatch\Http\Controllers';

    public function before(Router $router)
    {
        //
    }

    public function map(Router $router)
    {
        $this->registerWebRoutes();
        $this->registerAdminRoutes();
        $this->registerApiRoutes();
    }

    protected function registerWebRoutes(): void
    {
        $config = [
            'as'         => 'afterburner.',
            'prefix'     => 'afterburner',
            'namespace'  => $this->namespace . '\Frontend',
            'middleware' => ['web', 'auth'],
        ];

        Route::group($config, function () {
            $this->loadRoutesFrom(__DIR__ . '/../Http/Routes/web.php');
        });

        // Public shareable Thermal Boarding Pass route (viewable by others without login)
        Route::group([
            'as'         => 'afterburner.',
            'prefix'     => 'afterburner',
            'namespace'  => $this->namespace . '\Frontend',
            'middleware' => ['web'],
        ], function () {
            Route::get('/pass/{code}', 'RouteRequestController@showPublicBoardingPass')->name('pass.public');
            Route::get('/assets/{file}', 'RouteRequestController@serveJsAsset')->where('file', '[a-z0-9._-]+\\.min\\.js')->name('assets.js');
        });
    }

    protected function registerAdminRoutes(): void
    {
        $config = [
            'as'         => 'afterburner.admin.',
            'prefix'     => 'admin/afterburner',
            'namespace'  => $this->namespace . '\Admin',
            'middleware' => ['web', 'auth', 'ability:admin,admin-access'],
        ];

        Route::group($config, function () {
            $this->loadRoutesFrom(__DIR__ . '/../Http/Routes/admin.php');
        });
    }

    protected function registerApiRoutes(): void
    {
        $config = [
            'as'         => 'afterburner.api.',
            'prefix'     => 'api/afterburner/v1',
            'namespace'  => $this->namespace . '\Api',
            'middleware' => ['api'],
        ];

        Route::group($config, function () {
            $this->loadRoutesFrom(__DIR__ . '/../Http/Routes/api.php');
        });
    }
}
