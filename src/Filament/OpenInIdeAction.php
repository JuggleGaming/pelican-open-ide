<?php

namespace JuggleGaming\OpenInIde\Filament;

use App\Enums\SubuserPermission;
use App\Enums\TablerIcon;
use App\Filament\Server\Resources\Files\Pages\EditFiles;
use App\Filament\Server\Resources\Files\Pages\ListFiles;
use App\Models\Server;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Js;
use JuggleGaming\OpenInIde\Enums\Ide;
use JuggleGaming\OpenInIde\Services\HandoffService;
use JuggleGaming\OpenInIde\Services\PreferenceService;
use Livewire\Component;

/**
 * The "Open in IDE" button.
 *
 * Without a default IDE it asks which IDE to open, offering the installed ones, and can make the choice the default.
 * With a default IDE it opens that one straight away. The default is changed in the profile, under "IDE".
 */
class OpenInIdeAction
{
    public const NAME = 'openInIde';

    /**
     * @param  bool  $inHeader  whether the page header shows the button. Without it, the action can still be
     *                          mounted, e.g. by the button in the file list's toolbar.
     */
    public static function make(bool $inHeader = true): Action
    {
        return Action::make(self::NAME)
            ->label(fn () => self::label())
            ->icon(fn () => self::icon())
            ->color('gray')
            ->extraAttributes($inHeader ? [] : ['style' => 'display: none'])
            ->visible(fn () => self::isAvailable())
            ->modalHidden(fn () => self::defaultIde() !== null)
            ->modalHeading(fn () => trans('open-in-ide::actions.choose'))
            ->modalDescription(fn () => trans('open-in-ide::actions.choose_help'))
            ->modalIcon(TablerIcon::Code)
            ->modalWidth(Width::Large)
            ->modalSubmitActionLabel(fn () => trans('open-in-ide::actions.open_once'))
            ->schema(fn () => self::schema())
            ->action(function (Component $livewire, HandoffService $handoff, PreferenceService $preferences, array $data) {
                [$user, $server] = self::context() ?? abort(403);

                $ide = self::defaultIde() ?? Ide::tryFrom((string) ($data['ide'] ?? ''));
                if (!$ide || !$preferences->isEnabled($ide)) {
                    Notification::make()->title(trans('open-in-ide::actions.failed'))->danger()->send();

                    return;
                }

                if ($data['always'] ?? false) {
                    $preferences->setDefault($user, $ide);

                    Notification::make()
                        ->title(trans('open-in-ide::actions.default_saved', ['ide' => $ide->getLabel()]))
                        ->body(trans('open-in-ide::actions.default_saved_help'))
                        ->success()
                        ->send();
                }

                $isFile = $livewire instanceof EditFiles;
                $path = ($livewire instanceof EditFiles || $livewire instanceof ListFiles) ? $livewire->path : '/';

                $livewire->js('window.location.href = ' . Js::from($handoff->createLink($user, $server, $ide, $path, $isFile)));
            });
    }

    /** @return array<int, \Filament\Schemas\Components\Component|Field> */
    private static function schema(): array
    {
        [$user] = self::context() ?? abort(403);

        $preferences = App::make(PreferenceService::class);
        $hasMore = count($preferences->choices($user)) < count($preferences->enabled());

        $options = function (Get $get) use ($preferences, $user): array {
            $options = [];
            foreach ($preferences->choices($user, (bool) $get('show_all')) as $ide) {
                $options[$ide->value] = $ide->getLabel();
            }

            return $options;
        };

        return [
            ToggleButtons::make('ide')
                ->hiddenLabel()
                ->options($options)
                ->icons(fn (Get $get) => collect($options($get))->mapWithKeys(fn ($label, $key) => [$key => Ide::from($key)->getIcon()])->all())
                ->default(fn () => $preferences->choices($user)[0]->value ?? null)
                ->inline()
                ->required()
                ->in(fn (Get $get) => array_keys($options($get)))
                // A link above the choices, so the form keeps a single toggle. Pelican turns actions into icon
                // buttons unless their name starts with "hint_".
                ->hintAction(
                    Action::make('hint_show_all_ides')
                        ->label(fn () => trans('open-in-ide::actions.show_all'))
                        ->tooltip(fn () => trans('open-in-ide::actions.show_all_help'))
                        ->link()
                        ->visible(fn (Get $get) => $hasMore && !$get('show_all'))
                        ->action(fn (Set $set) => $set('show_all', true)),
                ),
            Hidden::make('show_all')
                ->default(false),
            Toggle::make('always')
                ->label(fn () => trans('open-in-ide::actions.open_always'))
                ->helperText(fn () => trans('open-in-ide::actions.open_always_help')),
        ];
    }

    public static function isAvailable(): bool
    {
        return self::context() !== null;
    }

    public static function icon(): TablerIcon
    {
        return self::defaultIde()?->getIcon() ?? TablerIcon::Code;
    }

    public static function label(): string
    {
        $ide = self::defaultIde();

        return $ide ? trans('open-in-ide::actions.open_in', ['ide' => $ide->getLabel()]) : trans('open-in-ide::actions.open');
    }

    private static function defaultIde(): ?Ide
    {
        $user = user();

        return $user ? App::make(PreferenceService::class)->default($user) : null;
    }

    /** @return array{User, Server}|null */
    private static function context(): ?array
    {
        $user = user();
        $server = Filament::getTenant();

        return $user && $server instanceof Server && $user->can(SubuserPermission::FileRead, $server) ? [$user, $server] : null;
    }
}
