<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CustomerCartCheckoutTest extends TestCase
{
    public function test_customer_can_checkout_multiple_cart_items_at_the_current_prices(): void
    {
        $this->createSchema();
        $this->signInAsCustomer();
        $plainBunId = $this->createVariant('Plain Bun', '60.000', 'PLAIN-60', '45.00');
        $chocolateBunId = $this->createVariant('Chocolate Bun', '100.000', 'CHOCOLATE-100', '90.00');

        $this->post(route('catalog.cart.add'), [
            'variant_id' => $plainBunId,
            'quantity' => 2,
        ])->assertRedirect(route('catalog.index'));
        $this->post(route('catalog.cart.add'), [
            'variant_id' => $chocolateBunId,
            'quantity' => 3,
        ])->assertRedirect(route('catalog.index'));

        $cartResponse = $this->get(route('catalog.cart'))->assertOk();
        $payload = $this->checkoutPayload($cartResponse->viewData());
        $this->get(route('catalog.checkout'))
            ->assertOk()
            ->assertSee('Order summary')
            ->assertSee('Rs. 360.00')
            ->assertSee('Place order');
        $this->post(route('catalog.checkout.store'), $payload)
            ->assertRedirect(route('catalog.confirmation'))
            ->assertSessionHas('order_reference')
            ->assertSessionHas('order_status', 'SUBMITTED');

        $order = DB::table('customer_orders')->first();
        $this->assertNotNull($order);
        $this->assertSame('SUBMITTED', $order->status);
        $this->assertSame('Local Customer', $order->customer_name);
        $this->assertSame('+94771234567', $order->customer_phone);

        $lines = DB::table('customer_order_lines')
            ->where('order_id', $order->order_id)
            ->orderBy('variant_id')
            ->get()
            ->keyBy('variant_id');

        $this->assertCount(2, $lines);
        $this->assertSame(2, (int) $lines->get($plainBunId)->quantity_ordered);
        $this->assertSame(45.0, (float) $lines->get($plainBunId)->selling_unit_price);
        $this->assertSame(3, (int) $lines->get($chocolateBunId)->quantity_ordered);
        $this->assertSame(90.0, (float) $lines->get($chocolateBunId)->selling_unit_price);
        $this->get(route('catalog.confirmation'))
            ->assertOk()
            ->assertSee($order->order_reference)
            ->assertSee('has not confirmed it yet')
            ->assertDontSee('Rs. 360.00');
        $this->get(route('catalog.cart'))->assertSee('Your cart is waiting for something warm.');
    }

    public function test_guest_checkout_requires_sign_in_without_losing_the_cart(): void
    {
        $this->createSchema();

        $this->get(route('catalog.checkout'))
            ->assertOk()
            ->assertSee('Your cart is empty.')
            ->assertSee('Browse the menu');
        $this->get(route('catalog.confirmation'))
            ->assertRedirect(route('catalog.index'));

        $variantId = $this->createVariant('Plain Bun', '60.000', 'PLAIN-60', '45.00');
        $this->post(route('catalog.cart.add'), [
            'variant_id' => $variantId,
            'quantity' => 2,
        ]);
        $checkout = $this->get(route('catalog.checkout'))->assertOk();
        $payload = $this->checkoutPayload($checkout->viewData());

        $this->from(route('catalog.checkout'))
            ->post(route('catalog.checkout.store'), $payload)
            ->assertRedirect(route('customer.login'));

        $this->assertSame(0, DB::table('customer_orders')->count());
        $this->assertSame([$variantId => 2], session('customer_cart'));
    }

    public function test_cart_additions_updates_removals_and_quantity_limits_are_applied(): void
    {
        $this->createSchema();
        $plainBunId = $this->createVariant('Plain Bun', '60.000', 'PLAIN-60', '45.00');
        $chocolateBunId = $this->createVariant('Chocolate Bun', '100.000', 'CHOCOLATE-100', '90.00');

        $this->post(route('catalog.cart.add'), [
            'variant_id' => $plainBunId,
            'quantity' => 2,
        ]);
        $this->post(route('catalog.cart.add'), [
            'variant_id' => $plainBunId,
            'quantity' => 3,
        ]);
        $this->post(route('catalog.cart.add'), [
            'variant_id' => $chocolateBunId,
            'quantity' => 1,
        ]);

        $this->post(route('catalog.cart.update', ['variant_id' => $plainBunId]), [
            'quantity' => 4,
        ])->assertRedirect(route('catalog.cart'));
        $this->post(route('catalog.cart.remove', ['variant_id' => $chocolateBunId]))
            ->assertRedirect(route('catalog.cart'));

        $this->get(route('catalog.cart'))
            ->assertOk()
            ->assertViewHas('lines', function (array $lines) use ($plainBunId) {
                $this->assertCount(1, $lines);
                $this->assertSame($plainBunId, $lines[0]['variant_id']);
                $this->assertSame(4, $lines[0]['quantity']);

                return true;
            });

        $this->from(route('catalog.cart'))
            ->post(route('catalog.cart.add'), [
                'variant_id' => $plainBunId,
                'quantity' => 97,
            ])
            ->assertSessionHasErrors('quantity');

        $this->assertSame([$plainBunId => 4], session('customer_cart'));
    }

    public function test_cart_additions_return_the_updated_count_for_storefront_requests(): void
    {
        $this->createSchema();
        $plain = $this->createVariant('Plain Bun', '60.000', 'PLAIN-60', '45.00');
        $chocolate = $this->createVariant('Chocolate Bun', '100.000', 'CHOCO-100', '90.00');
        $url = route('catalog.cart.add');

        $this->postJson($url, ['variant_id' => $plain, 'quantity' => 2])
            ->assertOk()->assertJsonPath('cart_count', 2);
        $this->postJson($url, ['variant_id' => $chocolate, 'quantity' => 3])
            ->assertOk()->assertJsonPath('cart_count', 5);
        $this->postJson($url, ['variant_id' => $plain, 'quantity' => 99])
            ->assertUnprocessable()->assertJsonValidationErrors('quantity');
        $this->assertSame([$plain => 2, $chocolate => 3], session('customer_cart'));
    }

    public function test_price_changes_are_shown_for_review_before_checkout(): void
    {
        $this->createSchema();
        $this->signInAsCustomer();
        $variantId = $this->createVariant('Plain Bun', '60.000', 'PLAIN-60', '45.00');
        $this->post(route('catalog.cart.add'), [
            'variant_id' => $variantId,
            'quantity' => 2,
        ]);

        $reviewedCart = $this->get(route('catalog.cart'))->assertOk();
        $firstPayload = $this->checkoutPayload($reviewedCart->viewData());

        DB::table('retail_prices')->insert([
            'variant_id' => $variantId,
            'unit_price' => '55.00',
            'effective_from' => now()->subSecond()->format('Y-m-d H:i:s.u'),
            'set_by' => 1,
        ]);

        $this->post(route('catalog.checkout.store'), $firstPayload)
            ->assertRedirect(route('catalog.cart'))
            ->assertSessionHas('cart_review_changes');
        $this->assertSame(0, DB::table('customer_orders')->count());
        $this->assertSame([$variantId => 2], session('customer_cart'));

        $updatedCart = $this->get(route('catalog.cart'))
            ->assertOk()
            ->assertSee('previously Rs. 45.00')
            ->assertSee('now Rs. 55.00');
        $updatedPayload = $this->checkoutPayload(
            $updatedCart->viewData(),
            $firstPayload['submission_key'],
        );

        $this->post(route('catalog.checkout.store'), $updatedPayload)
            ->assertRedirect(route('catalog.confirmation'));

        $this->assertSame(1, DB::table('customer_orders')->count());
        $this->assertSame(55.0, (float) DB::table('customer_order_lines')->value('selling_unit_price'));
    }

    public function test_unavailable_item_is_reviewed_and_blocks_checkout_until_removed(): void
    {
        $this->createSchema();
        $this->signInAsCustomer();
        $variantId = $this->createVariant('Plain Bun', '60.000', 'PLAIN-60', '45.00');
        $this->post(route('catalog.cart.add'), [
            'variant_id' => $variantId,
            'quantity' => 1,
        ]);

        $reviewedCart = $this->get(route('catalog.cart'))->assertOk();
        $payload = $this->checkoutPayload($reviewedCart->viewData());
        DB::table('products')->where('name', 'Plain Bun')->update(['is_active' => false]);

        $this->post(route('catalog.checkout.store'), $payload)
            ->assertRedirect(route('catalog.cart'))
            ->assertSessionHas('cart_review_changes');
        $this->assertSame(0, DB::table('customer_orders')->count());

        $this->get(route('catalog.cart'))
            ->assertOk()
            ->assertSee('now unavailable')
            ->assertSee('Remove unavailable items before checkout.');

        $this->post(route('catalog.cart.remove', ['variant_id' => $variantId]))
            ->assertRedirect(route('catalog.cart'));
        $this->assertSame([], session('customer_cart', []));
    }

    public function test_checkout_rolls_back_order_and_lines_when_a_line_insert_fails(): void
    {
        $this->createSchema();
        $this->signInAsCustomer();
        $plainBunId = $this->createVariant('Plain Bun', '60.000', 'PLAIN-60', '45.00');
        $chocolateBunId = $this->createVariant('Chocolate Bun', '100.000', 'CHOCOLATE-100', '90.00');

        foreach ([$plainBunId, $chocolateBunId] as $variantId) {
            $this->post(route('catalog.cart.add'), [
                'variant_id' => $variantId,
                'quantity' => 1,
            ]);
        }

        $cart = $this->get(route('catalog.cart'))->assertOk();
        $payload = $this->checkoutPayload($cart->viewData());

        DB::unprepared(
            'CREATE TRIGGER reject_checkout_line BEFORE INSERT ON customer_order_lines '.
            "WHEN NEW.variant_id = {$chocolateBunId} ".
            "BEGIN SELECT RAISE(ABORT, 'test line rejection'); END",
        );

        $this->post(route('catalog.checkout.store'), $payload)->assertServerError();

        $this->assertSame(0, DB::table('customer_orders')->count());
        $this->assertSame(0, DB::table('customer_order_lines')->count());
        $this->assertSame([
            $plainBunId => 1,
            $chocolateBunId => 1,
        ], session('customer_cart'));
    }

    public function test_identical_checkout_retry_returns_the_original_order_after_cart_clear(): void
    {
        $this->createSchema();
        $this->signInAsCustomer();
        $plainBunId = $this->createVariant('Plain Bun', '60.000', 'PLAIN-60', '45.00');
        $chocolateBunId = $this->createVariant('Chocolate Bun', '100.000', 'CHOCOLATE-100', '90.00');

        foreach ([$plainBunId, $chocolateBunId] as $variantId) {
            $this->post(route('catalog.cart.add'), [
                'variant_id' => $variantId,
                'quantity' => 1,
            ]);
        }

        $cart = $this->get(route('catalog.cart'))->assertOk();
        $payload = $this->checkoutPayload($cart->viewData());
        $this->post(route('catalog.checkout.store'), $payload)
            ->assertRedirect(route('catalog.confirmation'))
            ->assertSessionHas('order_reference');

        $order = DB::table('customer_orders')->first();
        $this->assertNotNull($order);
        $this->assertSame([], session('customer_cart', []));

        $this->post(route('catalog.checkout.store'), $payload)
            ->assertRedirect(route('catalog.confirmation'))
            ->assertSessionHas('order_reference', $order->order_reference);

        $this->assertSame(1, DB::table('customer_orders')->count());
        $this->assertSame(2, DB::table('customer_order_lines')->count());

        $changedPayload = $payload;
        $changedPayload['checkout_lines'][$plainBunId] = 2;
        $this->post(route('catalog.checkout.store'), $changedPayload)
            ->assertSessionHasErrors('submission_key');
        $this->assertSame(1, DB::table('customer_orders')->count());
    }

    private function checkoutPayload(array $viewData, ?string $submissionKey = null): array
    {
        $checkoutLines = [];

        foreach ($viewData['lines'] as $line) {
            $checkoutLines[$line['variant_id']] = $line['quantity'];
        }

        return [
            'customer_name' => 'Local Customer',
            'customer_phone' => '+15551234567',
            'submission_key' => $submissionKey ?? $viewData['submissionKey'],
            'cart_id' => $viewData['cartId'],
            'review_token' => $viewData['reviewToken'],
            'checkout_lines' => $checkoutLines,
        ];
    }

    private function createVariant(string $productName, string $weight, string $sku, string $price): int
    {
        $productId = DB::table('products')->insertGetId([
            'name' => $productName,
            'description' => null,
            'is_active' => true,
        ], 'product_id');
        $variantId = DB::table('product_variants')->insertGetId([
            'product_id' => $productId,
            'weight_grams' => $weight,
            'sku' => $sku,
        ], 'variant_id');
        DB::table('retail_prices')->insert([
            'variant_id' => $variantId,
            'unit_price' => $price,
            'effective_from' => now()->subDay()->format('Y-m-d H:i:s.u'),
            'set_by' => 1,
        ]);

        return $variantId;
    }

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->bigIncrements('user_id');
            $table->string('email', 254)->unique();
            $table->string('password_hash', 255);
            $table->string('role');
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->unsignedBigInteger('outlet_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->dateTime('created_at')->nullable();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->bigIncrements('product_id');
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_on_menu')->default(true);
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->bigIncrements('variant_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('weight_grams', 10, 3);
            $table->string('sku', 64)->unique();
        });

        Schema::create('retail_prices', function (Blueprint $table) {
            $table->bigIncrements('retail_price_id');
            $table->unsignedBigInteger('variant_id');
            $table->decimal('unit_price', 12, 2);
            $table->dateTime('effective_from', 6);
            $table->unsignedBigInteger('set_by');
            $table->unique(['variant_id', 'effective_from']);
        });

        Schema::create('customer_orders', function (Blueprint $table) {
            $table->bigIncrements('order_id');
            $table->string('order_reference', 64)->unique();
            $table->string('submission_key', 64)->unique();
            $table->string('customer_name', 150);
            $table->string('customer_phone', 32);
            $table->unsignedBigInteger('fulfilling_outlet_id')->nullable();
            $table->string('status');
            $table->dateTime('submitted_at', 6);
        });

        Schema::create('customer_order_lines', function (Blueprint $table) {
            $table->bigIncrements('order_line_id');
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('variant_id');
            $table->unsignedInteger('quantity_ordered');
            $table->decimal('selling_unit_price', 12, 2);
        });

        Schema::create('dine_in_bookings', function (Blueprint $table) {
            $table->bigIncrements('booking_id');
            $table->string('party_name', 150);
        });

        $migration = require base_path('database/migrations/2026_12_08_000000_add_customer_profiles_and_links.php');
        $migration->up();
    }

    private function signInAsCustomer(): void
    {
        $userId = DB::table('users')->insertGetId([
            'email' => 'customer@example.test',
            'password_hash' => Hash::make('customer-test-password'),
            'role' => 'CUSTOMER',
            'supplier_id' => null,
            'outlet_id' => null,
            'is_active' => true,
        ], 'user_id');
        DB::table('customer_profiles')->insert([
            'name' => 'Local Customer',
            'phone' => '+94771234567',
            'normalized_phone' => '+94771234567',
            'user_id' => $userId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs(User::query()->findOrFail($userId));
    }
}
