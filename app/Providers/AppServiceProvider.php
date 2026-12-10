<?php

namespace App\Providers;

use Dedoc\Scramble\Scramble;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        Gate::define('viewApiDocs', function ($user = null) {
            return $user !== null && $user->role === 'admin';
        });

        // Documentacion de API v1: conserva las URLs existentes.
        $v1Config = config('scramble');

        $v1Config['api_path'] = 'api/v1';
        $v1Config['info']['version'] = '1.0.0';
        $v1Config['info']['description'] = 'Documentacion de la API version 1 de LibreApp.';

        Scramble::configure()->useConfig($v1Config);

        // Documentacion independiente de API v2.
        $v2 = Scramble::registerApi('v2', [
            'api_path' => 'api/v2',
            'export_path' => 'api-v2.json',
            'info' => [
                'version' => '2.0.0',
                'description' => 'Documentacion de la API version 2 de LibreApp.',
            ],
        ]);

        $v2->expose(
            ui: fn ($router, $action) => $router
                ->get('docs/api-v2', $action)
                ->name('scramble.docs.v2.ui'),
            document: fn ($router, $action) => $router
                ->get('docs/api-v2.json', $action)
                ->name('scramble.docs.v2.document'),
        );
    }
}
