<?php

namespace App\Services;

use App\Support\PriceAmount;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class SupplierOfferPricing
{
    public function save(int $supplier, int $variant, string $price, ?int $actor, string $source = 'SUPPLIER_OFFER'): void
    {
        DB::transaction(function () use ($supplier, $variant, $price, $actor, $source): void {
            // Serialize first-time inserts as well as changes to an existing offer.
            DB::table('suppliers')->where('supplier_id', $supplier)->lockForUpdate()->first();
            $query = DB::table('supplier_offers')->where('supplier_id', $supplier)->where('variant_id', $variant);
            $offer = (clone $query)->lockForUpdate()->first();
            $now = now()->format('Y-m-d H:i:s.u');
            $cost = PriceAmount::decimal(PriceAmount::minor($price));

            if ($offer && PriceAmount::minor((string) $offer->unit_cost) === PriceAmount::minor($cost)) {
                if (! $offer->is_active) {
                    $query->update(['is_active' => true, 'updated_at' => $now]);
                }

                return;
            }

            if ($offer) {
                $offerId = $offer->offer_id;
                $query->update(['unit_cost' => $cost, 'is_active' => true, 'updated_at' => $now]);
            } else {
                $offerId = DB::table('supplier_offers')->insertGetId([
                    'supplier_id' => $supplier, 'variant_id' => $variant, 'is_active' => true,
                    'unit_cost' => $cost, 'updated_at' => $now,
                ], 'offer_id');
            }

            $latest = DB::table('supplier_offer_prices')->where('offer_id', $offerId)->orderByDesc('effective_from')
                ->lockForUpdate()->first(['effective_from']);
            $effective = $latest && strcmp($latest->effective_from, $now) >= 0
                ? Carbon::parse($latest->effective_from)->addMicrosecond()->format('Y-m-d H:i:s.u')
                : $now;

            DB::table('supplier_offer_prices')->insert([
                'offer_id' => $offerId, 'unit_cost' => $cost, 'effective_from' => $effective,
                'recorded_at' => $now, 'recorded_by' => $actor, 'source' => $source,
            ]);
        }, 3);
    }
}
