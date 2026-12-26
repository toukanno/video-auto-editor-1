<?php

namespace Tests\Feature;

use App\Http\Middleware\AuthenticateDemoUser;
use App\Http\Middleware\EnsureDemoUser;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class DemoAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private function configureDemo(string $environment, mixed $enabled, bool $cached = false): void
    {
        // 通常起動と同じく、設定の確定後にルートの別名を登録する。
        $this->app->instance('env', $environment);
        $this->app->instance('config_loaded_from_cache', $cached);
        config(['app.env' => $environment, 'videofactory.demo_auth_enabled' => $enabled]);
        $this->app->getProvider(AppServiceProvider::class)->boot();
    }

    public function test_production_guests_are_denied_when_demo_auth_is_enabled_in_config(): void
    {
        $this->configureDemo('production', true);
        $this->assertSame(AuthenticateDemoUser::class, Route::getMiddleware()['demo.auth']);

        $this->get('/videos')->assertUnauthorized()->assertHeaderMissing('Location');
        $this->getJson('/settings')->assertUnauthorized()->assertJsonPath('message', 'Unauthenticated.');
        $this->get('/videos/999')->assertUnauthorized();
        $this->get('/renders/999/download')->assertUnauthorized();
        $this->postJson('/videos')->assertUnauthorized();
        $csrfToken = 'demo-auth-csrf-test-token';
        $this->withSession(['_token' => $csrfToken])
            ->post('/videos', ['_token' => $csrfToken])
            ->assertUnauthorized();

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_an_authenticated_user_keeps_access_in_production(): void
    {
        $this->configureDemo('production', false);
        $this->assertSame(AuthenticateDemoUser::class, Route::getMiddleware()['demo.auth']);
        $user = User::factory()->create();

        $this->actingAs($user)->get('/videos')->assertOk();

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_local_guests_are_denied_when_demo_auth_is_disabled(): void
    {
        $this->configureDemo('local', false);
        $this->assertSame(AuthenticateDemoUser::class, Route::getMiddleware()['demo.auth']);

        $this->get('/videos')->assertUnauthorized();

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_local_demo_uses_its_own_account_when_explicitly_enabled(): void
    {
        $this->configureDemo('local', true);
        $this->assertSame(EnsureDemoUser::class, Route::getMiddleware()['demo.auth']);
        User::factory()->create();

        $sessionKey = Auth::guard()->getName();
        $this->get('/videos')->assertOk()->assertSessionMissing($sessionKey);
        $this->assertGuest();

        // デモ用の本人確認は処理中に行う。レスポンス後にガードを空に戻す。
        Route::get('/demo-identity', function () {
            $this->assertAuthenticatedAs(User::where('email', 'demo@example.com')->sole());

            return response()->noContent();
        })->middleware(['web', 'demo.auth']);
        $this->get('/demo-identity')->assertNoContent()->assertSessionMissing($sessionKey);
        $this->assertGuest();
        $this->configureDemo('production', true);
        $this->get('/videos')->assertUnauthorized();
        $this->assertDatabaseCount('users', 2);
    }

    public function test_cached_local_config_cannot_activate_demo_even_with_stale_route(): void
    {
        // キャッシュされた local 設定では、環境名も有効化フラグも信用できない。
        $this->configureDemo('local', true, cached: true);
        $this->assertSame(AuthenticateDemoUser::class, Route::getMiddleware()['demo.auth']);
        Route::get('/stale-demo', fn () => 'unexpected')->middleware(EnsureDemoUser::class);

        $this->get('/videos')->assertUnauthorized();
        $this->get('/stale-demo')->assertUnauthorized();
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_non_local_or_invalid_demo_settings_cannot_select_an_existing_user(): void
    {
        User::factory()->create();

        foreach ([['production', false], ['production', true], ['staging', true], ['testing', true], ['local', 'yes']] as [$environment, $flag]) {
            $this->configureDemo($environment, $flag);
            $this->get('/videos')->assertUnauthorized();
            $this->assertGuest();
        }
        $this->assertDatabaseCount('users', 1);
    }

    public function test_local_demo_preserves_the_authenticated_user(): void
    {
        $this->configureDemo('local', true);
        $user = User::factory()->create();

        $this->actingAs($user)->get('/videos')->assertOk();

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseCount('users', 1);
    }
}
