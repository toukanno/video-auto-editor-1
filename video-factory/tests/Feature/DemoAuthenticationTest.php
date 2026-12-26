<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_production_guests_are_denied_when_demo_auth_is_enabled_in_config(): void
    {
        $this->app->instance('env', 'production');
        config(['videofactory.demo_auth_enabled' => true]);

        $this->get('/videos')->assertUnauthorized();
        $csrfToken = 'demo-auth-csrf-test-token';
        $this->withSession(['_token' => $csrfToken])
            ->post('/videos', ['_token' => $csrfToken])
            ->assertUnauthorized();

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_an_authenticated_user_keeps_access_in_production(): void
    {
        $this->app->instance('env', 'production');
        config(['videofactory.demo_auth_enabled' => false]);
        $user = User::factory()->create();

        $this->actingAs($user)->get('/videos')->assertOk();

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_local_guests_are_denied_when_demo_auth_is_disabled(): void
    {
        $this->app->instance('env', 'local');
        config(['videofactory.demo_auth_enabled' => false]);

        $this->get('/videos')->assertUnauthorized();

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_local_demo_uses_its_own_account_when_explicitly_enabled(): void
    {
        $this->app->instance('env', 'local');
        config(['videofactory.demo_auth_enabled' => true]);
        User::factory()->create();

        $this->get('/videos')->assertOk();

        $this->assertAuthenticatedAs(User::where('email', 'demo@example.com')->sole());
        $this->assertDatabaseCount('users', 2);
    }
}
