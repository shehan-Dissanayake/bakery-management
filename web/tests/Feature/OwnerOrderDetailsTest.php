<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OwnerOrderDetailsTest extends TestCase
{
    public function test_staff_can_read_orders_only_at_their_assigned_outlet(): void
    {
        $this->createOrderTables();
        $outlet = $this->createOutlet('Staff outlet');
        $otherOutlet = $this->createOutlet('Other outlet');
        $staff = new User;
        $staff->forceFill(['role' => 'OUTLET_STAFF', 'is_active' => true, 'outlet_id' => $outlet]);

        foreach (['LOCAL' => $outlet, 'OTHER' => $otherOutlet, 'UNASSIGNED' => null] as $reference => $outletId) {
            DB::table('customer_orders')->insert([
                'order_reference' => $reference,
                'status' => 'CONFIRMED',
                'submitted_at' => now(),
                'customer_name' => 'Test customer',
                'customer_phone' => '+94771234567',
                'fulfilling_outlet_id' => $outletId,
            ]);
        }

        $this->actingAs($staff)->get(route('staff.orders', ['status' => 'CONFIRMED']))
            ->assertOk()
            ->assertSee(route('staff.orders.show', 'LOCAL'), false)
            ->assertDontSee(route('staff.orders.show', 'OTHER'), false)
            ->assertDontSee(route('staff.orders.show', 'UNASSIGNED'), false);
        $this->get(route('staff.orders.show', 'LOCAL'))->assertOk()
            ->assertDontSee('Mark as fulfilled')->assertDontSee('Cancel order')->assertDontSee('POS import reference');
        $this->get(route('staff.orders.show', 'OTHER'))->assertNotFound();
        $this->get(route('staff.orders.show', 'UNASSIGNED'))->assertNotFound();
        $this->post(route('owner.orders.fulfill', 'LOCAL'))->assertForbidden();
    }

    public function test_owner_can_filter_orders_by_status_across_pages(): void
    {
        $this->createOrdersTable();

        foreach (['SUBMITTED', 'SOURCING', ...array_fill(0, 26, 'CONFIRMED'), 'FULFILLED', 'CANCELLED'] as $index => $status) {
            DB::table('customer_orders')->insert([
                'order_reference' => 'ORDER-'.$index,
                'status' => $status,
                'submitted_at' => '2026-12-04 10:00:00',
                'customer_name' => 'Test customer',
                'customer_phone' => '+94771234567',
            ]);
        }

        $this->actingAs($this->owner())
            ->get(route('owner.orders', ['status' => 'CONFIRMED']))
            ->assertOk()
            ->assertSee('Confirmed orders')
            ->assertSee('status=CONFIRMED&amp;page=2', false)
            ->assertSee('ORD-00028')
            ->assertDontSee('ORD-00003')
            ->assertDontSee('ORD-00030');

        $this->get(route('owner.orders', ['status' => 'CONFIRMED', 'page' => 2]))
            ->assertOk()
            ->assertSee('ORD-00003')
            ->assertDontSee('ORD-00001')
            ->assertDontSee('ORD-00028');

        $this->get(route('owner.orders', ['status' => 'invalid']))
            ->assertOk()
            ->assertSee('All orders')
            ->assertSee('ORD-00030');
    }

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
            ->assertSee('Order number')
            ->assertSee('ORD-00001')
            ->assertSee(route('owner.orders.show', ['order_reference' => 'ORD-FIVE-BUNS']), false)
            ->assertDontSee('+94771234567');

        $this->get(route('owner.orders.show', ['order_reference' => 'ORD-FIVE-BUNS']))
            ->assertOk()
            ->assertSee('ORD-00001')
            ->assertSee('Full order reference')
            ->assertSee('value="ORD-FIVE-BUNS"', false)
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

    public function test_active_owner_can_record_the_full_order_line_quantity_at_the_current_offer_cost(): void
    {
        $fixture = $this->purchaseFixture();
        $tieSupplierId = DB::table('suppliers')->insertGetId([
            'name' => 'Tied Demo Supplier',
            'is_active' => true,
        ], 'supplier_id');
        $tieOfferId = DB::table('supplier_offers')->insertGetId([
            'supplier_id' => $tieSupplierId,
            'variant_id' => $fixture['variant_id'],
            'unit_cost' => '40.00',
            'is_active' => true,
        ], 'offer_id');
        $this->actingAs($this->owner());

        $detailsUrl = route('owner.orders.show', ['order_reference' => $fixture['order_reference']]);
        $this->get($detailsUrl)
            ->assertOk()
            ->assertSee('Record purchase with Demo Purchase Supplier at Rs. 40.00')
            ->assertSee('Record purchase with Tied Demo Supplier at Rs. 40.00');

        $this->from($detailsUrl)
            ->post(route('owner.orders.purchase.store', [
                'order_reference' => $fixture['order_reference'],
                'order_line_id' => $fixture['order_line_id'],
            ]), [
                'offer_id' => $tieOfferId,
                'displayed_unit_cost' => '40.00',
            ])
            ->assertRedirect($detailsUrl)
            ->assertSessionHas('status', 'Supplier purchase recorded.');

        $purchase = DB::table('purchases')->first();
        $purchaseLine = DB::table('purchase_lines')->first();

        $this->assertNotNull($purchase);
        $this->assertSame($tieSupplierId, (int) $purchase->supplier_id);
        $this->assertNull($purchase->receiving_outlet_id);
        $this->assertSame(1, (int) $purchase->recorded_by);
        $this->assertNotNull($purchaseLine);
        $this->assertSame($tieOfferId, (int) $purchaseLine->offer_id);
        $this->assertSame(5, (int) $purchaseLine->quantity_ordered);
        $this->assertSame($fixture['order_line_id'], (int) $purchaseLine->order_line_id);
        $this->assertDatabaseHas('purchase_lines', [
            'purchase_id' => $purchase->purchase_id,
            'agreed_unit_cost' => '40.00',
        ]);

        $this->get($detailsUrl)
            ->assertOk()
            ->assertSee('Awaiting stock')
            ->assertSeeInOrder(['Purchase details', 'Tied Demo Supplier'])
            ->assertDontSee('Recorded supplier purchase:')
            ->assertSee('quantity 5')
            ->assertSee('agreed unit cost Rs. 40.00')
            ->assertDontSee('Record purchase with Tied Demo Supplier');
    }

    public function test_duplicate_submission_records_only_one_purchase_for_an_order_line(): void
    {
        $fixture = $this->purchaseFixture();
        $this->actingAs($this->owner());
        $purchaseUrl = route('owner.orders.purchase.store', [
            'order_reference' => $fixture['order_reference'],
            'order_line_id' => $fixture['order_line_id'],
        ]);
        $payload = [
            'offer_id' => $fixture['offer_id'],
            'displayed_unit_cost' => '40.00',
        ];

        $this->from(route('owner.orders.show', ['order_reference' => $fixture['order_reference']]))
            ->post($purchaseUrl, $payload)
            ->assertSessionHas('status');

        $this->from(route('owner.orders.show', ['order_reference' => $fixture['order_reference']]))
            ->post($purchaseUrl, $payload)
            ->assertSessionHasErrors('purchase');

        $this->assertSame(1, DB::table('purchases')->count());
        $this->assertSame(1, DB::table('purchase_lines')->count());
    }

    public function test_guests_non_owners_and_inactive_owners_cannot_record_a_purchase(): void
    {
        $purchaseUrl = route('owner.orders.purchase.store', [
            'order_reference' => 'UNKNOWN',
            'order_line_id' => 1,
        ]);

        $this->post($purchaseUrl)
            ->assertRedirect(route('login'));

        foreach ([
            ['role' => 'STAFF', 'is_active' => true],
            ['role' => 'BUSINESS_OWNER', 'is_active' => false],
        ] as $attributes) {
            $user = new User;
            $user->forceFill($attributes);

            $this->actingAs($user)->post($purchaseUrl)->assertForbidden();
        }
    }

    public function test_ineligible_offers_and_lines_from_another_order_cannot_be_purchased(): void
    {
        $fixture = $this->purchaseFixture();
        $otherVariantId = DB::table('product_variants')->insertGetId([
            'product_id' => $fixture['product_id'],
            'weight_grams' => '100.000',
            'sku' => 'PLAIN-100',
        ], 'variant_id');
        $higherPriceSupplierId = DB::table('suppliers')->insertGetId([
            'name' => 'Higher Price Supplier',
            'is_active' => true,
        ], 'supplier_id');
        $inactiveOfferSupplierId = DB::table('suppliers')->insertGetId([
            'name' => 'Inactive Offer Supplier',
            'is_active' => true,
        ], 'supplier_id');
        $inactiveSupplierId = DB::table('suppliers')->insertGetId([
            'name' => 'Inactive Supplier',
            'is_active' => false,
        ], 'supplier_id');
        $otherVariantSupplierId = DB::table('suppliers')->insertGetId([
            'name' => 'Other Variant Supplier',
            'is_active' => true,
        ], 'supplier_id');

        $ineligibleOffers = [
            DB::table('supplier_offers')->insertGetId([
                'supplier_id' => $higherPriceSupplierId,
                'variant_id' => $fixture['variant_id'],
                'unit_cost' => '45.00',
                'is_active' => true,
            ], 'offer_id') => '45.00',
            DB::table('supplier_offers')->insertGetId([
                'supplier_id' => $inactiveOfferSupplierId,
                'variant_id' => $fixture['variant_id'],
                'unit_cost' => '1.00',
                'is_active' => false,
            ], 'offer_id') => '1.00',
            DB::table('supplier_offers')->insertGetId([
                'supplier_id' => $inactiveSupplierId,
                'variant_id' => $fixture['variant_id'],
                'unit_cost' => '2.00',
                'is_active' => true,
            ], 'offer_id') => '2.00',
            DB::table('supplier_offers')->insertGetId([
                'supplier_id' => $otherVariantSupplierId,
                'variant_id' => $otherVariantId,
                'unit_cost' => '3.00',
                'is_active' => true,
            ], 'offer_id') => '3.00',
        ];
        $orderId = DB::table('customer_orders')->insertGetId([
            'order_reference' => 'ORD-OTHER',
            'status' => 'SUBMITTED',
            'submitted_at' => '2026-12-04 10:00:00',
            'customer_name' => 'Another Customer',
            'customer_phone' => '+94770000000',
        ], 'order_id');
        $otherOrderLineId = DB::table('customer_order_lines')->insertGetId([
            'order_id' => $orderId,
            'variant_id' => $fixture['variant_id'],
            'quantity_ordered' => 1,
            'selling_unit_price' => '60.00',
        ], 'order_line_id');

        $this->actingAs($this->owner());
        $detailsUrl = route('owner.orders.show', ['order_reference' => $fixture['order_reference']]);
        $purchaseUrl = route('owner.orders.purchase.store', [
            'order_reference' => $fixture['order_reference'],
            'order_line_id' => $fixture['order_line_id'],
        ]);

        foreach ($ineligibleOffers as $offerId => $displayedUnitCost) {
            $this->from($detailsUrl)
                ->post($purchaseUrl, [
                    'offer_id' => $offerId,
                    'displayed_unit_cost' => $displayedUnitCost,
                ])
                ->assertSessionHasErrors('offer_id');
        }

        $this->post(route('owner.orders.purchase.store', [
            'order_reference' => $fixture['order_reference'],
            'order_line_id' => $otherOrderLineId,
        ]), [
            'offer_id' => $fixture['offer_id'],
            'displayed_unit_cost' => '40.00',
        ])->assertNotFound();

        $this->assertSame(0, DB::table('purchases')->count());
        $this->assertSame(0, DB::table('purchase_lines')->count());
    }

    public function test_changed_offer_price_requires_review_before_recording(): void
    {
        $fixture = $this->purchaseFixture();
        DB::table('supplier_offers')
            ->where('offer_id', $fixture['offer_id'])
            ->update(['unit_cost' => '42.00']);
        $this->actingAs($this->owner());
        $detailsUrl = route('owner.orders.show', ['order_reference' => $fixture['order_reference']]);

        $this->followingRedirects()
            ->from($detailsUrl)
            ->post(route('owner.orders.purchase.store', [
                'order_reference' => $fixture['order_reference'],
                'order_line_id' => $fixture['order_line_id'],
            ]), [
                'offer_id' => $fixture['offer_id'],
                'displayed_unit_cost' => '40.00',
            ])
            ->assertOk()
            ->assertSee('Rs. 42.00')
            ->assertSee('Supplier prices have changed. Review the current lowest offers before recording a purchase.');

        $this->assertSame(0, DB::table('purchases')->count());
        $this->assertSame(0, DB::table('purchase_lines')->count());
    }

    public function test_purchase_cannot_be_recorded_for_an_order_outside_submitted_or_sourcing(): void
    {
        $fixture = $this->purchaseFixture('CONFIRMED');
        $this->actingAs($this->owner());

        $this->from(route('owner.orders.show', ['order_reference' => $fixture['order_reference']]))
            ->post(route('owner.orders.purchase.store', [
                'order_reference' => $fixture['order_reference'],
                'order_line_id' => $fixture['order_line_id'],
            ]), [
                'offer_id' => $fixture['offer_id'],
                'displayed_unit_cost' => '40.00',
            ])
            ->assertSessionHasErrors('order');

        $this->assertSame(0, DB::table('purchases')->count());
        $this->assertSame(0, DB::table('purchase_lines')->count());
    }

    public function test_active_owner_receives_the_saved_purchase_quantity_into_one_batch(): void
    {
        $fixture = $this->receivingFixture();
        $outletId = $this->createOutlet('Demo Receiving Outlet');
        $this->actingAs($this->owner());
        $detailsUrl = route('owner.orders.show', ['order_reference' => $fixture['order_reference']]);

        $this->from($detailsUrl)
            ->post(route('owner.orders.purchase-lines.receive', [
                'order_reference' => $fixture['order_reference'],
                'purchase_line_id' => $fixture['purchase_line_id'],
            ]), [
                'outlet_id' => $outletId,
                'expiry_date' => '2027-01-15',
                'quantity_received' => 999,
            ])
            ->assertRedirect($detailsUrl)
            ->assertSessionHas('status', 'Supplier stock received.');

        $batch = DB::table('stock_batches')->first();
        $movement = DB::table('stock_movements')->first();

        $this->assertNotNull($batch);
        $this->assertSame($fixture['purchase_line_id'], (int) $batch->purchase_line_id);
        $this->assertSame(5, (int) $batch->quantity_received);
        $this->assertSame(5, (int) $batch->quantity_remaining);
        $this->assertSame('2027-01-15', $batch->expiry_date);
        $this->assertNotNull($movement);
        $this->assertSame((int) $batch->batch_id, (int) $movement->batch_id);
        $this->assertSame('RECEIPT', $movement->movement_type);
        $this->assertSame(5, (int) $movement->quantity_change);
        $this->assertSame(1, (int) $movement->performed_by);
        $this->assertSame($outletId, (int) DB::table('purchases')->value('receiving_outlet_id'));
        $this->assertSame('SUBMITTED', DB::table('customer_orders')->value('status'));
        $this->assertDatabaseHas('customer_order_lines', [
            'order_line_id' => $fixture['order_line_id'],
            'selling_unit_price' => '60.00',
        ]);

        $this->get($detailsUrl)
            ->assertOk()
            ->assertSee('5 units received')
            ->assertSeeInOrder(['Purchase details', 'Received at Demo Receiving Outlet'])
            ->assertSee('quantity 5')
            ->assertSee('expiry date 2027-01-15')
            ->assertDontSee('Receive stock');
    }

    public function test_repeated_receipt_submission_keeps_one_batch_and_one_receipt_movement(): void
    {
        $fixture = $this->receivingFixture();
        $outletId = $this->createOutlet('Demo Receiving Outlet');
        $this->actingAs($this->owner());
        $detailsUrl = route('owner.orders.show', ['order_reference' => $fixture['order_reference']]);
        $receiveUrl = route('owner.orders.purchase-lines.receive', [
            'order_reference' => $fixture['order_reference'],
            'purchase_line_id' => $fixture['purchase_line_id'],
        ]);
        $payload = [
            'outlet_id' => $outletId,
            'expiry_date' => '2027-01-15',
        ];

        $this->from($detailsUrl)->post($receiveUrl, $payload)->assertSessionHas('status');
        $this->from($detailsUrl)->post($receiveUrl, $payload)->assertSessionHasErrors('receipt');

        $this->assertSame(1, DB::table('stock_batches')->count());
        $this->assertSame(1, DB::table('stock_movements')->where('movement_type', 'RECEIPT')->count());
    }

    public function test_guests_non_owners_and_inactive_owners_cannot_receive_stock(): void
    {
        $receiveUrl = route('owner.orders.purchase-lines.receive', [
            'order_reference' => 'UNKNOWN',
            'purchase_line_id' => 1,
        ]);
        $payload = ['outlet_id' => 1, 'expiry_date' => '2027-01-15'];

        $this->post($receiveUrl, $payload)->assertRedirect(route('login'));

        foreach ([
            ['role' => 'STAFF', 'is_active' => true],
            ['role' => 'BUSINESS_OWNER', 'is_active' => false],
        ] as $attributes) {
            $user = new User;
            $user->forceFill($attributes);

            $this->actingAs($user)->post($receiveUrl, $payload)->assertForbidden();
        }
    }

    public function test_purchase_line_from_another_order_cannot_receive_stock(): void
    {
        $fixture = $this->receivingFixture();
        DB::table('customer_orders')->insert([
            'order_reference' => 'ORD-OTHER-RECEIVING',
            'status' => 'SUBMITTED',
            'submitted_at' => '2026-12-04 10:00:00',
            'customer_name' => 'Another Customer',
            'customer_phone' => '+94770000000',
        ]);
        $this->actingAs($this->owner());

        $this->post(route('owner.orders.purchase-lines.receive', [
            'order_reference' => 'ORD-OTHER-RECEIVING',
            'purchase_line_id' => $fixture['purchase_line_id'],
        ]), [
            'outlet_id' => $this->createOutlet('Demo Receiving Outlet'),
            'expiry_date' => '2027-01-15',
        ])->assertNotFound();

        $this->assertSame(0, DB::table('stock_batches')->count());
        $this->assertSame(0, DB::table('stock_movements')->count());
    }

    public function test_inactive_or_conflicting_outlets_cannot_receive_a_purchase(): void
    {
        $fixture = $this->receivingFixture();
        $assignedOutletId = $this->createOutlet('Assigned Outlet');
        $otherOutletId = $this->createOutlet('Other Outlet');
        $inactiveOutletId = $this->createOutlet('Inactive Outlet', false);
        DB::table('purchases')
            ->where('purchase_id', $fixture['purchase_id'])
            ->update(['receiving_outlet_id' => $assignedOutletId]);
        $this->actingAs($this->owner());
        $receiveUrl = route('owner.orders.purchase-lines.receive', [
            'order_reference' => $fixture['order_reference'],
            'purchase_line_id' => $fixture['purchase_line_id'],
        ]);
        $detailsUrl = route('owner.orders.show', ['order_reference' => $fixture['order_reference']]);

        $this->from($detailsUrl)
            ->post($receiveUrl, [
                'outlet_id' => $inactiveOutletId,
                'expiry_date' => '2027-01-15',
            ])
            ->assertSessionHasErrors('outlet_id');

        $this->from($detailsUrl)
            ->post($receiveUrl, [
                'outlet_id' => $otherOutletId,
                'expiry_date' => '2027-01-15',
            ])
            ->assertSessionHasErrors('outlet_id');

        $this->assertSame(0, DB::table('stock_batches')->count());
        $this->assertSame(0, DB::table('stock_movements')->count());
        $this->assertSame($assignedOutletId, (int) DB::table('purchases')->value('receiving_outlet_id'));

        $this->from($detailsUrl)
            ->post($receiveUrl, [
                'outlet_id' => $assignedOutletId,
                'expiry_date' => '2027-01-15',
            ])
            ->assertSessionHas('status');

        $this->assertSame(1, DB::table('stock_batches')->count());
        $this->assertSame(1, DB::table('stock_movements')->count());
    }

    public function test_active_owner_confirms_order_and_reserves_stock_without_deducting_batches(): void
    {
        $fixture = $this->receivingFixture();
        $outletId = $this->createOutlet('Confirmation Outlet');
        $batchId = $this->createReceivedBatch($fixture, $outletId, 5, today()->addDays(30)->toDateString());
        $this->actingAs($this->owner());
        $detailsUrl = route('owner.orders.show', ['order_reference' => $fixture['order_reference']]);

        $this->from($detailsUrl)
            ->post(route('owner.orders.confirm', ['order_reference' => $fixture['order_reference']]), [
                'outlet_id' => $outletId,
            ])
            ->assertRedirect($detailsUrl)
            ->assertSessionHas('status', 'Order confirmed and stock reserved.');

        $reservation = DB::table('stock_reservations')->first();
        $batch = DB::table('stock_batches')->where('batch_id', $batchId)->first();

        $this->assertNotNull($reservation);
        $this->assertSame($fixture['order_line_id'], (int) $reservation->order_line_id);
        $this->assertSame($batchId, (int) $reservation->batch_id);
        $this->assertSame(5, (int) $reservation->quantity_reserved);
        $this->assertSame('ACTIVE', $reservation->status);
        $this->assertSame(5, (int) $batch->quantity_remaining);
        $this->assertSame(0, DB::table('stock_movements')->count());
        $this->assertSame('CONFIRMED', DB::table('customer_orders')->value('status'));
        $this->assertSame($outletId, (int) DB::table('customer_orders')->value('fulfilling_outlet_id'));

        $this->get($detailsUrl)
            ->assertOk()
            ->assertSee('CONFIRMED')
            ->assertSee('Confirmation Outlet')
            ->assertSee('Reserved quantity')
            ->assertSee('<dt>Reserved quantity</dt><dd>5</dd>', false)
            ->assertDontSee('Confirm order and reserve stock');
    }

    public function test_event_procurement_splits_a_line_and_reserves_each_full_receipt_once(): void
    {
        $fixture = $this->purchaseFixture();
        $this->installProcurementSchema();
        $outlet = $this->createOutlet('Event outlet');
        $requested = now('Asia/Colombo')->addDays(3)->toDateString();
        $due = now('Asia/Colombo')->addDays(2)->toDateString();
        $reference = $fixture['order_reference'];
        DB::table('customer_orders')->update([
            'order_type' => 'EVENT', 'fulfilling_outlet_id' => $outlet, 'requested_fulfilment_date' => $requested,
            'grand_total_minor' => 1100000,
        ]);
        DB::table('customer_order_lines')->where('order_line_id', $fixture['order_line_id'])->update(['quantity_ordered' => 100]);
        $product = DB::table('products')->insertGetId(['name' => 'Classic White Bun', 'is_active' => true], 'product_id');
        $variant = DB::table('product_variants')->insertGetId(['product_id' => $product, 'sku' => 'WHITE-80', 'weight_grams' => 80], 'variant_id');
        $secondLine = DB::table('customer_order_lines')->insertGetId([
            'order_id' => $fixture['order_id'], 'variant_id' => $variant, 'quantity_ordered' => 50, 'selling_unit_price' => '100.00',
        ], 'order_line_id');
        $thirdSupplier = DB::table('suppliers')->insertGetId(['name' => 'Third supplier', 'is_active' => true], 'supplier_id');
        $thirdOffer = DB::table('supplier_offers')->insertGetId([
            'supplier_id' => $thirdSupplier, 'variant_id' => $variant, 'unit_cost' => '65.00', 'is_active' => true,
        ], 'offer_id');
        $supplier = DB::table('suppliers')->insertGetId(['name' => 'Second supplier', 'is_active' => true], 'supplier_id');
        $offer = DB::table('supplier_offers')->insertGetId([
            'supplier_id' => $supplier, 'variant_id' => $fixture['variant_id'], 'unit_cost' => '44.00', 'is_active' => true,
        ], 'offer_id');
        $this->actingAs($this->owner())->from(route('owner.allocations.show', $reference));
        $this->get(route('owner.allocations.show', $reference))->assertOk()->assertSee('Lowest')->assertSee('PLAIN-60');
        $save = route('owner.allocations.save', [$reference, $fixture['order_line_id']]);
        $confirm = route('owner.allocations.confirm', $reference);
        $first = ['offer' => $fixture['offer_id'].':4000', 'required_on' => $due, 'quantity' => 60];
        $this->post($save, array_replace($first, ['offer' => "$thirdOffer:6500"]))->assertSessionHasErrors('allocation');
        $this->post($save, $first)->assertSessionHasNoErrors();
        $this->post($save, ['offer' => "$offer:4400", 'required_on' => $due, 'quantity' => 60])->assertSessionHasErrors('allocation');
        $this->post($confirm)->assertSessionHasErrors('allocation');
        $this->post($save, ['offer' => "$offer:4400", 'required_on' => $due, 'quantity' => 40])->assertSessionHasNoErrors();
        $this->post(route('owner.allocations.save', [$reference, $secondLine]), [
            'offer' => "$thirdOffer:6500", 'required_on' => $due, 'quantity' => 50,
        ])->assertSessionHasNoErrors();
        $this->get(route('owner.allocations.show', $reference))->assertOk()->assertSee('7,410.00');
        DB::table('supplier_offers')->where('offer_id', $fixture['offer_id'])->update(['unit_cost' => '42.00']);
        $this->post($confirm)->assertSessionHasErrors('allocation');
        $this->assertDatabaseCount('purchases', 0);
        $id = DB::table('supplier_allocations')->where('offer_id', $fixture['offer_id'])->value('id');
        DB::table('supplier_offers')->where('offer_id', $fixture['offer_id'])->update(['unit_cost' => '40.00']);
        $this->post($save, array_replace($first, ['allocation_id' => $id]))->assertSessionHasNoErrors();
        $this->post($confirm)->assertSessionHasNoErrors();
        $this->post($confirm)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('purchases', 3);
        DB::table('supplier_offers')->where('offer_id', $fixture['offer_id'])->update(['unit_cost' => '50.00']);
        $this->assertDatabaseHas('purchase_lines', ['offer_id' => $fixture['offer_id'], 'agreed_unit_cost' => '40.00']);
        $supplierUser = new User;
        $supplierUser->forceFill(['user_id' => 2, 'role' => 'SUPPLIER', 'is_active' => true, 'supplier_id' => $fixture['supplier_id']]);
        $otherAllocation = DB::table('supplier_allocations')->where('offer_id', $offer)->value('id');
        $this->actingAs($supplierUser)->get(route('supplier.assignments'))->assertOk()->assertSee('60 units')
            ->assertDontSee('Classic White Bun')->assertDontSee('A Customer')->assertDontSee('11,000.00');
        $this->post(route('supplier.assignments.start', $otherAllocation))->assertNotFound();
        $this->get(route('owner.allocations.show', $reference))->assertForbidden();
        $this->post(route('supplier.assignments.start', $id))->assertSessionHasNoErrors();
        $this->actingAs($this->owner())->post(route('owner.allocations.replace', [$reference, $id]), [
            'offer' => "$offer:4400", 'required_on' => $due,
        ])->assertSessionHasErrors('allocation');
        $receive = route('owner.allocations.receive', [$reference, $id]);
        $this->post($receive, ['quantity' => 30, 'expiry_date' => $requested])->assertSessionHasErrors('allocation');
        $this->post($receive, ['quantity' => 60, 'expiry_date' => $requested])->assertSessionHasNoErrors();
        $this->post($receive, ['quantity' => 60, 'expiry_date' => $requested])->assertSessionHasNoErrors();
        $this->post($receive, ['quantity' => 61, 'expiry_date' => $requested])->assertSessionHasErrors('allocation');
        $this->post(route('owner.allocations.replace', [$reference, $id]), [
            'offer' => "$offer:4400", 'required_on' => $due,
        ])->assertSessionHasErrors('allocation');
        $this->assertDatabaseCount('stock_batches', 1);
        $this->assertDatabaseHas('stock_reservations', ['quantity_reserved' => 60, 'status' => 'ACTIVE']);
        $this->post(route('owner.orders.confirm', $reference))->assertSessionHasErrors('allocation');
        $this->post(route('owner.orders.cancel', $reference))->assertSessionHasErrors('allocation');
        $second = DB::table('supplier_allocations')->where('offer_id', $offer)->value('id');
        $this->post(route('owner.allocations.receive', [$reference, $second]), ['quantity' => 40, 'expiry_date' => $requested])->assertSessionHasNoErrors();
        $third = DB::table('supplier_allocations')->where('offer_id', $thirdOffer)->value('id');
        $this->post(route('owner.allocations.receive', [$reference, $third]), ['quantity' => 50, 'expiry_date' => $requested])->assertSessionHasNoErrors();
        $this->get(route('owner.allocations.show', $reference))->assertOk()->assertSee('7,410.00')->assertSee('Confirm customer order');
        $this->post(route('owner.orders.confirm', $reference))->assertSessionHasNoErrors();
        $this->post(route('owner.orders.confirm', $reference))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('stock_reservations', 3);
        $this->assertDatabaseHas('customer_orders', ['status' => 'CONFIRMED', 'grand_total_minor' => 1100000]);
        $this->post(route('owner.orders.fulfill', $reference))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('customer_orders', ['status' => 'FULFILLED', 'grand_total_minor' => 1100000]);
        $this->assertDatabaseCount('stock_movements', 6);
    }

    public function test_legacy_bulk_schedule_reassignment_and_safe_cancellation_are_audited(): void
    {
        $fixture = $this->purchaseFixture();
        $this->installProcurementSchema();
        $activeOutlet = $this->createOutlet('Assigned outlet');
        $inactiveOutlet = $this->createOutlet('Inactive outlet', false);
        $date = now('Asia/Colombo')->addDay()->toDateString();
        $past = now('Asia/Colombo')->subDay()->toDateString();
        $reference = $fixture['order_reference'];
        $order = DB::table('customer_orders')->where('order_reference', $reference);
        $order->update(['order_type' => 'BULK']);
        $schedule = route('owner.allocations.schedule', $reference);
        $save = route('owner.allocations.save', [$reference, $fixture['order_line_id']]);
        $offer = $fixture['offer_id'].':4000';
        $draft = ['offer' => $offer, 'quantity' => 5, 'required_on' => $date];

        $this->actingAs($this->owner())->from(route('owner.allocations.show', $reference));
        $this->post($schedule, ['outlet_id' => $inactiveOutlet, 'requested_on' => $date])->assertSessionHasErrors('allocation');
        $this->post($schedule, ['outlet_id' => $activeOutlet, 'requested_on' => $past])->assertSessionHasErrors('allocation');
        $this->assertNull($order->value('requested_fulfilment_date'));
        $this->post($schedule, ['outlet_id' => $activeOutlet, 'requested_on' => $date])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('customer_orders', ['order_id' => $fixture['order_id'], 'requested_fulfilment_date' => $date, 'procurement_scheduled_by' => 1]);
        $this->post($save, array_replace($draft, ['quantity' => 0]))->assertSessionHasErrors('quantity');
        $this->post($save, array_replace($draft, ['required_on' => $past]))->assertSessionHasErrors('allocation');
        $this->post($save, array_replace($draft, ['required_on' => now('Asia/Colombo')->addDays(2)->toDateString()]))->assertSessionHasErrors('allocation');
        DB::table('supplier_offers')->where('offer_id', $fixture['offer_id'])->update(['is_active' => false]);
        $this->post($save, $draft)->assertSessionHasErrors('allocation');
        DB::table('supplier_offers')->where('offer_id', $fixture['offer_id'])->update(['is_active' => true]);
        DB::table('suppliers')->where('supplier_id', $fixture['supplier_id'])->update(['is_active' => false]);
        $this->get(route('owner.allocations.show', $reference))->assertOk()->assertDontSee('Demo Purchase Supplier');
        $this->post($save, $draft)->assertSessionHasErrors('allocation');
        DB::table('suppliers')->where('supplier_id', $fixture['supplier_id'])->update(['is_active' => true]);

        $this->post($save, $draft)->assertSessionHasNoErrors();
        $this->post(route('owner.allocations.confirm', $reference))->assertSessionHasNoErrors();
        $original = DB::table('supplier_allocations')->sole();
        $replacementSupplier = DB::table('suppliers')->insertGetId(['name' => 'Replacement supplier', 'is_active' => true], 'supplier_id');
        $alternative = DB::table('supplier_offers')->insertGetId([
            'supplier_id' => $replacementSupplier, 'variant_id' => $fixture['variant_id'], 'unit_cost' => '43.00', 'is_active' => true,
        ], 'offer_id');
        $this->post(route('owner.allocations.replace', [$reference, $original->id]), [
            'offer' => "$alternative:4300", 'required_on' => $date,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('supplier_allocations', ['id' => $original->id, 'status' => 'CANCELLED', 'closed_by' => 1]);
        $this->assertDatabaseHas('supplier_allocations', ['status' => 'ASSIGNED', 'replaces_id' => $original->id, 'quantity' => 5]);
        $this->post(route('owner.allocations.receive', [$reference, $original->id]), [
            'quantity' => 5, 'expiry_date' => $date,
        ])->assertSessionHasErrors('allocation');
        $this->post(route('owner.orders.cancel', $reference))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('purchase_lines', 2);
        $this->assertDatabaseCount('stock_batches', 0);
        $this->assertSame(2, DB::table('supplier_allocations')->where('status', 'CANCELLED')->count());
        $this->assertSame('CANCELLED', $order->value('status'));
    }

    public function test_negotiated_bulk_pricing_snapshots_special_costs_and_preserves_regular_offers(): void
    {
        $fixture = $this->purchaseFixture();
        $this->installProcurementSchema();
        $outlet = $this->createOutlet('Negotiation outlet');
        $requested = now('Asia/Colombo')->addDays(3)->toDateString();
        $reference = $fixture['order_reference'];
        DB::table('customer_orders')->update([
            'order_type' => 'BULK', 'fulfilling_outlet_id' => $outlet, 'requested_fulfilment_date' => $requested,
            'grand_total_minor' => 1145000,
        ]);
        DB::table('customer_order_lines')->where('order_line_id', $fixture['order_line_id'])->update(['quantity_ordered' => 75]);
        $product = DB::table('products')->insertGetId(['name' => 'Classic White Bun', 'is_active' => true], 'product_id');
        $variant = DB::table('product_variants')->insertGetId(['product_id' => $product, 'sku' => 'WHITE-80', 'weight_grams' => 80], 'variant_id');
        $secondLine = DB::table('customer_order_lines')->insertGetId([
            'order_id' => $fixture['order_id'], 'variant_id' => $variant, 'quantity_ordered' => 50, 'selling_unit_price' => 100,
        ], 'order_line_id');
        $otherOffer = DB::table('supplier_offers')->insertGetId([
            'supplier_id' => $fixture['supplier_id'], 'variant_id' => $variant, 'unit_cost' => 75, 'is_active' => true,
        ], 'offer_id');
        $this->actingAs($this->owner())->from(route('owner.allocations.show', $reference));
        $save = route('owner.allocations.save', [$reference, $fixture['order_line_id']]);
        $special = [
            'offer' => $fixture['offer_id'].':4000', 'required_on' => $requested, 'quantity' => 75,
            'pricing_method' => 'NEGOTIATED', 'negotiated_unit_cost' => '35.00',
        ];
        $this->post($save, $special)->assertSessionHasErrors('negotiation_note');
        $special['negotiation_note'] = 'Volume agreement';
        foreach (['-1', '0', '1.001'] as $invalid) {
            $this->post($save, array_replace($special, ['negotiated_unit_cost' => $invalid]))->assertSessionHasErrors('negotiated_unit_cost');
        }
        $this->post($save, $special)->assertSessionHasNoErrors();
        $this->post(route('owner.allocations.save', [$reference, $secondLine]), array_replace($special, [
            'offer' => "$otherOffer:7500", 'quantity' => 50, 'negotiated_unit_cost' => '65.00',
        ]))->assertSessionHasNoErrors();
        $this->get(route('owner.allocations.show', $reference))->assertOk()
            ->assertSee('Rs. 5,875.00')->assertSee('Rs. 875.00');
        DB::table('supplier_offers')->where('offer_id', $fixture['offer_id'])->update(['unit_cost' => 45]);
        $confirm = route('owner.allocations.confirm', $reference);
        $this->post($confirm)->assertSessionHasErrors('allocation');
        $this->assertDatabaseCount('purchase_lines', 0);
        DB::table('supplier_offers')->where('offer_id', $fixture['offer_id'])->update(['unit_cost' => 40]);
        $this->post($confirm)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('purchase_lines', ['offer_id' => $fixture['offer_id'], 'agreed_unit_cost' => 35]);
        $this->assertDatabaseHas('purchase_lines', ['offer_id' => $otherOffer, 'agreed_unit_cost' => 65]);
        $this->assertDatabaseHas('supplier_offers', ['offer_id' => $fixture['offer_id'], 'unit_cost' => 40]);
        $this->assertDatabaseHas('supplier_offers', ['offer_id' => $otherOffer, 'unit_cost' => 75]);
        $this->assertDatabaseHas('customer_orders', ['grand_total_minor' => 1145000]);
        $this->post($save, $special)->assertSessionHasErrors('allocation');

        DB::table('users')->insert(['user_id' => 2]);
        $pricing = app(\App\Services\SupplierOfferPricing::class);
        $pricing->save($fixture['supplier_id'], $fixture['variant_id'], '45.00', 2);
        $pricing->save($fixture['supplier_id'], $variant, '80.00', 2);
        $this->assertEquals([40, 45], DB::table('supplier_offer_prices')->where('offer_id', $fixture['offer_id'])
            ->orderBy('effective_from')->pluck('unit_cost')->all());
        $this->post(route('owner.replenishment.store'), [
            'outlet_id' => $outlet, 'variant_id' => $fixture['variant_id'], 'offer_id' => $fixture['offer_id'],
            'quantity' => 5, 'displayed_unit_cost' => '45.00',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('purchase_lines', ['order_line_id' => null, 'offer_id' => $fixture['offer_id'], 'agreed_unit_cost' => 45]);
        $this->assertDatabaseHas('purchase_lines', ['order_line_id' => $fixture['order_line_id'], 'agreed_unit_cost' => 35]);

        $supplier = new User;
        $supplier->forceFill(['user_id' => 2, 'role' => 'SUPPLIER', 'is_active' => true, 'supplier_id' => $fixture['supplier_id']]);
        $this->actingAs($supplier)->get(route('supplier.assignments'))->assertOk()
            ->assertSee('Special agreed price')->assertSee('2,625.00')->assertDontSee('Volume agreement');
        $this->post($save, $special)->assertForbidden();
        $this->get(route('owner.price-history'))->assertForbidden();
    }

    private function installProcurementSchema(): void
    {
        Schema::create('users', fn (Blueprint $table) => $table->id('user_id'));
        DB::table('users')->insert(['user_id' => 1]);
        Schema::table('customer_orders', function (Blueprint $table): void {
            $table->string('order_type')->default('STANDARD');
            $table->date('requested_fulfilment_date')->nullable();
            $table->unsignedBigInteger('grand_total_minor')->nullable();
        });
        $migration = require database_path('migrations/2026_12_11_000001_create_supplier_allocations.php');
        $migration->up();
        Schema::create('retail_prices', function (Blueprint $table): void {
            $table->id('retail_price_id');
            $table->unsignedBigInteger('variant_id');
            $table->decimal('unit_price', 12, 2);
            $table->dateTime('effective_from', 6);
            $table->unsignedBigInteger('set_by');
        });
        (require database_path('migrations/2026_12_11_000002_add_procurement_price_history.php'))->up();
    }

    public function test_bulk_and_event_orders_cannot_reserve_or_fulfill_outlet_stock(): void
    {
        $fixture = $this->receivingFixture();
        $this->installProcurementSchema();
        $outlet = $this->createOutlet('Confirmation Outlet');
        $this->createReceivedBatch($fixture, $outlet, 10, today()->addDays(5)->toDateString());
        $reference = $fixture['order_reference'];
        $details = route('owner.orders.show', $reference);
        $this->actingAs($this->owner())->from($details);

        foreach (['BULK', 'EVENT'] as $type) {
            DB::table('customer_orders')->where('order_reference', $reference)->update(['status' => 'SUBMITTED', 'order_type' => $type, 'fulfilling_outlet_id' => null]);
            $this->get($details)->assertOk()->assertSee('Supplier allocation is required')
                ->assertDontSee('Confirm order and reserve stock');
            $this->post(route('owner.orders.confirm', $reference), ['outlet_id' => $outlet])->assertSessionHasErrors('order');
            DB::table('customer_orders')->where('order_reference', $reference)->update(['status' => 'CONFIRMED', 'fulfilling_outlet_id' => $outlet]);
            $this->post(route('owner.orders.fulfill', $reference))->assertSessionHasErrors('allocation');
        }

        $this->assertDatabaseCount('stock_reservations', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_confirmation_requires_an_active_selected_outlet(): void
    {
        $fixture = $this->receivingFixture();
        $inactiveOutletId = $this->createOutlet('Inactive Outlet', false);
        $batchId = $this->createReceivedBatch($fixture, $inactiveOutletId, 5, today()->addDays(10)->toDateString());
        $confirmUrl = route('owner.orders.confirm', ['order_reference' => $fixture['order_reference']]);
        $detailsUrl = route('owner.orders.show', ['order_reference' => $fixture['order_reference']]);
        $this->actingAs($this->owner());

        $this->from($detailsUrl)
            ->post($confirmUrl)
            ->assertSessionHasErrors('outlet_id');

        $this->from($detailsUrl)
            ->post($confirmUrl, ['outlet_id' => $inactiveOutletId])
            ->assertSessionHasErrors('outlet_id');

        $this->assertSame('SUBMITTED', DB::table('customer_orders')->where('order_id', $fixture['order_id'])->value('status'));
        $this->assertNull(DB::table('customer_orders')->where('order_id', $fixture['order_id'])->value('fulfilling_outlet_id'));
        $this->assertSame(0, DB::table('stock_reservations')->count());
        $this->assertSame(5, (int) DB::table('stock_batches')->where('batch_id', $batchId)->value('quantity_remaining'));
    }

    public function test_confirmation_reserves_multiple_exact_variants_order_stock_first_and_general_stock_second(): void
    {
        $fixture = $this->receivingFixture();
        $outletId = $this->createOutlet('Confirmation Outlet');
        $ownFirstVariantBatchId = $this->createReceivedBatch(
            $fixture,
            $outletId,
            5,
            today()->addDays(20)->toDateString(),
        );
        $generalFirstVariantBatchId = $this->createStockBatch(
            $fixture['supplier_id'],
            $fixture['offer_id'],
            null,
            $outletId,
            5,
            today()->addDay()->toDateString(),
        );

        $secondVariantId = DB::table('product_variants')->insertGetId([
            'product_id' => $fixture['product_id'],
            'weight_grams' => '100.000',
            'sku' => 'PLAIN-100',
        ], 'variant_id');
        $secondLineId = DB::table('customer_order_lines')->insertGetId([
            'order_id' => $fixture['order_id'],
            'variant_id' => $secondVariantId,
            'quantity_ordered' => 4,
            'selling_unit_price' => '90.00',
        ], 'order_line_id');
        $secondOfferId = DB::table('supplier_offers')->insertGetId([
            'supplier_id' => $fixture['supplier_id'],
            'variant_id' => $secondVariantId,
            'unit_cost' => '65.00',
            'is_active' => true,
        ], 'offer_id');
        $ownSecondVariantBatchId = $this->createStockBatch(
            $fixture['supplier_id'],
            $secondOfferId,
            $secondLineId,
            $outletId,
            2,
            today()->addDays(30)->toDateString(),
        );
        $generalSecondVariantBatchId = $this->createStockBatch(
            $fixture['supplier_id'],
            $secondOfferId,
            null,
            $outletId,
            2,
            today()->addDays(5)->toDateString(),
        );

        $this->actingAs($this->owner())
            ->post(route('owner.orders.confirm', ['order_reference' => $fixture['order_reference']]), [
                'outlet_id' => $outletId,
            ])
            ->assertSessionHas('status', 'Order confirmed and stock reserved.');

        $reservations = DB::table('stock_reservations')
            ->orderBy('order_line_id')
            ->orderBy('batch_id')
            ->get();

        $this->assertSame(3, $reservations->count());
        $this->assertSame([
            [$fixture['order_line_id'], $ownFirstVariantBatchId, 5],
            [$secondLineId, $ownSecondVariantBatchId, 2],
            [$secondLineId, $generalSecondVariantBatchId, 2],
        ], $reservations->map(fn ($reservation) => [
            (int) $reservation->order_line_id,
            (int) $reservation->batch_id,
            (int) $reservation->quantity_reserved,
        ])->all());
        $this->assertSame(5, (int) DB::table('stock_batches')->where('batch_id', $ownFirstVariantBatchId)->value('quantity_remaining'));
        $this->assertSame(5, (int) DB::table('stock_batches')->where('batch_id', $generalFirstVariantBatchId)->value('quantity_remaining'));
        $this->assertSame(2, (int) DB::table('stock_batches')->where('batch_id', $ownSecondVariantBatchId)->value('quantity_remaining'));
        $this->assertSame(2, (int) DB::table('stock_batches')->where('batch_id', $generalSecondVariantBatchId)->value('quantity_remaining'));
        $this->assertSame($outletId, (int) DB::table('customer_orders')->where('order_id', $fixture['order_id'])->value('fulfilling_outlet_id'));
    }

    public function test_confirmation_can_reuse_stock_linked_to_a_cancelled_order(): void
    {
        $fixture = $this->receivingFixture();
        $outletId = $this->createOutlet('Confirmation Outlet');
        $cancelledOrderId = DB::table('customer_orders')->insertGetId([
            'order_reference' => 'ORD-CANCELLED-STOCK',
            'status' => 'CANCELLED',
            'submitted_at' => '2026-12-04 10:00:00',
            'customer_name' => 'Cancelled Customer',
            'customer_phone' => '+94770000000',
        ], 'order_id');
        $cancelledLineId = DB::table('customer_order_lines')->insertGetId([
            'order_id' => $cancelledOrderId,
            'variant_id' => $fixture['variant_id'],
            'quantity_ordered' => 5,
            'selling_unit_price' => '60.00',
        ], 'order_line_id');
        $batchId = $this->createStockBatch(
            $fixture['supplier_id'],
            $fixture['offer_id'],
            $cancelledLineId,
            $outletId,
            5,
            today()->addDays(10)->toDateString(),
        );
        DB::table('stock_reservations')->insert([
            'order_line_id' => $cancelledLineId,
            'batch_id' => $batchId,
            'quantity_reserved' => 5,
            'status' => 'RELEASED',
            'reserved_at' => now()->subDay(),
            'closed_at' => now(),
        ]);

        $this->actingAs($this->owner())
            ->post(route('owner.orders.confirm', ['order_reference' => $fixture['order_reference']]), [
                'outlet_id' => $outletId,
            ])
            ->assertSessionHas('status', 'Order confirmed and stock reserved.');

        $this->assertSame(2, DB::table('stock_reservations')->count());
        $this->assertSame('RELEASED', DB::table('stock_reservations')->where('order_line_id', $cancelledLineId)->value('status'));
        $this->assertSame($batchId, (int) DB::table('stock_reservations')->where('order_line_id', $fixture['order_line_id'])->value('batch_id'));
        $this->assertSame(5, (int) DB::table('stock_batches')->where('batch_id', $batchId)->value('quantity_remaining'));
    }

    public function test_stock_linked_to_another_open_order_is_not_eligible_for_confirmation(): void
    {
        $fixture = $this->receivingFixture();
        $outletId = $this->createOutlet('Confirmation Outlet');
        $openOrderId = DB::table('customer_orders')->insertGetId([
            'order_reference' => 'ORD-OPEN-STOCK',
            'status' => 'SUBMITTED',
            'submitted_at' => '2026-12-04 10:00:00',
            'customer_name' => 'Open Customer',
            'customer_phone' => '+94770000000',
        ], 'order_id');
        $openLineId = DB::table('customer_order_lines')->insertGetId([
            'order_id' => $openOrderId,
            'variant_id' => $fixture['variant_id'],
            'quantity_ordered' => 5,
            'selling_unit_price' => '60.00',
        ], 'order_line_id');
        $this->createStockBatch(
            $fixture['supplier_id'],
            $fixture['offer_id'],
            $openLineId,
            $outletId,
            5,
            today()->addDays(10)->toDateString(),
        );

        $this->actingAs($this->owner())
            ->from(route('owner.orders.show', ['order_reference' => $fixture['order_reference']]))
            ->post(route('owner.orders.confirm', ['order_reference' => $fixture['order_reference']]), [
                'outlet_id' => $outletId,
            ])
            ->assertSessionHasErrors('stock');

        $this->assertSame('SUBMITTED', DB::table('customer_orders')->where('order_id', $fixture['order_id'])->value('status'));
        $this->assertNull(DB::table('customer_orders')->where('order_id', $fixture['order_id'])->value('fulfilling_outlet_id'));
        $this->assertSame(0, DB::table('stock_reservations')->count());
    }

    public function test_shortage_on_one_variant_rolls_back_all_reservations_and_outlet_assignment(): void
    {
        $fixture = $this->receivingFixture();
        $outletId = $this->createOutlet('Confirmation Outlet');
        $batchId = $this->createReceivedBatch($fixture, $outletId, 5, today()->addDays(10)->toDateString());
        $secondVariantId = DB::table('product_variants')->insertGetId([
            'product_id' => $fixture['product_id'],
            'weight_grams' => '100.000',
            'sku' => 'PLAIN-100',
        ], 'variant_id');
        DB::table('customer_order_lines')->insert([
            'order_id' => $fixture['order_id'],
            'variant_id' => $secondVariantId,
            'quantity_ordered' => 1,
            'selling_unit_price' => '90.00',
        ]);

        $this->actingAs($this->owner())
            ->from(route('owner.orders.show', ['order_reference' => $fixture['order_reference']]))
            ->post(route('owner.orders.confirm', ['order_reference' => $fixture['order_reference']]), [
                'outlet_id' => $outletId,
            ])
            ->assertSessionHasErrors('stock');

        $this->assertSame('SUBMITTED', DB::table('customer_orders')->where('order_id', $fixture['order_id'])->value('status'));
        $this->assertNull(DB::table('customer_orders')->where('order_id', $fixture['order_id'])->value('fulfilling_outlet_id'));
        $this->assertSame(0, DB::table('stock_reservations')->count());
        $this->assertSame(5, (int) DB::table('stock_batches')->where('batch_id', $batchId)->value('quantity_remaining'));
    }

    public function test_repeated_confirmation_does_not_reserve_stock_twice(): void
    {
        $fixture = $this->receivingFixture();
        $outletId = $this->createOutlet('Confirmation Outlet');
        $this->createReceivedBatch($fixture, $outletId, 5, today()->addDays(30)->toDateString());
        $this->actingAs($this->owner());
        $detailsUrl = route('owner.orders.show', ['order_reference' => $fixture['order_reference']]);
        $confirmUrl = route('owner.orders.confirm', ['order_reference' => $fixture['order_reference']]);

        $this->from($detailsUrl)
            ->post($confirmUrl, ['outlet_id' => $outletId])
            ->assertSessionHas('status');
        $this->from($detailsUrl)->post($confirmUrl)->assertSessionHasErrors('order');

        $this->assertSame(1, DB::table('stock_reservations')->count());
        $this->assertSame('CONFIRMED', DB::table('customer_orders')->value('status'));
    }

    public function test_insufficient_reserved_availability_leaves_existing_reservations_unchanged(): void
    {
        $fixture = $this->receivingFixture();
        $outletId = $this->createOutlet('Confirmation Outlet');
        $batchId = $this->createReceivedBatch($fixture, $outletId, 5, today()->addDays(30)->toDateString());
        $otherOrderId = DB::table('customer_orders')->insertGetId([
            'order_reference' => 'ORD-OTHER-RESERVATION',
            'status' => 'SUBMITTED',
            'submitted_at' => '2026-12-04 10:00:00',
            'customer_name' => 'Another Customer',
            'customer_phone' => '+94770000000',
        ], 'order_id');
        $otherOrderLineId = DB::table('customer_order_lines')->insertGetId([
            'order_id' => $otherOrderId,
            'variant_id' => $fixture['variant_id'],
            'quantity_ordered' => 1,
            'selling_unit_price' => '60.00',
        ], 'order_line_id');
        DB::table('stock_reservations')->insert([
            'order_line_id' => $otherOrderLineId,
            'batch_id' => $batchId,
            'quantity_reserved' => 1,
            'status' => 'ACTIVE',
            'reserved_at' => now(),
            'closed_at' => null,
        ]);
        $this->actingAs($this->owner());

        $this->from(route('owner.orders.show', ['order_reference' => $fixture['order_reference']]))
            ->post(route('owner.orders.confirm', ['order_reference' => $fixture['order_reference']]), [
                'outlet_id' => $outletId,
            ])
            ->assertSessionHasErrors('stock');

        $this->assertSame(1, DB::table('stock_reservations')->count());
        $this->assertSame(5, (int) DB::table('stock_batches')->where('batch_id', $batchId)->value('quantity_remaining'));
        $this->assertSame('SUBMITTED', DB::table('customer_orders')->where('order_id', $fixture['order_id'])->value('status'));
    }

    public function test_expired_batches_and_stock_at_a_different_assigned_outlet_cannot_be_reserved(): void
    {
        $fixture = $this->receivingFixture();
        $stockOutletId = $this->createOutlet('Stock Outlet');
        $assignedOutletId = $this->createOutlet('Assigned Outlet');
        $batchId = $this->createReceivedBatch($fixture, $stockOutletId, 5, today()->subDay()->toDateString());
        DB::table('customer_orders')
            ->where('order_id', $fixture['order_id'])
            ->update(['fulfilling_outlet_id' => $assignedOutletId]);
        $this->actingAs($this->owner());
        $detailsUrl = route('owner.orders.show', ['order_reference' => $fixture['order_reference']]);
        $confirmUrl = route('owner.orders.confirm', ['order_reference' => $fixture['order_reference']]);

        $this->from($detailsUrl)->post($confirmUrl)->assertSessionHasErrors('stock');

        DB::table('stock_batches')
            ->where('batch_id', $batchId)
            ->update(['expiry_date' => today()->addDays(30)->toDateString()]);

        $this->from($detailsUrl)->post($confirmUrl)->assertSessionHasErrors('stock');

        $this->assertSame(0, DB::table('stock_reservations')->count());
        $this->assertSame('SUBMITTED', DB::table('customer_orders')->where('order_id', $fixture['order_id'])->value('status'));
    }

    public function test_confirmation_preserves_an_assigned_outlet_and_rejects_a_different_selection(): void
    {
        $fixture = $this->receivingFixture();
        $assignedOutletId = $this->createOutlet('Assigned Outlet');
        $otherOutletId = $this->createOutlet('Other Outlet');
        $this->createReceivedBatch($fixture, $assignedOutletId, 5, today()->addDays(10)->toDateString());
        DB::table('customer_orders')
            ->where('order_id', $fixture['order_id'])
            ->update(['fulfilling_outlet_id' => $assignedOutletId]);
        $this->actingAs($this->owner());
        $confirmUrl = route('owner.orders.confirm', ['order_reference' => $fixture['order_reference']]);

        $this->from(route('owner.orders.show', ['order_reference' => $fixture['order_reference']]))
            ->post($confirmUrl, ['outlet_id' => $otherOutletId])
            ->assertSessionHasErrors('outlet_id');

        $this->assertSame('SUBMITTED', DB::table('customer_orders')->where('order_id', $fixture['order_id'])->value('status'));
        $this->assertSame($assignedOutletId, (int) DB::table('customer_orders')->where('order_id', $fixture['order_id'])->value('fulfilling_outlet_id'));
        $this->assertSame(0, DB::table('stock_reservations')->count());

        $this->from(route('owner.orders.show', ['order_reference' => $fixture['order_reference']]))
            ->post($confirmUrl)
            ->assertSessionHas('status', 'Order confirmed and stock reserved.');

        $this->assertSame($assignedOutletId, (int) DB::table('customer_orders')->where('order_id', $fixture['order_id'])->value('fulfilling_outlet_id'));
    }

    public function test_any_unreservable_order_line_prevents_all_partial_reservations(): void
    {
        $fixture = $this->receivingFixture();
        $otherLineId = DB::table('customer_order_lines')->insertGetId([
            'order_id' => $fixture['order_id'],
            'variant_id' => $fixture['variant_id'],
            'quantity_ordered' => 1,
            'selling_unit_price' => '60.00',
        ], 'order_line_id');
        $firstOutletId = $this->createOutlet('First Outlet');
        $secondOutletId = $this->createOutlet('Second Outlet');
        $this->createReceivedBatch($fixture, $firstOutletId, 5, today()->addDays(30)->toDateString());

        $secondPurchaseId = DB::table('purchases')->insertGetId([
            'supplier_id' => $fixture['supplier_id'],
            'receiving_outlet_id' => $secondOutletId,
            'recorded_by' => 1,
            'purchased_at' => now(),
        ], 'purchase_id');
        $secondPurchaseLineId = DB::table('purchase_lines')->insertGetId([
            'purchase_id' => $secondPurchaseId,
            'offer_id' => $fixture['offer_id'],
            'quantity_ordered' => 1,
            'agreed_unit_cost' => '40.00',
            'order_line_id' => $otherLineId,
        ], 'purchase_line_id');
        DB::table('stock_batches')->insert([
            'purchase_line_id' => $secondPurchaseLineId,
            'quantity_received' => 1,
            'quantity_remaining' => 1,
            'expiry_date' => today()->addDays(30)->toDateString(),
            'received_at' => now(),
        ]);
        $this->actingAs($this->owner());

        $this->from(route('owner.orders.show', ['order_reference' => $fixture['order_reference']]))
            ->post(route('owner.orders.confirm', ['order_reference' => $fixture['order_reference']]), [
                'outlet_id' => $firstOutletId,
            ])
            ->assertSessionHasErrors('stock');

        $this->assertSame(0, DB::table('stock_reservations')->count());
        $this->assertSame('SUBMITTED', DB::table('customer_orders')->where('order_id', $fixture['order_id'])->value('status'));
        $this->assertNull(DB::table('customer_orders')->where('order_id', $fixture['order_id'])->value('fulfilling_outlet_id'));
    }

    public function test_guests_non_owners_and_inactive_owners_cannot_confirm_orders(): void
    {
        $confirmUrl = route('owner.orders.confirm', ['order_reference' => 'UNKNOWN']);

        $this->post($confirmUrl)->assertRedirect(route('login'));

        foreach ([
            ['role' => 'STAFF', 'is_active' => true],
            ['role' => 'BUSINESS_OWNER', 'is_active' => false],
        ] as $attributes) {
            $user = new User;
            $user->forceFill($attributes);

            $this->actingAs($user)->post($confirmUrl)->assertForbidden();
        }
    }

    public function test_active_owner_fulfills_order_and_records_one_movement_per_reservation(): void
    {
        $fixture = $this->fulfillmentFixture();
        $this->actingAs($this->owner());
        $detailsUrl = route('owner.orders.show', ['order_reference' => $fixture['order_reference']]);

        $this->from($detailsUrl)
            ->post(route('owner.orders.fulfill', ['order_reference' => $fixture['order_reference']]))
            ->assertRedirect($detailsUrl)
            ->assertSessionHas('status', 'Order marked as fulfilled.');

        $reservation = DB::table('stock_reservations')
            ->where('reservation_id', $fixture['reservation_id'])
            ->first();
        $movement = DB::table('stock_movements')
            ->where('reservation_id', $fixture['reservation_id'])
            ->first();

        $this->assertSame('FULFILLED', DB::table('customer_orders')->value('status'));
        $this->assertSame(0, (int) DB::table('stock_batches')->value('quantity_remaining'));
        $this->assertSame('FULFILLED', $reservation->status);
        $this->assertNotNull($reservation->closed_at);
        $this->assertNotNull($movement);
        $this->assertSame('WEBSITE_FULFILLMENT', $movement->movement_type);
        $this->assertSame(-5, (int) $movement->quantity_change);
        $this->assertSame(1, (int) $movement->performed_by);
        $this->assertSame($fixture['reservation_id'], (int) $movement->reservation_id);
        $this->assertSame(1, DB::table('stock_movements')->where('movement_type', 'WEBSITE_FULFILLMENT')->count());

        $this->get($detailsUrl)
            ->assertOk()
            ->assertSee('FULFILLED')
            ->assertDontSee('Mark as fulfilled');
    }

    public function test_repeated_fulfillment_does_not_deduct_stock_or_record_another_movement(): void
    {
        $fixture = $this->fulfillmentFixture();
        $this->actingAs($this->owner());
        $detailsUrl = route('owner.orders.show', ['order_reference' => $fixture['order_reference']]);
        $fulfillUrl = route('owner.orders.fulfill', ['order_reference' => $fixture['order_reference']]);

        $this->from($detailsUrl)->post($fulfillUrl)->assertSessionHas('status');
        $this->from($detailsUrl)->post($fulfillUrl)->assertSessionHasErrors('fulfillment');

        $this->assertSame('FULFILLED', DB::table('customer_orders')->value('status'));
        $this->assertSame(0, (int) DB::table('stock_batches')->value('quantity_remaining'));
        $this->assertSame(1, DB::table('stock_movements')->where('movement_type', 'WEBSITE_FULFILLMENT')->count());
    }

    public function test_guests_non_owners_and_inactive_owners_cannot_fulfill_orders(): void
    {
        $fulfillUrl = route('owner.orders.fulfill', ['order_reference' => 'UNKNOWN']);

        $this->post($fulfillUrl)->assertRedirect(route('login'));

        foreach ([
            ['role' => 'STAFF', 'is_active' => true],
            ['role' => 'BUSINESS_OWNER', 'is_active' => false],
        ] as $attributes) {
            $user = new User;
            $user->forceFill($attributes);

            $this->actingAs($user)->post($fulfillUrl)->assertForbidden();
        }
    }

    public function test_expired_or_inconsistent_reserved_stock_is_not_fulfilled(): void
    {
        $expiredFixture = $this->fulfillmentFixture(today()->subDay()->toDateString());
        $this->actingAs($this->owner());
        $expiredUrl = route('owner.orders.fulfill', ['order_reference' => $expiredFixture['order_reference']]);

        $this->from(route('owner.orders.show', ['order_reference' => $expiredFixture['order_reference']]))
            ->post($expiredUrl)
            ->assertSessionHasErrors('fulfillment');

        $this->assertSame('CONFIRMED', DB::table('customer_orders')->value('status'));
        $this->assertSame(5, (int) DB::table('stock_batches')->value('quantity_remaining'));
        $this->assertSame('ACTIVE', DB::table('stock_reservations')->value('status'));
        $this->assertSame(0, DB::table('stock_movements')->where('movement_type', 'WEBSITE_FULFILLMENT')->count());

        DB::table('stock_batches')
            ->where('batch_id', $expiredFixture['batch_id'])
            ->update(['expiry_date' => today()->addDays(30)->toDateString()]);
        $otherOutletId = $this->createOutlet('Other Fulfillment Outlet');
        DB::table('purchases')
            ->where('purchase_id', $expiredFixture['purchase_id'])
            ->update(['receiving_outlet_id' => $otherOutletId]);

        $this->from(route('owner.orders.show', ['order_reference' => $expiredFixture['order_reference']]))
            ->post($expiredUrl)
            ->assertSessionHasErrors('fulfillment');

        $this->assertSame('CONFIRMED', DB::table('customer_orders')->value('status'));
        $this->assertSame(5, (int) DB::table('stock_batches')->value('quantity_remaining'));
        $this->assertSame('ACTIVE', DB::table('stock_reservations')->value('status'));
        $this->assertSame(0, DB::table('stock_movements')->where('movement_type', 'WEBSITE_FULFILLMENT')->count());
    }

    public function test_failure_on_one_line_rolls_back_all_fulfillment_changes(): void
    {
        $fixture = $this->fulfillmentFixture();
        $secondLineId = DB::table('customer_order_lines')->insertGetId([
            'order_id' => $fixture['order_id'],
            'variant_id' => $fixture['variant_id'],
            'quantity_ordered' => 1,
            'selling_unit_price' => '60.00',
        ], 'order_line_id');
        $secondPurchaseId = DB::table('purchases')->insertGetId([
            'supplier_id' => $fixture['supplier_id'],
            'receiving_outlet_id' => $fixture['outlet_id'],
            'recorded_by' => 1,
            'purchased_at' => now(),
        ], 'purchase_id');
        $secondPurchaseLineId = DB::table('purchase_lines')->insertGetId([
            'purchase_id' => $secondPurchaseId,
            'offer_id' => $fixture['offer_id'],
            'quantity_ordered' => 1,
            'agreed_unit_cost' => '40.00',
            'order_line_id' => $secondLineId,
        ], 'purchase_line_id');
        $secondBatchId = DB::table('stock_batches')->insertGetId([
            'purchase_line_id' => $secondPurchaseLineId,
            'quantity_received' => 1,
            'quantity_remaining' => 1,
            'expiry_date' => today()->subDay()->toDateString(),
            'received_at' => now(),
        ], 'batch_id');
        DB::table('stock_reservations')->insert([
            'order_line_id' => $secondLineId,
            'batch_id' => $secondBatchId,
            'quantity_reserved' => 1,
            'status' => 'ACTIVE',
            'reserved_at' => now(),
            'closed_at' => null,
        ]);
        $this->actingAs($this->owner());

        $this->from(route('owner.orders.show', ['order_reference' => $fixture['order_reference']]))
            ->post(route('owner.orders.fulfill', ['order_reference' => $fixture['order_reference']]))
            ->assertSessionHasErrors('fulfillment');

        $this->assertSame('CONFIRMED', DB::table('customer_orders')->value('status'));
        $this->assertSame(5, (int) DB::table('stock_batches')->where('batch_id', $fixture['batch_id'])->value('quantity_remaining'));
        $this->assertSame(1, (int) DB::table('stock_batches')->where('batch_id', $secondBatchId)->value('quantity_remaining'));
        $this->assertSame(2, DB::table('stock_reservations')->where('status', 'ACTIVE')->count());
        $this->assertSame(0, DB::table('stock_movements')->where('movement_type', 'WEBSITE_FULFILLMENT')->count());
    }

    public function test_owner_cancels_submitted_and_sourcing_orders_without_reservations(): void
    {
        $fixture = $this->purchaseFixture();
        $sourcingOrderId = DB::table('customer_orders')->insertGetId([
            'order_reference' => 'ORD-SOURCING-NO-STOCK',
            'status' => 'SOURCING',
            'submitted_at' => '2026-12-04 10:00:00',
            'customer_name' => 'Another Customer',
            'customer_phone' => '+94770000000',
        ], 'order_id');
        $this->actingAs($this->owner());

        foreach ([
            $fixture['order_reference'],
            'ORD-SOURCING-NO-STOCK',
        ] as $orderReference) {
            $detailsUrl = route('owner.orders.show', ['order_reference' => $orderReference]);

            $this->get($detailsUrl)
                ->assertOk()
                ->assertSee('Cancel this order?', false)
                ->assertSee('Cancel order');

            $this->from($detailsUrl)
                ->post(route('owner.orders.cancel', ['order_reference' => $orderReference]))
                ->assertSessionHas('status', 'Order cancelled and active reservations released.');
        }

        $this->assertSame('CANCELLED', DB::table('customer_orders')->where('order_id', $fixture['order_id'])->value('status'));
        $this->assertSame('CANCELLED', DB::table('customer_orders')->where('order_id', $sourcingOrderId)->value('status'));
        $this->assertSame(0, DB::table('stock_reservations')->count());
        $this->assertSame(0, DB::table('stock_movements')->count());

        $this->get(route('owner.orders.show', ['order_reference' => $fixture['order_reference']]))
            ->assertOk()
            ->assertSee('CANCELLED')
            ->assertDontSee('Cancel order')
            ->assertDontSee('Confirm order and reserve stock');
    }

    public function test_cancelling_confirmed_order_releases_reservations_without_changing_stock_or_movements(): void
    {
        $fixture = $this->fulfillmentFixture();
        DB::table('stock_movements')->insert([
            'batch_id' => $fixture['batch_id'],
            'movement_type' => 'RECEIPT',
            'quantity_change' => 5,
            'occurred_at' => now(),
            'performed_by' => 1,
            'sale_line_id' => null,
            'reason' => 'Test receipt',
            'reservation_id' => null,
        ]);
        $this->actingAs($this->owner());
        $detailsUrl = route('owner.orders.show', ['order_reference' => $fixture['order_reference']]);

        $this->from($detailsUrl)
            ->post(route('owner.orders.cancel', ['order_reference' => $fixture['order_reference']]))
            ->assertRedirect($detailsUrl)
            ->assertSessionHas('status', 'Order cancelled and active reservations released.');

        $reservation = DB::table('stock_reservations')
            ->where('reservation_id', $fixture['reservation_id'])
            ->first();

        $this->assertSame('CANCELLED', DB::table('customer_orders')->value('status'));
        $this->assertSame('RELEASED', $reservation->status);
        $this->assertNotNull($reservation->closed_at);
        $this->assertSame(5, (int) DB::table('stock_batches')->where('batch_id', $fixture['batch_id'])->value('quantity_remaining'));
        $this->assertSame(1, DB::table('stock_movements')->count());
        $this->assertSame('RECEIPT', DB::table('stock_movements')->value('movement_type'));
        $this->assertSame(1, DB::table('purchases')->count());

        $this->get($detailsUrl)
            ->assertOk()
            ->assertSee('CANCELLED')
            ->assertSee('<dt>Reserved quantity</dt><dd>0</dd>', false)
            ->assertDontSee('Cancel order')
            ->assertDontSee('Mark as fulfilled');
    }

    public function test_repeated_cancellation_is_a_harmless_no_op(): void
    {
        $fixture = $this->purchaseFixture();
        $this->actingAs($this->owner());
        $detailsUrl = route('owner.orders.show', ['order_reference' => $fixture['order_reference']]);
        $cancelUrl = route('owner.orders.cancel', ['order_reference' => $fixture['order_reference']]);

        $this->from($detailsUrl)->post($cancelUrl)->assertSessionHas('status', 'Order cancelled and active reservations released.');
        $this->from($detailsUrl)->post($cancelUrl)->assertSessionHas('status', 'Order was already cancelled.');

        $this->assertSame('CANCELLED', DB::table('customer_orders')->value('status'));
        $this->assertSame(0, DB::table('stock_reservations')->count());
        $this->assertSame(0, DB::table('stock_movements')->count());
    }

    public function test_fulfilled_order_cannot_be_cancelled(): void
    {
        $fixture = $this->fulfillmentFixture();
        $this->actingAs($this->owner());
        $detailsUrl = route('owner.orders.show', ['order_reference' => $fixture['order_reference']]);

        $this->from($detailsUrl)
            ->post(route('owner.orders.fulfill', ['order_reference' => $fixture['order_reference']]))
            ->assertSessionHas('status');

        $this->from($detailsUrl)
            ->post(route('owner.orders.cancel', ['order_reference' => $fixture['order_reference']]))
            ->assertSessionHasErrors('order');

        $this->assertSame('FULFILLED', DB::table('customer_orders')->value('status'));
        $this->assertSame('FULFILLED', DB::table('stock_reservations')->value('status'));
        $this->assertSame(0, (int) DB::table('stock_batches')->value('quantity_remaining'));
        $this->assertSame(1, DB::table('stock_movements')->where('movement_type', 'WEBSITE_FULFILLMENT')->count());
    }

    public function test_guests_non_owners_and_inactive_owners_cannot_cancel_orders(): void
    {
        $cancelUrl = route('owner.orders.cancel', ['order_reference' => 'UNKNOWN']);

        $this->post($cancelUrl)->assertRedirect(route('login'));

        foreach ([
            ['role' => 'STAFF', 'is_active' => true],
            ['role' => 'BUSINESS_OWNER', 'is_active' => false],
        ] as $attributes) {
            $user = new User;
            $user->forceFill($attributes);

            $this->actingAs($user)->post($cancelUrl)->assertForbidden();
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

    private function createOrdersTable(): void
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

        Schema::create('outlets', function (Blueprint $table) {
            $table->bigIncrements('outlet_id');
            $table->string('outlet_name');
            $table->string('address');
            $table->boolean('is_active');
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
            $table->dateTime('updated_at', 6)->nullable();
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
            $table->unique('reservation_id');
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

    private function purchaseFixture(string $status = 'SUBMITTED'): array
    {
        $this->createOrderTables();
        $orderId = DB::table('customer_orders')->insertGetId([
            'order_reference' => 'ORD-PURCHASE',
            'status' => $status,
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
        $orderLineId = DB::table('customer_order_lines')->insertGetId([
            'order_id' => $orderId,
            'variant_id' => $variantId,
            'quantity_ordered' => 5,
            'selling_unit_price' => '60.00',
        ], 'order_line_id');
        $supplierId = DB::table('suppliers')->insertGetId([
            'name' => 'Demo Purchase Supplier',
            'is_active' => true,
        ], 'supplier_id');
        $offerId = DB::table('supplier_offers')->insertGetId([
            'supplier_id' => $supplierId,
            'variant_id' => $variantId,
            'unit_cost' => '40.00',
            'is_active' => true,
        ], 'offer_id');

        return [
            'order_id' => $orderId,
            'order_reference' => 'ORD-PURCHASE',
            'order_line_id' => $orderLineId,
            'variant_id' => $variantId,
            'product_id' => $productId,
            'supplier_id' => $supplierId,
            'offer_id' => $offerId,
        ];
    }

    private function receivingFixture(): array
    {
        $fixture = $this->purchaseFixture();
        $purchaseId = DB::table('purchases')->insertGetId([
            'supplier_id' => $fixture['supplier_id'],
            'receiving_outlet_id' => null,
            'recorded_by' => 1,
            'purchased_at' => '2026-12-04 10:00:00',
        ], 'purchase_id');
        $purchaseLineId = DB::table('purchase_lines')->insertGetId([
            'purchase_id' => $purchaseId,
            'offer_id' => $fixture['offer_id'],
            'quantity_ordered' => 5,
            'agreed_unit_cost' => '40.00',
            'order_line_id' => $fixture['order_line_id'],
        ], 'purchase_line_id');

        return $fixture + [
            'purchase_id' => $purchaseId,
            'purchase_line_id' => $purchaseLineId,
        ];
    }

    private function createOutlet(string $name, bool $isActive = true): int
    {
        return DB::table('outlets')->insertGetId([
            'outlet_name' => $name,
            'address' => 'Local demo address',
            'is_active' => $isActive,
        ], 'outlet_id');
    }

    private function createReceivedBatch(array $fixture, int $outletId, int $quantity, string $expiryDate): int
    {
        DB::table('purchases')
            ->where('purchase_id', $fixture['purchase_id'])
            ->update(['receiving_outlet_id' => $outletId]);

        return DB::table('stock_batches')->insertGetId([
            'purchase_line_id' => $fixture['purchase_line_id'],
            'quantity_received' => $quantity,
            'quantity_remaining' => $quantity,
            'expiry_date' => $expiryDate,
            'received_at' => now(),
        ], 'batch_id');
    }

    private function createStockBatch(
        int $supplierId,
        int $offerId,
        ?int $orderLineId,
        int $outletId,
        int $quantity,
        string $expiryDate,
    ): int {
        $purchaseId = DB::table('purchases')->insertGetId([
            'supplier_id' => $supplierId,
            'receiving_outlet_id' => $outletId,
            'recorded_by' => 1,
            'purchased_at' => now(),
        ], 'purchase_id');
        $purchaseLineId = DB::table('purchase_lines')->insertGetId([
            'purchase_id' => $purchaseId,
            'offer_id' => $offerId,
            'quantity_ordered' => $quantity,
            'agreed_unit_cost' => '40.00',
            'order_line_id' => $orderLineId,
        ], 'purchase_line_id');

        return DB::table('stock_batches')->insertGetId([
            'purchase_line_id' => $purchaseLineId,
            'quantity_received' => $quantity,
            'quantity_remaining' => $quantity,
            'expiry_date' => $expiryDate,
            'received_at' => now(),
        ], 'batch_id');
    }

    private function fulfillmentFixture(?string $expiryDate = null): array
    {
        $fixture = $this->receivingFixture();
        $outletId = $this->createOutlet('Fulfillment Outlet');
        $batchId = $this->createReceivedBatch(
            $fixture,
            $outletId,
            5,
            $expiryDate ?? today()->addDays(30)->toDateString(),
        );
        DB::table('customer_orders')
            ->where('order_id', $fixture['order_id'])
            ->update([
                'status' => 'CONFIRMED',
                'fulfilling_outlet_id' => $outletId,
            ]);
        $reservationId = DB::table('stock_reservations')->insertGetId([
            'order_line_id' => $fixture['order_line_id'],
            'batch_id' => $batchId,
            'quantity_reserved' => 5,
            'status' => 'ACTIVE',
            'reserved_at' => now(),
            'closed_at' => null,
        ], 'reservation_id');

        return $fixture + [
            'outlet_id' => $outletId,
            'batch_id' => $batchId,
            'reservation_id' => $reservationId,
        ];
    }
}
