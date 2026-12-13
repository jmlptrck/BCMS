<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
    #[TestWith(['Lupon Member', 'lupon@example.test'])]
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

    public function test_captain_role_is_not_available_for_assignment(): void
    {
        $administrator = User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);

        $this->actingAs($administrator)->get(route('users.create'))
            ->assertOk()->assertDontSee('value="Barangay Captain"', false);

        $this->post(route('users.store'), [
            'name' => 'Former Captain',
            'email' => 'captain@example.test',
            'role' => 'Barangay Captain',
            'password' => 'CorrectPassword123',
            'password_confirmation' => 'CorrectPassword123',
        ])->assertSessionHasErrors('role');

        $this->assertDatabaseMissing('users', ['email' => 'captain@example.test']);
    }

    public function test_users_list_hides_legacy_accounts_with_removed_roles(): void
    {
        $administrator = User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);
        $captain = User::factory()->create([
            'name' => 'Captain',
            'email' => 'captain@barangay.gov',
            'role' => 'Barangay Captain',
            'status' => 'Active',
        ]);

        $response = $this->actingAs($administrator)->get(route('users.index'));

        $response->assertOk()
            ->assertViewHas('users', fn ($users): bool => ! $users->contains('id', $captain->id));

        $this->assertDatabaseHas('users', ['id' => $captain->id, 'role' => 'Barangay Captain']);
    }

    public function test_switch_account_menu_hides_active_users_with_removed_roles(): void
    {
        $administrator = User::factory()->create([
            'role' => 'Administrator',
            'status' => 'Active',
            'email' => 'admin@example.test',
        ]);
        User::factory()->create([
            'role' => 'Barangay Secretary',
            'status' => 'Active',
            'email' => 'secretary@example.test',
        ]);
        User::factory()->create([
            'name' => 'Former Captain',
            'email' => 'captain@barangay.gov',
            'role' => 'Barangay Captain',
            'status' => 'Active',
        ]);

        $this->actingAs($administrator)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('admin@example.test')
            ->assertSee('secretary@example.test')
            ->assertDontSee('captain@barangay.gov');
    }

    public function test_staff_account_switch_requires_the_selected_accounts_login(): void
    {
        $admin = User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);
        $staff = User::factory()->create(['role' => 'Barangay Secretary', 'status' => 'Active']);
        $this->actingAs($admin)->post(route('account.switch', $staff))->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($staff);
        $this->post(route('account.switch', $admin))->assertRedirect(route('login'))->assertSessionHasInput('email', $admin->email);
        $this->assertGuest();
        $this->get(route('activities.index'))->assertRedirect(route('login'));
        $this->post(route('login'), ['email' => $admin->email, 'password' => 'password'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($admin);
    }

    public function test_migration_removes_legacy_captain_accounts_and_preserves_case_history(): void
    {
        $captain = User::factory()->create([
            'name' => 'Captain',
            'email' => 'captain@barangay.gov',
            'role' => 'Barangay Captain',
            'status' => 'Active',
        ]);
        $categoryId = DB::table('case_categories')->insertGetId([
            'name' => 'Migration test category',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $residentId = DB::table('residents')->insertGetId([
            'full_name' => 'Migration test complainant',
            'address' => 'Test address',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $caseId = DB::table('cases')->insertGetId([
            'case_number' => 'BRJ-2026-REMOVE-CAPTAIN',
            'title' => 'Preserved test complaint',
            'complainant_id' => $residentId,
            'category_id' => $categoryId,
            'status' => 'Received',
            'incident_date' => '2026-12-01',
            'complaint_date' => '2026-12-02',
            'incident_location' => 'Test location',
            'complaint_description' => 'Test description',
            'created_by' => $captain->id,
            'approval_reviewed_by' => $captain->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('case_updates')->insert([
            'case_id' => $caseId,
            'user_id' => $captain->id,
            'type' => 'note',
            'message' => 'Preserve this historical case activity.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('sessions')->insert([
            'id' => 'legacy-captain-session',
            'user_id' => $captain->id,
            'payload' => 'legacy session',
            'last_activity' => now()->timestamp,
        ]);
        DB::table('password_reset_tokens')->insert([
            'email' => $captain->email,
            'token' => 'legacy-token',
            'created_at' => now(),
        ]);

        $migration = require database_path('migrations/2026_12_09_153134_remove_legacy_barangay_captain_accounts.php');
        $migration->up();

        $this->assertDatabaseMissing('users', ['id' => $captain->id]);
        $this->assertDatabaseMissing('sessions', ['id' => 'legacy-captain-session']);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $captain->email]);
        $this->assertDatabaseHas('cases', [
            'id' => $caseId,
            'case_number' => 'BRJ-2026-REMOVE-CAPTAIN',
            'created_by' => null,
            'approval_reviewed_by' => null,
        ]);
        $this->assertDatabaseHas('case_updates', [
            'case_id' => $caseId,
            'user_id' => null,
            'message' => 'Preserve this historical case activity.',
        ]);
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
