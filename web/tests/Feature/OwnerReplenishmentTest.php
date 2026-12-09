<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OwnerReplenishmentTest extends TestCase
{
    public function test_replenishment_pages_and_writes_are_limited_to_active_business_owners(): void
    {
        $this->createSchema();
        $purchaseUrl = route('owner.replenishment.store');
        $receiveUrl = route('owner.replenishment.receive', ['purchase_line_id' => 1]);
        $purchasePayload = [
            'outlet_id' => 1,
            'variant_id' => 1,
            'offer_id' => 1,
            'displayed_unit_cost' => '40.00',
            'quantity' => 3,
        ];

        $this->get(route('owner.replenishment'))
            ->assertRedirect(route('login'));
        $this->post($purchaseUrl, $purchasePayload)
            ->assertRedirect(route('login'));
        $this->post($receiveUrl, ['expiry_date' => today()->addDays(30)->toDateString()])
            ->assertRedirect(route('login'));

        foreach ([
            ['role' => 'STAFF', 'is_active' => true],
            ['role' => 'BUSINESS_OWNER', 'is_active' => false],
        ] as $attributes) {
            $user = new User;
            $user->forceFill($attributes);

            $this->actingAs($user)
                ->get(route('owner.replenishment'))
                ->assertForbidden();
            $this->post($purchaseUrl, $purchasePayload)->assertForbidden();
            $this->post($receiveUrl, ['expiry_date' => today()->addDays(30)->toDateString()])
                ->assertForbidden();
        }

        $this->assertSame(0, DB::table('purchases')->count());
    }

    public function test_owner_records_lowest_cost_replenishment_and_receives_full_quantity_once(): void
    {
        $fixture = $this->fixture();
        $this->actingAs($this->owner());

        $this->get(route('owner.inventory'))
            ->assertOk()
            ->assertSee(route('owner.replenishment'), false);

        $this->get(route('owner.replenishment'))
            ->assertOk()
            ->assertSee('name="purchase_selection"', false)
            ->assertSee('Plain Bun')
            ->assertSee('Lowest Active Supplier')
            ->assertDontSee('Higher Cost Supplier')
            ->assertDontSee('Inactive Supplier');

        $this->from(route('owner.replenishment'))
            ->post(route('owner.replenishment.store'), [
                'outlet_id' => $fixture['outlet_id'],
                'variant_id' => $fixture['variant_id'],
                'offer_id' => $fixture['higher_offer_id'],
                'displayed_unit_cost' => '45.00',
                'quantity' => 7,
            ])
            ->assertSessionHasErrors('offer_id');

        $this->assertSame(0, DB::table('purchases')->count());

        $this->from(route('owner.replenishment'))
            ->post(route('owner.replenishment.store'), [
                'outlet_id' => $fixture['outlet_id'],
                'purchase_selection' => $fixture['variant_id'].':'.$fixture['lowest_offer_id'].':40.00',
                'quantity' => 7,
            ])
            ->assertRedirect(route('owner.replenishment'))
            ->assertSessionHas('status', 'Outlet replenishment purchase recorded.');

        $purchase = DB::table('purchases')->first();
        $purchaseLine = DB::table('purchase_lines')->first();

        $this->assertSame($fixture['outlet_id'], (int) $purchase->receiving_outlet_id);
        $this->assertSame($fixture['lowest_supplier_id'], (int) $purchase->supplier_id);
        $this->assertSame($fixture['lowest_offer_id'], (int) $purchaseLine->offer_id);
        $this->assertSame(7, (int) $purchaseLine->quantity_ordered);
        $this->assertSame(4000, (int) round((float) $purchaseLine->agreed_unit_cost * 100));
        $this->assertNull($purchaseLine->order_line_id);
        $this->assertSame(0, DB::table('stock_batches')->count());

        $expiryDate = today()->addDays(30)->toDateString();
        $receiveUrl = route('owner.replenishment.receive', [
            'purchase_line_id' => $purchaseLine->purchase_line_id,
        ]);
        $this->from(route('owner.replenishment'))
            ->post($receiveUrl, ['expiry_date' => $expiryDate])
            ->assertRedirect(route('owner.replenishment'))
            ->assertSessionHas('status', 'Replenishment stock received.');

        $batch = DB::table('stock_batches')->first();
        $movement = DB::table('stock_movements')->first();
        $this->assertSame($purchaseLine->purchase_line_id, (int) $batch->purchase_line_id);
        $this->assertSame(7, (int) $batch->quantity_received);
        $this->assertSame(7, (int) $batch->quantity_remaining);
        $this->assertSame($expiryDate, $batch->expiry_date);
        $this->assertSame('RECEIPT', $movement->movement_type);
        $this->assertSame(7, (int) $movement->quantity_change);
        $this->assertSame(1, (int) $movement->performed_by);

        $this->post($receiveUrl, ['expiry_date' => $expiryDate])
            ->assertSessionHasErrors('receipt');
        $this->assertSame(1, DB::table('stock_batches')->count());
        $this->assertSame(1, DB::table('stock_movements')->where('movement_type', 'RECEIPT')->count());
    }

    public function test_website_order_confirmation_can_reserve_the_replenishment_batch(): void
    {
        $fixture = $this->fixture();
        $orderId = DB::table('customer_orders')->insertGetId([
            'order_reference' => 'ORD-REPLENISHMENT-CONFIRM',
            'status' => 'SUBMITTED',
            'submitted_at' => now(),
            'customer_name' => 'Demo Customer',
            'customer_phone' => '+94770000000',
        ], 'order_id');
        $orderLineId = DB::table('customer_order_lines')->insertGetId([
            'order_id' => $orderId,
            'variant_id' => $fixture['variant_id'],
            'quantity_ordered' => 4,
            'selling_unit_price' => '60.00',
        ], 'order_line_id');
        $this->actingAs($this->owner());

        $this->post(route('owner.replenishment.store'), [
            'outlet_id' => $fixture['outlet_id'],
            'variant_id' => $fixture['variant_id'],
            'offer_id' => $fixture['lowest_offer_id'],
            'displayed_unit_cost' => '40.00',
            'quantity' => 6,
        ])->assertSessionHas('status');
        $purchaseLineId = DB::table('purchase_lines')->value('purchase_line_id');
        $this->post(route('owner.replenishment.receive', ['purchase_line_id' => $purchaseLineId]), [
            'expiry_date' => today()->addDays(30)->toDateString(),
        ])->assertSessionHas('status');
        $batchId = DB::table('stock_batches')->value('batch_id');

        $this->post(route('owner.orders.confirm', ['order_reference' => 'ORD-REPLENISHMENT-CONFIRM']), [
            'outlet_id' => $fixture['outlet_id'],
        ])->assertSessionHas('status', 'Order confirmed and stock reserved.');

        $reservation = DB::table('stock_reservations')
            ->where('order_line_id', $orderLineId)
            ->first();
        $this->assertSame($batchId, (int) $reservation->batch_id);
        $this->assertSame(4, (int) $reservation->quantity_reserved);
        $this->assertSame(6, (int) DB::table('stock_batches')->where('batch_id', $batchId)->value('quantity_remaining'));
        $this->assertSame('CONFIRMED', DB::table('customer_orders')->where('order_id', $orderId)->value('status'));
        $this->assertNull(DB::table('purchase_lines')->value('order_line_id'));
    }

    private function owner(): User
    {
        $user = new User;
        $user->forceFill([
            'user_id' => 1,
            'role' => 'BUSINESS_OWNER',
            'is_active' => true,
        ]);

        return $user;
    }

    private function fixture(): array
    {
        $this->createSchema();
        $outletId = DB::table('outlets')->insertGetId([
            'outlet_name' => 'Main Outlet',
            'address' => 'Local demo address',
            'is_active' => true,
        ], 'outlet_id');
        $productId = DB::table('products')->insertGetId([
            'name' => 'Plain Bun',
            'is_active' => true,
        ], 'product_id');
        $variantId = DB::table('product_variants')->insertGetId([
            'product_id' => $productId,
            'weight_grams' => '60.000',
            'sku' => 'PLAIN-60',
        ], 'variant_id');
        $lowestSupplierId = DB::table('suppliers')->insertGetId([
            'name' => 'Lowest Active Supplier',
            'is_active' => true,
        ], 'supplier_id');
        $lowestOfferId = DB::table('supplier_offers')->insertGetId([
            'supplier_id' => $lowestSupplierId,
            'variant_id' => $variantId,
            'unit_cost' => '40.00',
            'is_active' => true,
        ], 'offer_id');
        $higherSupplierId = DB::table('suppliers')->insertGetId([
            'name' => 'Higher Cost Supplier',
            'is_active' => true,
        ], 'supplier_id');
        $higherOfferId = DB::table('supplier_offers')->insertGetId([
            'supplier_id' => $higherSupplierId,
            'variant_id' => $variantId,
            'unit_cost' => '45.00',
            'is_active' => true,
        ], 'offer_id');
        $inactiveSupplierId = DB::table('suppliers')->insertGetId([
            'name' => 'Inactive Supplier',
            'is_active' => false,
        ], 'supplier_id');
        DB::table('supplier_offers')->insert([
            'supplier_id' => $inactiveSupplierId,
            'variant_id' => $variantId,
            'unit_cost' => '1.00',
            'is_active' => true,
        ]);

        return [
            'higher_offer_id' => $higherOfferId,
            'lowest_offer_id' => $lowestOfferId,
            'lowest_supplier_id' => $lowestSupplierId,
            'outlet_id' => $outletId,
            'variant_id' => $variantId,
        ];
    }

    private function createSchema(): void
    {
        Schema::create('customer_orders', function (Blueprint $table) {
            $table->bigIncrements('order_id');
            $table->string('order_reference')->unique();
            $table->string('status');
            $table->dateTime('submitted_at');
            $table->string('customer_name');
            $table->string('customer_phone');
            $table->unsignedBigInteger('fulfilling_outlet_id')->nullable();
        });

        Schema::create('customer_order_lines', function (Blueprint $table) {
            $table->bigIncrements('order_line_id');
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('variant_id');
            $table->unsignedInteger('quantity_ordered');
            $table->decimal('selling_unit_price', 12, 2);
        });

        Schema::create('outlets', function (Blueprint $table) {
            $table->bigIncrements('outlet_id');
            $table->string('outlet_name');
            $table->string('address');
            $table->boolean('is_active');
        });

        Schema::create('products', function (Blueprint $table) {
            $table->bigIncrements('product_id');
            $table->string('name');
            $table->boolean('is_active');
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->bigIncrements('variant_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('weight_grams', 10, 3);
            $table->string('sku');
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->bigIncrements('supplier_id');
            $table->string('name');
            $table->boolean('is_active');
        });

        Schema::create('supplier_offers', function (Blueprint $table) {
            $table->bigIncrements('offer_id');
            $table->unsignedBigInteger('supplier_id');
            $table->unsignedBigInteger('variant_id');
            $table->decimal('unit_cost', 12, 2);
            $table->boolean('is_active');
        });

        Schema::create('purchases', function (Blueprint $table) {
            $table->bigIncrements('purchase_id');
            $table->unsignedBigInteger('supplier_id');
            $table->unsignedBigInteger('receiving_outlet_id')->nullable();
            $table->unsignedBigInteger('recorded_by');
            $table->dateTime('purchased_at');
        });

        Schema::create('purchase_lines', function (Blueprint $table) {
            $table->bigIncrements('purchase_line_id');
            $table->unsignedBigInteger('purchase_id');
            $table->unsignedBigInteger('offer_id');
            $table->unsignedInteger('quantity_ordered');
            $table->decimal('agreed_unit_cost', 12, 2);
            $table->unsignedBigInteger('order_line_id')->nullable();
        });

        Schema::create('stock_batches', function (Blueprint $table) {
            $table->bigIncrements('batch_id');
            $table->unsignedBigInteger('purchase_line_id');
            $table->unsignedInteger('quantity_received');
            $table->unsignedInteger('quantity_remaining');
            $table->date('expiry_date');
            $table->dateTime('received_at');
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->bigIncrements('movement_id');
            $table->unsignedBigInteger('batch_id');
            $table->string('movement_type');
            $table->bigInteger('quantity_change');
            $table->dateTime('occurred_at');
            $table->unsignedBigInteger('performed_by')->nullable();
            $table->unsignedBigInteger('sale_line_id')->nullable();
            $table->string('reason')->nullable();
            $table->unsignedBigInteger('reservation_id')->nullable();
        });

        Schema::create('stock_reservations', function (Blueprint $table) {
            $table->bigIncrements('reservation_id');
            $table->unsignedBigInteger('order_line_id');
            $table->unsignedBigInteger('batch_id');
            $table->unsignedInteger('quantity_reserved');
            $table->string('status');
            $table->dateTime('reserved_at');
            $table->dateTime('closed_at')->nullable();
        });
    }
}
