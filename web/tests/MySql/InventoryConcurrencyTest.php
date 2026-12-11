<?php

namespace Tests\MySql;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PDOException;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\TestCase;
use Throwable;

class InventoryConcurrencyTest extends TestCase
{
    private const TEST_DATABASE = 'bakery_inventory_concurrency_test';

    private string $defaultApplicationDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSafeInnoDbTestDatabase();
    }

    public function test_two_orders_competing_for_five_units_leave_one_complete_reservation(): void
    {
        $fixture = $this->catalogFixture();
        $firstOrder = $this->orderFixture($fixture, 4, 'SUBMITTED');
        $secondOrder = $this->orderFixture($fixture, 4, 'SUBMITTED');
        $batchId = $this->stockBatch($fixture, null, 5);
        $requests = [
            'first' => [
                'action' => 'confirm',
                'owner_id' => $fixture['owner_id'],
                'reference' => $firstOrder['reference'],
                'input' => ['outlet_id' => $fixture['outlet_id']],
            ],
            'second' => [
                'action' => 'confirm',
                'owner_id' => $fixture['owner_id'],
                'reference' => $secondOrder['reference'],
                'input' => ['outlet_id' => $fixture['outlet_id']],
            ],
        ];

        $results = $this->runCompetingRequests('stock_batches', 'batch_id', $batchId, $requests);
        $this->assertOneSuccessAndOneValidationFailure($results, 'stock');

        $orders = DB::table('customer_orders')
            ->whereIn('order_id', [$firstOrder['order_id'], $secondOrder['order_id']])
            ->orderBy('order_id')
            ->get(['order_id', 'status']);
        $confirmedOrder = $orders->firstWhere('status', 'CONFIRMED');
        $unconfirmedOrder = $orders->firstWhere('status', 'SUBMITTED');
        $unconfirmedLineId = $unconfirmedOrder === null
            ? null
            : ((int) $unconfirmedOrder->order_id === $firstOrder['order_id']
                ? $firstOrder['order_line_id']
                : $secondOrder['order_line_id']);
        $onHand = (int) DB::table('stock_batches')->where('batch_id', $batchId)->value('quantity_remaining');
        $reserved = (int) DB::table('stock_reservations')
            ->where('batch_id', $batchId)
            ->where('status', 'ACTIVE')
            ->sum('quantity_reserved');

        $this->assertNotNull($confirmedOrder);
        $this->assertNotNull($unconfirmedOrder);
        $this->assertSame(0, DB::table('stock_reservations')->where('order_line_id', $unconfirmedLineId)->count());
        $this->assertSame(5, $onHand);
        $this->assertSame(4, $reserved);
        $this->assertSame(1, $onHand - $reserved);
    }

    #[TestWith([-2])]
    #[TestWith([-1])]
    public function test_stock_adjustment_competing_with_reservation_keeps_stock_and_history_consistent(int $change): void
    {
        if (! Schema::hasTable('stock_adjustments')) {
            $migration = require base_path('database/migrations/2026_12_09_000001_create_stock_adjustments.php');
            $migration->up();
        }

        $fixture = $this->catalogFixture();
        $order = $this->orderFixture($fixture, 4, 'SUBMITTED');
        $batchId = $this->stockBatch($fixture, null, 5);
        $requestKey = (string) Str::uuid();
        $requests = [
            'reserve' => [
                'action' => 'confirm',
                'owner_id' => $fixture['owner_id'],
                'reference' => $order['reference'],
                'input' => ['outlet_id' => $fixture['outlet_id']],
            ],
            'adjust' => [
                'action' => 'adjust',
                'owner_id' => $fixture['owner_id'],
                'input' => [
                    'batch_id' => $batchId,
                    'quantity_change' => $change,
                    'reason' => 'Concurrency test inventory count',
                    'request_key' => $requestKey,
                ],
            ],
        ];

        $results = $this->runCompetingRequests('stock_batches', 'batch_id', $batchId, $requests);
        $reservedOrder = $results['reserve']['status'] === 'success';
        $adjustedStock = $results['adjust']['status'] === 'success';

        if ($change === -2) {
            $this->assertOneSuccessAndOneValidationFailure($results, $reservedOrder ? 'quantity_change' : 'stock');
        } else {
            $this->assertTrue($reservedOrder);
            $this->assertTrue($adjustedStock);
        }

        $onHand = (int) DB::table('stock_batches')->where('batch_id', $batchId)->value('quantity_remaining');
        $reserved = (int) DB::table('stock_reservations')->where('batch_id', $batchId)
            ->where('status', 'ACTIVE')->sum('quantity_reserved');
        $history = DB::table('stock_adjustments')->where('batch_id', $batchId)->get();
        $orderStatus = DB::table('customer_orders')->where('order_id', $order['order_id'])->value('status');

        $this->assertSame($reservedOrder ? 'CONFIRMED' : 'SUBMITTED', $orderStatus);
        $this->assertSame($reservedOrder ? 4 : 0, $reserved);
        $this->assertSame($adjustedStock ? 5 + $change : 5, $onHand);
        $this->assertGreaterThanOrEqual($reserved, $onHand);
        $this->assertCount($adjustedStock ? 1 : 0, $history);

        if ($adjustedStock) {
            $audit = $history->sole();
            $this->assertSame($requestKey, $audit->request_key);
            $this->assertSame($fixture['owner_id'], (int) $audit->performed_by);
            $this->assertSame($fixture['outlet_id'], (int) $audit->outlet_id);
            $this->assertSame($change, (int) $audit->quantity_change);
            $this->assertSame(5, (int) $audit->quantity_before);
            $this->assertSame($onHand, (int) $audit->quantity_after);
        }
    }

    public function test_two_receipt_requests_create_one_full_quantity_batch_and_movement(): void
    {
        $fixture = $this->catalogFixture();
        $purchaseId = DB::table('purchases')->insertGetId([
            'supplier_id' => $fixture['supplier_id'],
            'receiving_outlet_id' => $fixture['outlet_id'],
            'recorded_by' => $fixture['owner_id'],
            'purchased_at' => now(),
        ], 'purchase_id');
        $purchaseLineId = DB::table('purchase_lines')->insertGetId([
            'purchase_id' => $purchaseId,
            'offer_id' => $fixture['offer_id'],
            'quantity_ordered' => 7,
            'agreed_unit_cost' => '40.00',
            'order_line_id' => null,
        ], 'purchase_line_id');
        $requests = [
            'first' => [
                'action' => 'receive',
                'owner_id' => $fixture['owner_id'],
                'purchase_line_id' => $purchaseLineId,
                'input' => ['expiry_date' => today()->addDays(30)->toDateString()],
            ],
            'second' => [
                'action' => 'receive',
                'owner_id' => $fixture['owner_id'],
                'purchase_line_id' => $purchaseLineId,
                'input' => ['expiry_date' => today()->addDays(30)->toDateString()],
            ],
        ];

        $results = $this->runCompetingRequests('purchase_lines', 'purchase_line_id', $purchaseLineId, $requests);
        $this->assertOneSuccessAndOneValidationFailure($results, 'receipt');

        $batches = DB::table('stock_batches')
            ->where('purchase_line_id', $purchaseLineId)
            ->get();
        $this->assertCount(1, $batches);
        $this->assertSame(7, (int) $batches->first()->quantity_received);
        $this->assertSame(7, (int) $batches->first()->quantity_remaining);

        $receiptMovements = DB::table('stock_movements')
            ->where('batch_id', $batches->first()->batch_id)
            ->where('movement_type', 'RECEIPT')
            ->get();
        $this->assertCount(1, $receiptMovements);
        $this->assertSame(7, (int) $receiptMovements->first()->quantity_change);
    }

    public function test_pos_import_and_dashboard_fulfillment_deduct_a_confirmed_order_only_once(): void
    {
        $fixture = $this->catalogFixture();
        $order = $this->orderFixture($fixture, 4, 'CONFIRMED', $fixture['outlet_id']);
        $batchId = $this->stockBatch($fixture, $order['order_line_id'], 5);
        $reservationId = DB::table('stock_reservations')->insertGetId([
            'order_line_id' => $order['order_line_id'],
            'batch_id' => $batchId,
            'quantity_reserved' => 4,
            'status' => 'ACTIVE',
            'reserved_at' => now(),
            'closed_at' => null,
        ], 'reservation_id');
        $posItemCode = 'CONCURRENCY-'.$fixture['token'];
        DB::table('pos_item_mappings')->insert([
            'outlet_id' => $fixture['outlet_id'],
            'pos_item_code' => $posItemCode,
            'variant_id' => $fixture['variant_id'],
        ]);
        $posReference = 'POS-CONCURRENCY-'.$fixture['token'];
        $requests = [
            'dashboard' => [
                'action' => 'fulfill',
                'owner_id' => $fixture['owner_id'],
                'reference' => $order['reference'],
                'input' => [],
            ],
            'pos' => [
                'action' => 'pos',
                'owner_id' => $fixture['owner_id'],
                'input' => [
                    'outlet_id' => $fixture['outlet_id'],
                    'pos_transaction_ref' => $posReference,
                    'website_order_reference' => $order['reference'],
                    'sold_at' => now()->format('Y-m-d\TH:i'),
                    'lines' => [[
                        'pos_item_code' => $posItemCode,
                        'quantity' => 4,
                        'actual_unit_price' => '60.00',
                    ]],
                ],
            ],
        ];

        $results = $this->runCompetingRequests('customer_orders', 'order_id', $order['order_id'], $requests);
        $this->assertOneSuccessAndOneValidationFailure($results);

        $this->assertSame('FULFILLED', DB::table('customer_orders')->where('order_id', $order['order_id'])->value('status'));
        $this->assertSame('FULFILLED', DB::table('stock_reservations')->where('reservation_id', $reservationId)->value('status'));
        $this->assertSame(1, (int) DB::table('stock_batches')->where('batch_id', $batchId)->value('quantity_remaining'));

        $deductionMovements = DB::table('stock_movements')
            ->where('batch_id', $batchId)
            ->whereIn('movement_type', ['SALE', 'WEBSITE_FULFILLMENT'])
            ->get(['movement_type', 'quantity_change']);
        $this->assertCount(1, $deductionMovements);
        $this->assertSame(-4, (int) $deductionMovements->first()->quantity_change);

        $posSales = DB::table('pos_sales')
            ->where('outlet_id', $fixture['outlet_id'])
            ->where('pos_transaction_ref', $posReference)
            ->count();
        $this->assertSame($results['pos']['status'] === 'success' ? 1 : 0, $posSales);
    }

    public function test_two_staff_requests_cannot_seat_different_parties_at_one_table(): void
    {
        $fixture = $this->catalogFixture();
        $firstStaffId = $this->outletStaffFixture($fixture['outlet_id'], $fixture['token'].'-FIRST');
        $secondStaffId = $this->outletStaffFixture($fixture['outlet_id'], $fixture['token'].'-SECOND');
        $tableId = DB::table('dining_tables')->insertGetId([
            'outlet_id' => $fixture['outlet_id'],
            'table_label' => 'Race-'.$fixture['token'],
            'seating_capacity' => 4,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'dining_table_id');
        $firstBookingId = $this->waitingBookingFixture($fixture, 'First Concurrency Party');
        $secondBookingId = $this->waitingBookingFixture($fixture, 'Second Concurrency Party');
        $requests = [
            'first' => [
                'action' => 'seat-waiting',
                'user_id' => $firstStaffId,
                'booking_id' => $firstBookingId,
                'input' => [
                    'outlet_id' => $fixture['outlet_id'],
                    'dining_table_id' => $tableId,
                ],
            ],
            'second' => [
                'action' => 'seat-waiting',
                'user_id' => $secondStaffId,
                'booking_id' => $secondBookingId,
                'input' => [
                    'outlet_id' => $fixture['outlet_id'],
                    'dining_table_id' => $tableId,
                ],
            ],
        ];

        $results = $this->runCompetingRequests('dining_tables', 'dining_table_id', $tableId, $requests);
        $this->assertOneSuccessAndOneValidationFailure($results, 'dining_table_id');

        $bookings = DB::table('dine_in_bookings')
            ->whereIn('booking_id', [$firstBookingId, $secondBookingId])
            ->orderBy('booking_id')
            ->get(['booking_id', 'status', 'dining_table_id', 'seated_by', 'seated_at']);
        $seated = $bookings->where('status', 'SEATED');
        $waiting = $bookings->where('status', 'WAITING');

        $this->assertCount(1, $seated);
        $this->assertCount(1, $waiting);
        $this->assertSame($tableId, (int) $seated->first()->dining_table_id);
        $this->assertNotNull($seated->first()->seated_by);
        $this->assertNotNull($seated->first()->seated_at);
        $this->assertNull($waiting->first()->dining_table_id);
        $this->assertSame(
            1,
            DB::table('dine_in_bookings')
                ->where('dining_table_id', $tableId)
                ->where('status', 'SEATED')
                ->count(),
        );
    }

    public function test_two_concurrent_walk_in_profile_creates_cannot_duplicate_a_normalized_phone(): void
    {
        $fixture = $this->catalogFixture();
        $batchId = $this->stockBatch($fixture, null, 2);
        do {
            $phone = '+9477'.random_int(1000000, 9999999);
        } while (DB::table('customer_profiles')->where('normalized_phone', $phone)->exists());
        $workers = [
            'first' => [
                'action' => 'create-customer-profile',
                'owner_id' => $fixture['owner_id'],
                'input' => [
                    'barrier_batch_id' => $batchId,
                    'name' => 'First Walk-in',
                    'phone' => $phone,
                    'normalized_phone' => $phone,
                ],
            ],
            'second' => [
                'action' => 'create-customer-profile',
                'owner_id' => $fixture['owner_id'],
                'input' => [
                    'barrier_batch_id' => $batchId,
                    'name' => 'Second Walk-in',
                    'phone' => $phone,
                    'normalized_phone' => $phone,
                ],
            ],
        ];

        $results = $this->runCompetingRequests('stock_batches', 'batch_id', $batchId, $workers);
        $statuses = array_column($results, 'status');
        sort($statuses);

        $this->assertSame(['duplicate', 'success'], $statuses);
        $this->assertSame(1, DB::table('customer_profiles')->where('normalized_phone', $phone)->count());
    }

    public function test_concurrent_supplier_plan_and_receipt_retries_commit_only_once(): void
    {
        [$catalog, $order, $allocation] = $this->procurementFixture();
        $this->raceProcurement($catalog, $order, 'allocation-confirm', 'allocation-confirm');
        $row = DB::table('supplier_allocations')->find($allocation);
        $this->assertSame('ASSIGNED', $row->status);
        $this->assertSame(1, DB::table('purchase_lines')->where('order_line_id', $order['order_line_id'])->count());

        $input = ['allocation_id' => $allocation, 'quantity' => 7, 'expiry_date' => now('Asia/Colombo')->addDays(4)->toDateString()];
        $this->raceProcurement($catalog, $order, 'allocation-receive', 'allocation-receive', $input, $input);
        $batch = DB::table('stock_batches')->where('purchase_line_id', $row->purchase_line_id)->sole();
        $this->assertSame(7, (int) $batch->quantity_remaining);
        $this->assertSame(1, DB::table('stock_movements')->where('batch_id', $batch->batch_id)->count());
        $this->assertSame(1, DB::table('stock_reservations')->where('batch_id', $batch->batch_id)->count());

        $this->raceProcurement($catalog, $order, 'confirm', 'confirm');
        $this->assertSame('CONFIRMED', DB::table('customer_orders')->where('order_id', $order['order_id'])->value('status'));
        $this->assertSame(1, DB::table('stock_reservations')->where('batch_id', $batch->batch_id)->count());
    }

    #[TestWith(['allocation-replace'])]
    #[TestWith(['cancel'])]
    public function test_supplier_production_races_owner_commitment_changes(string $ownerAction): void
    {
        [$catalog, $order, $allocation] = $this->procurementFixture();
        $this->raceProcurement($catalog, $order, 'allocation-confirm', 'allocation-confirm');
        $other = $this->catalogFixture();
        DB::table('supplier_offers')->where('offer_id', $other['offer_id'])->update(['variant_id' => $catalog['variant_id']]);
        $supplier = DB::table('users')->insertGetId([
            'email' => 'supplier-'.$catalog['token'].'@example.invalid',
            'password_hash' => password_hash(Str::random(32), PASSWORD_DEFAULT),
            'role' => 'SUPPLIER', 'supplier_id' => $catalog['supplier_id'], 'is_active' => true,
        ], 'user_id');
        $results = $this->raceProcurement($catalog, $order, 'allocation-start', $ownerAction,
            ['allocation_id' => $allocation],
            ['allocation_id' => $allocation, 'offer' => $other['offer_id'].':4000',
                'required_on' => now('Asia/Colombo')->addDay()->toDateString()], $supplier);
        $this->assertOneSuccessAndOneValidationFailure($results, 'allocation');
        $row = DB::table('supplier_allocations')->find($allocation);
        if ($row->status === 'CANCELLED') {
            $this->assertNull($row->production_started_at);
            $this->assertSame($ownerAction === 'cancel' ? 'CANCELLED' : 'SOURCING',
                DB::table('customer_orders')->where('order_id', $order['order_id'])->value('status'));
        } else {
            $this->assertSame('IN_PRODUCTION', $row->status);
            $this->assertNotNull($row->production_started_at);
        }
    }

    public function test_allocation_receipt_racing_unrelated_pos_keeps_stock_reserved(): void
    {
        [$catalog, $order, $allocation] = $this->procurementFixture();
        $this->raceProcurement($catalog, $order, 'allocation-confirm', 'allocation-confirm');
        $code = 'ALLOCATION-'.$catalog['token'];
        DB::table('pos_item_mappings')->insert([
            'outlet_id' => $catalog['outlet_id'], 'pos_item_code' => $code, 'variant_id' => $catalog['variant_id'],
        ]);
        $results = $this->runCompetingRequests('outlets', 'outlet_id', $catalog['outlet_id'], [
            'receive' => [
                'action' => 'allocation-receive', 'owner_id' => $catalog['owner_id'], 'reference' => $order['reference'],
                'input' => ['allocation_id' => $allocation, 'quantity' => 7, 'expiry_date' => now('Asia/Colombo')->addDays(4)->toDateString()],
            ],
            'pos' => [
                'action' => 'pos', 'owner_id' => $catalog['owner_id'],
                'input' => [
                    'outlet_id' => $catalog['outlet_id'], 'pos_transaction_ref' => $code, 'sold_at' => now()->format('Y-m-d\TH:i'),
                    'lines' => [['pos_item_code' => $code, 'quantity' => 1, 'actual_unit_price' => '60.00']],
                ],
            ],
        ]);
        $this->assertOneSuccessAndOneValidationFailure($results, 'lines.0.quantity');
        $this->assertSame('success', $results['receive']['status']);
        $batch = DB::table('stock_batches')->where('purchase_line_id', DB::table('supplier_allocations')->find($allocation)->purchase_line_id)->sole();
        $this->assertSame(7, (int) $batch->quantity_remaining);
        $this->assertSame(7, (int) DB::table('stock_reservations')->where('batch_id', $batch->batch_id)->where('status', 'ACTIVE')->sum('quantity_reserved'));
        $this->assertSame(0, DB::table('pos_sales')->where('pos_transaction_ref', $code)->count());
    }

    public function test_allocation_receipt_racing_cancellation_has_no_partial_stock_changes(): void
    {
        [$catalog, $order, $allocation] = $this->procurementFixture();
        $this->raceProcurement($catalog, $order, 'allocation-confirm', 'allocation-confirm');
        $results = $this->raceProcurement($catalog, $order, 'allocation-receive', 'cancel', [
            'allocation_id' => $allocation, 'quantity' => 7, 'expiry_date' => now('Asia/Colombo')->addDays(4)->toDateString(),
        ]);
        $this->assertOneSuccessAndOneValidationFailure($results, 'allocation');
        $row = DB::table('supplier_allocations')->find($allocation);
        $received = $results['first']['status'] === 'success';
        $this->assertSame($received ? 'RECEIVED' : 'CANCELLED', $row->status);
        $this->assertSame($received ? 'SOURCING' : 'CANCELLED', DB::table('customer_orders')->where('order_id', $order['order_id'])->value('status'));
        $this->assertSame($received ? 1 : 0, DB::table('stock_batches')->where('purchase_line_id', $row->purchase_line_id)->count());
        $this->assertSame($received ? 1 : 0, DB::table('stock_reservations')->where('order_line_id', $order['order_line_id'])->count());
        $this->assertSame(1, DB::table('purchase_lines')->where('order_line_id', $order['order_line_id'])->count());
    }

    public function test_regular_offer_update_racing_negotiated_confirmation_preserves_price_review(): void
    {
        [$catalog, $order, $allocation] = $this->procurementFixture();
        DB::table('supplier_allocations')->where('id', $allocation)->update([
            'pricing_method' => 'NEGOTIATED', 'negotiated_unit_cost' => '35.00', 'negotiation_note' => 'Volume price',
        ]);
        $supplier = DB::table('users')->insertGetId([
            'email' => 'price-supplier-'.$catalog['token'].'@example.invalid',
            'password_hash' => password_hash(Str::random(32), PASSWORD_DEFAULT),
            'role' => 'SUPPLIER', 'supplier_id' => $catalog['supplier_id'], 'is_active' => true,
        ], 'user_id');
        DB::table('retail_prices')->insert([
            'variant_id' => $catalog['variant_id'], 'unit_price' => 60, 'effective_from' => now()->subDay(), 'set_by' => $catalog['owner_id'],
        ]);
        app(\App\Services\SupplierOfferPricing::class)->save($catalog['supplier_id'], $catalog['variant_id'], '40.01', $supplier);
        app(\App\Services\SupplierOfferPricing::class)->save($catalog['supplier_id'], $catalog['variant_id'], '40.00', $supplier);
        $results = $this->runCompetingRequests('suppliers', 'supplier_id', $catalog['supplier_id'], [
            'confirm' => ['action' => 'allocation-confirm', 'owner_id' => $catalog['owner_id'], 'reference' => $order['reference'], 'input' => []],
            'price' => ['action' => 'supplier-price', 'user_id' => $supplier, 'input' => ['variant_id' => $catalog['variant_id'], 'unit_cost' => '45.00']],
        ]);

        $this->assertSame('success', $results['price']['status']);
        $this->assertEquals([40.01, 40, 45], DB::table('supplier_offer_prices')->where('offer_id', $catalog['offer_id'])
            ->orderBy('effective_from')->pluck('unit_cost')->all());
        $this->assertEquals(45, DB::table('supplier_offers')->where('offer_id', $catalog['offer_id'])->value('unit_cost'));
        $purchase = DB::table('purchase_lines')->where('order_line_id', $order['order_line_id'])->first();
        if ($results['confirm']['status'] === 'success') {
            $this->assertEquals(35, $purchase->agreed_unit_cost);
        } else {
            $this->assertSame('validation', $results['confirm']['status']);
            $this->assertArrayHasKey('allocation', $results['confirm']['errors']);
            $this->assertNull($purchase);
        }
    }

    private function procurementFixture(): array
    {
        if (! Schema::hasTable('supplier_allocations')) {
            if (! Schema::hasColumn('customer_orders', 'order_type')) {
                Schema::table('customer_orders', function ($table): void {
                    $table->string('order_type')->default('STANDARD');
                    $table->date('requested_fulfilment_date')->nullable();
                });
            }
            (require database_path('migrations/2026_12_11_000001_create_supplier_allocations.php'))->up();
        }
        if (! Schema::hasTable('supplier_offer_prices')) {
            (require database_path('migrations/2026_12_11_000002_add_procurement_price_history.php'))->up();
        }
        $catalog = $this->catalogFixture();
        $order = $this->orderFixture($catalog, 7, 'SUBMITTED', $catalog['outlet_id']);
        DB::table('customer_orders')->where('order_id', $order['order_id'])->update([
            'order_type' => 'EVENT', 'requested_fulfilment_date' => now('Asia/Colombo')->addDays(3)->toDateString(),
        ]);
        $id = DB::table('supplier_allocations')->insertGetId([
            'order_line_id' => $order['order_line_id'], 'offer_id' => $catalog['offer_id'],
            'quantity' => 7, 'reviewed_cost_minor' => 4000, 'changed_by' => $catalog['owner_id'],
            'required_on' => now('Asia/Colombo')->addDay()->toDateString(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return [$catalog, $order, $id];
    }

    private function raceProcurement(array $catalog, array $order, string $first, string $second,
        array $firstInput = [], array $secondInput = [], ?int $firstUser = null): array
    {
        $common = ['reference' => $order['reference'], 'owner_id' => $catalog['owner_id']];
        return $this->runCompetingRequests('customer_orders', 'order_id', $order['order_id'], [
            'first' => $common + ['action' => $first, 'input' => $firstInput, 'user_id' => $firstUser],
            'second' => $common + ['action' => $second, 'input' => $secondInput],
        ]);
    }

    private function assertSafeInnoDbTestDatabase(): void
    {
        $connection = DB::connection();
        $database = (string) DB::selectOne('SELECT DATABASE() AS database_name')->database_name;
        $this->defaultApplicationDatabase = $this->readDefaultApplicationDatabase();
        $protectedDatabases = ['bakery_app_dev', 'bakery_dev'];

        $this->assertSame('mysql', $connection->getDriverName());
        $this->assertSame(self::TEST_DATABASE, getenv('MYSQL_INVENTORY_TEST_DATABASE'));
        $this->assertSame(self::TEST_DATABASE, $database);
        $this->assertNotContains(strtolower($database), $protectedDatabases);
        $this->assertNotSame(strtolower($this->defaultApplicationDatabase), strtolower($database));

        $this->ensureDiningBookingSchema();
        $this->ensureCustomerProfileSchema();

        $requiredTables = [
            'customer_orders',
            'customer_order_lines',
            'dine_in_bookings',
            'dining_tables',
            'outlets',
            'pos_item_mappings',
            'pos_sale_imports',
            'pos_sale_lines',
            'pos_sales',
            'products',
            'product_variants',
            'purchase_lines',
            'purchases',
            'stock_batches',
            'stock_movements',
            'stock_reservations',
            'supplier_offers',
            'suppliers',
            'users',
        ];
        $tables = DB::table('information_schema.TABLES')
            ->where('TABLE_SCHEMA', $database)
            ->whereIn('TABLE_NAME', $requiredTables)
            ->get(['TABLE_NAME', 'ENGINE'])
            ->keyBy('TABLE_NAME');

        $this->assertCount(count($requiredTables), $tables, 'Initialize the test database from bakery-baseline.sql first.');

        foreach ($requiredTables as $tableName) {
            $this->assertSame('InnoDB', $tables->get($tableName)->ENGINE, "Expected {$tableName} to use InnoDB.");
        }
    }

    private function ensureDiningBookingSchema(): void
    {
        $hasTables = Schema::hasTable('dining_tables');
        $hasBookings = Schema::hasTable('dine_in_bookings');

        if ($hasTables !== $hasBookings) {
            throw new RuntimeException('The isolated database has only part of the dine-in schema.');
        }

        if (! $hasTables) {
            $migration = require base_path('database/migrations/2026_12_07_000000_create_dining_tables_and_bookings.php');
            $migration->up();
        }
    }

    private function ensureCustomerProfileSchema(): void
    {
        $hasProfiles = Schema::hasTable('customer_profiles');
        $hasOrderLink = Schema::hasColumn('customer_orders', 'customer_profile_id');
        $hasBookingLink = Schema::hasColumn('dine_in_bookings', 'customer_profile_id');

        if ($hasProfiles || $hasOrderLink || $hasBookingLink) {
            if (! $hasProfiles || ! $hasOrderLink || ! $hasBookingLink) {
                throw new RuntimeException('The isolated database has only part of the customer profile schema.');
            }

            return;
        }

        $migration = require base_path('database/migrations/2026_12_08_000000_add_customer_profiles_and_links.php');
        $migration->up();
    }

    private function readDefaultApplicationDatabase(): string
    {
        $database = $this->readDotenvValue(base_path('.env'), 'DB_DATABASE')
            ?? $this->readDotenvValue(base_path('.env.example'), 'DB_DATABASE');

        if ($database === null) {
            throw new RuntimeException('Cannot determine the default application database; refusing to run the MySQL suite.');
        }

        return $database;
    }

    private function readDotenvValue(string $path, string $name): ?string
    {
        if (! is_file($path)) {
            return null;
        }

        foreach (file($path, FILE_IGNORE_NEW_LINES) as $line) {
            if (preg_match('/^\s*'.preg_quote($name, '/').'\s*=\s*(.*?)\s*$/', $line, $matches) === 1) {
                $value = trim($matches[1], " \t\n\r\0\x0B\"'");

                return $value === '' ? null : $value;
            }
        }

        return null;
    }

    private function assertOneSuccessAndOneValidationFailure(array $results, ?string $expectedError = null): void
    {
        $this->assertCount(2, $results);

        $successes = array_filter($results, fn ($result) => $result['status'] === 'success');
        $failures = array_filter($results, fn ($result) => $result['status'] === 'validation');

        $this->assertCount(1, $successes, json_encode($results, JSON_THROW_ON_ERROR));
        $this->assertCount(1, $failures, json_encode($results, JSON_THROW_ON_ERROR));

        if ($expectedError !== null) {
            $failure = array_values($failures)[0];
            $this->assertContains($expectedError, $failure['error_fields']);
        }
    }

    private function runCompetingRequests(string $lockTable, string $lockColumn, int $lockId, array $workers): array
    {
        $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mysql-inventory-concurrency-'.Str::random(16);
        if (! mkdir($directory)) {
            throw new RuntimeException('Could not create the MySQL concurrency barrier directory.');
        }

        $processes = [];
        $readyFileNames = [];

        try {
            DB::beginTransaction();
            $lockedRow = DB::table($lockTable)
                ->where($lockColumn, $lockId)
                ->lockForUpdate()
                ->first([$lockColumn]);

            if ($lockedRow === null) {
                throw new RuntimeException("Could not lock {$lockTable}.{$lockColumn}={$lockId} for the concurrency barrier.");
            }

            $blockerConnectionId = (int) DB::selectOne('SELECT CONNECTION_ID() AS connection_id')->connection_id;
            $this->verifyBlockerRowLock($lockTable, $lockColumn, $lockId);
            $contentionTables = match ($lockTable) {
                'stock_batches' => ['outlets', 'stock_batches'],
                'purchase_lines' => ['purchase_lines'],
                'outlets' => ['outlets'],
                'suppliers' => ['suppliers'],
                'customer_orders' => ['customer_orders'],
                'dining_tables' => ['dining_tables'],
                default => throw new RuntimeException('Unsupported contention lock table.'),
            };

            foreach ($workers as $name => $worker) {
                $readyFileNames[] = $name;
                $process = new Process(
                    [PHP_BINARY, base_path('tests/MySql/concurrency-worker.php')],
                    base_path(),
                    [
                        'APP_ENV' => 'testing',
                        'DB_CONNECTION' => 'mysql',
                        'DB_DATABASE' => self::TEST_DATABASE,
                        'DB_URL' => '',
                        'MYSQL_INVENTORY_DEFAULT_APPLICATION_DATABASE' => $this->defaultApplicationDatabase,
                        'MYSQL_INVENTORY_TEST_DATABASE' => self::TEST_DATABASE,
                        'MYSQL_INVENTORY_BARRIER_DIRECTORY' => $directory,
                        'MYSQL_INVENTORY_WORKER_NAME' => $name,
                        'MYSQL_INVENTORY_WORKER_ACTION' => $worker['action'],
                        'MYSQL_INVENTORY_WORKER_USER_ID' => (string) ($worker['user_id'] ?? $worker['owner_id']),
                        'MYSQL_INVENTORY_WORKER_REFERENCE' => $worker['reference'] ?? '',
                        'MYSQL_INVENTORY_WORKER_BOOKING_ID' => (string) ($worker['booking_id'] ?? ''),
                        'MYSQL_INVENTORY_WORKER_PURCHASE_LINE_ID' => (string) ($worker['purchase_line_id'] ?? ''),
                        'MYSQL_INVENTORY_WORKER_INPUT' => json_encode($worker['input'], JSON_THROW_ON_ERROR),
                        'MYSQL_INVENTORY_CONTENTION_TABLES' => json_encode($contentionTables, JSON_THROW_ON_ERROR),
                    ],
                    null,
                    90,
                );
                $process->start();
                $processes[$name] = $process;
            }

            $this->waitForWorkersReady($directory, $processes);
            file_put_contents($directory.DIRECTORY_SEPARATOR.'start', 'go');
            $this->waitForWorkersStarted($processes, $directory);
            $this->waitForCompetingLockQueries($processes, $directory, $blockerConnectionId, $lockTable, $lockId);
            DB::commit();

            $results = [];
            foreach ($processes as $name => $process) {
                $process->wait();
                if (! $process->isSuccessful()) {
                    throw new RuntimeException(
                        "Concurrency worker {$name} failed: "
                        .json_encode($this->workerDiagnostics($processes, $directory), JSON_THROW_ON_ERROR),
                    );
                }

                $resultPath = $directory.DIRECTORY_SEPARATOR.$name.'.result';
                $resultJson = is_file($resultPath) ? file_get_contents($resultPath) : false;
                if ($resultJson === false) {
                    throw new RuntimeException("Concurrency worker {$name} did not write a result.");
                }

                $results[$name] = json_decode($resultJson, true, 512, JSON_THROW_ON_ERROR);
                $results[$name]['worker_process'] = [
                    'exit_code' => $process->getExitCode(),
                    'stdout' => $this->safeWorkerOutput($process->getOutput()),
                    'stderr' => $this->safeWorkerOutput($process->getErrorOutput()),
                ];
                $ready = json_decode(
                    (string) file_get_contents($directory.DIRECTORY_SEPARATOR.$name.'.ready'),
                    true,
                    512,
                    JSON_THROW_ON_ERROR,
                );

                if (
                    (int) $results[$name]['connection_id_before_action'] !== (int) $ready['connection_id']
                    || (int) $results[$name]['connection_id_after_action'] !== (int) $ready['connection_id']
                ) {
                    throw new RuntimeException("Concurrency worker {$name} changed MySQL connections during its request.");
                }
            }

            return $results;
        } catch (Throwable $exception) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            if (! is_file($directory.DIRECTORY_SEPARATOR.'start')) {
                file_put_contents($directory.DIRECTORY_SEPARATOR.'start', 'go');
            }
            if (! is_file($directory.DIRECTORY_SEPARATOR.'release-lock-queries')) {
                file_put_contents($directory.DIRECTORY_SEPARATOR.'release-lock-queries', 'go');
            }
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop(1);
                }
            }

            throw $exception;
        } finally {
            foreach ($readyFileNames as $name) {
                foreach (['ready', 'started', 'result'] as $suffix) {
                    $path = $directory.DIRECTORY_SEPARATOR.$name.'.'.$suffix;
                    if (is_file($path)) {
                        unlink($path);
                    }
                }
                foreach (glob($directory.DIRECTORY_SEPARATOR.$name.'.lock-query-*') ?: [] as $path) {
                    if (is_file($path)) {
                        unlink($path);
                    }
                }
            }

            foreach (['start', 'release-lock-queries'] as $barrierFile) {
                $barrierPath = $directory.DIRECTORY_SEPARATOR.$barrierFile;
                if (is_file($barrierPath)) {
                    unlink($barrierPath);
                }
            }
            if (is_dir($directory)) {
                rmdir($directory);
            }
        }
    }

    private function waitForWorkersReady(string $directory, array $processes): void
    {
        $deadline = microtime(true) + 30;

        do {
            $allReady = true;
            foreach ($processes as $name => $process) {
                $readyPath = $directory.DIRECTORY_SEPARATOR.$name.'.ready';
                if (! is_file($readyPath)) {
                    $allReady = false;
                    if (! $process->isRunning()) {
                        throw new RuntimeException(
                            "Concurrency worker {$name} exited before the barrier: "
                            .json_encode($this->workerDiagnostics($processes, $directory), JSON_THROW_ON_ERROR),
                        );
                    }
                }
            }

            if ($allReady) {
                return;
            }

            usleep(10000);
        } while (microtime(true) < $deadline);

        throw new RuntimeException(
            'Concurrency workers did not reach the start barrier in time: '
            .json_encode($this->workerDiagnostics($processes, $directory), JSON_THROW_ON_ERROR),
        );
    }

    private function waitForWorkersStarted(array $processes, string $directory): void
    {
        $deadline = microtime(true) + 30;

        do {
            $allStarted = true;
            foreach ($processes as $name => $process) {
                $startedPath = $directory.DIRECTORY_SEPARATOR.$name.'.started';
                if (! is_file($startedPath)) {
                    $allStarted = false;
                    if (! $process->isRunning()) {
                        throw new RuntimeException(
                            'A concurrency worker exited before entering its request: '
                            .json_encode($this->workerDiagnostics($processes, $directory), JSON_THROW_ON_ERROR),
                        );
                    }
                }
            }

            if ($allStarted) {
                foreach (array_keys($processes) as $name) {
                    $ready = $this->readJsonMarker($directory.DIRECTORY_SEPARATOR.$name.'.ready');
                    $started = $this->readJsonMarker($directory.DIRECTORY_SEPARATOR.$name.'.started');

                    if (
                        $ready === null
                        || $started === null
                        || (int) $ready['connection_id'] !== (int) $started['connection_id']
                    ) {
                        throw new RuntimeException(
                            "Concurrency worker {$name} changed connections before entering its request: "
                            .json_encode($this->workerDiagnostics($processes, $directory), JSON_THROW_ON_ERROR),
                        );
                    }
                }

                return;
            }

            usleep(10000);
        } while (microtime(true) < $deadline);

        throw new RuntimeException(
            'Concurrency workers did not enter their requests in time: '
            .json_encode($this->workerDiagnostics($processes, $directory), JSON_THROW_ON_ERROR),
        );
    }

    private function waitForCompetingLockQueries(
        array $processes,
        string $directory,
        int $blockerConnectionId,
        string $lockTable,
        int $lockId,
    ): void {
        $deadline = microtime(true) + 30;
        do {
            $allAtLockQuery = true;
            foreach ($processes as $name => $process) {
                if (! is_file($directory.DIRECTORY_SEPARATOR.$name.'.lock-query-1.started')) {
                    $allAtLockQuery = false;
                    if (! $process->isRunning()) {
                        throw new RuntimeException(
                            'A worker exited before reaching a competing locking query: '
                            .json_encode($this->workerDiagnostics($processes, $directory), JSON_THROW_ON_ERROR),
                        );
                    }
                }
            }

            if ($allAtLockQuery) {
                break;
            }

            usleep(10000);
        } while (microtime(true) < $deadline);

        if (! $allAtLockQuery) {
            throw new RuntimeException(
                'Workers did not reach the lock-query barrier: '
                .json_encode($this->workerDiagnostics($processes, $directory), JSON_THROW_ON_ERROR),
            );
        }

        foreach (array_keys($processes) as $name) {
            $lockQuery = $this->readJsonMarker(
                $directory.DIRECTORY_SEPARATOR.$name.'.lock-query-1.started',
            );
            $request = $this->readJsonMarker($directory.DIRECTORY_SEPARATOR.$name.'.started');

            if (
                $lockQuery === null
                || $request === null
                || (int) $lockQuery['connection_id'] !== (int) $request['connection_id']
            ) {
                throw new RuntimeException(
                    "Concurrency worker {$name} did not execute its locking query on its reported connection: "
                    .json_encode($this->workerDiagnostics($processes, $directory), JSON_THROW_ON_ERROR),
                );
            }
        }

        file_put_contents($directory.DIRECTORY_SEPARATOR.'release-lock-queries', 'go');
        $deadline = microtime(true) + 10;

        do {
            $diagnostics = $this->workerDiagnostics($processes, $directory);
            $bothHavePendingLockQueries = collect($diagnostics)
                ->every(fn ($worker) => $worker['pending_lock_queries'] !== []);

            if ($bothHavePendingLockQueries) {
                usleep(100000);
                $diagnostics = $this->workerDiagnostics($processes, $directory);
                $bothStillContending = collect($diagnostics)
                    ->every(fn ($worker) => $worker['process_running'] && $worker['pending_lock_queries'] !== []);

                if ($bothStillContending) {
                    return;
                }
            }

            if (collect($diagnostics)->contains(fn ($worker) => ! $worker['process_running'])) {
                throw new RuntimeException(
                    'A worker exited before both locking queries remained outstanding: '
                    .json_encode($diagnostics, JSON_THROW_ON_ERROR),
                );
            }

            usleep(10000);
        } while (microtime(true) < $deadline);

        throw new RuntimeException(
            'Both requests did not remain in competing FOR UPDATE queries while the blocker row was held: '
            .json_encode(
                [
                    'blocker' => [
                        'connection_id' => $blockerConnectionId,
                        'locked_table' => $lockTable,
                        'locked_row_id' => $lockId,
                        'row_lock_probe' => 'independent connection confirmed the row was locked before workers started',
                    ],
                    'workers' => $this->workerDiagnostics($processes, $directory),
                ],
                JSON_THROW_ON_ERROR,
            ),
        );
    }

    private function verifyBlockerRowLock(string $table, string $column, int $id): void
    {
        $connectionConfig = config('database.connections.mysql');
        if (($connectionConfig['database'] ?? null) !== self::TEST_DATABASE) {
            throw new RuntimeException('Refusing to probe a row lock outside the isolated MySQL test database.');
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $connectionConfig['host'],
            $connectionConfig['port'],
            self::TEST_DATABASE,
        );
        $probe = new \PDO(
            $dsn,
            $connectionConfig['username'],
            $connectionConfig['password'],
            [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_EMULATE_PREPARES => false,
            ],
        );
        $probe->exec('SET SESSION innodb_lock_wait_timeout = 1');
        $probe->beginTransaction();

        try {
            $statement = $probe->prepare(
                "SELECT `{$column}` FROM `{$table}` WHERE `{$column}` = ? FOR UPDATE",
            );
            $statement->execute([$id]);
            $row = $statement->fetch(\PDO::FETCH_ASSOC);
            $probe->rollBack();

            if ($row === false) {
                throw new RuntimeException('The intended blocker row was not found by the independent lock probe.');
            }

            throw new RuntimeException('The intended blocker row was not locked by the blocker transaction.');
        } catch (PDOException $exception) {
            if ($probe->inTransaction()) {
                $probe->rollBack();
            }

            if ((int) ($exception->errorInfo[1] ?? 0) !== 1205) {
                throw new RuntimeException(
                    'The independent lock probe failed without confirming contention ('.get_class($exception).').',
                );
            }
        }
    }

    private function workerDiagnostics(array $processes, string $directory): array
    {
        $startReleased = is_file($directory.DIRECTORY_SEPARATOR.'start');
        $lockQueriesReleased = is_file($directory.DIRECTORY_SEPARATOR.'release-lock-queries');

        $diagnostics = [];
        foreach ($processes as $name => $process) {
            $ready = $this->readJsonMarker($directory.DIRECTORY_SEPARATOR.$name.'.ready');
            $started = $this->readJsonMarker($directory.DIRECTORY_SEPARATOR.$name.'.started');
            $result = $this->readJsonMarker($directory.DIRECTORY_SEPARATOR.$name.'.result');
            $lockQueries = $this->workerLockQueryDiagnostics($name, $directory);
            $pendingLockQueries = array_values(array_filter(
                $lockQueries,
                fn ($query) => $query['completed_at'] === null,
            ));
            $phase = match (true) {
                $result !== null => 'request completed',
                ! $process->isRunning() => 'exited before writing an outcome',
                $started === null && $ready !== null && ! $startReleased => 'waiting at start barrier',
                $started === null && $ready !== null => 'past barrier, before request marker',
                $started === null => 'starting before ready barrier',
                $lockQueries !== [] && ! $lockQueriesReleased => 'waiting at competing lock-query barrier',
                $pendingLockQueries !== [] => 'blocked in MySQL on a FOR UPDATE query',
                default => 'request active before or after a locking query',
            };

            $diagnostics[$name] = [
                'phase' => $phase,
                'process_running' => $process->isRunning(),
                'exit_code' => $process->getExitCode(),
                'ready_connection_id' => $ready['connection_id'] ?? null,
                'request_connection_id' => $started['connection_id'] ?? null,
                'connection_id_matches' => $ready !== null && $started !== null
                    ? (int) $ready['connection_id'] === (int) $started['connection_id']
                    : null,
                'lock_queries' => $lockQueries,
                'pending_lock_queries' => $pendingLockQueries,
                'request_outcome' => $result['status'] ?? null,
                'request_error_fields' => $result['error_fields'] ?? null,
                'request_exception_class' => $result['exception_class'] ?? null,
                'stdout' => $this->safeWorkerOutput($process->getOutput()),
                'stderr' => $this->safeWorkerOutput($process->getErrorOutput()),
            ];
        }

        return $diagnostics;
    }

    private function workerLockQueryDiagnostics(string $name, string $directory): array
    {
        $startedPaths = glob($directory.DIRECTORY_SEPARATOR.$name.'.lock-query-*.started') ?: [];
        sort($startedPaths, SORT_NATURAL);
        $queries = [];
        $requestStarted = $this->readJsonMarker($directory.DIRECTORY_SEPARATOR.$name.'.started');

        foreach ($startedPaths as $startedPath) {
            if (preg_match('/\.lock-query-(\d+)\.started$/', $startedPath, $matches) !== 1) {
                continue;
            }

            $sequence = (int) $matches[1];
            $started = $this->readJsonMarker($startedPath);
            $completed = $this->readJsonMarker(
                $directory.DIRECTORY_SEPARATOR.$name.'.lock-query-'.$sequence.'.completed',
            );
            if ($started === null) {
                continue;
            }

            $queries[] = [
                'table' => $started['table'] ?? null,
                'connection_id' => $started['connection_id'] ?? null,
                'completed_at' => $completed['completed_at'] ?? null,
                'connection_id_matches_request' => $requestStarted !== null
                    && (int) $requestStarted['connection_id'] === (int) ($started['connection_id'] ?? 0),
            ];
        }

        return $queries;
    }

    private function readJsonMarker(string $path): ?array
    {
        if (! is_file($path)) {
            return null;
        }

        $contents = file_get_contents($path);
        if ($contents === false) {
            return null;
        }

        $decoded = json_decode($contents, true);

        return is_array($decoded) ? $decoded : null;
    }

    private function safeWorkerOutput(string $output): string
    {
        $password = (string) config('database.connections.mysql.password');
        if ($password !== '') {
            $output = str_replace($password, '[REDACTED]', $output);
        }

        $username = (string) config('database.connections.mysql.username');
        if ($username !== '') {
            $output = str_replace($username, '[REDACTED_USERNAME]', $output);
        }

        $output = preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[REDACTED_EMAIL]', $output);
        $output = preg_replace('/\+?[0-9][0-9().\s-]{6,}[0-9]/', '[REDACTED_PHONE]', $output);
        $output = preg_replace('/ORD-MYSQL-[A-Z0-9-]+/i', '[REDACTED_ORDER_REFERENCE]', $output);
        $output = str_replace('Concurrency Test Customer', '[REDACTED_CUSTOMER]', $output);

        return substr($output, 0, 2000);
    }

    private function catalogFixture(): array
    {
        $token = strtoupper(Str::random(12));
        $ownerId = DB::table('users')->insertGetId([
            'email' => "mysql-concurrency-{$token}@example.invalid",
            'password_hash' => password_hash(Str::random(32), PASSWORD_DEFAULT),
            'role' => 'BUSINESS_OWNER',
            'supplier_id' => null,
            'outlet_id' => null,
            'is_active' => true,
        ], 'user_id');
        $outletId = DB::table('outlets')->insertGetId([
            'outlet_name' => "Concurrency Outlet {$token}",
            'address' => 'Disposable MySQL concurrency fixture',
            'is_active' => true,
        ], 'outlet_id');
        $supplierId = DB::table('suppliers')->insertGetId([
            'name' => "Concurrency Supplier {$token}",
            'is_active' => true,
        ], 'supplier_id');
        $productId = DB::table('products')->insertGetId([
            'name' => "Concurrency Product {$token}",
            'description' => null,
            'is_active' => true,
        ], 'product_id');
        $variantId = DB::table('product_variants')->insertGetId([
            'product_id' => $productId,
            'weight_grams' => '60.000',
            'sku' => 'MYSQL-CONC-'.$token,
        ], 'variant_id');
        $offerId = DB::table('supplier_offers')->insertGetId([
            'supplier_id' => $supplierId,
            'variant_id' => $variantId,
            'unit_cost' => '40.00',
            'is_active' => true,
        ], 'offer_id');

        return [
            'offer_id' => $offerId,
            'outlet_id' => $outletId,
            'owner_id' => $ownerId,
            'supplier_id' => $supplierId,
            'token' => $token,
            'variant_id' => $variantId,
        ];
    }

    private function outletStaffFixture(int $outletId, string $suffix): int
    {
        return DB::table('users')->insertGetId([
            'email' => 'mysql-staff-'.strtolower($suffix).'@example.invalid',
            'password_hash' => password_hash(Str::random(32), PASSWORD_DEFAULT),
            'role' => 'OUTLET_STAFF',
            'supplier_id' => null,
            'outlet_id' => $outletId,
            'is_active' => true,
        ], 'user_id');
    }

    private function waitingBookingFixture(array $catalog, string $partyName): int
    {
        return DB::table('dine_in_bookings')->insertGetId([
            'outlet_id' => $catalog['outlet_id'],
            'dining_table_id' => null,
            'party_name' => $partyName,
            'party_size' => 3,
            'status' => 'WAITING',
            'created_by' => $catalog['owner_id'],
            'seated_by' => null,
            'completed_by' => null,
            'cancelled_by' => null,
            'seated_at' => null,
            'completed_at' => null,
            'cancelled_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'booking_id');
    }

    private function orderFixture(array $catalog, int $quantity, string $status, ?int $outletId = null): array
    {
        $reference = 'ORD-MYSQL-'.$catalog['token'].'-'.strtoupper(Str::random(6));
        $orderId = DB::table('customer_orders')->insertGetId([
            'order_reference' => $reference,
            'submission_key' => Str::uuid()->toString(),
            'customer_name' => 'Concurrency Test Customer',
            'customer_phone' => '+94770000000',
            'fulfilling_outlet_id' => $outletId,
            'status' => $status,
            'submitted_at' => now(),
        ], 'order_id');
        $orderLineId = DB::table('customer_order_lines')->insertGetId([
            'order_id' => $orderId,
            'variant_id' => $catalog['variant_id'],
            'quantity_ordered' => $quantity,
            'selling_unit_price' => '60.00',
        ], 'order_line_id');

        return [
            'order_id' => $orderId,
            'order_line_id' => $orderLineId,
            'reference' => $reference,
        ];
    }

    private function stockBatch(array $catalog, ?int $orderLineId, int $quantity): int
    {
        $purchaseId = DB::table('purchases')->insertGetId([
            'supplier_id' => $catalog['supplier_id'],
            'receiving_outlet_id' => $catalog['outlet_id'],
            'recorded_by' => $catalog['owner_id'],
            'purchased_at' => now(),
        ], 'purchase_id');
        $purchaseLineId = DB::table('purchase_lines')->insertGetId([
            'purchase_id' => $purchaseId,
            'offer_id' => $catalog['offer_id'],
            'quantity_ordered' => $quantity,
            'agreed_unit_cost' => '40.00',
            'order_line_id' => $orderLineId,
        ], 'purchase_line_id');
        $batchId = DB::table('stock_batches')->insertGetId([
            'purchase_line_id' => $purchaseLineId,
            'quantity_received' => $quantity,
            'quantity_remaining' => $quantity,
            'expiry_date' => today()->addDays(30)->toDateString(),
            'received_at' => now(),
        ], 'batch_id');

        DB::table('stock_movements')->insert([
            'batch_id' => $batchId,
            'movement_type' => 'RECEIPT',
            'quantity_change' => $quantity,
            'occurred_at' => now(),
            'performed_by' => $catalog['owner_id'],
            'sale_line_id' => null,
            'reason' => 'Concurrency test opening stock',
            'reservation_id' => null,
        ]);

        return $batchId;
    }
}
