<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class CheckoutFulfilment
{
    public const ADDRESS_FIELDS = ['line1', 'line2', 'city', 'postal_code', 'instructions'];

    public function today(): string
    {
        return now('Asia/Colombo')->toDateString();
    }

    public function outlets()
    {
        return DB::table('outlets')->where('is_active', true)->orderBy('outlet_name')->orderBy('outlet_id')
            ->get(['outlet_id', 'outlet_name']);
    }

    public function methods(array $variants)
    {
        return DB::table('delivery_methods')->where('is_active', true)
            ->whereIn('id', DB::table('delivery_method_variants')->whereIn('variant_id', $variants)
                ->groupBy('delivery_method_id')->havingRaw('COUNT(*) = ?', [count($variants)])->select('delivery_method_id'))
            ->orderBy('name')->orderBy('id')->get()
            ->map(function ($method) use ($variants) {
                $method->quote = $this->quote($method, $variants);

                return $method;
            });
    }

    public function snapshot(array $data, array $variants): ?array
    {
        if ($data['requested_fulfilment_date'] < $this->today() || DB::table('outlets')
            ->where('outlet_id', $data['outlet_id'])->where('is_active', true)->lockForUpdate()->first(['outlet_id']) === null) {
            return null;
        }

        $result = [
            'fulfilment_method' => $data['fulfilment_method'],
            'fulfilling_outlet_id' => (int) $data['outlet_id'],
            'requested_fulfilment_date' => $data['requested_fulfilment_date'],
            'delivery_address' => null, 'delivery_method_id' => null,
            'delivery_method_name' => null, 'delivery_charge_minor' => 0,
        ];
        if ($data['fulfilment_method'] === 'PICKUP') {
            return $result;
        }

        $method = DB::table('delivery_methods')->where('id', $data['delivery_method_id'])
            ->where('is_active', true)->lockForUpdate()->first();
        if ($method === null || ! hash_equals($this->quote($method, $variants), $data['delivery_quote'])
            || DB::table('delivery_method_variants')->where('delivery_method_id', $method->id)
                ->whereIn('variant_id', $variants)->lockForUpdate()->get(['variant_id'])->count() !== count($variants)) {
            return null;
        }

        return array_replace($result, [
            'delivery_address' => self::addressJson($data),
            'delivery_method_id' => (int) $method->id,
            'delivery_method_name' => $method->name,
            'delivery_charge_minor' => $this->fixedCharge($method),
        ]);
    }

    public static function addressJson(array $data): string
    {
        return json_encode(array_filter(array_map(
            fn ($field) => $data['address'][$field] ?? null,
            array_combine(self::ADDRESS_FIELDS, self::ADDRESS_FIELDS),
        ), fn ($value) => $value !== null), JSON_THROW_ON_ERROR);
    }

    private function fixedCharge(object $method): int
    {
        return (int) $method->price_minor;
    }

    private function quote(object $method, array $variants): string
    {
        sort($variants, SORT_NUMERIC);

        return hash_hmac('sha256', json_encode([
            (int) $method->id, $method->name, $method->description, $this->fixedCharge($method), $variants,
        ], JSON_THROW_ON_ERROR), config('app.key'));
    }
}
