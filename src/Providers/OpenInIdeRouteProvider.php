<?php

namespace JuggleGaming\OpenInIde\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider;

class OpenInIdeRouteProvider extends RouteServiceProvider
{
    public function boot(): void
    {
        $this->routes(function () {
            $this->loadRoutesFrom(plugin_path('open-in-ide', 'routes', 'web.php'));
        });
    }
}
