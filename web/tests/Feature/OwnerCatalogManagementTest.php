<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OwnerCatalogManagementTest extends TestCase
{
    public function test_staff_can_view_selling_prices_without_catalog_edit_controls(): void
    {
        $this->createSchema();
        Schema::create('outlets', function (Blueprint $table): void {
            $table->id('outlet_id');
            $table->boolean('is_active');
        });
        $outlet = DB::table('outlets')->insertGetId(['is_active' => true], 'outlet_id');
        $staff = $this->user('OUTLET_STAFF', true);
        $staff->forceFill(['outlet_id' => $outlet]);
        $product = $this->createProduct('Plain Bun');
        $this->createVariant($product, '60.000', 'PLAIN-BUN', '50.00');

        $this->actingAs($staff)->get(route('staff.catalog'))->assertOk()
            ->assertSee('Plain Bun')->assertSee('Rs. 50.00')
            ->assertDontSee('Create a product')->assertDontSee('Save new price')->assertDontSee('Delete product');
        $this->post(route('owner.catalog.products.store'), ['name' => 'Forbidden product'])->assertForbidden();
    }

    public function test_owner_can_hide_and_restore_a_product_without_changing_its_catalog_records(): void
    {
        $this->createSchema();
        $product = $this->createProduct('Hideable bun');
        $variant = $this->createVariant($product, '60.000', 'HIDE-BUN', '50.00');
        $visibility = route('owner.catalog.products.menu', $product);

        $this->actingAs($this->user('SUPPLIER', true))
            ->patch($visibility, ['is_on_menu' => false])->assertForbidden();

        $this->actingAs($this->owner())->patch($visibility, ['is_on_menu' => false])
            ->assertRedirect(route('owner.catalog'));
        $this->get(route('catalog.index'))->assertOk()->assertDontSee('Hideable bun');
        $this->get(route('storefront.home'))->assertOk()->assertDontSee('Hideable bun');
        $this->post(route('catalog.cart.add'), ['variant_id' => $variant, 'quantity' => 1])
            ->assertSessionHasErrors('variant_id');
        $this->get(route('owner.catalog'))->assertOk()->assertSee('Hideable bun')->assertSee('Show on menu');
        $this->assertDatabaseHas('products', ['product_id' => $product, 'is_active' => true, 'is_on_menu' => false]);
        $this->assertDatabaseHas('retail_prices', ['variant_id' => $variant, 'unit_price' => 50]);

        $this->patch($visibility, ['is_on_menu' => true])->assertRedirect(route('owner.catalog'));
        $this->get(route('catalog.index'))->assertOk()->assertSee('Hideable bun');
    }

    public function test_delete_removes_an_unused_product_but_preserves_products_linked_to_orders(): void
    {
        $this->createSchema();
        $unused = $this->createProduct('Unused bun');
        $unusedVariant = DB::table('product_variants')->insertGetId([
            'product_id' => $unused, 'weight_grams' => 60, 'sku' => 'UNUSED-BUN',
        ], 'variant_id');
        $ordered = $this->createProduct('Ordered bun');
        $orderedVariant = $this->createVariant($ordered, '60.000', 'ORDERED-BUN', '65.00');
        DB::table('customer_order_lines')->insert([
            'order_id' => 1,
            'variant_id' => $orderedVariant,
            'quantity_ordered' => 2,
            'selling_unit_price' => 65,
        ]);

        $this->actingAs($this->user('SUPPLIER', true))
            ->delete(route('owner.catalog.products.destroy', $unused))->assertForbidden();
        $this->actingAs($this->owner())->delete(route('owner.catalog.products.destroy', $unused))
            ->assertRedirect(route('owner.catalog'))->assertSessionHas('status', 'Product deleted.');
        $this->assertDatabaseMissing('products', ['product_id' => $unused]);
        $this->assertDatabaseMissing('product_variants', ['variant_id' => $unusedVariant]);
        $this->assertDatabaseMissing('retail_prices', ['variant_id' => $unusedVariant]);

        $this->delete(route('owner.catalog.products.destroy', $ordered))
            ->assertRedirect(route('owner.catalog'))->assertSessionHasErrors('product');
        $this->assertDatabaseHas('products', ['product_id' => $ordered]);
        $this->assertDatabaseHas('customer_order_lines', ['variant_id' => $orderedVariant]);
        $this->assertDatabaseHas('retail_prices', ['variant_id' => $orderedVariant, 'unit_price' => 65]);
    }

    public function test_catalog_management_is_only_available_to_active_business_owners(): void
    {
        $this->createSchema();

        $this->get(route('owner.catalog'))
            ->assertRedirect(route('login'));

        $this->actingAs($this->owner())
            ->get(route('owner.catalog'))
            ->assertOk()
            ->assertSee('Catalog management');

        $this->get(route('owner.orders'))
            ->assertOk()
            ->assertSee(route('owner.catalog'), false);

        foreach ([
            $this->user('SUPPLIER', true),
            $this->user('BUSINESS_OWNER', false),
        ] as $user) {
            $this->actingAs($user)
                ->get(route('owner.catalog'))
                ->assertForbidden();

            $this->post(route('owner.catalog.products.store'), [])
                ->assertForbidden();

            $this->post(route('owner.catalog.variants.store'), [])
                ->assertForbidden();

            $this->post(route('owner.catalog.variants.price.store', ['variant_id' => 1]), [])
                ->assertForbidden();
        }
    }

    public function test_owner_can_create_products_and_add_a_unique_priced_variant(): void
    {
        $this->createSchema();
        $plainBunId = $this->createProduct('Plain Bun');
        $sixtyGramVariantId = $this->createVariant($plainBunId, '60.000', 'PLAIN-BUN-60G', '45.00');
        $this->createSupplier();

        $this->actingAs($this->owner())
            ->post(route('owner.catalog.products.store'), [
                'name' => 'Cinnamon Roll',
                'description' => 'Demo product',
            ])
            ->assertRedirect(route('owner.catalog'))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('products', [
            'name' => 'Cinnamon Roll',
            'is_active' => true,
        ]);

        $this->post(route('owner.catalog.variants.store'), [
            'product_id' => $plainBunId,
            'weight_grams' => '100',
            'sku' => 'DEMO-PLAIN-BUN-100G',
            'unit_price' => '60',
        ])->assertRedirect(route('owner.catalog'))
            ->assertSessionHas('status', 'Variant and selling price added.');

        $hundredGramVariant = DB::table('product_variants')
            ->where('product_id', $plainBunId)
            ->where('weight_grams', '100.000')
            ->first();

        $this->assertNotNull($hundredGramVariant);
        $this->assertSame('DEMO-PLAIN-BUN-100G', $hundredGramVariant->sku);
        $this->assertSame(
            60.0,
            (float) DB::table('retail_prices')->where('variant_id', $hundredGramVariant->variant_id)->value('unit_price'),
        );

        $this->get(route('catalog.index'))
            ->assertOk()
            ->assertSee('60 g')
            ->assertSee('100 g')
            ->assertSee('Rs. 60');

        $supplierId = DB::table('suppliers')->value('supplier_id');
        $this->actingAs($this->user('SUPPLIER', true, (int) $supplierId))
            ->get(route('supplier.offers'))
            ->assertOk()
            ->assertSee('Plain Bun')
            ->assertSee('100 g')
            ->assertSee('name="variant_id" value="'.$hundredGramVariant->variant_id.'"', false);

        $this->assertSame(1, DB::table('retail_prices')->where('variant_id', $sixtyGramVariantId)->count());
    }

    public function test_duplicate_variant_weight_and_sku_are_rejected_with_clear_messages(): void
    {
        $this->createSchema();
        $productId = $this->createProduct('Plain Bun');
        $this->createVariant($productId, '60.000', 'PLAIN-BUN-60G', '45.00');
        $this->actingAs($this->owner());

        $this->followingRedirects()
            ->from(route('owner.catalog'))
            ->post(route('owner.catalog.variants.store'), [
                'product_id' => $productId,
                'weight_grams' => '60',
                'sku' => 'ANOTHER-60G-SKU',
                'unit_price' => '55.00',
            ])
            ->assertSee('This product already has a variant with that weight.');

        $this->followingRedirects()
            ->from(route('owner.catalog'))
            ->post(route('owner.catalog.variants.store'), [
                'product_id' => $productId,
                'weight_grams' => '100',
                'sku' => 'PLAIN-BUN-60G',
                'unit_price' => '55.00',
            ])
            ->assertSee('That SKU is already in use.');

        $this->assertSame(1, DB::table('product_variants')->count());
        $this->assertSame(1, DB::table('retail_prices')->count());
    }

    public function test_variant_weight_and_customer_price_must_be_positive(): void
    {
        $this->createSchema();
        $productId = $this->createProduct('Plain Bun');

        $this->actingAs($this->owner())
            ->from(route('owner.catalog'))
            ->post(route('owner.catalog.variants.store'), [
                'product_id' => $productId,
                'weight_grams' => '0',
                'sku' => 'PLAIN-BUN-ZERO',
                'unit_price' => '0',
            ])
            ->assertSessionHasErrors(['weight_grams', 'unit_price']);

        $this->assertSame(0, DB::table('product_variants')->count());
        $this->assertSame(0, DB::table('retail_prices')->count());
    }

    public function test_new_retail_price_is_effective_without_changing_history_or_saved_order_price(): void
    {
        $this->createSchema();
        $productId = $this->createProduct('Plain Bun');
        $variantId = $this->createVariant($productId, '60.000', 'PLAIN-BUN-60G', '40.00');
        $orderLineId = DB::table('customer_order_lines')->insertGetId([
            'order_id' => 1,
            'variant_id' => $variantId,
            'quantity_ordered' => 2,
            'selling_unit_price' => '40.00',
        ], 'order_line_id');

        $this->actingAs($this->owner())
            ->post(route('owner.catalog.variants.price.store', ['variant_id' => $variantId]), [
                'unit_price' => '65.00',
            ])
            ->assertRedirect(route('owner.catalog'))
            ->assertSessionHas('status');

        $this->post(route('owner.catalog.variants.price.store', ['variant_id' => $variantId]), [
            'unit_price' => '70.00',
        ])->assertRedirect(route('owner.catalog'))
            ->assertSessionHas('status');

        $prices = DB::table('retail_prices')
            ->where('variant_id', $variantId)
            ->orderBy('effective_from')
            ->get();
        $this->assertCount(3, $prices);
        $this->assertSame(40.0, (float) $prices[0]->unit_price);
        $this->assertSame(65.0, (float) $prices[1]->unit_price);
        $this->assertSame(70.0, (float) $prices[2]->unit_price);
        $this->assertGreaterThan($prices[0]->effective_from, $prices[1]->effective_from);
        $this->assertGreaterThan($prices[1]->effective_from, $prices[2]->effective_from);

        $savedOrderLine = DB::table('customer_order_lines')->where('order_line_id', $orderLineId)->first();
        $this->assertSame(40.0, (float) $savedOrderLine->selling_unit_price);
        $this->assertSame(2, (int) $savedOrderLine->quantity_ordered);
        $this->assertSame(80.0, (float) $savedOrderLine->selling_unit_price * (int) $savedOrderLine->quantity_ordered);

        $this->get(route('catalog.index'))
            ->assertOk()
            ->assertSee('Rs. 70');
    }

    public function test_daily_price_history_carries_prices_and_lists_intraday_changes(): void
    {
        $this->createSchema();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-12 03:00:00', 'UTC'));
        $variant = $this->createVariant($this->createProduct('Plain Bun'), '60.000', 'PLAIN-60', '60.00');
        $price = route('owner.catalog.variants.price.store', $variant);
        $this->actingAs($this->owner())->post($price, ['unit_price' => '63.00'])->assertSessionHasNoErrors();
        $this->post($price, ['unit_price' => '65.00'])->assertSessionHasNoErrors();
        $this->post($price, ['unit_price' => '65'])->assertSessionHasNoErrors();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-14 03:00:00', 'UTC'));
        $this->post($price, ['unit_price' => '70.00'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('retail_prices', 4);

        $report = $this->get(route('owner.price-history', [
            'view' => 'daily', 'category' => 'retail', 'variant_id' => $variant,
            'start' => '2026-12-12', 'end' => '2026-12-14',
        ]))->assertOk()->assertSee('Daily price report');
        $days = $report->viewData('days')->items();
        $this->assertEquals(60, $days[0]['opening']);
        $this->assertEquals([63, 65], $days[0]['changes']->pluck('new_price')->all());
        $this->assertNotSame($days[0]['changes'][0]->effective_at, $days[0]['changes'][1]->effective_at);
        $this->assertEquals(65, $days[1]['opening']);
        $this->assertEquals(65, $days[1]['closing']);
        $this->assertCount(0, $days[1]['changes']);
        $this->assertEquals(70, $days[2]['closing']);
        $this->actingAs($this->user('OUTLET_STAFF', true))->get(route('owner.price-history'))->assertForbidden();
        $this->travelBack();
    }

    private function owner(): User
    {
        return $this->user('BUSINESS_OWNER', true);
    }

    private function user(string $role, bool $isActive, ?int $supplierId = null): User
    {
        $user = new User;
        $user->forceFill([
            'user_id' => $role === 'BUSINESS_OWNER' ? 1 : 2,
            'role' => $role,
            'supplier_id' => $supplierId,
            'is_active' => $isActive,
        ]);

        return $user;
    }

    private function createProduct(string $name): int
    {
        return DB::table('products')->insertGetId([
            'name' => $name,
            'description' => null,
            'is_active' => true,
        ], 'product_id');
    }

    private function createVariant(int $productId, string $weight, string $sku, string $unitPrice): int
    {
        $variantId = DB::table('product_variants')->insertGetId([
            'product_id' => $productId,
            'weight_grams' => $weight,
            'sku' => $sku,
        ], 'variant_id');
        DB::table('retail_prices')->insert([
            'variant_id' => $variantId,
            'unit_price' => $unitPrice,
            'effective_from' => now()->subDay()->format('Y-m-d H:i:s.u'),
            'set_by' => 1,
        ]);

        return $variantId;
    }

    private function createSupplier(): int
    {
        return DB::table('suppliers')->insertGetId([
            'name' => 'Demo Supplier',
            'contact_phone' => null,
            'is_active' => true,
        ], 'supplier_id');
    }

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->bigIncrements('user_id');
            $table->string('email', 254)->nullable();
            $table->string('password_hash', 255)->nullable();
            $table->string('role');
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->unsignedBigInteger('outlet_id')->nullable();
            $table->boolean('is_active');
        });

        Schema::create('products', function (Blueprint $table) {
            $table->bigIncrements('product_id');
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
        });

        (require database_path('migrations/2026_12_09_000002_add_menu_visibility_to_products.php'))->up();

        Schema::create('product_variants', function (Blueprint $table) {
            $table->bigIncrements('variant_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('weight_grams', 10, 3);
            $table->string('sku', 64)->unique();
            $table->unique(['product_id', 'weight_grams'], 'uq_product_weight');
        });

        Schema::create('retail_prices', function (Blueprint $table) {
            $table->bigIncrements('retail_price_id');
            $table->unsignedBigInteger('variant_id');
            $table->decimal('unit_price', 12, 2);
            $table->dateTime('effective_from', 6);
            $table->unsignedBigInteger('set_by');
            $table->unique(['variant_id', 'effective_from'], 'uq_variant_price_time');
        });

        Schema::create('customer_order_lines', function (Blueprint $table) {
            $table->bigIncrements('order_line_id');
            $table->unsignedBigInteger('order_id');
            $table->foreignId('variant_id')->constrained('product_variants', 'variant_id')->restrictOnDelete();
            $table->unsignedInteger('quantity_ordered');
            $table->decimal('selling_unit_price', 12, 2);
        });

        Schema::create('customer_orders', function (Blueprint $table) {
            $table->bigIncrements('order_id');
            $table->string('order_reference');
            $table->string('status');
            $table->dateTime('submitted_at');
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->bigIncrements('supplier_id');
            $table->string('name', 150);
            $table->string('contact_phone', 32)->nullable();
            $table->boolean('is_active');
        });

        Schema::create('supplier_offers', function (Blueprint $table) {
            $table->bigIncrements('offer_id');
            $table->unsignedBigInteger('supplier_id');
            $table->unsignedBigInteger('variant_id');
            $table->decimal('unit_cost', 12, 2);
            $table->boolean('is_active');
            $table->dateTime('updated_at', 6)->nullable();
            $table->unique(['supplier_id', 'variant_id']);
        });

        (require database_path('migrations/2026_12_11_000001_create_supplier_allocations.php'))->up();
        (require database_path('migrations/2026_12_11_000002_add_procurement_price_history.php'))->up();
    }
}
