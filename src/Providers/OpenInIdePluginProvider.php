<?php

namespace JuggleGaming\OpenInIde\Providers;

use App\Enums\HeaderActionPosition;
use App\Enums\TabPosition;
use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Server\Resources\Files\Pages\EditFiles;
use App\Filament\Server\Resources\Files\Pages\ListFiles;
use Illuminate\Support\ServiceProvider;
use JuggleGaming\OpenInIde\Filament\OpenInIdeAction;
use JuggleGaming\OpenInIde\Filament\ProfileTab;
use JuggleGaming\OpenInIde\Services\HandoffService;
use JuggleGaming\OpenInIde\Services\PreferenceService;

class OpenInIdePluginProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(HandoffService::class);
        $this->app->singleton(PreferenceService::class);

        // A header action, unlike an action pushed into the table toolbar afterwards, can be found again by Filament
        // on the requests that follow, which the selection modal needs.
        ListFiles::registerCustomHeaderActions(HeaderActionPosition::Before, OpenInIdeAction::make());
        EditFiles::registerCustomHeaderActions(HeaderActionPosition::Before, OpenInIdeAction::make());
        EditProfile::registerCustomTabs(TabPosition::After, ProfileTab::make());
    }
}
