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
            ->assertSee(\App\Support\OrderNumber::fromId($order->order_id))
            ->assertDontSee($order->order_reference)
            ->assertSee('The bakery will review your order')
            ->assertSee('Financial breakdown')->assertSee('Rs. 360.00');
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

    public function test_packaging_configuration_is_owner_only_and_standard_packaging_is_free(): void
    {
        $this->createSchema();
        $variant = $this->createVariant('Bun', '60', 'BUN-60', '10.00');
        $url = route('owner.packaging.store');
        $data = ['name' => 'Paper wrap', 'kind' => 'STANDARD', 'price' => '2.00', 'capacity' => 1, 'is_active' => true, 'variants' => [$variant]];
        $this->get(route('owner.packaging'))->assertRedirect(route('login'));
        $this->signInAsCustomer();
        $this->get(route('owner.packaging'))->assertForbidden();
        $this->post($url, $data)->assertForbidden();
        $this->actingAs((new User)->forceFill(['role' => 'BUSINESS_OWNER', 'is_active' => true]));
        $this->get(route('owner.packaging'))->assertOk()->assertSee('Compatible variants');
        $this->post($url, $data)->assertSessionHasErrors('price');
        $this->post($url, array_replace($data, ['price' => '0.00']))->assertRedirect();
        $this->assertDatabaseHas('packaging_options', ['name' => 'Paper wrap', 'price_minor' => 0]);
        $id = DB::table('packaging_options')->where('name', 'Paper wrap')->value('id');
        $this->patch(route('owner.packaging.update', $id), array_replace($data, [
            'name' => 'Bulk carton', 'kind' => 'BULK', 'price' => '150.00',
            'capacity' => 25, 'capacities' => [$variant => 20], 'is_active' => false,
        ]))->assertRedirect();
        $this->assertDatabaseHas('packaging_options', [
            'id' => $id, 'name' => 'Bulk carton', 'price_minor' => 15000, 'capacity' => 25, 'is_active' => false,
        ]);
        $this->assertDatabaseHas('packaging_variants', ['packaging_option_id' => $id, 'variant_id' => $variant, 'capacity' => 20]);
    }

    public function test_mixed_packaging_is_repriced_before_submission_and_snapshotted(): void
    {
        $this->createSchema();
        $large = $this->createVariant('Bread', '100', 'BREAD-100', '20.00');
        $small = $this->createVariant('Bun', '60', 'BUN-60', '10.00');
        $this->actingAs((new User)->forceFill(['role' => 'BUSINESS_OWNER', 'is_active' => true]));
        $bulk = ['name' => 'Sharing box', 'kind' => 'BULK', 'price' => '5.50', 'capacity' => 8, 'is_active' => true,
            'variants' => [$large], 'capacities' => [$large => 3]];
        $this->post(route('owner.packaging.store'), $bulk)->assertRedirect();
        $this->post(route('owner.packaging.store'), [
            'name' => 'Individual box', 'kind' => 'INDIVIDUAL', 'price' => '3.00', 'capacity' => 1, 'is_active' => true,
            'variants' => [$small],
        ])->assertRedirect();
        $this->signInAsCustomer();
        $this->withSession(['customer_cart' => [$large => 7, $small => 2]]);
        $page = $this->get(route('catalog.checkout'))->assertOk()->assertSee('Apply to eligible items');
        $options = $page->viewData('packagingOptions');
        $this->assertArrayNotHasKey(1, $options[$small]);
        $payload = $this->checkoutPayload($page->viewData());
        unset($payload['order_type']);
        $this->post(route('catalog.checkout.store'), $payload)->assertSessionHasErrors('order_type');
        $payload['order_type'] = 'EVENT';
        $payload['packaging'] = [$large => $options[$large][1]['token'], $small => $options[$large][1]['token']];
        $this->post(route('catalog.checkout.store'), $payload)->assertRedirect(route('catalog.checkout'));
        $this->assertDatabaseCount('customer_orders', 0);

        $payload['packaging'][$small] = $options[$small][2]['token'];
        DB::table('packaging_options')->where('id', 1)->update(['price_minor' => 750]);
        $this->post(route('catalog.checkout.store'), $payload)->assertRedirect(route('catalog.checkout'))
            ->assertSessionHas('packaging_notice');
        $this->assertDatabaseCount('customer_orders', 0);

        $review = $this->get(route('catalog.checkout'))->assertOk()->assertSee('Rs. 188.50');
        $payload['packaging'][$large] = $review->viewData('packagingOptions')[$large][1]['token'];
        $this->post(route('catalog.checkout.store'), $payload + ['grand_total_minor' => 1, 'packaging_total_minor' => 1])
            ->assertRedirect(route('catalog.confirmation'));
        $this->assertDatabaseHas('customer_orders', [
            'order_type' => 'EVENT', 'product_subtotal_minor' => 16000, 'packaging_total_minor' => 2850, 'grand_total_minor' => 18850,
        ]);
        $this->assertDatabaseHas('customer_order_lines', [
            'variant_id' => $large, 'packaging_name' => 'Sharing box', 'packaging_boxes' => 3, 'packaging_capacity' => 3,
            'packaging_unit_minor' => 750, 'packaging_charge_minor' => 2250,
        ]);
        $this->assertDatabaseHas('customer_order_lines', [
            'variant_id' => $small, 'packaging_boxes' => 2, 'packaging_charge_minor' => 600,
        ]);
        DB::table('packaging_options')->where('id', 1)->update(['price_minor' => 100, 'name' => 'New name']);
        $this->post(route('catalog.checkout.store'), $payload)->assertRedirect(route('catalog.confirmation'));
        $this->assertDatabaseCount('customer_orders', 1);
        $this->get(route('customer.orders'))->assertOk()->assertSee('Event order')->assertSee('Sharing box')->assertSee('Rs. 188.50')->assertDontSee('New name');
    }

    public function test_checkout_lists_only_active_options_assigned_to_the_exact_variant(): void
    {
        $this->createSchema();
        $small = $this->createVariant('Small bun', '60', 'SMALL', '10.00');
        $large = $this->createVariant('Large bun', '100', 'LARGE', '15.00');
        foreach ([
            ['Individual carton', 'INDIVIDUAL', 2000, 1, true, $small],
            ['Sharing carton', 'BULK', 15000, 25, true, $small],
            ['Retired carton', 'BULK', 10000, 10, false, $small],
            ['Large-only carton', 'INDIVIDUAL', 5000, 1, true, $large],
        ] as [$name, $kind, $price, $capacity, $active, $variant]) {
            $id = DB::table('packaging_options')->insertGetId([
                'name' => $name, 'kind' => $kind, 'price_minor' => $price, 'capacity' => $capacity, 'is_active' => $active,
            ]);
            DB::table('packaging_variants')->insert(['packaging_option_id' => $id, 'variant_id' => $variant]);
        }
        $this->signInAsCustomer();
        $this->withSession(['customer_cart' => [$small => 26, $large => 2]]);
        $page = $this->get(route('catalog.checkout'))->assertOk()
            ->assertSee('Standard packaging — Free')->assertDontSee('26 boxes')
            ->assertSee('Individual carton')->assertSee('Sharing carton')->assertDontSee('Retired carton');
        $options = $page->viewData('packagingOptions');
        $this->assertSame([0, 1, 2], array_keys($options[$small]));
        $this->assertSame([0, 4], array_keys($options[$large]));
        $this->assertSame(0, $options[$small][0]['price']);

        $payload = $this->checkoutPayload($page->viewData());
        $payload['packaging'][$small] = $options[$small][2]['token'];
        $payload['checkout_lines'][$small] = 51;
        $this->post(route('catalog.checkout.store'), $payload)->assertRedirect(route('catalog.checkout'));
        $this->assertDatabaseCount('customer_orders', 0);
        $this->get(route('catalog.checkout'))->assertOk()->assertSee('3 boxes · Rs. 450.00')->assertSee('Rs. 990.00');
    }

    public function test_bulk_checkout_stores_order_type_with_free_default_packaging(): void
    {
        $this->createSchema();
        $variant = $this->createVariant('Bun', '60', 'BUN-60', '10.00');
        $this->signInAsCustomer();
        $this->withSession(['customer_cart' => [$variant => 5]]);
        $page = $this->get(route('catalog.checkout'))->assertOk();
        $payload = array_replace($this->checkoutPayload($page->viewData()), ['order_type' => 'BULK']);
        $this->post(route('catalog.checkout.store'), $payload)->assertRedirect(route('catalog.confirmation'));
        $this->assertDatabaseHas('customer_orders', ['order_type' => 'BULK', 'packaging_total_minor' => 0, 'grand_total_minor' => 5000]);
    }

    public function test_pickup_requires_a_current_date_and_active_outlet_and_is_free(): void
    {
        $this->createSchema();
        $variant = $this->createVariant('Bun', '60', 'PICKUP-60', '60.00');
        $this->signInAsCustomer();
        $this->withSession(['customer_cart' => [$variant => 50]]);
        $url = route('catalog.checkout');
        $post = route('catalog.checkout.store');
        $payload = $this->checkoutPayload($this->get($url)->assertOk()->viewData());
        $this->from($url)->post($post, array_replace($payload, ['requested_fulfilment_date' => '']))->assertSessionHasErrors('requested_fulfilment_date');
        $this->post($post, array_replace($payload, ['requested_fulfilment_date' => now('Asia/Colombo')->subDay()->toDateString()]))
            ->assertSessionHasErrors('requested_fulfilment_date');
        $this->post($post, array_replace($payload, ['outlet_id' => 2]))->assertSessionHas('packaging_notice');
        $this->assertDatabaseCount('customer_orders', 0);
        $this->post($post, $payload + ['delivery_charge_minor' => 999])->assertRedirect(route('catalog.confirmation'));
        $this->assertDatabaseHas('customer_orders', [
            'fulfilment_method' => 'PICKUP', 'fulfilling_outlet_id' => 1,
            'delivery_address' => null, 'delivery_charge_minor' => 0, 'grand_total_minor' => 300000,
        ]);
        $this->get(route('catalog.confirmation'))->assertOk()->assertSee('Outlet pickup')->assertSee('Market Square');
    }

    public function test_delivery_uses_one_server_priced_charge_and_requires_review_when_the_price_changes(): void
    {
        $this->createSchema();
        $small = $this->createVariant('Plain Bun', '60', 'DELIVERY-60', '60.00');
        $large = $this->createVariant('Classic White Bun', '80', 'DELIVERY-80', '100.00');
        $standard = $this->deliveryMethod('Standard delivery', 50000, [$small, $large]);
        $cold = $this->deliveryMethod('Temperature-controlled delivery', 150000, [$small, $large]);
        $this->actingAs((new User)->forceFill(['role' => 'BUSINESS_OWNER', 'is_active' => true]));
        foreach ([['Individual box', 'INDIVIDUAL', '20.00', 1, $small], ['Bulk box', 'BULK', '150.00', 25, $large]] as [$name, $kind, $price, $capacity, $variant]) {
            $this->post(route('owner.packaging.store'), compact('name', 'kind', 'price', 'capacity') + ['is_active' => true, 'variants' => [$variant]])->assertRedirect();
        }
        $this->signInAsCustomer();
        $this->withSession(['customer_cart' => [$small => 50, $large => 70]]);
        $url = route('catalog.checkout');
        $post = route('catalog.checkout.store');
        $page = $this->get($url)->assertOk();
        $methods = $page->viewData('deliveryMethods')->keyBy('id');
        $this->assertSame([$standard, $cold], $methods->keys()->all());
        $options = $page->viewData('packagingOptions');
        $payload = array_replace($this->checkoutPayload($page->viewData()), [
            'fulfilment_method' => 'DELIVERY', 'order_type' => 'BULK',
            'packaging' => [$small => $options[$small][1]['token'], $large => $options[$large][2]['token']],
            'delivery_choice' => $standard.'.'.$methods[$standard]->quote,
        ]);
        $this->from($url)->post($post, $payload)->assertSessionHasErrors(['address.line1', 'address.city']);
        $payload['address'] = ['line1' => '12 Bakery Road', 'city' => 'Colombo'];
        $this->post($post, array_replace($payload, ['delivery_choice' => '']))->assertSessionHasErrors('delivery_method_id');
        $this->post($post, array_replace($payload, ['requested_fulfilment_date' => '']))->assertSessionHasErrors('requested_fulfilment_date');
        $this->post($post, array_replace($payload, ['outlet_id' => 2]))->assertSessionHas('packaging_notice');
        DB::table('delivery_methods')->where('id', $standard)->update(['price_minor' => 55000]);
        $this->post($post, $payload)->assertRedirect($url)->assertSessionHas('packaging_notice');
        $this->assertDatabaseCount('customer_orders', 0);
        DB::table('delivery_methods')->where('id', $standard)->update(['price_minor' => 50000]);
        $this->post($post, $payload + ['delivery_charge_minor' => 1, 'grand_total_minor' => 1])->assertRedirect(route('catalog.confirmation'));
        $this->assertDatabaseHas('customer_orders', [
            'fulfilment_method' => 'DELIVERY', 'order_type' => 'BULK', 'delivery_method_name' => 'Standard delivery',
            'product_subtotal_minor' => 1000000, 'packaging_total_minor' => 145000,
            'delivery_charge_minor' => 50000, 'grand_total_minor' => 1195000,
        ]);
        DB::table('delivery_methods')->where('id', $standard)->update(['price_minor' => 70000, 'name' => 'Renamed delivery', 'is_active' => false]);
        $this->post($post, $payload)->assertRedirect(route('catalog.confirmation'));
        $this->get(route('customer.orders'))->assertOk()->assertSee('Standard delivery')->assertSee('12 Bakery Road')
            ->assertSee('11,950.00')->assertDontSee('Renamed delivery');
        $this->assertDatabaseCount('customer_orders', 1);
        foreach (['PICKUP' => 1145000, 'DELIVERY' => 1295000] as $method => $total) {
            $this->withSession(['customer_cart' => [$small => 50, $large => 70]]);
            $fresh = $this->get($url)->assertOk();
            $newPayload = array_replace($this->checkoutPayload($fresh->viewData()), [
                'fulfilment_method' => $method, 'order_type' => 'EVENT', 'packaging' => $payload['packaging'],
            ]);
            if ($method === 'DELIVERY') {
                $newPayload['address'] = $payload['address'];
                $newPayload['delivery_choice'] = $cold.'.'.$fresh->viewData('deliveryMethods')->firstWhere('id', $cold)->quote;
            }
            $this->post($post, $newPayload)->assertRedirect(route('catalog.confirmation'));
            $this->assertDatabaseHas('customer_orders', [
                'order_type' => 'EVENT', 'fulfilment_method' => $method, 'grand_total_minor' => $total,
            ]);
        }
    }

    public function test_delivery_requires_compatibility_for_every_cart_variant(): void
    {
        $this->createSchema();
        $bun = $this->createVariant('Bun', '60', 'TEST-BUN', '60.00');
        $cake = $this->createVariant('Test cake', '500', 'TEST-CAKE', '100.00');
        $standard = $this->deliveryMethod('Standard delivery', 50000, [$bun]);
        $cold = $this->deliveryMethod('Cold delivery', 150000, [$bun, $cake]);
        $this->signInAsCustomer();
        $this->withSession(['customer_cart' => [$bun => 1, $cake => 1]]);
        $url = route('catalog.checkout');
        $post = route('catalog.checkout.store');
        $page = $this->get($url)->assertOk();
        $this->assertSame([$cold], $page->viewData('deliveryMethods')->pluck('id')->all());
        $payload = $this->checkoutPayload($page->viewData());
        $delivery = array_replace($payload, [
            'fulfilment_method' => 'DELIVERY', 'address' => ['line1' => '12 Bakery Road', 'city' => 'Colombo'],
            'delivery_choice' => $standard.'.'.str_repeat('a', 64),
        ]);
        $this->post($post, $delivery)->assertSessionHas('packaging_notice');
        DB::table('delivery_methods')->where('id', $cold)->update(['is_active' => false]);
        $this->post($post, array_replace($delivery, [
            'delivery_choice' => $cold.'.'.$page->viewData('deliveryMethods')->first()->quote,
        ]))->assertSessionHas('packaging_notice');
        $this->get($url)->assertOk()->assertSee('No delivery method is available for every item');
        $this->assertDatabaseCount('customer_orders', 0);
        $this->post($post, $payload)->assertRedirect(route('catalog.confirmation'));
    }

    public function test_only_owners_can_manage_delivery_settings(): void
    {
        $this->createSchema();
        $variant = $this->createVariant('Bun', '60', 'TEST-BUN', '60.00');
        $this->signInAsCustomer();
        $url = route('owner.delivery');
        $post = route('owner.delivery.store');
        $data = ['name' => 'Example', 'price' => '500.00', 'is_active' => false, 'variants' => [$variant]];
        $this->get($url)->assertForbidden();
        $this->post($post, $data)->assertForbidden();
        foreach (['OUTLET_STAFF', 'SUPPLIER'] as $role) {
            $this->actingAs((new User)->forceFill(['role' => $role, 'is_active' => true]));
            $this->get($url)->assertForbidden();
            $this->post($post, $data)->assertForbidden();
        }
        $this->actingAs((new User)->forceFill(['role' => 'BUSINESS_OWNER', 'is_active' => true]));
        $this->get($url)->assertOk()->assertSee('Search by name, weight, or SKU');
        $this->post($post, $data)->assertRedirect();
        $this->assertDatabaseHas('delivery_methods', ['name' => 'Example', 'price_minor' => 50000, 'is_active' => false]);
        $id = DB::table('delivery_methods')->where('name', 'Example')->value('id');
        $this->patch(route('owner.delivery.update', $id), array_replace($data, [
            'description' => 'Eligible for this variant', 'price' => '1500.00', 'is_active' => true,
        ]))->assertRedirect();
        $this->assertDatabaseHas('delivery_methods', ['id' => $id, 'price_minor' => 150000, 'is_active' => true]);
        $this->assertDatabaseHas('delivery_method_variants', ['delivery_method_id' => $id, 'variant_id' => $variant]);
    }

    private function deliveryMethod(string $name, int $price, array $variants): int
    {
        $id = DB::table('delivery_methods')->insertGetId(['name' => $name, 'price_minor' => $price, 'is_active' => true]);
        DB::table('delivery_method_variants')->insert(array_map(fn ($variant) => [
            'delivery_method_id' => $id, 'variant_id' => $variant,
        ], $variants));

        return $id;
    }

    private function checkoutPayload(array $viewData, ?string $submissionKey = null): array
    {
        $checkoutLines = [];

        foreach ($viewData['lines'] as $line) {
            $checkoutLines[$line['variant_id']] = $line['quantity'];
        }

        return [
            'order_type' => 'STANDARD',
            'fulfilment_method' => 'PICKUP',
            'outlet_id' => 1,
            'requested_fulfilment_date' => now('Asia/Colombo')->toDateString(),
            'packaging' => array_map(fn ($options) => $options[0]['token'], app(\App\Services\CheckoutPackaging::class)->options(array_keys($checkoutLines))),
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
        Schema::create('outlets', function (Blueprint $table): void {
            $table->id('outlet_id');
            $table->string('outlet_name');
            $table->boolean('is_active');
        });
        DB::table('outlets')->insert([
            ['outlet_id' => 1, 'outlet_name' => 'Market Square', 'is_active' => true],
            ['outlet_id' => 2, 'outlet_name' => 'Closed Outlet', 'is_active' => false],
        ]);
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
        (require database_path('migrations/2026_12_10_000000_add_order_types_and_packaging.php'))->up();
        (require database_path('migrations/2026_12_11_000000_add_order_fulfilment.php'))->up();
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
