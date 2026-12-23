<?php

namespace JuggleGaming\OpenInIde;

use App\Contracts\Plugins\HasPluginSettings;
use App\Traits\EnvironmentWriterTrait;
use Filament\Contracts\Plugin;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Panel;
use Illuminate\Support\Facades\App;
use JuggleGaming\OpenInIde\Enums\Ide;
use JuggleGaming\OpenInIde\Services\PreferenceService;

class OpenInIdePlugin implements HasPluginSettings, Plugin
{
    use EnvironmentWriterTrait;

    public function getId(): string
    {
        return 'open-in-ide';
    }

    // The buttons and the profile tab are registered once by the service provider.
    public function register(Panel $panel): void {}

    public function boot(Panel $panel): void {}

    public function getSettingsForm(): array
    {
        return [
            CheckboxList::make('enabled')
                ->label(trans('open-in-ide::settings.enabled'))
                ->helperText(trans('open-in-ide::settings.enabled_help'))
                ->options(Ide::options())
                ->in(array_keys(Ide::options()))
                ->columns(3)
                ->bulkToggleable()
                ->required(),
            TextInput::make('code_ttl')
                ->label(trans('open-in-ide::settings.code_ttl'))
                ->helperText(trans('open-in-ide::settings.code_ttl_help'))
                ->required()
                ->integer()
                ->minValue(10)
                ->maxValue(3600)
                ->suffix('s'),
            TextInput::make('key_memo')
                ->label(trans('open-in-ide::settings.key_memo'))
                ->helperText(trans('open-in-ide::settings.key_memo_help'))
                ->required()
                ->maxLength(100),
        ];
    }

    public function getSettingsFormData(): array
    {
        return [
            'enabled' => array_map(fn (Ide $ide) => $ide->value, App::make(PreferenceService::class)->enabled()),
            'code_ttl' => config('open-in-ide.code_ttl'),
            'key_memo' => config('open-in-ide.key_memo'),
        ];
    }

    public function saveSettings(array $data): void
    {
        $this->writeToEnvironment([
            'OPEN_IN_IDE_ENABLED' => implode(',', array_filter($data['enabled'] ?? [], fn ($key) => Ide::tryFrom((string) $key) !== null)),
            'OPEN_IN_IDE_CODE_TTL' => (int) $data['code_ttl'],
            'OPEN_IN_IDE_KEY_MEMO' => $data['key_memo'],
        ]);

        Notification::make()
            ->title(trans('open-in-ide::settings.saved'))
            ->success()
            ->send();
    }
}
