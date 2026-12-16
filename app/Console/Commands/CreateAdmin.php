<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Creates (or promotes) an admin from the server terminal, so a fresh production install
 * never has an open "first visitor becomes admin" registration page.
 *
 * The password is asked with hidden input and never taken as an argument (no shell history).
 */
class CreateAdmin extends Command
{
    protected $signature = 'marketing:create-admin {email} {--name=Admin}';

    protected $description = 'Create an admin user (password is prompted, hidden)';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));
        $existing = User::where('email', $email)->first();

        $password = (string) $this->secret('Password (min 12 characters, hidden)');
        $confirm = (string) $this->secret('Repeat password');

        $v = Validator::make(
            ['email' => $email, 'password' => $password, 'password_confirmation' => $confirm],
            ['email' => ['required', 'email', 'max:190'], 'password' => ['required', 'confirmed', Password::min(12)->letters()->numbers()]]
        );
        if ($v->fails()) {
            foreach ($v->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        if ($existing) {
            $existing->forceFill(['password' => $password, 'is_admin' => true])->save();
            $this->info("Updated {$email}: password changed and admin rights granted.");
        } else {
            $user = new User(['name' => (string) $this->option('name'), 'email' => $email, 'password' => $password]);
            $user->forceFill(['is_admin' => true])->save();
            $this->info("Admin {$email} created. You can now log in.");
        }

        return self::SUCCESS;
    }
}
