<?php

namespace JuggleGaming\OpenInIde\Filament;

use App\Enums\TablerIcon;
use App\Models\User;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Support\Facades\App;
use JuggleGaming\OpenInIde\Enums\Ide;
use JuggleGaming\OpenInIde\Services\PreferenceService;

/**
 * The "IDE" tab in the profile: the IDE the button always opens (or "ask every time"), and the installed IDEs.
 *
 * The values are kept in the plugin's own table, so the fields load and save themselves instead of going
 * through the user model.
 */
class ProfileTab
{
    public static function make(): Tab
    {
        return Tab::make('open-in-ide')
            ->label(fn () => trans('open-in-ide::profile.tab'))
            ->icon(TablerIcon::Code)
            ->schema([
                Select::make('open_in_ide_default')
                    ->label(fn () => trans('open-in-ide::profile.default'))
                    ->helperText(fn () => trans('open-in-ide::profile.default_help'))
                    ->placeholder(fn () => trans('open-in-ide::profile.ask'))
                    ->options(fn () => self::options())
                    ->in(fn () => array_keys(self::options()))
                    ->native(false)
                    ->dehydrated(false)
                    ->afterStateHydrated(fn (Select $component) => $component->state(self::preferences()->default(self::user())?->value))
                    ->saveRelationshipsUsing(fn (?string $state) => self::preferences()->setDefault(self::user(), Ide::tryFrom((string) $state))),
                CheckboxList::make('open_in_ide_installed')
                    ->label(fn () => trans('open-in-ide::profile.installed'))
                    ->helperText(fn () => trans('open-in-ide::profile.installed_help'))
                    ->options(fn () => self::options())
                    ->in(fn () => array_keys(self::options()))
                    ->columns(3)
                    ->bulkToggleable()
                    ->dehydrated(false)
                    ->afterStateHydrated(fn (CheckboxList $component) => $component->state(array_map(fn (Ide $ide) => $ide->value, self::preferences()->installed(self::user()))))
                    ->saveRelationshipsUsing(fn (?array $state) => self::preferences()->setInstalled(self::user(), array_filter(array_map(fn ($key) => Ide::tryFrom((string) $key), $state ?? [])))),
            ]);
    }

    /** @return array<string, string> */
    private static function options(): array
    {
        $options = [];
        foreach (self::preferences()->enabled() as $ide) {
            $options[$ide->value] = $ide->getLabel();
        }

        return $options;
    }

    private static function preferences(): PreferenceService
    {
        return App::make(PreferenceService::class);
    }

    private static function user(): User
    {
        return user() ?? abort(403);
    }
}
