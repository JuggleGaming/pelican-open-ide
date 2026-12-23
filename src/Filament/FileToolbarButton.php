<?php

namespace JuggleGaming\OpenInIde\Filament;

use App\Enums\CustomizationKey;
use App\Filament\Server\Resources\Files\Pages\ListFiles;
use Filament\Support\Facades\FilamentView;
use Filament\Tables\View\TablesRenderHook;
use Illuminate\Support\Facades\Blade;

/**
 * The button in the file list's toolbar, next to New file, New folder and Upload.
 *
 * The page offers no extension point for its toolbar actions, and an action pushed into the built table is not found
 * again on the requests that follow, which closes the selection modal. So this button only mounts the page's
 * (hidden) header action, which Filament always finds.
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
        if (!OpenInIdeAction::isAvailable()) {
            return '';
        }

        // Rendered like the toolbar's own buttons (New file, New folder ...), so all of them have the same size:
        // with the "icon buttons" style an icon button with an extra large icon, otherwise a button with a hidden label.
        return Blade::render(<<<'BLADE'
            @if ($iconButton)
                <x-filament::icon-button
                    color="primary"
                    :icon="$icon"
                    :icon-size="\Filament\Support\Enums\IconSize::ExtraLarge"
                    :label="$label"
                    :tooltip="$label"
                    wire:click="mountAction('{{ $name }}')"
                    data-open-in-ide
                />
            @else
                <x-filament::button
                    color="primary"
                    :icon="$icon"
                    :label-sr-only="true"
                    :tooltip="$label"
                    wire:click="mountAction('{{ $name }}')"
                    data-open-in-ide
                >
                    {{ $label }}
                </x-filament::button>
            @endif
            BLADE, [
            'iconButton' => (bool) user()?->getCustomization(CustomizationKey::ButtonStyle),
            'icon' => OpenInIdeAction::icon(),
            'label' => OpenInIdeAction::label(),
            'name' => OpenInIdeAction::NAME,
        ]);
    }
}
