<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class CreateSupplierUser extends Command
{
    protected $signature = 'bakery:create-supplier-user';

    protected $description = 'Create a supplier login for an existing active supplier in local development';

    public function handle(): int
    {
        if (! app()->environment('local')) {
            $this->error('This command is available only in local development.');

            return self::FAILURE;
        }

        $supplierId = filter_var(
            trim((string) $this->ask('Active supplier ID')),
            FILTER_VALIDATE_INT,
        );
        $supplier = $supplierId === false
            ? null
            : DB::table('suppliers')
                ->where('supplier_id', $supplierId)
                ->where('is_active', true)
                ->first(['supplier_id']);

        if ($supplier === null) {
            $this->error('Enter the ID of an existing active supplier.');

            return self::FAILURE;
        }

        $email = strtolower(trim((string) $this->ask('Supplier email')));

        if (strlen($email) > 254 || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Enter a valid email address.');

            return self::FAILURE;
        }

        if (User::query()->where('email', $email)->exists()) {
            $this->error('An account already uses that email address.');

            return self::FAILURE;
        }

        $password = (string) $this->secret('Supplier password');
        $confirmation = (string) $this->secret('Confirm supplier password');

        if (strlen($password) < 12 || strlen($password) > 72) {
            $this->error('Use a password between 12 and 72 bytes.');

            return self::FAILURE;
        }

        if ($password !== $confirmation) {
            $this->error('The passwords do not match.');

            return self::FAILURE;
        }

        $user = new User;
        $user->email = $email;
        $user->password_hash = Hash::make($password);
        $user->role = 'SUPPLIER';
        $user->supplier_id = $supplier->supplier_id;
        $user->outlet_id = null;
        $user->is_active = true;
        $user->save();

        $this->info('Supplier login created.');

        return self::SUCCESS;
    }
}
