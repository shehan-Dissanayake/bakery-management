<?php

namespace App\Support;

class OrderNumber
{
    public static function fromId(int|string $orderId): string
    {
        return 'ORD-'.str_pad((string) $orderId, 5, '0', STR_PAD_LEFT);
    }
}
