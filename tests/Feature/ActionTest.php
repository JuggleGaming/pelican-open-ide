<?php

namespace JuggleGaming\OpenInIde\Tests\Feature;

use App\Enums\CustomizationKey;
use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Server\Resources\Files\Pages\ListFiles;
use App\Models\Server;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Forms\Components\ToggleButtons;
use JuggleGaming\OpenInIde\Enums\Ide;
use JuggleGaming\OpenInIde\Filament\OpenInIdeAction;
use JuggleGaming\OpenInIde\Services\PreferenceService;
use Livewire\Livewire;

class ActionTest extends TestCase
{
    private function preferences(): PreferenceService
    {
        return $this->app->make(PreferenceService::class);
    }

    /** @return array{User, Server} */
    private function signIn(): array
    {
        [$user, $server] = $this->generateTestAccount();
        Filament::setCurrentPanel(Filament::getPanel('server'));
        Filament::setTenant($server, true);
        $this->actingAs($user);

        return [$user, $server];
    }

    private function ideField(mixed $page): ToggleButtons
    {
        $schema = $page->instance()->getSchema($page->instance()->getMountedActionSchemaName());

        return $schema->getComponent(fn ($component) => $component instanceof ToggleButtons && $component->getName() === 'ide');
    }

    private function script(mixed $page): string
    {
        return str_replace('\\/', '/', implode("\n", array_column($page->effects['xjs'] ?? [], 'expression')));
    }

    public function test_the_choices_are_the_installed_ides_or_all_enabled_ones(): void
    {
        config()->set('open-in-ide.enabled', 'vscode,phpstorm,idea');
        [$user] = $this->generateTestAccount();

        $this->assertSame([Ide::VsCode, Ide::Idea, Ide::PhpStorm], $this->preferences()->choices($user));

        $this->preferences()->markInstalled($user, Ide::PhpStorm);
        $this->preferences()->markInstalled($user, Ide::RustRover);
        $this->assertSame([Ide::PhpStorm], $this->preferences()->choices($user));
        $this->assertSame([Ide::VsCode, Ide::Idea, Ide::PhpStorm], $this->preferences()->choices($user, all: true));
    }

    public function test_a_disabled_default_is_ignored(): void
    {
        config()->set('open-in-ide.enabled', 'vscode');
        [$user] = $this->generateTestAccount();

        $this->preferences()->setDefault($user, Ide::PhpStorm);

        $this->assertNull($this->preferences()->default($user));
    }

    public function test_the_file_list_asks_which_ide_and_opens_it_once(): void
    {
        [$user] = $this->signIn();

        $page = Livewire::test(ListFiles::class, ['path' => 'plugins/Essentials']);
        $page->assertActionVisible(OpenInIdeAction::NAME);

        $page->mountAction(OpenInIdeAction::NAME)
            ->assertActionMounted(OpenInIdeAction::NAME)
            ->setActionData(['ide' => 'phpstorm'])
            ->callMountedAction();

        $script = $this->script($page);
        $this->assertStringContainsString('jetbrains://phpstorm/pelican/open?', $script);
        $this->assertStringContainsString('path=%2Fplugins%2FEssentials', $script);
        $this->assertNull($this->preferences()->default($user));
    }

    public function test_always_use_this_ide_saves_the_default_and_then_skips_the_question(): void
    {
        [$user] = $this->signIn();

        $page = Livewire::test(ListFiles::class, ['path' => '/']);
        $page->mountAction(OpenInIdeAction::NAME)
            ->setActionData(['ide' => 'vscode', 'always' => true])
            ->callMountedAction();

        $this->assertSame(Ide::VsCode, $this->preferences()->default($user));
        $this->assertStringContainsString('vscode://joanfo1456.pelican-servers/open?', $this->script($page));

        $page = Livewire::test(ListFiles::class, ['path' => 'logs']);
        $page->callAction(OpenInIdeAction::NAME);
        $this->assertStringContainsString('vscode://joanfo1456.pelican-servers/open?', $this->script($page));
        $page->assertSeeHtml('Open in VS Code');
    }

