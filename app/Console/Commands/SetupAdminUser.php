<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class SetupAdminUser extends Command
{
    protected $signature = 'admin:setup';

    protected $description = 'Create or reset the configured administrator account';

    public function handle(): int
    {
        $email = strtolower(trim((string) config('services.admin.email')));

        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Set a valid ADMIN_EMAIL in the server environment before running this command.');

            return self::FAILURE;
        }

        $user = User::query()->where('email', $email)->first();

        if ($user && ! $this->confirm("Reset the password for the configured administrator account ({$email})?", false)) {
            return self::FAILURE;
        }

        $name = $this->ask('Administrator name', $user?->name);

        if (! is_string($name) || trim($name) === '') {
            $this->error('A name is required.');

            return self::FAILURE;
        }

        $password = $this->secret('New password (at least 12 characters)');
        $confirmation = $this->secret('Confirm new password');

        if (! is_string($password) || strlen($password) < 12 || ! hash_equals($password, (string) $confirmation)) {
            $this->error('The password must be at least 12 characters and both entries must match.');

            return self::FAILURE;
        }

        $user ??= new User;
        $user->forceFill([
            'name' => trim($name),
            'email' => $email,
            'email_verified_at' => now(),
            'password' => Hash::make($password),
            'remember_token' => Str::random(60),
        ])->save();

        $this->info("Administrator account ready for {$email}.");

        return self::SUCCESS;
    }
}
