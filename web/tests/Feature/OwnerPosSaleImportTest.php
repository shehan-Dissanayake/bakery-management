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
            ->assertSee('Local POS sale import')
            ->assertSee('POS transaction reference')
            ->assertSee('Website order reference (optional)')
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

    public function test_owner_imports_confirmed_website_order_using_reserved_stock(): void
    {
        $fixture = $this->websiteOrderFixture();
        $this->actingAs($this->owner());
        $payload = $this->websiteSalePayload($fixture);

        $this->post(route('owner.pos-sales-import.store'), $payload)
            ->assertRedirect(route('owner.pos-sales-import.create'))
            ->assertSessionHas('status', 'POS sale imported successfully.');

        $sale = DB::table('pos_sales')->first();
        $saleLine = DB::table('pos_sale_lines')->first();
        $import = DB::table('pos_sale_imports')->first();
        $reservation = DB::table('stock_reservations')->first();
        $movement = DB::table('stock_movements')->first();

        $this->assertNotNull($sale);
        $this->assertSame($fixture['order_id'], (int) $sale->order_id);
        $this->assertSame($fixture['outlet_id'], (int) $sale->outlet_id);
        $this->assertSame(2, (int) $saleLine->quantity_sold);
        $this->assertSame('PROCESSED', $import->processing_status);
        $this->assertSame((int) $sale->sale_id, (int) $import->sale_id);
        $this->assertSame('FULFILLED', DB::table('customer_orders')->where('order_id', $fixture['order_id'])->value('status'));
        $this->assertSame(3, (int) DB::table('stock_batches')->where('batch_id', $fixture['batch_id'])->value('quantity_remaining'));
        $this->assertSame('FULFILLED', $reservation->status);
        $this->assertNotNull($reservation->closed_at);
        $this->assertSame('SALE', $movement->movement_type);
        $this->assertSame(-2, (int) $movement->quantity_change);
        $this->assertSame($fixture['reservation_id'], (int) $movement->reservation_id);
        $this->assertSame((int) $saleLine->sale_line_id, (int) $movement->sale_line_id);
        $this->assertNull($movement->performed_by);
        $this->assertSame(0, DB::table('stock_movements')->where('movement_type', 'WEBSITE_FULFILLMENT')->count());
    }

    public function test_identical_website_pos_retry_after_fulfillment_returns_existing_sale(): void
    {
        $fixture = $this->websiteOrderFixture();
        $this->actingAs($this->owner());
        $payload = $this->websiteSalePayload($fixture);

        $this->post(route('owner.pos-sales-import.store'), $payload)->assertSessionHas('status');
        $saleId = DB::table('pos_sales')->value('sale_id');

        $this->post(route('owner.pos-sales-import.store'), $payload)
            ->assertRedirect(route('owner.pos-sales-import.create'))
            ->assertSessionHas('status', 'This POS sale was already processed.');

        $this->assertSame((int) $saleId, (int) DB::table('pos_sales')->value('sale_id'));
        $this->assertSame(1, DB::table('pos_sales')->count());
        $this->assertSame(1, DB::table('pos_sale_lines')->count());
        $this->assertSame(1, DB::table('pos_sale_imports')->count());
        $this->assertSame(1, DB::table('stock_movements')->where('movement_type', 'SALE')->count());
        $this->assertSame(3, (int) DB::table('stock_batches')->where('batch_id', $fixture['batch_id'])->value('quantity_remaining'));

        $payload['lines'][0]['actual_unit_price'] = '59.00';
        $this->from(route('owner.pos-sales-import.create'))
            ->post(route('owner.pos-sales-import.store'), $payload)
            ->assertSessionHasErrors('pos_transaction_ref');

        $this->assertSame(1, DB::table('pos_sales')->count());
        $this->assertSame(1, DB::table('stock_movements')->where('movement_type', 'SALE')->count());
    }

    public function test_website_pos_import_rejects_an_outlet_other_than_the_order_outlet(): void
    {
        $fixture = $this->websiteOrderFixture();
        $otherOutletId = DB::table('outlets')->insertGetId([
            'outlet_name' => 'Other POS Outlet',
            'address' => 'Other local address',
            'is_active' => true,
        ], 'outlet_id');
        $this->actingAs($this->owner());
        $payload = $this->websiteSalePayload($fixture);
        $payload['outlet_id'] = $otherOutletId;

        $this->from(route('owner.pos-sales-import.create'))
            ->post(route('owner.pos-sales-import.store'), $payload)
            ->assertSessionHasErrors('outlet_id');

        $this->assertSame(0, DB::table('pos_sales')->count());
        $this->assertSame(0, DB::table('pos_sale_imports')->count());
        $this->assertSame(5, (int) DB::table('stock_batches')->where('batch_id', $fixture['batch_id'])->value('quantity_remaining'));
        $this->assertSame('ACTIVE', DB::table('stock_reservations')->value('status'));
    }

    public function test_website_pos_import_rejects_quantities_that_do_not_match_the_order(): void
    {
        $fixture = $this->websiteOrderFixture();
        $this->actingAs($this->owner());
        $payload = $this->websiteSalePayload($fixture);
        $payload['lines'][0]['quantity'] = 3;

        $this->from(route('owner.pos-sales-import.create'))
            ->post(route('owner.pos-sales-import.store'), $payload)
            ->assertSessionHasErrors('website_order_reference');

        $this->assertSame(0, DB::table('pos_sales')->count());
        $this->assertSame(0, DB::table('pos_sale_imports')->count());
        $this->assertSame(5, (int) DB::table('stock_batches')->where('batch_id', $fixture['batch_id'])->value('quantity_remaining'));
        $this->assertSame('ACTIVE', DB::table('stock_reservations')->value('status'));
    }

    public function test_dashboard_cannot_fulfill_an_order_already_fulfilled_through_pos(): void
    {
        $fixture = $this->websiteOrderFixture();
        $this->actingAs($this->owner());

        $this->post(route('owner.pos-sales-import.store'), $this->websiteSalePayload($fixture))
            ->assertSessionHas('status');

        $this->from(route('owner.orders.show', ['order_reference' => $fixture['order_reference']]))
            ->post(route('owner.orders.fulfill', ['order_reference' => $fixture['order_reference']]))
            ->assertSessionHasErrors('fulfillment');

        $this->assertSame(1, DB::table('pos_sales')->count());
        $this->assertSame(3, (int) DB::table('stock_batches')->where('batch_id', $fixture['batch_id'])->value('quantity_remaining'));
        $this->assertSame(1, DB::table('stock_movements')->where('movement_type', 'SALE')->count());
        $this->assertSame(0, DB::table('stock_movements')->where('movement_type', 'WEBSITE_FULFILLMENT')->count());
    }

    public function test_pos_cannot_fulfill_an_order_already_fulfilled_on_the_dashboard(): void
    {
        $fixture = $this->websiteOrderFixture();
        $this->actingAs($this->owner());

        $this->post(route('owner.orders.fulfill', ['order_reference' => $fixture['order_reference']]))
            ->assertSessionHas('status', 'Order marked as fulfilled.');

        $this->from(route('owner.pos-sales-import.create'))
            ->post(route('owner.pos-sales-import.store'), $this->websiteSalePayload($fixture))
            ->assertSessionHasErrors('website_order_reference');

        $this->assertSame(0, DB::table('pos_sales')->count());
        $this->assertSame(0, DB::table('pos_sale_imports')->count());
        $this->assertSame(3, (int) DB::table('stock_batches')->where('batch_id', $fixture['batch_id'])->value('quantity_remaining'));
        $this->assertSame(1, DB::table('stock_movements')->where('movement_type', 'WEBSITE_FULFILLMENT')->count());
        $this->assertSame(0, DB::table('stock_movements')->where('movement_type', 'SALE')->count());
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

    public function test_walk_in_takeaway_records_current_prices_and_duplicate_retry_does_not_deduct_twice(): void
    {
        $fixture = $this->saleFixture();
        $this->actingAs($this->owner());
        $this->post(route('walk-in.checkout.lookup'), [
            'outlet_id' => $fixture['outlet_id'],
            'phone' => '0771234567',
        ])->assertRedirect(route('walk-in.checkout', ['outlet_id' => $fixture['outlet_id']]));

        $this->get(route('walk-in.checkout', ['outlet_id' => $fixture['outlet_id']]))
            ->assertOk()->assertSee('Register and continue')->assertDontSee('Review sale total');
        $this->post(route('walk-in.checkout.customer'), [
            'outlet_id' => $fixture['outlet_id'], 'action' => 'register',
            'phone' => '+94771234567', 'name' => 'Walk-in Customer',
        ])->assertRedirect()->assertSessionHas('walk_in_checkout_lookup.confirmed', true);
        $this->assertDatabaseHas('customer_profiles', ['normalized_phone' => '+94771234567', 'name' => 'Walk-in Customer', 'user_id' => null]);
        $this->get(route('walk-in.checkout', ['outlet_id' => $fixture['outlet_id']]))
            ->assertOk()
            ->assertSee('Plain Bun')
            ->assertSee('Rs. 60.00')
            ->assertSee('Takeaway');

        $reviewResponse = $this->post(route('walk-in.checkout.review.store'), [
            'outlet_id' => $fixture['outlet_id'],
            'order_type' => 'TAKEAWAY',
            'lines' => [
                ['variant_id' => $fixture['variant_id'], 'quantity' => 2],
            ],
        ]);
        $reviewResponse->assertRedirect();
        $reviewUrl = $reviewResponse->headers->get('Location');
        $token = basename((string) parse_url($reviewUrl, PHP_URL_PATH));

        $this->get($reviewUrl)
            ->assertOk()
            ->assertSee('Walk-in Customer')
            ->assertSee('Rs. 120.00')
            ->assertSee('Server-calculated sale total');

        $completeUrl = route('walk-in.checkout.complete', ['token' => $token]);
        $this->post($completeUrl)
            ->assertRedirect(route('walk-in.sales.show', ['sale_id' => 1]));

        $sale = DB::table('pos_sales')->first();
        $profile = DB::table('customer_profiles')->first();
        $this->assertSame('WALKIN-'.$token, $sale->pos_transaction_ref);
        $this->assertSame((int) $profile->customer_profile_id, (int) $sale->customer_profile_id);
        $this->assertSame('+94771234567', $profile->normalized_phone);
        $this->assertNull($sale->dine_in_booking_id);
        $this->assertEquals(60.00, (float) DB::table('pos_sale_lines')->value('actual_unit_price'));
        $this->assertSame(3, (int) DB::table('stock_batches')->value('quantity_remaining'));
        $this->assertSame(1, DB::table('stock_movements')->count());

        $this->from($reviewUrl)->post($completeUrl)
            ->assertRedirect(route('walk-in.sales.show', ['sale_id' => 1]));
        $this->assertSame(1, DB::table('pos_sales')->count());
        $this->assertSame(1, DB::table('stock_movements')->count());
        $this->assertSame(3, (int) DB::table('stock_batches')->value('quantity_remaining'));
        $this->get(route('walk-in.sales.show', ['sale_id' => 1]))
            ->assertOk()
            ->assertSee('SALE-00001')
            ->assertSee('Sale recorded successfully.')
            ->assertSee('Rs. 120.00');
    }

    public function test_dine_in_checkout_keeps_table_occupied_until_explicit_visit_completion(): void
    {
        $fixture = $this->saleFixture();
        $this->actingAs($this->owner());
        $this->post(route('walk-in.checkout.lookup'), [
            'outlet_id' => $fixture['outlet_id'],
            'phone' => '0771234567',
        ]);
        $reviewResponse = $this->post(route('walk-in.checkout.review.store'), [
            'outlet_id' => $fixture['outlet_id'],
            'order_type' => 'DINE_IN',
            'party_size' => 2,
            'dining_table_id' => $fixture['dining_table_id'],
            'new_customer_name' => 'Dine-in Customer',
            'lines' => [
                ['variant_id' => $fixture['variant_id'], 'quantity' => 1],
            ],
        ]);
        $reviewUrl = $reviewResponse->headers->get('Location');
        $token = basename((string) parse_url($reviewUrl, PHP_URL_PATH));

        $this->post(route('walk-in.checkout.complete', ['token' => $token]))
            ->assertRedirect(route('walk-in.sales.show', ['sale_id' => 1]));

        $sale = DB::table('pos_sales')->first();
        $booking = DB::table('dine_in_bookings')->where('booking_id', $sale->dine_in_booking_id)->first();
        $this->assertSame((int) $fixture['dining_table_id'], (int) $booking->dining_table_id);
        $this->assertSame('SEATED', $booking->status);
        $this->assertSame(1, DB::table('dine_in_bookings')->where('status', 'SEATED')->count());

        $this->post(route('dine-in.bookings.complete', ['booking_id' => $booking->booking_id]), [
            'outlet_id' => $fixture['outlet_id'],
        ])->assertRedirect(route('dine-in.bookings', ['outlet_id' => $fixture['outlet_id']]));

        $this->assertSame('COMPLETED', DB::table('dine_in_bookings')->where('booking_id', $booking->booking_id)->value('status'));
        $this->assertSame(0, DB::table('dine_in_bookings')->where('status', 'SEATED')->count());
    }

    public function test_waitlisted_customer_can_be_seated_and_resume_dine_in_checkout(): void
    {
        $fixture = $this->saleFixture();
        $owner = $this->owner();
        $occupiedBookingId = DB::table('dine_in_bookings')->insertGetId([
            'outlet_id' => $fixture['outlet_id'],
            'dining_table_id' => $fixture['dining_table_id'],
            'customer_profile_id' => null,
            'party_name' => 'Existing customer',
            'party_size' => 2,
            'status' => 'SEATED',
            'created_by' => $owner->user_id,
            'seated_by' => $owner->user_id,
            'completed_by' => null,
            'cancelled_by' => null,
            'seated_at' => now(),
            'completed_at' => null,
            'cancelled_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'booking_id');
        $this->actingAs($owner);

        $this->post(route('walk-in.checkout.lookup'), [
            'outlet_id' => $fixture['outlet_id'],
            'phone' => '0771234567',
        ]);
        $this->post(route('walk-in.checkout.customer'), [
            'outlet_id' => $fixture['outlet_id'], 'action' => 'register',
            'phone' => '0771234567', 'name' => 'Waiting Customer',
        ])->assertRedirect();
        $this->post(route('walk-in.checkout.waitlist'), [
            'outlet_id' => $fixture['outlet_id'],
            'party_size' => 2,
        ])->assertRedirect(route('walk-in.checkout', ['outlet_id' => $fixture['outlet_id'], 'section' => 'waiting']));

        $this->get(route('walk-in.checkout', ['outlet_id' => $fixture['outlet_id'], 'section' => 'waiting']))
            ->assertOk()->assertSee('Waiting Customer')->assertSee('No suitable table available');

        $waitingBooking = DB::table('dine_in_bookings')->where('status', 'WAITING')->first();
        $this->assertNotNull($waitingBooking->customer_profile_id);
        $this->assertSame(0, DB::table('pos_sales')->count());

        $this->post(route('dine-in.bookings.complete', ['booking_id' => $occupiedBookingId]), [
            'outlet_id' => $fixture['outlet_id'],
        ]);
        $this->post(route('dine-in.bookings.seat', ['booking_id' => $waitingBooking->booking_id]), [
            'outlet_id' => $fixture['outlet_id'],
            'dining_table_id' => $fixture['dining_table_id'],
            'workspace' => 1,
        ])->assertRedirect(route('walk-in.checkout', ['outlet_id' => $fixture['outlet_id'], 'section' => 'tables']));

        $checkoutUrl = route('walk-in.checkout', ['booking_id' => $waitingBooking->booking_id]);
        $this->get($checkoutUrl)
            ->assertOk()
            ->assertSee('Waiting Customer');

        $reviewResponse = $this->post(route('walk-in.checkout.review.store'), [
            'outlet_id' => $fixture['outlet_id'],
            'booking_id' => $waitingBooking->booking_id,
            'order_type' => 'DINE_IN',
            'lines' => [
                ['variant_id' => $fixture['variant_id'], 'quantity' => 1],
            ],
        ]);
        $token = basename((string) parse_url($reviewResponse->headers->get('Location'), PHP_URL_PATH));
        $this->post(route('walk-in.checkout.complete', ['token' => $token]))
            ->assertRedirect(route('walk-in.sales.show', ['sale_id' => 1]));

        $this->assertSame('SEATED', DB::table('dine_in_bookings')->where('booking_id', $waitingBooking->booking_id)->value('status'));
        $this->assertSame((int) $waitingBooking->booking_id, (int) DB::table('pos_sales')->value('dine_in_booking_id'));
    }

    public function test_checkout_rechecks_reserved_stock_and_table_availability_before_recording(): void
    {
        $fixture = $this->saleFixture();
        $this->actingAs($this->owner());
        $this->post(route('walk-in.checkout.lookup'), [
            'outlet_id' => $fixture['outlet_id'],
            'phone' => '0771234567',
        ]);
        $reviewResponse = $this->post(route('walk-in.checkout.review.store'), [
            'outlet_id' => $fixture['outlet_id'],
            'order_type' => 'TAKEAWAY',
            'new_customer_name' => 'Stock Review Customer',
            'lines' => [
                ['variant_id' => $fixture['variant_id'], 'quantity' => 2],
            ],
        ]);
        $token = basename((string) parse_url($reviewResponse->headers->get('Location'), PHP_URL_PATH));
        DB::table('stock_reservations')->insert([
            'order_line_id' => 999,
            'batch_id' => $fixture['batch_id'],
            'quantity_reserved' => 4,
            'status' => 'ACTIVE',
            'reserved_at' => now(),
            'closed_at' => null,
        ]);

        $this->from($reviewResponse->headers->get('Location'))
            ->post(route('walk-in.checkout.complete', ['token' => $token]))
            ->assertSessionHasErrors('lines.0.quantity');
        $this->assertSame(0, DB::table('pos_sales')->count());
        $this->assertSame(5, (int) DB::table('stock_batches')->value('quantity_remaining'));
        $this->assertSame(0, DB::table('stock_movements')->count());
    }

    public function test_checkout_rechecks_table_conflict_and_staff_outlet_scope(): void
    {
        $fixture = $this->saleFixture();
        $owner = $this->owner();
        $staff = $this->outletStaff($fixture['outlet_id']);
        $otherOutletId = DB::table('outlets')->insertGetId([
            'outlet_name' => 'Other Outlet',
            'address' => 'Other address',
            'is_active' => true,
        ], 'outlet_id');
        $this->actingAs($staff)
            ->get(route('walk-in.checkout', ['outlet_id' => $otherOutletId]))
            ->assertForbidden();
        $this->post(route('walk-in.checkout.lookup'), [
            'outlet_id' => $otherOutletId,
            'phone' => '0771234567',
        ])->assertForbidden();

        $this->actingAs($owner);
        $this->post(route('walk-in.checkout.lookup'), [
            'outlet_id' => $fixture['outlet_id'],
            'phone' => '0771234567',
        ]);
        $reviewResponse = $this->post(route('walk-in.checkout.review.store'), [
            'outlet_id' => $fixture['outlet_id'],
            'order_type' => 'DINE_IN',
            'party_size' => 2,
            'dining_table_id' => $fixture['dining_table_id'],
            'new_customer_name' => 'Table Conflict Customer',
            'lines' => [
                ['variant_id' => $fixture['variant_id'], 'quantity' => 1],
            ],
        ]);
        $token = basename((string) parse_url($reviewResponse->headers->get('Location'), PHP_URL_PATH));
        DB::table('dine_in_bookings')->insert([
            'outlet_id' => $fixture['outlet_id'],
            'dining_table_id' => $fixture['dining_table_id'],
            'customer_profile_id' => null,
            'party_name' => 'Concurrent customer',
            'party_size' => 2,
            'status' => 'SEATED',
            'created_by' => $owner->user_id,
            'seated_by' => $owner->user_id,
            'completed_by' => null,
            'cancelled_by' => null,
            'seated_at' => now(),
            'completed_at' => null,
            'cancelled_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->from($reviewResponse->headers->get('Location'))
            ->post(route('walk-in.checkout.complete', ['token' => $token]))
            ->assertSessionHasErrors('dining_table_id');
        $this->assertSame(0, DB::table('pos_sales')->count());
        $this->assertSame(5, (int) DB::table('stock_batches')->value('quantity_remaining'));
    }

    public function test_staff_can_seat_before_checkout_resume_and_release_only_after_explicit_completion(): void
    {
        $fixture = $this->saleFixture();
        $outlet = $fixture['outlet_id'];
        $tables = route('walk-in.checkout', ['outlet_id' => $outlet, 'section' => 'tables']);
        $recent = route('walk-in.checkout', ['outlet_id' => $outlet, 'section' => 'recent']);
        $staff = $this->outletStaff($outlet);
        $otherOutlet = DB::table('outlets')->insertGetId([
            'outlet_name' => 'Other outlet', 'address' => 'Test address', 'is_active' => true,
        ], 'outlet_id');

        $this->actingAs($staff)->get($tables)->assertOk()->assertSee('Available')->assertSee('A1');
        $this->get(route('walk-in.checkout', ['outlet_id' => $otherOutlet, 'section' => 'tables']))->assertForbidden();
        $this->post(route('walk-in.checkout.lookup'), ['outlet_id' => $outlet, 'phone' => '0771234567'])->assertRedirect();
        $this->post(route('walk-in.checkout.customer'), [
            'outlet_id' => $outlet, 'action' => 'register', 'phone' => '0771234567', 'name' => 'Seated customer',
        ])->assertRedirect();
        $visit = [
            'outlet_id' => $outlet, 'party_size' => 2,
            'dining_table_id' => $fixture['dining_table_id'],
        ];
        $this->post(route('walk-in.checkout.seat'), array_replace($visit, ['outlet_id' => $otherOutlet]))->assertForbidden();
        $this->post(route('walk-in.checkout.seat'), array_replace($visit, ['party_size' => 5]))
            ->assertSessionHasErrors('dining_table_id');
        $this->assertDatabaseCount('customer_profiles', 1);
        $this->post(route('walk-in.checkout.seat'), $visit)->assertRedirect();
        $bookingId = DB::table('dine_in_bookings')->value('booking_id');
        $resume = route('walk-in.checkout', ['booking_id' => $bookingId]);
        $this->assertDatabaseHas('dine_in_bookings', ['booking_id' => $bookingId, 'status' => 'SEATED']);
        $this->assertDatabaseCount('pos_sales', 0);
        $this->get($tables)->assertOk()->assertSee('Occupied')->assertSee($resume, false)->assertSee('Resume checkout');
        $this->get($resume)->assertOk()->assertSee('Seated customer')->assertSee('Find a product')->assertDontSee('Seat now');

        $payload = [
            'outlet_id' => $outlet, 'booking_id' => $bookingId, 'order_type' => 'DINE_IN',
            'lines' => [['variant_id' => $fixture['variant_id'], 'quantity' => 1]],
        ];
        $first = $this->post(route('walk-in.checkout.review.store'), $payload)->assertRedirect()->headers->get('Location');
        $second = $this->post(route('walk-in.checkout.review.store'), $payload)->assertRedirect()->headers->get('Location');
        $this->assertNotSame($first, $second);
        $firstCompletion = route('walk-in.checkout.complete', basename(parse_url($first, PHP_URL_PATH)));
        $secondCompletion = route('walk-in.checkout.complete', basename(parse_url($second, PHP_URL_PATH)));
        $this->post($firstCompletion)->assertRedirect(route('walk-in.sales.show', 1));
        $this->post($firstCompletion)->assertRedirect(route('walk-in.sales.show', 1));
        $this->post($secondCompletion)->assertSessionHasErrors('booking_id');
        $this->assertDatabaseCount('pos_sales', 1);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertDatabaseHas('stock_batches', ['batch_id' => $fixture['batch_id'], 'quantity_remaining' => 4]);
        $this->get($recent)->assertOk()->assertSee('SALE-00001')->assertSee('Seated customer');
        $this->get($tables)->assertOk()->assertSee('Occupied')->assertSee('View recorded sale')->assertDontSee('Resume checkout');

        $this->post(route('dine-in.bookings.complete', $bookingId), ['outlet_id' => $outlet, 'workspace' => 1])
            ->assertRedirect($tables);
        $this->assertDatabaseHas('dine_in_bookings', ['booking_id' => $bookingId, 'status' => 'COMPLETED']);
        $this->get($tables)->assertOk()->assertSee('Available')->assertDontSee('Occupied');

        DB::table('outlets')->where('outlet_id', $outlet)->update(['is_active' => false]);
        $this->get($recent)->assertForbidden();
        $this->actingAs($this->owner())->get($recent)->assertOk()->assertSee('SALE-00001');
        $this->get(route('walk-in.sales.show', 1))->assertOk();
    }

    public function test_walk_in_registration_rechecks_lookup_scope_and_preserves_an_existing_profile(): void
    {
        $fixture = $this->saleFixture();
        $outlet = $fixture['outlet_id'];
        $other = DB::table('outlets')->insertGetId([
            'outlet_name' => 'Other outlet', 'address' => 'Test address', 'is_active' => true,
        ], 'outlet_id');
        $url = route('walk-in.checkout.customer');
        $lookup = route('walk-in.checkout.lookup');
        $page = route('walk-in.checkout', ['outlet_id' => $outlet]);
        $payload = ['outlet_id' => $outlet, 'action' => 'register', 'name' => 'New name', 'phone' => '0771234567'];
        $this->post($url, $payload)->assertRedirect(route('login'));
        $this->actingAs($this->outletStaff($outlet))->post($url, array_replace($payload, ['outlet_id' => $other]))->assertForbidden();
        $this->from($page)->post($url, $payload)->assertSessionHasErrors('phone');
        $this->post($lookup, ['outlet_id' => $outlet, 'phone' => 'invalid'])->assertSessionHasErrors('phone');
        $this->post($lookup, ['outlet_id' => $outlet, 'phone' => $payload['phone']])->assertRedirect();
        $this->post($url, array_replace($payload, ['name' => '   ']))->assertSessionHasErrors('name');
        $this->post($url, array_replace($payload, ['name' => str_repeat('x', 151)]))->assertSessionHasErrors('name');
        $this->post($url, array_replace($payload, ['phone' => '0779999999']))->assertSessionHasErrors('phone');
        $this->assertDatabaseCount('customer_profiles', 0);

        $existing = DB::table('customer_profiles')->insertGetId([
            'name' => 'Existing customer', 'phone' => '+94771234567', 'normalized_phone' => '+94771234567',
            'user_id' => 39, 'created_at' => now(), 'updated_at' => now(),
        ], 'customer_profile_id');
        $this->post($url, $payload)->assertSessionHasErrors('new_customer_name');
        $this->assertDatabaseCount('customer_profiles', 1);
        $this->assertDatabaseHas('customer_profiles', ['customer_profile_id' => $existing, 'name' => 'Existing customer', 'user_id' => 39]);
        $this->get($page)->assertOk()->assertSee('Use this customer')->assertDontSee('Register and continue');
        $this->post($url, ['outlet_id' => $outlet, 'action' => 'select'])->assertRedirect($page)
            ->assertSessionHas('walk_in_checkout_lookup.confirmed', true);
        $this->get($page)->assertOk()->assertSee('Existing customer')->assertSee('Find a product');
        $this->post($url, ['outlet_id' => $outlet, 'action' => 'change'])->assertRedirect($page)
            ->assertSessionMissing('walk_in_checkout_lookup');
        $this->get($page)->assertOk()->assertSee('Look up customer')->assertDontSee('Find a product');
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

    private function outletStaff(int $outletId): User
    {
        $user = new User;
        $user->forceFill([
            'user_id' => 2,
            'role' => 'OUTLET_STAFF',
            'is_active' => true,
            'outlet_id' => $outletId,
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

    private function websiteSalePayload(array $fixture): array
    {
        return [
            'outlet_id' => $fixture['outlet_id'],
            'pos_transaction_ref' => 'WEBPOS-2001',
            'website_order_reference' => $fixture['order_reference'],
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

    private function websiteOrderFixture(): array
    {
        $fixture = $this->saleFixture();
        $orderReference = 'WEB-ORDER-2001';
        $orderId = DB::table('customer_orders')->insertGetId([
            'order_reference' => $orderReference,
            'submission_key' => 'web-order-key-2001',
            'customer_name' => 'POS Website Customer',
            'customer_phone' => '555-0200',
            'fulfilling_outlet_id' => $fixture['outlet_id'],
            'status' => 'CONFIRMED',
            'submitted_at' => now(),
        ], 'order_id');
        $orderLineId = DB::table('customer_order_lines')->insertGetId([
            'order_id' => $orderId,
            'variant_id' => $fixture['variant_id'],
            'quantity_ordered' => 2,
            'selling_unit_price' => '60.00',
        ], 'order_line_id');
        $reservationId = DB::table('stock_reservations')->insertGetId([
            'order_line_id' => $orderLineId,
            'batch_id' => $fixture['batch_id'],
            'quantity_reserved' => 2,
            'status' => 'ACTIVE',
            'reserved_at' => now(),
            'closed_at' => null,
        ], 'reservation_id');

        return array_merge($fixture, [
            'order_id' => $orderId,
            'order_line_id' => $orderLineId,
            'order_reference' => $orderReference,
            'reservation_id' => $reservationId,
        ]);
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
        DB::table('retail_prices')->insert([
            'variant_id' => $variantId,
            'unit_price' => '60.00',
            'effective_from' => now()->subMinute(),
        ]);
        $diningTableId = DB::table('dining_tables')->insertGetId([
            'outlet_id' => $outletId,
            'table_label' => 'A1',
            'seating_capacity' => 4,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'dining_table_id');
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
            'dining_table_id' => $diningTableId,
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
        Schema::create('customer_orders', function (Blueprint $table) {
            $table->bigIncrements('order_id');
            $table->string('order_reference', 64)->unique();
            $table->string('submission_key', 64)->unique();
            $table->string('customer_name', 150);
            $table->string('customer_phone', 32);
            $table->unsignedBigInteger('fulfilling_outlet_id')->nullable();
            $table->string('status');
            $table->dateTime('submitted_at');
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

        Schema::create('customer_profiles', function (Blueprint $table) {
            $table->bigIncrements('customer_profile_id');
            $table->string('name', 150);
            $table->string('phone', 32);
            $table->string('normalized_phone', 32)->unique();
            $table->unsignedBigInteger('user_id')->nullable()->unique();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
        });

        Schema::create('dining_tables', function (Blueprint $table) {
            $table->bigIncrements('dining_table_id');
            $table->unsignedBigInteger('outlet_id');
            $table->string('table_label', 80);
            $table->unsignedSmallInteger('seating_capacity');
            $table->boolean('is_active');
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
        });

        Schema::create('dine_in_bookings', function (Blueprint $table) {
            $table->bigIncrements('booking_id');
            $table->unsignedBigInteger('outlet_id');
            $table->unsignedBigInteger('dining_table_id')->nullable();
            $table->unsignedBigInteger('customer_profile_id')->nullable();
            $table->string('party_name', 150);
            $table->unsignedSmallInteger('party_size');
            $table->string('status', 20);
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('seated_by')->nullable();
            $table->unsignedBigInteger('completed_by')->nullable();
            $table->unsignedBigInteger('cancelled_by')->nullable();
            $table->dateTime('seated_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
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

        Schema::create('retail_prices', function (Blueprint $table) {
            $table->bigIncrements('retail_price_id');
            $table->unsignedBigInteger('variant_id');
            $table->decimal('unit_price', 12, 2);
            $table->dateTime('effective_from');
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
            $table->unsignedBigInteger('customer_profile_id')->nullable();
            $table->unsignedBigInteger('dine_in_booking_id')->nullable();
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
