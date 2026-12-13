<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (config('nativephp-internal.running')) {
            $this->withHeader('X-NativePHP-Secret', config('nativephp-internal.secret'));
        }
    }

    public function test_valid_credentials_authenticate_the_user_and_open_the_dashboard(): void
    {
        if (config('nativephp-internal.running')) {
            $this->assertFalse(config('app.debug'));
            $this->assertSame('nativephp', config('database.default'));
            $this->assertSame(
                config('nativephp-internal.database_path'),
                config('database.connections.nativephp.database'),
            );
        }

        $user = User::factory()->create([
            'email' => 'admin@example.com',
            'password' => 'correct-password',
        ]);

        $response = $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'correct-password',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertDatabaseHas('maintenance_activities', ['user_id' => $user->id, 'event' => 'Authentication', 'description' => 'Authentication succeeded.']);

        $dashboard = $this->get(route('dashboard'));
        $dashboard->assertOk()
            ->assertSee('id="monthlyChart"', false)
            ->assertSee('id="dashboard-chart-data"', false)
            ->assertSee('"monthlyLabels"', false);
    }

    public function test_authenticated_session_persists_while_navigating_between_modules_and_refreshing(): void
    {
        $user = User::factory()->create([
            'email' => 'admin@example.com',
            'password' => 'correct-password',
            'role' => 'Administrator',
            'status' => 'Active',
        ]);

        $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'correct-password',
        ])->assertRedirect(route('dashboard'));

        foreach ([
            'dashboard',
            'cases.index',
            'categories.index',
            'hearings.index',
            'resolutions.index',
            'settings.index',
            'dashboard',
        ] as $routeName) {
            $this->get(route($routeName))->assertOk();
            $this->assertAuthenticatedAs($user, 'web');
        }
    }

    public function test_invalid_password_is_rejected_without_authenticating_the_user(): void
    {
        $user = User::factory()->create([
            'email' => 'admin@example.com',
            'password' => 'correct-password',
        ]);

        $response = $this->from(route('login'))->post(route('login'), [
            'email' => $user->email,
            'password' => 'incorrect-password',
        ]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('email');
        $this->assertGuest('web');
        $this->assertDatabaseHas('maintenance_activities', ['user_id' => null, 'event' => 'Authentication', 'description' => 'Authentication failed.']);
    }

    public function test_login_attempts_are_limited_per_email_and_ip_address(): void
    {
        $user = User::factory()->create([
            'email' => 'limited@example.com',
            'password' => 'correct-password',
        ]);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->from(route('login'))->post(route('login'), ['email' => $user->email, 'password' => 'incorrect-password'])
                ->assertRedirect(route('login'));
        }

        $this->from(route('login'))->post(route('login'), ['email' => $user->email, 'password' => 'incorrect-password'])
            ->assertTooManyRequests();
        $this->assertGuest('web');
    }
}
