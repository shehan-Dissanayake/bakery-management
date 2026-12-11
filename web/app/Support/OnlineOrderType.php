<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

enum OnlineOrderType: string
{
    case Standard = 'STANDARD';
    case Bulk = 'BULK';
    case Event = 'EVENT';

    public function description(): string
    {
        return match ($this) {
            self::Standard => 'Everyday or personal purchases.',
            self::Bulk => 'Larger quantities that require supplier allocation.',
            self::Event => 'Celebrations, meetings, or special occasions that require supplier allocation.',
        };
    }

    public static function usesOutletStock(object $order): bool
    {
        return ($order->order_type ?? self::Standard->value) === self::Standard->value;
    }

    public static function requireOutletStock(object $order, string $field = 'order'): void
    {
        if (! self::usesOutletStock($order)) {
            throw ValidationException::withMessages([$field => 'Bulk and event orders require supplier allocation before fulfillment.']);
        }
    }
}
