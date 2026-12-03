<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class CreateBusinessOwner extends Command
{
    protected $signature = 'bakery:create-owner';

    protected $description = 'Create a business owner account for local development';

    public function handle(): int
    {
        if (! app()->environment('local')) {
            $this->error('This command is available only in local development.');

            return self::FAILURE;
        }

        $email = strtolower(trim((string) $this->ask('Owner email')));

        if (strlen($email) > 254 || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Enter a valid email address.');

            return self::FAILURE;
        }

        if (User::query()->where('email', $email)->exists()) {
            $this->error('An account already uses that email address.');

            return self::FAILURE;
        }

        $password = (string) $this->secret('Owner password');
        $confirmation = (string) $this->secret('Confirm owner password');

        if (strlen($password) < 12 || strlen($password) > 72) {
            $this->error('Use a password between 12 and 72 bytes.');

            return self::FAILURE;
        }

        if ($password !== $confirmation) {
            $this->error('The passwords do not match.');

            return self::FAILURE;
        }

        $owner = new User();
        $owner->email = $email;
        $owner->password_hash = Hash::make($password);
        $owner->role = 'BUSINESS_OWNER';
        $owner->is_active = true;
        $owner->save();

        $this->info('Business owner account created.');

        return self::SUCCESS;
    }
}