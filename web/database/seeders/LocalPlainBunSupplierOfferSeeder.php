<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class LocalPlainBunSupplierOfferSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('This demo seeder can only run in the local environment.');
        }

        $variantIds = DB::table('product_variants as v')
            ->join('products as p', 'p.product_id', '=', 'v.product_id')
            ->where('p.name', 'Plain Bun')
            ->where('v.weight_grams', '60.000')
            ->pluck('v.variant_id');

        if ($variantIds->count() !== 1) {
            throw new RuntimeException('Expected exactly one existing 60 g Plain Bun variant.');
        }

        DB::transaction(function () use ($variantIds): void {
            foreach ([
                ['name' => 'Demo Supplier - Plain Bun 60g - Rs 40', 'unit_cost' => '40.00'],
                ['name' => 'Demo Supplier - Plain Bun 60g - Rs 45', 'unit_cost' => '45.00'],
            ] as $demo) {
                $supplier = DB::table('suppliers')
                    ->where('name', $demo['name'])
                    ->first(['supplier_id']);

                if ($supplier === null) {
                    $supplierId = DB::table('suppliers')->insertGetId([
                        'name' => $demo['name'],
                        'contact_phone' => null,
                        'is_active' => true,
                    ], 'supplier_id');
                } else {
                    $supplierId = $supplier->supplier_id;
                    DB::table('suppliers')
                        ->where('supplier_id', $supplierId)
                        ->update(['is_active' => true]);
                }

                DB::table('supplier_offers')->updateOrInsert(
                    [
                        'supplier_id' => $supplierId,
                        'variant_id' => $variantIds->first(),
                    ],
                    [
                        'unit_cost' => $demo['unit_cost'],
                        'is_active' => true,
                        'updated_at' => now(),
                    ],
                );
            }
        });
    }
}
