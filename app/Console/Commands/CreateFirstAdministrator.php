<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

#[Signature('bcms:create-first-administrator')]
#[Description('Create the first BCMS administrator without a seeded default password.')]
class CreateFirstAdministrator extends Command
{
    public function handle(): int
    {
        if (User::query()->where('role', 'Administrator')->where('status', 'Active')->exists()) {
            $this->error('An active Administrator account already exists. Create additional accounts in BCMS.');

            return self::FAILURE;
        }

        $name = trim((string) $this->ask('Administrator full name'));
        $email = trim((string) $this->ask('Administrator email'));
        $password = (string) $this->secret('Choose a password');
        $passwordConfirmation = (string) $this->secret('Confirm the password');

        $validator = Validator::make([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $passwordConfirmation,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $administrator = User::create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'role' => 'Administrator',
            'status' => 'Active',
        ]);
        if (DB::getSchemaBuilder()->hasTable('maintenance_activities')) {
            DB::table('maintenance_activities')->insert([
                'user_id' => $administrator->id,
                'event' => 'Initial administrator created',
                'description' => 'First Administrator account created through the secured setup command.',
                'created_at' => now(),
            ]);
        }

        $this->info('The first Administrator account was created. The password was not displayed or logged.');

        return self::SUCCESS;
    }
}
