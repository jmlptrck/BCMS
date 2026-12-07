<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class UserControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_creation_requires_a_unique_valid_email_and_confirmed_password(): void
    {
        $administrator = User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);
        User::factory()->create(['email' => 'existing@example.test']);

        $response = $this->actingAs($administrator)->from(route('users.create'))->post(route('users.store'), [
            'name' => 'New clerk',
            'email' => 'existing@example.test',
            'role' => 'Barangay Secretary',
            'password' => 'CorrectPassword123',
            'password_confirmation' => 'DifferentPassword123',
        ]);

        $response->assertRedirect(route('users.create'))
            ->assertSessionHasErrors(['email', 'password']);
        $this->assertDatabaseMissing('users', ['name' => 'New clerk']);
    }

    public function test_user_creation_saves_confirmed_credentials_and_success_feedback(): void
    {
        $administrator = User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);

        $response = $this->actingAs($administrator)->post(route('users.store'), [
            'name' => 'New clerk',
            'email' => 'new.clerk@example.test',
            'role' => 'Barangay Secretary',
            'password' => 'CorrectPassword123',
            'password_confirmation' => 'CorrectPassword123',
        ]);

        $response->assertRedirect(route('users.index'))
            ->assertSessionHas('success', 'User account created successfully.');
        $this->assertDatabaseHas('users', [
            'name' => 'New clerk',
            'email' => 'new.clerk@example.test',
            'role' => 'Barangay Secretary',
            'status' => 'Active',
        ]);
    }

    #[TestWith(['Barangay Secretary', 'secretary@example.test'])]
    #[TestWith(['Barangay Captain', 'captain@example.test'])]
    public function test_administrator_can_create_a_login_for_each_barangay_role(string $role, string $email): void
    {
        $administrator = User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);
        $password = 'CorrectPassword123';

        $this->actingAs($administrator)->get(route('users.create'))
            ->assertOk()->assertSee('value="'.$role.'"', false);
        $this->post(route('users.store'), [
            'name' => 'Barangay Official',
            'email' => $email,
            'role' => $role,
            'password' => $password,
            'password_confirmation' => $password,
        ])->assertRedirect(route('users.index'));

        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->post(route('login'), ['email' => $email, 'password' => $password])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs(User::where('email', $email)->sole());
        $this->assertSame($role, auth()->user()->role);
    }

    #[TestWith(['Administrator'])]
    #[TestWith(['Barangay Captain'])]
    public function test_secretary_cannot_create_a_privileged_account(string $role): void
    {
        $secretary = User::factory()->create(['role' => 'Barangay Secretary', 'status' => 'Active']);

        $this->actingAs($secretary)->get(route('users.create'))
            ->assertOk()->assertDontSee('value="'.$role.'"', false);
        $this->post(route('users.store'), [
            'name' => 'New Official',
            'email' => 'new.official@example.test',
            'role' => $role,
            'password' => 'CorrectPassword123',
            'password_confirmation' => 'CorrectPassword123',
        ])->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'new.official@example.test']);
    }

    public function test_administrator_can_toggle_cfa_authorization_for_a_user(): void
    {
        $administrator = User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);
        $user = User::factory()->create([
            'role' => 'Barangay Secretary',
            'status' => 'Active',
            'can_manage_certificates' => false,
        ]);

        $this->actingAs($administrator)
            ->post(route('users.certificate-authorization', $user), ['can_manage_certificates' => '1'])
            ->assertRedirect(route('users.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'can_manage_certificates' => 1,
        ]);
    }

    public function test_non_administrator_cannot_grant_cfa_authorization(): void
    {
        $secretary = User::factory()->create(['role' => 'Barangay Secretary', 'status' => 'Active']);
        $user = User::factory()->create(['role' => 'Authorized Staff', 'status' => 'Active']);

        $response = $this->actingAs($secretary)
            ->post(route('users.certificate-authorization', $user), ['can_manage_certificates' => '1']);

        $response->assertStatus(403);
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'can_manage_certificates' => 0,
        ]);
    }

    public function test_profile_edit_preserves_input_and_rejects_an_invalid_email(): void
    {
        $user = User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);

        $response = $this->actingAs($user)->from(route('profile'))->post(route('profile.update'), [
            'name' => 'Updated Name',
            'email' => 'invalid-email',
            'phone' => '555-0110',
        ]);

        $response->assertRedirect(route('profile'))
            ->assertSessionHasErrors('email');
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => $user->name,
        ]);

        $form = $this->get(route('profile'));
        $form->assertOk()
            ->assertSee('value="Updated Name"', false);
    }
}
