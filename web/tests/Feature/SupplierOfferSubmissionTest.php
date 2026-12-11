<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SupplierOfferSubmissionTest extends TestCase
{
    public function test_supplier_can_sign_in_submit_and_update_an_offer_without_changing_purchase_prices(): void
    {
        $this->createSchema();
        $supplierId = $this->createSupplier('Local Demo Supplier');
        $variantId = $this->createCatalogVariant('Plain Bun', '60.000');
        $this->createStoredSupplierUser($supplierId, 'supplier@example.test', 'supplier-test-password');

        $this->get(route('supplier.login'))
            ->assertRedirect(route('login'));

        $this->post(route('supplier.login.store'), [
            'email' => 'SUPPLIER@example.test',
            'password' => 'supplier-test-password',
        ])->assertRedirect(route('supplier.offers'));

        $this->get(route('supplier.offers'))
            ->assertOk()
            ->assertSee('Plain Bun')
            ->assertSee('60 g')
            ->assertSee('No offer');

        $this->post(route('supplier.offers.store'), [
            'variant_id' => $variantId,
            'unit_cost' => '35.50',
        ])->assertRedirect(route('supplier.offers'))
            ->assertSessionHas('status', 'Supplier offer saved.');

        $offer = DB::table('supplier_offers')->first();
        $this->assertNotNull($offer);
        $this->assertSame($supplierId, (int) $offer->supplier_id);
        $this->assertSame($variantId, (int) $offer->variant_id);
        $this->assertSame(35.5, (float) $offer->unit_cost);

        $purchaseId = DB::table('purchases')->insertGetId([
            'supplier_id' => $supplierId,
            'receiving_outlet_id' => null,
            'recorded_by' => 1,
            'purchased_at' => now(),
        ], 'purchase_id');
        DB::table('purchase_lines')->insert([
            'purchase_id' => $purchaseId,
            'offer_id' => $offer->offer_id,
            'quantity_ordered' => 4,
            'agreed_unit_cost' => '35.50',
            'order_line_id' => null,
        ]);

        $this->post(route('supplier.offers.store'), [
            'variant_id' => $variantId,
            'unit_cost' => '39.25',
        ])->assertSessionHas('status', 'Supplier offer saved.');

        $this->assertSame(1, DB::table('supplier_offers')->count());
        $this->assertSame(39.25, (float) DB::table('supplier_offers')->value('unit_cost'));
        $this->assertSame(35.5, (float) DB::table('purchase_lines')->value('agreed_unit_cost'));
        $this->post(route('supplier.offers.store'), ['variant_id' => $variantId, 'unit_cost' => '39.25'])->assertSessionHasNoErrors();
        $history = DB::table('supplier_offer_prices')->orderBy('effective_from')->get();
        $this->assertEquals([35.50, 39.25], $history->pluck('unit_cost')->all());
        $this->assertNotSame($history[0]->effective_from, $history[1]->effective_from);
        $this->assertSame(1, DB::table('purchase_lines')->count());
        $this->get(route('owner.orders'))->assertForbidden();
    }

    public function test_supplier_can_only_view_and_change_their_own_offers(): void
    {
        $this->createSchema();
        $supplierId = $this->createSupplier('Visible Supplier');
        $otherSupplierId = $this->createSupplier('Private Supplier');
        $variantId = $this->createCatalogVariant('Chocolate Bun', '100.000');
        $ownOfferId = $this->createOffer($supplierId, $variantId, '20.00');
        $otherOfferId = $this->createOffer($otherSupplierId, $variantId, '999.00');
        $this->createStoredSupplierUser($supplierId, 'history-supplier@example.test', 'test-password');
        $this->actingAs(User::query()->where('email', 'history-supplier@example.test')->firstOrFail())
            ->get(route('supplier.offers'))
            ->assertOk()
            ->assertSee('Visible Supplier')
            ->assertSee('20.00')
            ->assertDontSee('Private Supplier')
            ->assertDontSee('999.00');

        $this->post(route('supplier.offers.store'), [
            'supplier_id' => $otherSupplierId,
            'variant_id' => $variantId,
            'unit_cost' => '18.75',
        ])->assertSessionHas('status', 'Supplier offer saved.');

        $this->assertSame(2, DB::table('supplier_offers')->count());
        $this->assertSame(18.75, (float) DB::table('supplier_offers')->where('offer_id', $ownOfferId)->value('unit_cost'));
        $this->assertSame(999.0, (float) DB::table('supplier_offers')->where('offer_id', $otherOfferId)->value('unit_cost'));
    }

    public function test_supplier_pages_deny_guests_owners_and_inactive_supplier_accounts(): void
    {
        $this->createSchema();
        $activeSupplierId = $this->createSupplier('Active Supplier');
        $inactiveSupplierId = $this->createSupplier('Inactive Supplier', false);

        $this->get(route('supplier.offers'))
            ->assertRedirect(route('supplier.login'));

        $this->actingAs($this->owner())
            ->get(route('supplier.offers'))
            ->assertForbidden();

        $this->post(route('supplier.offers.store'), [
            'variant_id' => 1,
            'unit_cost' => '10.00',
        ])->assertForbidden();

        $this->actingAs($this->supplierUser($activeSupplierId, false))
            ->get(route('supplier.offers'))
            ->assertForbidden();

        $this->actingAs($this->supplierUser($inactiveSupplierId))
            ->get(route('supplier.offers'))
            ->assertForbidden();

        $this->createStoredSupplierUser($inactiveSupplierId, 'inactive@example.test', 'inactive-test-password');
        $this->post(route('supplier.login.store'), [
            'email' => 'inactive@example.test',
            'password' => 'inactive-test-password',
        ])->assertSessionHasErrors('email');
    }

    public function test_offer_submission_rejects_variants_outside_the_active_catalog(): void
    {
        $this->createSchema();
        $supplierId = $this->createSupplier('Catalog Supplier');
        $inactiveVariantId = $this->createCatalogVariant('Inactive Bread', '250.000', false);

        $this->actingAs($this->supplierUser($supplierId))
            ->get(route('supplier.offers'))
            ->assertOk()
            ->assertDontSee('Inactive Bread');

        $this->from(route('supplier.offers'))
            ->post(route('supplier.offers.store'), [
                'variant_id' => $inactiveVariantId,
                'unit_cost' => '12.00',
            ])
            ->assertSessionHasErrors('variant_id');

        $this->assertSame(0, DB::table('supplier_offers')->count());
    }

    public function test_supplier_purchase_history_shows_recorded_cost_and_receipts_only_for_its_business(): void
    {
        $this->withoutVite();
        $this->createSchema();
        Schema::create('outlets', function (Blueprint $table): void {
            $table->id('outlet_id');
            $table->string('outlet_name');
        });
        Schema::create('stock_batches', function (Blueprint $table): void {
            $table->id('batch_id');
            $table->unsignedBigInteger('purchase_line_id');
            $table->unsignedInteger('quantity_received');
        });

        $supplier = $this->createSupplier('Bakery Supplier');
        $otherSupplier = $this->createSupplier('Other Supplier');
        $outlet = DB::table('outlets')->insertGetId(['outlet_name' => 'Central Outlet'], 'outlet_id');

        foreach ([$supplier => 'Plain Bun', $otherSupplier => 'Private Loaf'] as $supplierId => $product) {
            $offer = $this->createOffer($supplierId, $this->createCatalogVariant($product, '60.000'), '50.00');
            $purchase = DB::table('purchases')->insertGetId([
                'supplier_id' => $supplierId,
                'receiving_outlet_id' => $outlet,
                'recorded_by' => 1,
                'purchased_at' => now(),
            ], 'purchase_id');
            $line = DB::table('purchase_lines')->insertGetId([
                'purchase_id' => $purchase,
                'offer_id' => $offer,
                'quantity_ordered' => 4,
                'agreed_unit_cost' => '32.50',
            ], 'purchase_line_id');
            DB::table('stock_batches')->insert(['purchase_line_id' => $line, 'quantity_received' => 2]);
        }

        $url = route('supplier.purchases', ['supplier_id' => $otherSupplier]);
        $this->get($url)->assertRedirect(route('supplier.login'));
        $this->actingAs($this->owner())->get($url)->assertForbidden();
        $this->actingAs($this->supplierUser($supplier, false))->get($url)->assertForbidden();
        $inactiveSupplier = $this->createSupplier('Inactive Supplier', false);
        $this->actingAs($this->supplierUser($inactiveSupplier))->get($url)->assertForbidden();
        $this->actingAs($this->supplierUser($supplier))->get($url)
            ->assertOk()
            ->assertSee('Plain Bun')
            ->assertSee('Central Outlet')
            ->assertSee('Rs. 32.50')
            ->assertSee('2 of 4')
            ->assertDontSee('Private Loaf');

        $this->actingAs($this->supplierUser($otherSupplier))
            ->get(route('supplier.purchases', ['supplier_id' => $supplier]))
            ->assertOk()
            ->assertSee('Private Loaf')
            ->assertDontSee('Plain Bun');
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

    private function supplierUser(int $supplierId, bool $isActive = true): User
    {
        $user = new User;
        $user->forceFill([
            'user_id' => 10 + $supplierId,
            'role' => 'SUPPLIER',
            'supplier_id' => $supplierId,
            'is_active' => $isActive,
        ]);

        return $user;
    }

    private function createSupplier(string $name, bool $isActive = true): int
    {
        return DB::table('suppliers')->insertGetId([
            'name' => $name,
            'contact_phone' => null,
            'is_active' => $isActive,
        ], 'supplier_id');
    }

    private function createStoredSupplierUser(int $supplierId, string $email, string $password): void
    {
        DB::table('users')->insert([
            'email' => $email,
            'password_hash' => Hash::make($password),
            'role' => 'SUPPLIER',
            'supplier_id' => $supplierId,
            'outlet_id' => null,
            'is_active' => true,
        ]);
    }

    private function createCatalogVariant(string $productName, string $weightGrams, bool $productIsActive = true): int
    {
        $productId = DB::table('products')->insertGetId([
            'name' => $productName,
            'is_active' => $productIsActive,
        ], 'product_id');
        $variantId = DB::table('product_variants')->insertGetId([
            'product_id' => $productId,
            'weight_grams' => $weightGrams,
            'sku' => strtoupper(str_replace(' ', '-', $productName)).'-'.str_replace('.', '', $weightGrams),
        ], 'variant_id');
        DB::table('retail_prices')->insert([
            'variant_id' => $variantId,
            'unit_price' => '50.00',
            'effective_from' => now()->subDay(),
            'set_by' => 1,
        ]);

        return $variantId;
    }

    private function createOffer(int $supplierId, int $variantId, string $unitCost): int
    {
        return DB::table('supplier_offers')->insertGetId([
            'supplier_id' => $supplierId,
            'variant_id' => $variantId,
            'unit_cost' => $unitCost,
            'is_active' => true,
            'updated_at' => now(),
        ], 'offer_id');
    }

    private function createSchema(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->bigIncrements('supplier_id');
            $table->string('name', 150);
            $table->string('contact_phone', 32)->nullable();
            $table->boolean('is_active');
        });

        Schema::create('users', function (Blueprint $table) {
            $table->bigIncrements('user_id');
            $table->string('email', 254)->unique();
            $table->string('password_hash', 255);
            $table->string('role');
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->unsignedBigInteger('outlet_id')->nullable();
            $table->boolean('is_active');
        });

        Schema::create('products', function (Blueprint $table) {
            $table->bigIncrements('product_id');
            $table->string('name', 150);
            $table->boolean('is_active');
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->bigIncrements('variant_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('weight_grams', 10, 3);
            $table->string('sku', 64);
        });

        Schema::create('retail_prices', function (Blueprint $table) {
            $table->bigIncrements('retail_price_id');
            $table->unsignedBigInteger('variant_id');
            $table->decimal('unit_price', 12, 2);
            $table->dateTime('effective_from');
            $table->unsignedBigInteger('set_by');
        });

        Schema::create('supplier_offers', function (Blueprint $table) {
            $table->bigIncrements('offer_id');
            $table->unsignedBigInteger('supplier_id');
            $table->unsignedBigInteger('variant_id');
            $table->decimal('unit_cost', 12, 2);
            $table->boolean('is_active');
            $table->dateTime('updated_at');
            $table->unique(['supplier_id', 'variant_id']);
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

        Schema::create('supplier_allocations', function (Blueprint $table): void {
            $table->unsignedBigInteger('purchase_line_id');
            $table->string('status');
        });
        Schema::table('supplier_allocations', function (Blueprint $table): void {
            $table->timestamp('confirmed_at')->nullable();
        });
        (require database_path('migrations/2026_12_11_000002_add_procurement_price_history.php'))->up();
    }
}
