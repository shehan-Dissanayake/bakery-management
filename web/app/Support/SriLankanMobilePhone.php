<?php

namespace App\Support;

class SriLankanMobilePhone
{
    public static function normalize(string $phone): ?string
    {
        $compact = preg_replace('/[\s().-]/u', '', trim($phone));

        if (! is_string($compact)) {
            return null;
        }

        if (preg_match('/\A07[0-9]{8}\z/', $compact) === 1) {
            return '+94'.substr($compact, 1);
        }

        if (preg_match('/\A\+?947[0-9]{8}\z/', $compact) === 1) {
            return '+'.ltrim($compact, '+');
        }

        return null;
    }
}
