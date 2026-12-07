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

        $dashboard = $this->get(route('dashboard'));
        $dashboard->assertOk()
            ->assertSee('id="monthlyChart"', false)
            ->assertSee('id="dashboard-chart-data"', false)
            ->assertSee('"monthlyLabels"', false);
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
    }
}
