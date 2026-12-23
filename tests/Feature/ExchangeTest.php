<?php

namespace JuggleGaming\OpenInIde\Tests\Feature;

use App\Enums\SubuserPermission;
use App\Models\ActivityLog;
use App\Models\ApiKey;
use App\Models\Server;
use App\Models\Subuser;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use JuggleGaming\OpenInIde\Enums\Ide;
use JuggleGaming\OpenInIde\Services\HandoffService;
use JuggleGaming\OpenInIde\Services\PreferenceService;

class ExchangeTest extends TestCase
{
    private function issue(User $user, Server $server, Ide $ide = Ide::VsCode): string
    {
        return $this->app->make(HandoffService::class)->issue($user, $server, $ide);
    }

    private const ENDPOINT = '/open-in-ide/exchange';

    /** As the VS Code extension sends it: with the server. */
    private function vscode(string $code, string $server, ?string $device = null): TestResponse
    {
        return $this->postJson(self::ENDPOINT, array_filter(['code' => $code, 'server' => $server, 'device' => $device]));
    }

    /** As the JetBrains plugin sends it: without the server. */
    private function jetbrains(string $code, ?string $device = null): TestResponse
    {
        return $this->postJson(self::ENDPOINT, array_filter(['code' => $code, 'device' => $device]));
    }

    public function test_vscode_links_carry_panel_server_code_and_base64url_paths(): void
    {
        config()->set('app.url', 'https://panel.example.com/');
        [$user, $server] = $this->generateTestAccount();

        $link = $this->app->make(HandoffService::class)->createLink($user, $server, Ide::VsCode, '/config/a & b+c?.yml', true);

        $this->assertStringStartsWith('vscode://joanfo1456.pelican-servers/open?', $link);
        parse_str((string) parse_url($link, PHP_URL_QUERY), $query);
        $this->assertSame('https://panel.example.com', $query['panel']);
        $this->assertSame($server->uuid, $query['server']);
        $this->assertSame('config/a & b+c?.yml', base64_decode(strtr($query['file'], '-_', '+/')));
        $this->assertArrayNotHasKey('folder', $query);
        $this->assertSame(['user_id' => $user->id, 'server_uuid' => $server->uuid, 'ide' => 'vscode'], Cache::get(HandoffService::cacheKey($query['code'])));
        $this->assertSame(0, ApiKey::count());

        $link = $this->app->make(HandoffService::class)->createLink($user, $server, Ide::Cursor, '/');
        $this->assertStringStartsWith('cursor://joanfo1456.pelican-servers/open?', $link);
        $this->assertStringNotContainsString('folder=', $link);
    }

    public function test_jetbrains_links_name_the_product_path_and_type(): void
    {
        [$user, $server] = $this->generateTestAccount();

        $link = $this->app->make(HandoffService::class)->createLink($user, $server, Ide::PhpStorm, 'plugins/../plugins/./Essentials');

        $this->assertStringStartsWith('jetbrains://phpstorm/pelican/open?', $link);
        parse_str((string) parse_url($link, PHP_URL_QUERY), $query);
        $this->assertSame('/plugins/Essentials', $query['path']);
        $this->assertSame('dir', $query['type']);
        $this->assertSame(HandoffService::CODE_LENGTH, strlen($query['code']));

        $link = $this->app->make(HandoffService::class)->createLink($user, $server, Ide::Idea, 'server.properties', true);
        parse_str((string) parse_url($link, PHP_URL_QUERY), $query);
        $this->assertSame('file', $query['type']);
    }

    public function test_the_vscode_endpoint_hands_out_a_key_logs_it_and_marks_the_ide_installed(): void
    {
        [$user, $server] = $this->generateTestAccount();

        $response = $this->vscode($this->issue($user, $server), $server->uuid, 'DESKTOP-1')
            ->assertOk()
            ->assertJsonPath('username', $user->username);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        $stored = ApiKey::findToken($response->json('api_key'));
        $this->assertNotNull($stored);
        $this->assertSame($user->id, $stored->user_id);
        $this->assertSame('VS Code (DESKTOP-1)', $stored->memo);

        $log = ActivityLog::where('event', 'user:api-key.create')->sole();
        $this->assertSame($stored->identifier, $log->properties['identifier']);

        $this->assertSame([Ide::VsCode], $this->app->make(PreferenceService::class)->installed($user));
    }

    public function test_the_jetbrains_endpoint_answers_in_its_format(): void
    {
        [$user, $server] = $this->generateTestAccount();

        $response = $this->jetbrains($this->issue($user, $server, Ide::PhpStorm), "Philipp's MacBook\n<b>")
            ->assertOk()
            ->assertJsonPath('user.username', $user->username)
            ->assertJsonPath('server.uuid', $server->uuid);

        $stored = ApiKey::findToken($response->json('api_key'));
        $this->assertSame($stored->identifier, $response->json('identifier'));
        $this->assertSame("PhpStorm (Philipp's MacBookb)", $stored->memo);
        $this->assertSame([Ide::PhpStorm], $this->app->make(PreferenceService::class)->installed($user));
    }

