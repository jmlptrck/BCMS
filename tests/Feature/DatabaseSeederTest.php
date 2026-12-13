<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_does_not_create_accounts_with_public_default_passwords(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseMissing('users', ['email' => 'admin@barangay.gov']);
        $this->assertDatabaseMissing('users', ['email' => 'secretary@barangay.gov']);
    }

    public function test_first_administrator_can_be_created_with_a_hidden_setup_password_prompt(): void
    {
        $this->artisan('bcms:create-first-administrator')
            ->expectsQuestion('Administrator full name', 'Initial Administrator')
            ->expectsQuestion('Administrator email', 'initial-admin@example.test')
            ->expectsQuestion('Choose a password', 'PrivatePassword123!')
            ->expectsQuestion('Confirm the password', 'PrivatePassword123!')
            ->expectsOutput('The first Administrator account was created. The password was not displayed or logged.')
            ->assertExitCode(0);

        $administrator = User::sole();
        $this->assertSame('Administrator', $administrator->role);
        $this->assertTrue(Hash::check('PrivatePassword123!', $administrator->password));
        $this->assertDatabaseHas('maintenance_activities', [
            'user_id' => $administrator->id,
            'event' => 'Initial administrator created',
        ]);
    }

    public function test_first_administrator_command_refuses_to_create_a_duplicate_active_administrator(): void
    {
        User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);

        $this->artisan('bcms:create-first-administrator')
            ->expectsOutput('An active Administrator account already exists. Create additional accounts in BCMS.')
            ->assertExitCode(1);

        $this->assertDatabaseCount('users', 1);
    }
}
