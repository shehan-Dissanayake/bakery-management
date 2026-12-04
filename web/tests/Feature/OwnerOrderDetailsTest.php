<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OwnerOrderDetailsTest extends TestCase
{
    public function test_guest_is_redirected_to_sign_in_before_order_lookup(): void
    {
        $this->get(route('owner.orders.show', ['order_reference' => 'UNKNOWN']))
            ->assertRedirect(route('login'));
    }

    public function test_non_owner_and_inactive_owner_are_forbidden_before_order_lookup(): void
    {
        foreach ([
            ['role' => 'STAFF', 'is_active' => true],
            ['role' => 'BUSINESS_OWNER', 'is_active' => false],
        ] as $attributes) {
            $user = new User;
            $user->forceFill($attributes);

            $this->actingAs($user)
                ->get(route('owner.orders.show', ['order_reference' => 'UNKNOWN']))
                ->assertForbidden();
        }
    }

    public function test_authorized_owner_gets_not_found_for_unknown_reference(): void
    {
        $this->createOrdersTable();
        $this->actingAs($this->owner());

        $this->get(route('owner.orders.show', ['order_reference' => 'UNKNOWN']))
            ->assertNotFound();
    }

    public function test_owner_can_open_order_details_with_saved_price_and_exact_total(): void
    {
        $this->createOrderTables();
        $orderId = DB::table('customer_orders')->insertGetId([
            'order_reference' => 'ORD-FIVE-BUNS',
            'status' => 'SUBMITTED',
            'submitted_at' => '2026-12-04 10:00:00',
            'customer_name' => 'A Customer',
            'customer_phone' => '+94771234567',
        ], 'order_id');
        $productId = DB::table('products')->insertGetId([
            'name' => 'Plain Bun',
            'is_active' => true,
        ], 'product_id');
        $variantId = DB::table('product_variants')->insertGetId([
            'product_id' => $productId,
            'weight_grams' => '60.000',
            'sku' => 'PLAIN-60',
        ], 'variant_id');
        DB::table('customer_order_lines')->insert([
            'order_id' => $orderId,
            'variant_id' => $variantId,
            'quantity_ordered' => 5,
            'selling_unit_price' => '60.00',
        ]);

        $this->actingAs($this->owner());
        $this->get(route('owner.orders'))
            ->assertOk()
            ->assertSee(route('owner.orders.show', ['order_reference' => 'ORD-FIVE-BUNS']), false)
            ->assertDontSee('+94771234567');

        $this->get(route('owner.orders.show', ['order_reference' => 'ORD-FIVE-BUNS']))
            ->assertOk()
            ->assertSee('ORD-FIVE-BUNS')
            ->assertSee('SUBMITTED')
            ->assertSee('2026-12-04 10:00:00')
            ->assertSee('A Customer')
            ->assertSee('+94771234567')
            ->assertSee('Plain Bun')
            ->assertSee('60 g')
            ->assertSee('5')
            ->assertSee('Rs. 60.00')
            ->assertSee('Rs. 300.00')
            ->assertSee('Back to customer orders')
            ->assertSee(route('owner.orders'));

        $decimalOrderId = DB::table('customer_orders')->insertGetId([
            'order_reference' => 'ORD-DECIMAL',
            'status' => 'SUBMITTED',
            'submitted_at' => '2026-12-04 10:05:00',
            'customer_name' => 'Another Customer',
            'customer_phone' => '+94770000000',
        ], 'order_id');
        DB::table('customer_order_lines')->insert([
            [
                'order_id' => $decimalOrderId,
                'variant_id' => $variantId,
                'quantity_ordered' => 3,
                'selling_unit_price' => '0.10',
            ],
            [
                'order_id' => $decimalOrderId,
                'variant_id' => $variantId,
                'quantity_ordered' => 2,
                'selling_unit_price' => '0.20',
            ],
        ]);

        $this->get(route('owner.orders.show', ['order_reference' => 'ORD-DECIMAL']))
            ->assertOk()
            ->assertSee('Rs. 0.10')
            ->assertSee('Rs. 0.30')
            ->assertSee('Rs. 0.20')
            ->assertSee('Rs. 0.40')
            ->assertSee('Rs. 0.70');
    }

    public function test_order_details_lists_only_active_offers_for_the_exact_variant_in_price_order(): void
    {
        $this->createOrderTables();
        $orderId = DB::table('customer_orders')->insertGetId([
            'order_reference' => 'ORD-OFFERS',
            'status' => 'SUBMITTED',
            'submitted_at' => '2026-12-04 10:00:00',
            'customer_name' => 'A Customer',
            'customer_phone' => '+94771234567',
        ], 'order_id');
        $productId = DB::table('products')->insertGetId([
            'name' => 'Plain Bun',
            'is_active' => true,
        ], 'product_id');
        $targetVariantId = DB::table('product_variants')->insertGetId([
            'product_id' => $productId,
            'weight_grams' => '60.000',
            'sku' => 'PLAIN-60',
        ], 'variant_id');
        $otherVariantId = DB::table('product_variants')->insertGetId([
            'product_id' => $productId,
            'weight_grams' => '100.000',
            'sku' => 'PLAIN-100',
        ], 'variant_id');
        $noOfferVariantId = DB::table('product_variants')->insertGetId([
            'product_id' => $productId,
            'weight_grams' => '80.000',
            'sku' => 'PLAIN-80',
        ], 'variant_id');

        DB::table('customer_order_lines')->insert([
            [
                'order_id' => $orderId,
                'variant_id' => $targetVariantId,
                'quantity_ordered' => 5,
                'selling_unit_price' => '60.00',
            ],
            [
                'order_id' => $orderId,
                'variant_id' => $noOfferVariantId,
                'quantity_ordered' => 1,
                'selling_unit_price' => '70.00',
            ],
        ]);

        $suppliers = [];
        foreach ([
            'A Tie Supplier' => true,
            'B Tie Supplier' => true,
            'Higher Price Supplier' => true,
            'Inactive Supplier' => false,
            'Inactive Offer Supplier' => true,
            'Other Variant Supplier' => true,
        ] as $name => $isActive) {
            $suppliers[$name] = DB::table('suppliers')->insertGetId([
                'name' => $name,
                'is_active' => $isActive,
            ], 'supplier_id');
        }

        foreach ([
            [$suppliers['A Tie Supplier'], $targetVariantId, '10.00', true],
            [$suppliers['B Tie Supplier'], $targetVariantId, '10.00', true],
            [$suppliers['Higher Price Supplier'], $targetVariantId, '20.00', true],
            [$suppliers['Inactive Supplier'], $targetVariantId, '0.01', true],
            [$suppliers['Inactive Offer Supplier'], $targetVariantId, '0.02', false],
            [$suppliers['Other Variant Supplier'], $otherVariantId, '0.01', true],
        ] as [$supplierId, $variantId, $unitCost, $isActive]) {
            DB::table('supplier_offers')->insert([
                'supplier_id' => $supplierId,
                'variant_id' => $variantId,
                'unit_cost' => $unitCost,
                'is_active' => $isActive,
            ]);
        }

        $this->actingAs($this->owner())
            ->get(route('owner.orders.show', ['order_reference' => 'ORD-OFFERS']))
            ->assertOk()
            ->assertSeeInOrder([
                'A Tie Supplier',
                'Rs. 10.00',
                'Lowest (tie)',
                'B Tie Supplier',
                'Rs. 10.00',
                'Lowest (tie)',
                'Higher Price Supplier',
                'Rs. 20.00',
            ])
            ->assertDontSee('Inactive Supplier')
            ->assertDontSee('Inactive Offer Supplier')
            ->assertDontSee('Other Variant Supplier')
            ->assertSee('No active supplier offers for this item.');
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

    private function createOrdersTable(): void
    {
        Schema::create('customer_orders', function (Blueprint $table) {
            $table->bigIncrements('order_id');
            $table->string('order_reference')->unique();
            $table->string('status');
            $table->dateTime('submitted_at');
            $table->string('customer_name');
            $table->string('customer_phone');
        });
    }

    private function createOrderTables(): void
    {
        $this->createOrdersTable();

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

        Schema::create('customer_order_lines', function (Blueprint $table) {
            $table->bigIncrements('order_line_id');
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('variant_id');
            $table->unsignedInteger('quantity_ordered');
            $table->decimal('selling_unit_price', 12, 2);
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
    }
}
