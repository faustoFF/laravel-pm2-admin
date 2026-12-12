<?php

declare(strict_types=1);

namespace Faustoff\LaravelPm2Admin\Tests;

use Faustoff\LaravelPm2Admin\Http\Middleware\Authorize;
use Faustoff\LaravelPm2Admin\Pm2AdminServiceProvider;
use Illuminate\Foundation\Auth\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class Pm2AdminTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [Pm2AdminServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $app['config']->set('session.driver', 'array');
        $app['config']->set('pm2-admin.api_server_address', 'http://pm2.test:8000');
    }

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    public function test_dashboard_renders_with_published_assets(): void
    {
        Gate::define(Authorize::ABILITY, fn (?User $user = null): bool => true);

        $this->artisan('vendor:publish', ['--tag' => 'pm2-admin-assets', '--force' => true])->assertSuccessful();

        $this->get('/pm2')
            ->assertOk()
            ->assertViewIs('pm2-admin::index')
            ->assertSee('PM2 Admin')
            ->assertSee('/vendor/pm2-admin/app.js?id=', false);

        Http::assertNothingSent();
    }

    #[DataProvider('protectedRoutes')]
    public function test_gate_denies_dashboard_and_api(string $path): void
    {
        Gate::define(Authorize::ABILITY, fn (?User $user = null): bool => false);

        $this->getJson($path)->assertForbidden();

        Http::assertNothingSent();
    }

    public static function protectedRoutes(): array
    {
        return [['/pm2'], ['/pm2/api?method=list']];
    }

    public function test_missing_gate_denies_access(): void
    {
        $this->getJson('/pm2/api?method=list')->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_gate_uses_the_authenticated_users_permission(): void
    {
        Gate::define(Authorize::ABILITY, fn (?User $user): bool => (bool) $user?->is_admin);
        Http::fake(['pm2.test:8000*' => Http::response([], 200)]);

        $this->actingAs((new User())->forceFill(['id' => 1, 'is_admin' => false]));
        $this->getJson('/pm2/api?method=list')->assertForbidden();
        Http::assertNothingSent();

        $this->actingAs((new User())->forceFill(['id' => 2, 'is_admin' => true]));
        $this->getJson('/pm2/api?method=list')->assertOk();
        Http::assertSentCount(1);
    }

    public function test_local_environment_bypasses_gate(): void
    {
        $this->app->instance('env', 'local');
        Gate::define(Authorize::ABILITY, fn (?User $user = null): bool => false);
        Http::fake(['pm2.test:8000*' => Http::response([], 200)]);

        $this->getJson('/pm2/api?method=list')->assertOk()->assertExactJson(['data' => []]);

        Http::assertSentCount(1);
    }

    #[DataProvider('commands')]
    public function test_allowed_commands_are_proxied_with_validated_parameters(string $method): void
    {
        Gate::define(Authorize::ABILITY, fn (?User $user = null): bool => true);
        Http::fake(['pm2.test:8000*' => Http::response(['result' => 'ok'], 200)]);

        $query = http_build_query(['method' => $method, 'process' => 'worker', 'ignored' => 'value']);

        $this->getJson('/pm2/api?'.$query)->assertOk()->assertExactJson(['data' => ['result' => 'ok']]);

        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
            && $request->url() === 'http://pm2.test:8000?method='.$method.'&process=worker'
            && $request->data() === ['method' => $method, 'process' => 'worker']);
        Http::assertSentCount(1);
    }

    public static function commands(): array
    {
        return [['list'], ['start'], ['stop'], ['restart']];
    }

    public function test_list_does_not_require_a_process(): void
    {
        Gate::define(Authorize::ABILITY, fn (?User $user = null): bool => true);
        Http::fake(['pm2.test:8000*' => Http::response([], 200)]);

        $this->getJson('/pm2/api?method=list')->assertOk();

        Http::assertSent(fn (Request $request): bool => $request->data() === ['method' => 'list']);
        Http::assertSentCount(1);
    }

    #[DataProvider('invalidCommands')]
    public function test_invalid_commands_do_not_reach_the_api(array $query, string $field): void
    {
        Gate::define(Authorize::ABILITY, fn (?User $user = null): bool => true);

        $this->getJson('/pm2/api?'.http_build_query($query))->assertUnprocessable()->assertJsonValidationErrors($field);

        Http::assertNothingSent();
    }

    public static function invalidCommands(): array
    {
        return [
            'missing method' => [[], 'method'],
            'unknown method' => [['method' => 'delete'], 'method'],
            'array method' => [['method' => ['list']], 'method'],
            'array process' => [['method' => 'restart', 'process' => ['worker']], 'process'],
        ];
    }

    #[DataProvider('upstreamErrors')]
    public function test_upstream_errors_are_returned_as_bad_requests(int $status): void
    {
        Gate::define(Authorize::ABILITY, fn (?User $user = null): bool => true);
        Http::fake(['pm2.test:8000*' => Http::response(['error' => 'unavailable'], $status)]);

        $this->getJson('/pm2/api?method=list')->assertBadRequest()->assertExactJson(['error' => 'unavailable']);

        Http::assertSentCount(1);
    }

    public static function upstreamErrors(): array
    {
        return [[400], [503]];
    }
}
