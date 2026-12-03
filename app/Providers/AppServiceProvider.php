<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Gate;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Forzar HTTPS en producción.
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        // Permitir consultar Scramble únicamente a los administradores.
        Gate::define('viewApiDocs', function ($user = null) {
            return $user !== null && $user->role === 'admin';
        });
    }
}
