<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class AccountAccess
{
    public static function allows(?User $user, string ...$roles): bool
    {
        return $user !== null
            && $user->is_active
            && in_array($user->role, $roles, true)
            && self::hasValidAssignment($user);
    }

    public static function hasValidAssignment(User $user): bool
    {
        return match ($user->role) {
            'BUSINESS_OWNER' => $user->supplier_id === null && $user->outlet_id === null,
            'OUTLET_STAFF' => $user->supplier_id === null
                && $user->outlet_id !== null
                && DB::table('outlets')
                    ->where('outlet_id', $user->outlet_id)
                    ->where('is_active', true)
                    ->exists(),
            'SUPPLIER' => $user->outlet_id === null
                && $user->supplier_id !== null
                && DB::table('suppliers')
                    ->where('supplier_id', $user->supplier_id)
                    ->where('is_active', true)
                    ->exists(),
            'CUSTOMER' => $user->supplier_id === null
                && $user->outlet_id === null
                && $user->customerProfile()->exists(),
            default => false,
        };
    }
}
