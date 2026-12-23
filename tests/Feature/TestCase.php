<?php

namespace JuggleGaming\OpenInIde\Tests\Feature;

use App\Tests\TestCase as PanelTestCase;
use App\Tests\Traits\Integration\CreatesTestModels;
use Illuminate\Foundation\Testing\RefreshDatabase;
use JuggleGaming\OpenInIde\Providers\OpenInIdePluginProvider;
use JuggleGaming\OpenInIde\Providers\OpenInIdeRouteProvider;

abstract class TestCase extends PanelTestCase
{
    use CreatesTestModels;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Plugins are skipped while running tests, so boot ours manually.
        config()->set('open-in-ide', require dirname(__DIR__, 2) . '/config/open-in-ide.php');
        $this->app['translator']->addNamespace('open-in-ide', dirname(__DIR__, 2) . '/lang');
        $this->app->register(OpenInIdePluginProvider::class);
        $this->app->register(OpenInIdeRouteProvider::class);
        $this->artisan('migrate', ['--path' => dirname(__DIR__, 2) . '/database/migrations', '--realpath' => true]);
    }
}
