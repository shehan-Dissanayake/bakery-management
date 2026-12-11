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
            ->assertViewHas('items', fn ($items) => $items->total() === 2
                && $items->getCollection()->pluck('outlet_id')->unique()->values()->all() === [$fixture['central_outlet_id']]);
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
            ->assertSee(route('walk-in.checkout', ['section' => 'tables']), false)
            ->assertSee(route('staff.inventory'), false);

        $this->get(route('staff.inventory', ['outlet_id' => $fixture['harbor_outlet_id']]))
            ->assertOk()
            ->assertSee('<h1>Central Outlet inventory</h1>', false)
            ->assertDontSee('Harbor Outlet')
            ->assertDontSee(route('owner.outlets'), false)
            ->assertViewHas('items', fn ($items) => $items->total() === 2);

        $batchRoute = ['outlet' => $fixture['central_outlet_id'], 'variant' => $fixture['sixty_gram_variant_id']];
        $this->get(route('staff.inventory.batches', $batchRoute + ['outlet_id' => $fixture['harbor_outlet_id']]))
            ->assertOk()
            ->assertViewHas('batches', fn ($batches) => $batches->count() === 3)
            ->assertSee('Adjust stock')
            ->assertDontSee('Harbor Outlet');

        $this->get(route('staff.inventory.batches', array_replace($batchRoute, ['outlet' => $fixture['harbor_outlet_id']])))
            ->assertNotFound();
        $this->get(route('owner.inventory'))->assertForbidden();

        DB::table('outlets')->where('outlet_id', $fixture['central_outlet_id'])->update(['is_active' => false]);
        $this->get(route('staff.inventory.batches', $batchRoute))->assertForbidden();
    }

    public function test_inventory_keeps_weight_variants_and_outlets_separate_and_totals_stock_per_batch(): void
    {
        $fixture = $this->inventoryFixture();

        $response = $this->actingAs($this->owner())->get(route('owner.inventory', ['q' => 'plain bun']));
        $response->assertOk()->assertSee('PLAIN-60')->assertSee('PLAIN-100')->assertDontSee('Adjust stock');
        $items = $response->viewData('items');
        $this->assertSame(3, $items->total());
        $totals = $items->getCollection()->map(fn ($item) => [
            (int) $item->outlet_id, $item->sku, (int) $item->on_hand_quantity, (int) $item->active_reserved_quantity, (int) $item->available_quantity,
        ])->all();
        $this->assertSame([
            [$fixture['central_outlet_id'], 'PLAIN-60', 19, 5, 11],
            [$fixture['central_outlet_id'], 'PLAIN-100', 6, 2, 4],
            [$fixture['harbor_outlet_id'], 'PLAIN-60', 3, 1, 2],
        ], $totals);

        $filters = ['q' => 'plain-60', 'page' => 2, 'outlet_id' => $fixture['central_outlet_id']];
        $batchResponse = $this->get(route('owner.inventory.batches', [
            'outlet' => $fixture['central_outlet_id'], 'variant' => $fixture['sixty_gram_variant_id'],
        ] + $filters))->assertOk()->assertSee(route('owner.inventory', $filters))->assertSee('Adjust stock');
        $batches = $batchResponse->viewData('batches');
        $this->assertCount(3, $batches);
        $this->assertSame(0, (int) $batches->firstWhere('batch_id', $fixture['expired_batch_id'])->available_quantity);
        $this->assertSame(7, (int) $batches->firstWhere('batch_id', $fixture['today_batch_id'])->available_quantity);
    }

    public function test_search_paginates_grouped_variants_and_retains_filters(): void
    {
        $fixture = $this->inventoryFixture();
        $productId = DB::table('products')->insertGetId(['name' => 'Roll', 'is_active' => true], 'product_id');

        for ($weight = 1; $weight <= 21; $weight++) {
            $variantId = DB::table('product_variants')->insertGetId([
                'product_id' => $productId, 'weight_grams' => $weight, 'sku' => 'ROLL-'.$weight,
            ], 'variant_id');
            $this->createBatch($fixture['central_outlet_id'], $variantId, 2, today()->toDateString());
        }

        $filters = ['q' => 'roll-', 'outlet_id' => $fixture['central_outlet_id']];
        $firstPage = $this->actingAs($this->owner())->get(route('owner.inventory', $filters))
            ->assertOk()->assertDontSee('PLAIN-60')->viewData('items');
        $this->assertSame(21, $firstPage->total());
        $this->assertCount(20, $firstPage->items());
        $this->assertSame(route('owner.inventory', $filters + ['page' => 2]), $firstPage->nextPageUrl());

        $this->get($firstPage->nextPageUrl())->assertOk()->assertSee('ROLL-21')
            ->assertViewHas('items', fn ($items) => $items->count() === 1);

        $this->get(route('owner.inventory', ['q' => 'ROLL-%']))->assertOk()->assertSee('No products match your search.');
    }

    public function test_only_active_owners_can_add_outlets_and_new_outlets_appear_in_existing_selectors(): void
    {
        $this->createSchema();
        Schema::create('users', function (Blueprint $table): void {
            $table->id('user_id');
            $table->string('email');
            $table->string('role');
            $table->foreignId('outlet_id')->nullable();
            $table->foreignId('supplier_id')->nullable();
            $table->boolean('is_active');
        });
        Schema::create('suppliers', function (Blueprint $table): void {
            $table->id('supplier_id');
            $table->string('name');
            $table->boolean('is_active');
        });
        (require database_path('migrations/2026_12_07_000000_create_dining_tables_and_bookings.php'))->up();

        $payload = ['outlet_name' => 'Market Square', 'address' => '12 Market Road'];
        $this->get(route('owner.outlets'))->assertRedirect(route('login'));
        $this->post(route('owner.outlets.store'), $payload)->assertRedirect(route('login'));

        $nonOwner = (new User)->forceFill(['role' => 'CUSTOMER', 'is_active' => true]);
        $this->actingAs($nonOwner)->get(route('owner.outlets'))->assertForbidden();
        $this->post(route('owner.outlets.store'), $payload)->assertForbidden();
        $inactiveOwner = $this->owner()->forceFill(['is_active' => false]);
        $this->actingAs($inactiveOwner)->post(route('owner.outlets.store'), $payload)->assertForbidden();
        $this->assertDatabaseCount('outlets', 0);

        $this->actingAs($this->owner())->post(route('owner.outlets.store'), [])
            ->assertSessionHasErrors(['outlet_name', 'address']);
        $this->post(route('owner.outlets.store'), ['outlet_name' => str_repeat('x', 151), 'address' => str_repeat('x', 256)])
            ->assertSessionHasErrors(['outlet_name', 'address']);
        $this->post(route('owner.outlets.store'), $payload + ['is_active' => false])
            ->assertRedirect(route('owner.outlets'))->assertSessionHas('status', 'Outlet added.');
        $this->assertDatabaseHas('outlets', $payload + ['is_active' => true]);
        $outletId = DB::table('outlets')->value('outlet_id');

        $this->get(route('owner.outlets'))->assertOk()->assertSee('Market Square')->assertSee('12 Market Road')->assertSee('Active');
        foreach (['owner.users', 'owner.replenishment', 'owner.dining-tables'] as $route) {
            $this->get(route($route))->assertOk()
                ->assertViewHas('outlets', fn ($outlets) => $outlets->contains('outlet_id', $outletId));
        }

        $this->get(route('owner.inventory', ['outlet_id' => $outletId]))
            ->assertOk()->assertSee('Market Square')->assertSee('No inventory batches found.');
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

    public function test_owner_can_edit_deactivate_reactivate_and_delete_an_unused_outlet(): void
    {
        $this->lifecycleFixture();
        $outlet = $this->createOutlet('New outlet');
        $update = route('owner.outlets.update', $outlet);
        $status = route('owner.outlets.status', $outlet);
        $delete = route('owner.outlets.destroy', $outlet);
        $staff = (new User)->forceFill(['role' => 'OUTLET_STAFF', 'outlet_id' => $outlet, 'is_active' => true]);
        $details = ['outlet_name' => 'Renamed outlet', 'address' => '25 Market Road'];

        $this->patch($status, ['is_active' => false])->assertRedirect(route('login'));
        $this->actingAs($staff)->patch($update, $details)->assertForbidden();
        $this->patch($status, ['is_active' => false])->assertForbidden();
        $this->delete($delete, ['confirm_delete' => 1])->assertForbidden();

        $manage = route('owner.outlets.show', $outlet);
        $this->get($manage)->assertForbidden();
        $this->actingAs($this->owner())->get(route('owner.outlets', ['q' => 'new outlet', 'status' => 'active']))
            ->assertOk()->assertSee($manage, false)->assertDontSee('Save details');
        $this->get($manage)->assertOk()->assertSee('Edit outlet details')->assertSee('Permanent deletion');
        $this->patch($update, $details)->assertRedirect($manage);
        $this->assertDatabaseHas('outlets', ['outlet_id' => $outlet] + $details);
        $this->patch($status, ['is_active' => false])->assertSessionHas('status', 'Outlet deactivated.');
        $this->assertDatabaseHas('outlets', ['outlet_id' => $outlet, 'is_active' => false]);
        $this->actingAs($staff)->get(route('walk-in.checkout'))->assertForbidden();
        $this->get(route('staff.inventory'))->assertForbidden();
        $this->get(route('dine-in.bookings'))->assertForbidden();

        $this->actingAs($this->owner())->patch($status, ['is_active' => true])->assertSessionHas('status', 'Outlet reactivated.');
        $this->actingAs($staff)->get(route('staff.inventory'))->assertOk();
        $this->actingAs($this->owner())->delete($delete)->assertSessionHasErrors('confirm_delete');
        $this->delete($delete, ['confirm_delete' => 1])->assertSessionHas('status', 'Outlet permanently deleted.');
        $this->assertDatabaseMissing('outlets', ['outlet_id' => $outlet]);
    }

    public function test_outlet_deactivation_reports_operational_blockers_and_preserves_history(): void
    {
        $fixture = $this->lifecycleFixture();
        $outlet = $fixture['central_outlet_id'];
        DB::table('customer_orders')->insert([
            'order_reference' => 'TEST-OPEN', 'status' => 'CONFIRMED', 'submitted_at' => now(),
            'fulfilling_outlet_id' => $outlet,
        ]);
        $pending = DB::table('purchases')->insertGetId([
            'receiving_outlet_id' => $outlet, 'supplier_id' => 1, 'recorded_by' => 1, 'purchased_at' => now(),
        ], 'purchase_id');
        DB::table('purchase_lines')->insert([
            'purchase_id' => $pending, 'offer_id' => 1, 'quantity_ordered' => 1, 'agreed_unit_cost' => 40,
        ]);
        $table = DB::table('dining_tables')->insertGetId([
            'outlet_id' => $outlet, 'table_label' => 'A1', 'seating_capacity' => 4, 'is_active' => true,
        ], 'dining_table_id');
        foreach (['SEATED', 'WAITING'] as $status) {
            DB::table('dine_in_bookings')->insert([
                'outlet_id' => $outlet, 'dining_table_id' => $status === 'SEATED' ? $table : null,
                'party_name' => 'Fixture visit', 'party_size' => 2, 'status' => $status, 'created_by' => 1,
            ]);
        }

        $url = route('owner.outlets.status', $outlet);
        $this->actingAs($this->owner())->patch($url, ['is_active' => false])->assertSessionHasErrors('is_active');
        $this->assertSame([
            'Resolve outstanding customer orders.',
            'Release or fulfill active stock reservations.',
            'Complete the visits at occupied tables.',
            'Resolve customers on the waiting list.',
            'Resolve pending supplier receipts.',
            'Clear remaining inventory, including expired stock.',
        ], session('errors')->get('is_active'));
        $this->assertDatabaseHas('outlets', ['outlet_id' => $outlet, 'is_active' => true]);

        DB::table('dine_in_bookings')->where('status', 'SEATED')->update(['status' => 'COMPLETED']);
        DB::table('dine_in_bookings')->where('status', 'WAITING')->update(['status' => 'CANCELLED']);
        DB::table('customer_orders')->update(['status' => 'FULFILLED']);
        DB::table('stock_reservations')->update(['status' => 'RELEASED']);
        DB::table('stock_batches')->update(['quantity_remaining' => 0]);
        DB::table('purchase_lines')->where('purchase_id', $pending)->delete();
        $this->patch($url, ['is_active' => false])->assertSessionHas('status', 'Outlet deactivated.');
        $this->delete(route('owner.outlets.destroy', $outlet), ['confirm_delete' => 1])->assertSessionHasErrors('confirm_delete');
        $this->assertDatabaseHas('customer_orders', ['order_reference' => 'TEST-OPEN', 'fulfilling_outlet_id' => $outlet]);
    }

    private function lifecycleFixture(): array
    {
        $fixture = $this->inventoryFixture();
        Schema::table('customer_orders', fn (Blueprint $table) => $table->unsignedBigInteger('fulfilling_outlet_id')->nullable());
        Schema::create('users', function (Blueprint $table): void {
            $table->id('user_id');
            $table->unsignedBigInteger('outlet_id')->nullable();
        });
        DB::table('users')->insert(['user_id' => 1]);
        foreach (['pos_item_mappings', 'pos_sale_imports', 'pos_sales'] as $name) {
            Schema::create($name, fn (Blueprint $table) => $table->unsignedBigInteger('outlet_id'));
        }
        (require database_path('migrations/2026_12_07_000000_create_dining_tables_and_bookings.php'))->up();
        (require database_path('migrations/2026_12_09_000001_create_stock_adjustments.php'))->up();

        (require database_path('migrations/2026_12_11_000001_create_supplier_allocations.php'))->up();

        return $fixture;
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
