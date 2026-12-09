<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class OwnerInventoryTest extends TestCase
{
    public function test_inventory_is_limited_to_active_business_owners_and_linked_from_orders(): void
    {
        $this->createSchema();

        $this->get(route('owner.inventory'))
            ->assertRedirect(route('login'));

        $wrongRole = new User;
        $wrongRole->forceFill(['role' => 'STAFF', 'is_active' => true]);
        $this->actingAs($wrongRole)
            ->get(route('owner.inventory'))
            ->assertForbidden();

        $inactiveOwner = new User;
        $inactiveOwner->forceFill(['role' => 'BUSINESS_OWNER', 'is_active' => false]);
        $this->actingAs($inactiveOwner)
            ->get(route('owner.inventory'))
            ->assertForbidden();

        $this->actingAs($this->owner())
            ->get(route('owner.inventory'))
            ->assertOk()
            ->assertSee('No inventory batches found.');

        $this->get(route('owner.orders'))
            ->assertOk()
            ->assertSee(route('owner.inventory'), false);
    }

    public function test_inventory_filter_limits_batches_to_the_selected_outlet(): void
    {
        $fixture = $this->inventoryFixture();

        $this->actingAs($this->owner())
            ->get(route('owner.inventory', ['outlet_id' => $fixture['central_outlet_id']]))
            ->assertOk()
            ->assertSee('<h2>Central Outlet</h2>', false)
            ->assertDontSee('<h2>Harbor Outlet</h2>', false)
            ->assertViewHas('inventoryByOutlet', function ($inventoryByOutlet) use ($fixture) {
                $this->assertSame([$fixture['central_outlet_id']], $inventoryByOutlet->keys()->map(fn ($id) => (int) $id)->all());

                return true;
            });
    }

    public function test_staff_dashboard_and_inventory_use_only_the_signed_in_outlets_assignment(): void
    {
        $fixture = $this->inventoryFixture();
        $staff = new User;
        $staff->forceFill([
            'user_id' => 20,
            'role' => 'OUTLET_STAFF',
            'supplier_id' => null,
            'outlet_id' => $fixture['central_outlet_id'],
            'is_active' => true,
        ]);

        $this->actingAs($staff)
            ->get(route('staff.dashboard'))
            ->assertOk()
            ->assertSee('Central Outlet staff dashboard')
            ->assertSee(route('dine-in.bookings'), false)
            ->assertSee(route('staff.inventory'), false);

        $this->get(route('staff.inventory', ['outlet_id' => $fixture['harbor_outlet_id']]))
            ->assertOk()
            ->assertSee('<h1>Central Outlet inventory</h1>', false)
            ->assertDontSee('Harbor Outlet')
            ->assertViewHas('inventoryByOutlet', function ($inventoryByOutlet) use ($fixture) {
                $this->assertSame(
                    [$fixture['central_outlet_id']],
                    $inventoryByOutlet->keys()->map(fn ($id) => (int) $id)->all(),
                );

                return true;
            });

        $this->get(route('owner.inventory'))->assertForbidden();
    }

    public function test_inventory_keeps_weight_variants_separate_and_totals_stock_per_batch(): void
    {
        $fixture = $this->inventoryFixture();

        $this->actingAs($this->owner())
            ->get(route('owner.inventory'))
            ->assertOk()
            ->assertSee('<h3>Plain Bun — 60.000 g</h3>', false)
            ->assertSee('<h3>Plain Bun — 100.000 g</h3>', false)
            ->assertViewHas('inventoryByOutlet', function ($inventoryByOutlet) use ($fixture) {
                $centralInventory = $inventoryByOutlet->get($fixture['central_outlet_id']);
                $sixtyGramVariant = $centralInventory->variants->get($fixture['sixty_gram_variant_id']);
                $hundredGramVariant = $centralInventory->variants->get($fixture['hundred_gram_variant_id']);

                $this->assertSame(19, $sixtyGramVariant->on_hand_quantity);
                $this->assertSame(5, $sixtyGramVariant->active_reserved_quantity);
                $this->assertSame(11, $sixtyGramVariant->available_quantity);
                $this->assertSame(6, $hundredGramVariant->on_hand_quantity);
                $this->assertSame(2, $hundredGramVariant->active_reserved_quantity);
                $this->assertSame(4, $hundredGramVariant->available_quantity);

                $expiredBatch = $sixtyGramVariant->batches
                    ->firstWhere('batch_id', $fixture['expired_batch_id']);
                $todayBatch = $sixtyGramVariant->batches
                    ->firstWhere('batch_id', $fixture['today_batch_id']);

                $this->assertSame(4, (int) $expiredBatch->on_hand_quantity);
                $this->assertSame(1, (int) $expiredBatch->active_reserved_quantity);
                $this->assertSame(0, (int) $expiredBatch->available_quantity);
                $this->assertSame(7, (int) $todayBatch->available_quantity);

                return true;
            });
    }

    public function test_adjustments_are_scoped_audited_and_protect_reserved_stock(): void
    {
        $this->withoutVite();
        $fixture = $this->inventoryFixture();
        Schema::create('users', function (Blueprint $table) {
            $table->id('user_id');
            $table->string('email');
        });
        (require database_path('migrations/2026_12_09_000001_create_stock_adjustments.php'))->up();

        $staff = new User;
        $staff->forceFill([
            'user_id' => 20,
            'role' => 'OUTLET_STAFF',
            'outlet_id' => $fixture['central_outlet_id'],
            'is_active' => true,
        ]);
        DB::table('users')->insert([
            ['user_id' => 1, 'email' => 'owner@example.test'],
            ['user_id' => 20, 'email' => 'staff@example.test'],
        ]);

        $batch = $fixture['today_batch_id'];
        $page = route('inventory.adjustment.show', $batch);
        $save = route('inventory.adjustment.store', $batch);
        $adjustment = ['quantity_change' => -2, 'reason' => 'Damaged buns', 'request_key' => (string) Str::uuid()];

        $this->get($page)->assertRedirect(route('login'));
        $this->actingAs($staff)->get($page)->assertOk();
        $otherBatch = DB::table('stock_batches')->max('batch_id');
        $this->get(route('inventory.adjustment.show', $otherBatch))->assertNotFound();
        $this->post(route('inventory.adjustment.store', $otherBatch), $adjustment)->assertNotFound();
        $this->post($save, $adjustment)->assertRedirect($page);
        $this->post($save, $adjustment)->assertRedirect($page);

        $this->assertDatabaseCount('stock_adjustments', 1);
        $this->assertDatabaseHas('stock_adjustments', [
            'batch_id' => $batch,
            'outlet_id' => $fixture['central_outlet_id'],
            'performed_by' => 20,
            'quantity_before' => 10,
            'quantity_after' => 8,
            'quantity_change' => -2,
            'reason' => 'Damaged buns',
        ]);
        $this->get($page)->assertSee('Damaged buns');

        $this->from($page)->post($save, [
            ...$adjustment,
            'quantity_change' => -6,
            'request_key' => (string) Str::uuid(),
        ])->assertSessionHasErrors('quantity_change');
        $this->assertDatabaseCount('stock_adjustments', 1);
        $this->assertDatabaseHas('stock_batches', ['batch_id' => $batch, 'quantity_remaining' => 8]);

        $this->actingAs($this->owner())->post($save, [
            'quantity_change' => 1,
            'reason' => 'Stock count correction',
            'request_key' => (string) Str::uuid(),
        ])->assertRedirect($page);
        $this->assertDatabaseHas('stock_batches', ['batch_id' => $batch, 'quantity_remaining' => 9]);
        $this->assertDatabaseHas('stock_reservations', ['batch_id' => $batch, 'status' => 'ACTIVE', 'quantity_reserved' => 3]);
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

    private function inventoryFixture(): array
    {
        $this->createSchema();
        $centralOutletId = $this->createOutlet('Central Outlet');
        $harborOutletId = $this->createOutlet('Harbor Outlet');
        $productId = DB::table('products')->insertGetId([
            'name' => 'Plain Bun',
            'is_active' => true,
        ], 'product_id');
        $sixtyGramVariantId = DB::table('product_variants')->insertGetId([
            'product_id' => $productId,
            'weight_grams' => '60.000',
            'sku' => 'PLAIN-60',
        ], 'variant_id');
        $hundredGramVariantId = DB::table('product_variants')->insertGetId([
            'product_id' => $productId,
            'weight_grams' => '100.000',
            'sku' => 'PLAIN-100',
        ], 'variant_id');

        $expiredBatchId = $this->createBatch($centralOutletId, $sixtyGramVariantId, 4, today()->subDay()->toDateString());
        $todayBatchId = $this->createBatch($centralOutletId, $sixtyGramVariantId, 10, today()->toDateString());
        DB::table('stock_batches')
            ->where('batch_id', $todayBatchId)
            ->update(['quantity_received' => 14]);
        $futureBatchId = $this->createBatch($centralOutletId, $sixtyGramVariantId, 5, today()->addDays(5)->toDateString());
        $hundredGramBatchId = $this->createBatch($centralOutletId, $hundredGramVariantId, 6, today()->toDateString());
        $harborBatchId = $this->createBatch($harborOutletId, $sixtyGramVariantId, 3, today()->addDays(3)->toDateString());

        $this->createReservation($expiredBatchId, 1, 'ACTIVE');
        $this->createReservation($todayBatchId, 3, 'ACTIVE');
        $this->createReservation($todayBatchId, 2, 'RELEASED');
        $this->createReservation($todayBatchId, 4, 'FULFILLED');
        $this->createReservation($futureBatchId, 1, 'ACTIVE');
        $this->createReservation($hundredGramBatchId, 2, 'ACTIVE');
        $this->createReservation($harborBatchId, 1, 'ACTIVE');

        return [
            'central_outlet_id' => $centralOutletId,
            'expired_batch_id' => $expiredBatchId,
            'harbor_outlet_id' => $harborOutletId,
            'hundred_gram_variant_id' => $hundredGramVariantId,
            'sixty_gram_variant_id' => $sixtyGramVariantId,
            'today_batch_id' => $todayBatchId,
        ];
    }

    private function createOutlet(string $name): int
    {
        return DB::table('outlets')->insertGetId([
            'outlet_name' => $name,
            'address' => 'Local inventory test address',
            'is_active' => true,
        ], 'outlet_id');
    }

    private function createBatch(int $outletId, int $variantId, int $quantity, string $expiryDate): int
    {
        $offerId = DB::table('supplier_offers')->insertGetId([
            'supplier_id' => 1,
            'variant_id' => $variantId,
            'unit_cost' => '40.00',
            'is_active' => true,
        ], 'offer_id');
        $purchaseId = DB::table('purchases')->insertGetId([
            'supplier_id' => 1,
            'receiving_outlet_id' => $outletId,
            'recorded_by' => 1,
            'purchased_at' => now(),
        ], 'purchase_id');
        $purchaseLineId = DB::table('purchase_lines')->insertGetId([
            'purchase_id' => $purchaseId,
            'offer_id' => $offerId,
            'quantity_ordered' => $quantity,
            'agreed_unit_cost' => '40.00',
            'order_line_id' => null,
        ], 'purchase_line_id');

        return DB::table('stock_batches')->insertGetId([
            'purchase_line_id' => $purchaseLineId,
            'quantity_received' => $quantity,
            'quantity_remaining' => $quantity,
            'expiry_date' => $expiryDate,
            'received_at' => now(),
        ], 'batch_id');
    }

    private function createReservation(int $batchId, int $quantity, string $status): void
    {
        DB::table('stock_reservations')->insert([
            'order_line_id' => 1,
            'batch_id' => $batchId,
            'quantity_reserved' => $quantity,
            'status' => $status,
            'reserved_at' => now(),
            'closed_at' => $status === 'ACTIVE' ? null : now(),
        ]);
    }

    private function createSchema(): void
    {
        Schema::create('customer_orders', function (Blueprint $table) {
            $table->bigIncrements('order_id');
            $table->string('order_reference');
            $table->string('status');
            $table->dateTime('submitted_at');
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
