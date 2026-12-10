<?php

namespace App\Services;

use App\Support\SriLankanMobilePhone;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateCustomerProfile
{
    public function handle(Request $request, int $profileId): void
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:32'],
        ]);
        $normalizedPhone = SriLankanMobilePhone::normalize($data['phone']);

        if ($normalizedPhone === null) {
            throw ValidationException::withMessages([
                'phone' => 'Enter a Sri Lankan mobile number in 07XXXXXXXX or +947XXXXXXXX format.',
            ]);
        }

        $otherProfile = DB::table('customer_profiles')
            ->where('normalized_phone', $normalizedPhone)
            ->where('customer_profile_id', '!=', $profileId)
            ->exists();

        if ($otherProfile) {
            throw ValidationException::withMessages([
                'phone' => 'This phone number belongs to another customer profile and cannot be linked without verification.',
            ]);
        }

        try {
            DB::table('customer_profiles')
                ->where('customer_profile_id', $profileId)
                ->update([
                    'name' => trim($data['name']),
                    'phone' => $normalizedPhone,
                    'normalized_phone' => $normalizedPhone,
                    'updated_at' => now(),
                ]);
        } catch (UniqueConstraintViolationException $exception) {
            if (
                DB::table('customer_profiles')
                    ->where('normalized_phone', $normalizedPhone)
                    ->where('customer_profile_id', '!=', $profileId)
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'phone' => 'This phone number belongs to another customer profile and cannot be linked without verification.',
                ]);
            }

            throw $exception;
        }
    }
}
