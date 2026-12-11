<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class CheckoutPackaging
{
    public function options(array $variantIds, bool $lock = false): array
    {
        $options = [];
        foreach ($variantIds as $id) {
            $options[$id][0] = $this->option($id, 0, 'Standard packaging', 'STANDARD', 1, 0);
        }
        if ($variantIds === []) {
            return $options;
        }

        $query = DB::table('packaging_variants as v')
            ->join('packaging_options as p', 'p.id', '=', 'v.packaging_option_id')
            ->whereIn('v.variant_id', $variantIds)->where('p.is_active', true)
            ->orderBy('p.id')
            ->select('v.variant_id', 'p.id', 'p.name', 'p.kind', 'p.price_minor')
            ->selectRaw('COALESCE(v.capacity, p.capacity) AS effective_capacity');

        foreach ($query->when($lock, fn ($query) => $query->lockForUpdate())->get() as $row) {
            $variant = (int) $row->variant_id;
            $id = (int) $row->id;
            $options[$variant][$id] = $this->option(
                $variant, $id, $row->name, $row->kind, (int) $row->effective_capacity,
                $row->kind === 'STANDARD' ? 0 : (int) $row->price_minor,
            );
        }

        return $options;
    }

    private function option(int $variant, int $id, string $name, string $kind, int $capacity, int $price): array
    {
        $option = compact('id', 'name', 'kind', 'capacity', 'price');
        $signature = hash_hmac('sha256', json_encode([$variant, $option], JSON_THROW_ON_ERROR), config('app.key'));

        return $option + ['token' => $id.'.'.$signature];
    }

    public function snapshot(array $option, int $quantity): array
    {
        $boxes = intdiv($quantity + $option['capacity'] - 1, $option['capacity']);

        return [
            'packaging_option_id' => $option['id'] ?: null,
            'packaging_name' => $option['name'],
            'packaging_kind' => $option['kind'],
            'packaging_capacity' => $option['capacity'],
            'packaging_boxes' => $boxes,
            'packaging_unit_minor' => $option['price'],
            'packaging_charge_minor' => $boxes * $option['price'],
        ];
    }
}
