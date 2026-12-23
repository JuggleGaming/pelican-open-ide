<?php

namespace JuggleGaming\OpenInIde\Filament;

use App\Filament\Server\Resources\Files\Pages\ListFiles;
use Filament\Support\Facades\FilamentView;
use Filament\Tables\View\TablesRenderHook;
use Livewire\Livewire;

/**
 * The button in the file list's toolbar, next to New file, New folder and Upload.
 *
 * The page offers no extension point for its toolbar actions, and an action pushed into the built table is not found
 * again on the requests that follow, which closes the selection modal. So a native Filament action with the same name
 * is rendered here: clicking it mounts the page's (hidden) header action, which Filament always finds. Being a normal
 * action, it gets the panel's button style like the toolbar's own buttons.
 */
class FileToolbarButton
{
    public static function register(): void
    {
        FilamentView::registerRenderHook(
            TablesRenderHook::TOOLBAR_GROUPING_SELECTOR_AFTER,
            fn () => self::render(),
            scopes: ListFiles::class,
        );
    }

    private static function render(): string
    {
        $livewire = Livewire::current();

        if (!$livewire instanceof ListFiles || !OpenInIdeAction::isAvailable()) {
            return '';
        }

        return OpenInIdeAction::make()
            ->livewire($livewire)
            ->hiddenLabel()
            ->tooltip(fn () => OpenInIdeAction::label())
            ->color('primary')
            ->extraAttributes(['data-open-in-ide' => true])
            ->toHtml();
    }
}