    public function test_the_file_list_shows_the_button_in_its_toolbar_and_not_in_its_header(): void
    {
        $this->signIn();

        $html = Livewire::test(ListFiles::class, ['path' => '/'])->html();

        $toolbar = substr($html, (int) strpos($html, 'fi-ta-header-toolbar'));
        $this->assertStringContainsString('data-open-in-ide', $toolbar);
        $this->assertStringContainsString("mountAction('openInIde')", $toolbar);
        $this->assertStringContainsString('Open in IDE', $toolbar);

        $header = substr($html, (int) strpos($html, 'fi-header-actions-ctn'), (int) strpos($html, 'fi-ta-header-toolbar') - (int) strpos($html, 'fi-header-actions-ctn'));
        $this->assertStringContainsString('display: none', $header);
    }

    public function test_the_toolbar_button_has_the_size_of_the_other_toolbar_buttons(): void
    {
        [$user] = $this->signIn();

        foreach ([true => 'fi-icon-btn fi-size-md', false => 'fi-btn fi-size-md'] as $iconButtons => $classes) {
            $user->setCustomization(CustomizationKey::ButtonStyle, (bool) $iconButtons);
            $this->actingAs($user->fresh());

            $html = Livewire::test(ListFiles::class, ['path' => '/'])->html();
            $toolbar = substr($html, (int) strpos($html, 'fi-ta-header-toolbar'));

            $this->assertMatchesRegularExpression('/<button[^>]*class="[^"]*' . preg_quote($classes, '/') . '[^"]*"[^>]*data-open-in-ide/s', $toolbar);
            $this->assertMatchesRegularExpression('/<button[^>]*class="[^"]*fi-ac-[a-z-]*action[^"]*' . preg_quote($classes, '/') . '/s', $toolbar);
        }
    }

    public function test_the_modal_footer_has_only_open_and_cancel(): void
    {
        $this->signIn();

        $page = Livewire::test(ListFiles::class, ['path' => '/'])->mountAction(OpenInIdeAction::NAME);
        $footer = $page->instance()->getMountedAction()->getVisibleModalFooterActions();

        // Only Filament's own buttons, like the panel's modals: "Always use this IDE" is a toggle in the form.
        $this->assertSame(['submit', 'cancel'], array_keys($footer));
    }

    public function test_the_selection_offers_the_installed_ides_and_a_link_to_all_of_them(): void
    {
        config()->set('open-in-ide.enabled', 'vscode,idea,phpstorm');
        [$user] = $this->signIn();
        $this->preferences()->markInstalled($user, Ide::PhpStorm);

        $page = Livewire::test(ListFiles::class, ['path' => '/'])->mountAction(OpenInIdeAction::NAME);
        $ide = $this->ideField($page);

        $this->assertSame(['phpstorm' => 'PhpStorm'], $ide->getOptions());
        $this->assertSame(['hint_show_all_ides'], array_values(array_map(fn ($action) => $action->getName(), array_filter($ide->getHintActions(), fn ($action) => $action->isVisible()))));

        $page->setActionData(['show_all' => true]);
        $ide = $this->ideField($page);
        $this->assertSame(['vscode' => 'VS Code', 'idea' => 'IntelliJ IDEA', 'phpstorm' => 'PhpStorm'], $ide->getOptions());
        $this->assertSame([], array_values(array_map(fn ($action) => $action->getName(), array_filter($ide->getHintActions(), fn ($action) => $action->isVisible()))));
    }

    public function test_the_button_only_shows_to_users_who_can_read_files(): void
    {
        $this->signIn();
        $this->assertTrue(OpenInIdeAction::make()->isVisible());

        $this->actingAs(User::factory()->create());
        $this->assertFalse(OpenInIdeAction::make()->isVisible());
    }

    public function test_the_profile_sets_and_clears_the_default_and_the_installed_ides(): void
    {
        [$user] = $this->generateTestAccount();
        Filament::setCurrentPanel(Filament::getPanel('app'));
        $this->actingAs($user);

        $this->preferences()->markInstalled($user, Ide::GoLand);

        Livewire::test(EditProfile::class)
            ->assertSet('data.open_in_ide_installed', ['goland'])
            ->assertSet('data.open_in_ide_default', null)
            ->set('data.open_in_ide_default', 'rider')
            ->set('data.open_in_ide_installed', ['goland', 'rider'])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(Ide::Rider, $this->preferences()->default($user));
        $this->assertSame([Ide::GoLand, Ide::Rider], $this->preferences()->installed($user));

        Livewire::test(EditProfile::class)
            ->assertSet('data.open_in_ide_default', 'rider')
            ->set('data.open_in_ide_default', null)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertNull($this->preferences()->default($user));
    }
}