    public function test_a_missing_device_leaves_no_empty_brackets(): void
    {
        [$user, $server] = $this->generateTestAccount();

        $key = $this->jetbrains($this->issue($user, $server, Ide::Idea))->assertOk()->json('api_key');

        $this->assertSame('IntelliJ IDEA', ApiKey::findToken($key)->memo);
    }

    public function test_a_code_works_once_and_errors_carry_both_formats(): void
    {
        [$user, $server] = $this->generateTestAccount();
        $code = $this->issue($user, $server);

        $this->vscode($code, $server->uuid)->assertOk();
        $this->jetbrains($code)
            ->assertForbidden()
            ->assertJsonPath('error', fn (string $error) => str_contains($error, 'no longer valid'))
            ->assertJsonPath('errors.0.detail', fn (string $detail) => str_contains($detail, 'no longer valid'));

        $this->assertSame(1, ApiKey::count());
    }

    public function test_a_code_expires(): void
    {
        config()->set('open-in-ide.code_ttl', 30);
        [$user, $server] = $this->generateTestAccount();
        $code = $this->issue($user, $server);

        $this->travel(31)->seconds();

        $this->vscode($code, $server->uuid)->assertForbidden();
    }

    public function test_wrong_and_malformed_requests_are_rejected(): void
    {
        [$user, $server] = $this->generateTestAccount();
        $this->issue($user, $server);

        $this->vscode(str_repeat('a', HandoffService::CODE_LENGTH), $server->uuid)->assertForbidden();
        $this->vscode('short', $server->uuid)->assertForbidden();
        $this->postJson(self::ENDPOINT, ['code' => ['a'], 'server' => $server->uuid])->assertStatus(422);
        $this->postJson(self::ENDPOINT, ['code' => 'x', 'device' => ['x']])->assertStatus(422);
        $this->assertSame(0, ApiKey::count());
    }

    public function test_a_code_is_bound_to_its_server_and_used_up_by_a_mismatch(): void
    {
        [$user, $server] = $this->generateTestAccount();
        $other = $this->createServerModel(['owner_id' => $user->id]);
        $code = $this->issue($user, $server);

        $this->vscode($code, $other->uuid)->assertForbidden();
        $this->vscode($code, $server->uuid)->assertForbidden();
    }

    public function test_access_lost_after_issuing_is_rejected(): void
    {
        [$user, $server] = $this->generateTestAccount([SubuserPermission::FileRead->value]);
        $code = $this->issue($user, $server, Ide::Idea);

        Subuser::where('user_id', $user->id)->delete();

        $this->jetbrains($code)->assertForbidden();
        $this->assertSame(0, ApiKey::count());
    }

    public function test_hitting_the_key_limit_does_not_use_up_the_code(): void
    {
        config()->set('panel.api.key_limit', 1);
        [$user, $server] = $this->generateTestAccount();
        $user->createToken('existing', []);
        $code = $this->issue($user, $server);

        $this->vscode($code, $server->uuid)
            ->assertStatus(400)
            ->assertJsonPath('errors.0.detail', fn (string $detail) => str_contains($detail, 'limit'));
        ApiKey::query()->delete();

        $this->vscode($code, $server->uuid)->assertOk();
    }

    public function test_released_ide_extensions_still_reach_the_endpoint_through_the_compatibility_paths(): void
    {
        [$user, $server] = $this->generateTestAccount();

        $this->postJson('/vscode-open/exchange', ['code' => $this->issue($user, $server), 'server' => $server->uuid])->assertOk();
        $this->postJson('/api/intellij-open/exchange', ['code' => $this->issue($user, $server, Ide::Idea)])->assertOk();

        $this->assertSame(2, ApiKey::count());
    }

    public function test_the_endpoints_are_throttled_and_have_no_session_or_csrf_middleware(): void
    {
        [, $server] = $this->generateTestAccount();

        for ($i = 0; $i < 10; $i++) {
            $this->vscode(str_repeat('a', HandoffService::CODE_LENGTH), $server->uuid)->assertForbidden();
        }
        $this->jetbrains(str_repeat('a', HandoffService::CODE_LENGTH))->assertTooManyRequests();

        Route::getRoutes()->refreshNameLookups();
        foreach (['open-in-ide.exchange', 'open-in-ide.exchange.legacy-vscode', 'open-in-ide.exchange.legacy-jetbrains'] as $name) {
            $middleware = Route::getRoutes()->getByName($name)->gatherMiddleware();
            $this->assertContains('throttle:10,1,open-in-ide', $middleware);
            $this->assertNotContains('web', $middleware);
            $this->assertNotContains('api', $middleware);
        }
    }
}
