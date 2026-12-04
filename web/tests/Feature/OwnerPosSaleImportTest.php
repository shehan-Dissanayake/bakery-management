<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OwnerPosSaleImportTest extends TestCase
{
    public function test_owner_imports_walk_in_sale_and_deducts_unreserved_stock(): void
    {
        $fixture = $this->saleFixture();
        $this->actingAs($this->owner());
        $payload = $this->salePayload($fixture);

        $this->get(route('owner.pos-sales-import.create'))
            ->assertOk()
            ->assertSee('Local POS walk-in sale import')
            ->assertSee('POS transaction reference')
            ->assertSee('Add item line');

        $this->post(route('owner.pos-sales-import.store'), $payload)
            ->assertRedirect(route('owner.pos-sales-import.create'))
            ->assertSessionHas('status', 'POS sale imported successfully.');

        $sale = DB::table('pos_sales')->first();
        $saleLine = DB::table('pos_sale_lines')->first();
        $import = DB::table('pos_sale_imports')->first();
        $movement = DB::table('stock_movements')->first();

        $this->assertNotNull($sale);
        $this->assertSame($fixture['outlet_id'], (int) $sale->outlet_id);
        $this->assertSame('WALKIN-1001', $sale->pos_transaction_ref);
        $this->assertNull($sale->order_id);
        $this->assertSame($fixture['variant_id'], (int) $saleLine->variant_id);
        $this->assertSame(2, (int) $saleLine->quantity_sold);
        $this->assertEquals(60.00, (float) $saleLine->actual_unit_price);
        $this->assertSame('PROCESSED', $import->processing_status);
        $this->assertSame((int) $sale->sale_id, (int) $import->sale_id);
        $this->assertSame($fixture['outlet_id'], (int) $import->outlet_id);
        $this->assertSame(3, (int) DB::table('stock_batches')->value('quantity_remaining'));
        $this->assertSame('SALE', $movement->movement_type);
        $this->assertSame(-2, (int) $movement->quantity_change);
        $this->assertSame((int) $saleLine->sale_line_id, (int) $movement->sale_line_id);
        $this->assertSame($fixture['batch_id'], (int) $movement->batch_id);
        $this->assertNull($movement->performed_by);
        $this->assertSame(0, DB::table('stock_reservations')->where('status', 'ACTIVE')->count());

        $this->get(route('owner.pos-sales-import.create'))
            ->assertOk()
            ->assertSee('value="WALKIN-1001"', false)
            ->assertSee('value="PLAIN-BUN-60G"', false)
            ->assertSee('value="2"', false)
            ->assertSee('value="60.00"', false);
    }

    public function test_sale_allocates_earliest_expiry_batches_first_and_breaks_ties_by_batch_id(): void
    {
        $fixture = $this->saleFixture();
        $earlyExpiry = today()->addDays(5)->toDateString();
        $firstEarlyBatchId = $this->addStockBatch($fixture, 1, $earlyExpiry);
        $secondEarlyBatchId = $this->addStockBatch($fixture, 1, $earlyExpiry);
        $this->actingAs($this->owner());

        $this->post(route('owner.pos-sales-import.store'), $this->salePayload($fixture))
            ->assertSessionHas('status', 'POS sale imported successfully.');

        $movements = DB::table('stock_movements')
            ->where('movement_type', 'SALE')
            ->orderBy('movement_id')
            ->get();

        $this->assertSame([$firstEarlyBatchId, $secondEarlyBatchId], $movements->pluck('batch_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame(5, (int) DB::table('stock_batches')->where('batch_id', $fixture['batch_id'])->value('quantity_remaining'));
        $this->assertSame(0, (int) DB::table('stock_batches')->where('batch_id', $firstEarlyBatchId)->value('quantity_remaining'));
        $this->assertSame(0, (int) DB::table('stock_batches')->where('batch_id', $secondEarlyBatchId)->value('quantity_remaining'));
    }

    public function test_identical_retry_reports_already_processed_without_another_deduction(): void
    {
        $fixture = $this->saleFixture();
        $this->actingAs($this->owner());
        $payload = $this->salePayload($fixture);

        $this->post(route('owner.pos-sales-import.store'), $payload)->assertSessionHas('status');
        $this->post(route('owner.pos-sales-import.store'), $payload)
            ->assertRedirect(route('owner.pos-sales-import.create'))
            ->assertSessionHas('status', 'This POS sale was already processed.');

        $this->assertSame(1, DB::table('pos_sales')->count());
        $this->assertSame(1, DB::table('pos_sale_lines')->count());
        $this->assertSame(1, DB::table('pos_sale_imports')->count());
        $this->assertSame(1, DB::table('stock_movements')->count());
        $this->assertSame(3, (int) DB::table('stock_batches')->value('quantity_remaining'));
    }

    public function test_reusing_transaction_reference_with_different_details_is_a_conflict(): void
    {
        $fixture = $this->saleFixture();
        $this->actingAs($this->owner());
        $payload = $this->salePayload($fixture);
        $this->post(route('owner.pos-sales-import.store'), $payload)->assertSessionHas('status');

        $payload['lines'][0]['actual_unit_price'] = '59.00';
        $this->from(route('owner.pos-sales-import.create'))
            ->post(route('owner.pos-sales-import.store'), $payload)
            ->assertSessionHasErrors('pos_transaction_ref');

        $this->assertSame(1, DB::table('pos_sales')->count());
        $this->assertSame(1, DB::table('pos_sale_lines')->count());
        $this->assertSame(1, DB::table('pos_sale_imports')->count());
        $this->assertSame(1, DB::table('stock_movements')->count());
        $this->assertSame(3, (int) DB::table('stock_batches')->value('quantity_remaining'));
    }

    public function test_unknown_outlet_item_code_does_not_save_or_deduct_stock(): void
    {
        $fixture = $this->saleFixture();
        $this->actingAs($this->owner());
        $payload = $this->salePayload($fixture);
        $payload['lines'][0]['pos_item_code'] = 'UNKNOWN-CODE';

        $this->from(route('owner.pos-sales-import.create'))
            ->post(route('owner.pos-sales-import.store'), $payload)
            ->assertSessionHasErrors('lines.0.pos_item_code');

        $this->assertSame(0, DB::table('pos_sales')->count());
        $this->assertSame(0, DB::table('pos_sale_lines')->count());
        $this->assertSame(0, DB::table('pos_sale_imports')->count());
        $this->assertSame(0, DB::table('stock_movements')->count());
        $this->assertSame(5, (int) DB::table('stock_batches')->value('quantity_remaining'));
    }

    public function test_insufficient_unreserved_stock_does_not_save_or_deduct_stock(): void
    {
        $fixture = $this->saleFixture();
        DB::table('stock_reservations')->insert([
            'order_line_id' => 999,
            'batch_id' => $fixture['batch_id'],
            'quantity_reserved' => 4,
            'status' => 'ACTIVE',
            'reserved_at' => now(),
            'closed_at' => null,
        ]);
        $this->actingAs($this->owner());

        $this->from(route('owner.pos-sales-import.create'))
            ->post(route('owner.pos-sales-import.store'), $this->salePayload($fixture))
            ->assertSessionHasErrors('lines.0.quantity');

        $this->assertSame(0, DB::table('pos_sales')->count());
        $this->assertSame(0, DB::table('pos_sale_lines')->count());
        $this->assertSame(0, DB::table('pos_sale_imports')->count());
        $this->assertSame(0, DB::table('stock_movements')->count());
        $this->assertSame(5, (int) DB::table('stock_batches')->value('quantity_remaining'));
        $this->assertSame(1, DB::table('stock_reservations')->where('status', 'ACTIVE')->count());
    }

    public function test_invalid_line_rolls_back_a_multi_line_sale_without_deducting_stock(): void
    {
        $fixture = $this->saleFixture();
        $this->actingAs($this->owner());
        $payload = $this->salePayload($fixture);
        $payload['lines'][] = [
            'pos_item_code' => 'UNKNOWN-CODE',
            'quantity' => 1,
            'actual_unit_price' => '20.00',
        ];

        $this->from(route('owner.pos-sales-import.create'))
            ->post(route('owner.pos-sales-import.store'), $payload)
            ->assertSessionHasErrors('lines.1.pos_item_code');

        $this->assertSame(0, DB::table('pos_sales')->count());
        $this->assertSame(0, DB::table('pos_sale_lines')->count());
        $this->assertSame(0, DB::table('pos_sale_imports')->count());
        $this->assertSame(0, DB::table('stock_movements')->count());
        $this->assertSame(5, (int) DB::table('stock_batches')->value('quantity_remaining'));
    }

    public function test_guests_non_owners_and_inactive_owners_cannot_use_local_pos_import(): void
    {
        $this->createSchema();
        $this->post(route('owner.pos-sales-import.store'))
            ->assertRedirect(route('login'));

        foreach ([
            ['role' => 'STAFF', 'is_active' => true],
            ['role' => 'BUSINESS_OWNER', 'is_active' => false],
        ] as $attributes) {
            $user = new User;
            $user->forceFill($attributes);

            $this->actingAs($user)
                ->get(route('owner.pos-sales-import.create'))
                ->assertForbidden();
        }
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

    private function salePayload(array $fixture): array
    {
        return [
            'outlet_id' => $fixture['outlet_id'],
            'pos_transaction_ref' => 'WALKIN-1001',
            'sold_at' => now()->format('Y-m-d\TH:i'),
            'lines' => [
                [
                    'pos_item_code' => $fixture['pos_item_code'],
                    'quantity' => 2,
                    'actual_unit_price' => '60.00',
                ],
            ],
        ];
    }

    private function saleFixture(): array
    {
        $this->createSchema();
        $outletId = DB::table('outlets')->insertGetId([
            'outlet_name' => 'POS Demo Outlet',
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
        $posItemCode = 'PLAIN-BUN-60G';
        DB::table('pos_item_mappings')->insert([
            'outlet_id' => $outletId,
            'pos_item_code' => $posItemCode,
            'variant_id' => $variantId,
        ]);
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
            'quantity_ordered' => 5,
            'agreed_unit_cost' => '40.00',
            'order_line_id' => null,
        ], 'purchase_line_id');
        $batchId = DB::table('stock_batches')->insertGetId([
            'purchase_line_id' => $purchaseLineId,
            'quantity_received' => 5,
            'quantity_remaining' => 5,
            'expiry_date' => today()->addDays(30)->toDateString(),
            'received_at' => now(),
        ], 'batch_id');

        return [
            'outlet_id' => $outletId,
            'supplier_id' => 1,
            'offer_id' => $offerId,
            'variant_id' => $variantId,
            'pos_item_code' => $posItemCode,
            'batch_id' => $batchId,
        ];
    }

    private function addStockBatch(array $fixture, int $quantity, string $expiryDate): int
    {
        $purchaseId = DB::table('purchases')->insertGetId([
            'supplier_id' => $fixture['supplier_id'],
            'receiving_outlet_id' => $fixture['outlet_id'],
            'recorded_by' => 1,
            'purchased_at' => now(),
        ], 'purchase_id');
        $purchaseLineId = DB::table('purchase_lines')->insertGetId([
            'purchase_id' => $purchaseId,
            'offer_id' => $fixture['offer_id'],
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

    private function createSchema(): void
    {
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

        Schema::create('pos_item_mappings', function (Blueprint $table) {
            $table->unsignedBigInteger('outlet_id');
            $table->string('pos_item_code');
            $table->unsignedBigInteger('variant_id');
            $table->primary(['outlet_id', 'pos_item_code']);
        });

        Schema::create('pos_sales', function (Blueprint $table) {
            $table->bigIncrements('sale_id');
            $table->unsignedBigInteger('outlet_id');
            $table->string('pos_transaction_ref');
            $table->dateTime('sold_at');
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unique(['outlet_id', 'pos_transaction_ref']);
        });

        Schema::create('pos_sale_lines', function (Blueprint $table) {
            $table->bigIncrements('sale_line_id');
            $table->unsignedBigInteger('sale_id');
            $table->unsignedBigInteger('variant_id');
            $table->unsignedInteger('quantity_sold');
            $table->decimal('actual_unit_price', 12, 2);
        });

        Schema::create('pos_sale_imports', function (Blueprint $table) {
            $table->bigIncrements('import_id');
            $table->unsignedBigInteger('outlet_id');
            $table->string('pos_transaction_ref');
            $table->json('payload');
            $table->string('processing_status');
            $table->string('review_reason')->nullable();
            $table->unsignedBigInteger('sale_id')->nullable();
            $table->dateTime('received_at');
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

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->bigIncrements('movement_id');
            $table->unsignedBigInteger('batch_id');
            $table->string('movement_type');
            $table->bigInteger('quantity_change');
            $table->dateTime('occurred_at');
            $table->unsignedBigInteger('performed_by')->nullable();
            $table->unsignedBigInteger('sale_line_id')->nullable();
            $table->string('reason')->nullable();
            $table->unsignedBigInteger('reservation_id')->nullable()->unique();
        });
    }
}
