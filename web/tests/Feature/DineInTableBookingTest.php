<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DineInTableBookingTest extends TestCase
{
    public function test_booking_access_is_limited_to_active_owners_and_staff_at_their_assigned_outlet(): void
    {
        $this->createSchema();
        $firstOutletId = $this->createOutlet('Central Outlet');
        $secondOutletId = $this->createOutlet('Harbor Outlet');
        $inactiveOutletId = $this->createOutlet('Closed Outlet', false);
        $owner = $this->createUser('BUSINESS_OWNER');
        $inactiveOwner = $this->createUser('BUSINESS_OWNER', null, false);
        $firstStaff = $this->createUser('OUTLET_STAFF', $firstOutletId);
        $secondStaff = $this->createUser('OUTLET_STAFF', $secondOutletId);
        $inactiveStaff = $this->createUser('OUTLET_STAFF', $firstOutletId, false);
        $staffAtClosedOutlet = $this->createUser('OUTLET_STAFF', $inactiveOutletId);
        $supplier = $this->createUser('SUPPLIER', null, false);
        $firstTableId = $this->createTable($firstOutletId, 'Central-1', 2);
        $this->createTable($secondOutletId, 'Harbor-1', 4);

        $this->get(route('dine-in.bookings'))
            ->assertRedirect(route('login'));
        $this->get(route('staff.login'))
            ->assertRedirect(route('login'));
        $this->post(route('staff.login.store'), [
            'email' => $firstStaff->email,
            'password' => 'test-password-123',
        ])->assertRedirect(route('staff.dashboard'));
        $this->post(route('staff.login.store'), [
            'email' => $inactiveStaff->email,
            'password' => 'test-password-123',
        ])->assertSessionHasErrors('email');
        $this->post(route('staff.login.store'), [
            'email' => $staffAtClosedOutlet->email,
            'password' => 'test-password-123',
        ])->assertSessionHasErrors('email');

        $this->actingAs($supplier)
            ->get(route('dine-in.bookings'))
            ->assertForbidden();
        $this->actingAs($owner)
            ->post(route('dine-in.bookings.customer-lookup'), [
                'outlet_id' => $firstOutletId,
                'phone' => '0771234567',
            ])
            ->assertForbidden();
        $this->actingAs($inactiveOwner)
            ->get(route('dine-in.bookings'))
            ->assertForbidden();
        $this->get(route('owner.dining-tables'))->assertForbidden();
        $this->actingAs($staffAtClosedOutlet)
            ->get(route('dine-in.bookings'))
            ->assertForbidden();

        $firstWorkspace = route('walk-in.checkout', ['outlet_id' => $firstOutletId, 'section' => 'tables']);
        $this->actingAs($owner)->get(route('dine-in.bookings', ['outlet_id' => $firstOutletId]))
            ->assertRedirect($firstWorkspace);
        $this->get($firstWorkspace)
            ->assertOk()
            ->assertSee('Central-1')
            ->assertDontSee('Harbor-1');

        $this->actingAs($firstStaff)->get(route('dine-in.bookings'))->assertRedirect($firstWorkspace);
        $this->get($firstWorkspace)
            ->assertOk()
            ->assertSee('Central-1')
            ->assertDontSee('Harbor-1');

        $this->get(route('staff.dining-tables'))->assertOk()
            ->assertSee('Central-1')->assertDontSee('Harbor-1')
            ->assertDontSee('Edit seats')->assertDontSee('Add a table');
        $this->patch(route('owner.dining-tables.capacity', $firstTableId), ['new_seating_capacity' => 8])->assertForbidden();
        $this->actingAs($staffAtClosedOutlet)->get(route('staff.dining-tables'))->assertForbidden();
        $this->actingAs($firstStaff);

        $this->actingAs($firstStaff)
            ->get(route('dine-in.bookings', ['outlet_id' => $secondOutletId]))
            ->assertForbidden();
        $this->post(route('dine-in.bookings.store'), [
            'outlet_id' => $secondOutletId,
            'party_name' => 'Wrong outlet party',
            'party_size' => 2,
            'mode' => 'seat',
            'dining_table_id' => $firstTableId,
        ])->assertForbidden();
        $this->post(route('dine-in.bookings.customer-lookup'), [
            'outlet_id' => $secondOutletId,
            'phone' => '0771234567',
        ])->assertForbidden();
        $this->get(route('owner.dining-tables'))->assertForbidden();

        $this->actingAs($secondStaff)
            ->get(route('walk-in.checkout', ['section' => 'tables']))
            ->assertOk()
            ->assertSee('Harbor-1')
            ->assertDontSee('Central-1');
    }

    public function test_owner_table_management_enforces_outlet_label_uniqueness_and_positive_capacity(): void
    {
        $this->createSchema();
        $firstOutletId = $this->createOutlet('Central Outlet');
        $secondOutletId = $this->createOutlet('Harbor Outlet');
        $owner = $this->createUser('BUSINESS_OWNER');

        $this->actingAs($owner)
            ->get(route('owner.dining-tables'))
            ->assertOk()
            ->assertSee('Dining table management');

        $this->from(route('owner.dining-tables'))
            ->post(route('owner.dining-tables.store'), [
                'outlet_id' => $firstOutletId,
                'table_label' => 'A1',
                'seating_capacity' => 0,
            ])
            ->assertSessionHasErrors('seating_capacity');

        $this->post(route('owner.dining-tables.store'), [
            'outlet_id' => $firstOutletId,
            'table_label' => 'A1',
            'seating_capacity' => 2,
        ])->assertRedirect(route('owner.dining-tables'));

        $this->from(route('owner.dining-tables'))
            ->post(route('owner.dining-tables.store'), [
                'outlet_id' => $firstOutletId,
                'table_label' => 'A1',
                'seating_capacity' => 4,
            ])
            ->assertSessionHasErrors('table_label');

        $this->post(route('owner.dining-tables.store'), [
            'outlet_id' => $secondOutletId,
            'table_label' => 'A1',
            'seating_capacity' => 4,
        ])->assertRedirect(route('owner.dining-tables'));

        $this->assertSame(2, DB::table('dining_tables')->count());
        $this->assertSame(2, (int) DB::table('dining_tables')->where('outlet_id', $firstOutletId)->value('seating_capacity'));
        $this->assertSame(4, (int) DB::table('dining_tables')->where('outlet_id', $secondOutletId)->value('seating_capacity'));
    }

    public function test_waiting_party_seating_capacity_and_table_occupancy_are_rechecked(): void
    {
        $this->createSchema();
        $outletId = $this->createOutlet('Central Outlet');
        $staff = $this->createUser('OUTLET_STAFF', $outletId);
        $tableId = $this->createTable($outletId, 'Small-1', 2);
        $waitingBookingId = $this->createBooking($outletId, 'Family', 3, 'WAITING', $staff->user_id);

        $this->actingAs($staff)
            ->from(route('dine-in.bookings', ['outlet_id' => $outletId]))
            ->post(route('dine-in.bookings.seat', ['booking_id' => $waitingBookingId]), [
                'outlet_id' => $outletId,
                'dining_table_id' => $tableId,
            ])
            ->assertSessionHasErrors('dining_table_id');

        $this->assertSame('WAITING', DB::table('dine_in_bookings')->where('booking_id', $waitingBookingId)->value('status'));

        $this->post(route('dine-in.bookings.store'), [
            'outlet_id' => $outletId,
            'party_name' => 'Too many guests',
            'party_size' => 3,
            'mode' => 'seat',
            'dining_table_id' => $tableId,
        ])->assertSessionHasErrors('dining_table_id');

        $this->post(route('dine-in.bookings.store'), [
            'outlet_id' => $outletId,
            'party_name' => 'Invalid size',
            'party_size' => 0,
            'mode' => 'wait',
        ])->assertSessionHasErrors('party_size');

        $this->assertSame(1, DB::table('dine_in_bookings')->count());
        $this->assertSame('WAITING', DB::table('dine_in_bookings')->where('booking_id', $waitingBookingId)->value('status'));
    }

    public function test_staff_can_seat_waiting_and_walk_in_parties_release_and_reuse_tables_safely(): void
    {
        $this->createSchema();
        $outletId = $this->createOutlet('Central Outlet');
        $owner = $this->createUser('BUSINESS_OWNER');
        $staff = $this->createUser('OUTLET_STAFF', $outletId);
        $tableId = $this->createTable($outletId, 'A1', 2);
        $waitingBookingId = $this->createBooking($outletId, 'Waiting family', 2, 'WAITING', $staff->user_id);

        $this->actingAs($staff)
            ->post(route('dine-in.bookings.seat', ['booking_id' => $waitingBookingId]), [
                'outlet_id' => $outletId,
                'dining_table_id' => $tableId,
            ])
            ->assertRedirect(route('dine-in.bookings', ['outlet_id' => $outletId]));

        $waitingBooking = DB::table('dine_in_bookings')->where('booking_id', $waitingBookingId)->first();
        $this->assertSame('SEATED', $waitingBooking->status);
        $this->assertSame($tableId, (int) $waitingBooking->dining_table_id);
        $this->assertSame($staff->user_id, (int) $waitingBooking->seated_by);
        $this->assertNotNull($waitingBooking->seated_at);

        $this->from(route('dine-in.bookings', ['outlet_id' => $outletId]))
            ->post(route('dine-in.bookings.store'), [
                'outlet_id' => $outletId,
                'party_name' => 'Second family',
                'party_size' => 2,
                'mode' => 'seat',
                'dining_table_id' => $tableId,
            ])
            ->assertSessionHasErrors('dining_table_id');
        $this->assertSame(1, DB::table('dine_in_bookings')->where('status', 'SEATED')->count());

        $this->post(route('dine-in.bookings.complete', ['booking_id' => $waitingBookingId]), [
            'outlet_id' => $outletId,
        ])->assertRedirect(route('dine-in.bookings', ['outlet_id' => $outletId]));

        $completed = DB::table('dine_in_bookings')->where('booking_id', $waitingBookingId)->first();
        $this->assertSame('COMPLETED', $completed->status);
        $this->assertSame($staff->user_id, (int) $completed->completed_by);
        $this->assertNotNull($completed->completed_at);

        $this->post(route('dine-in.bookings.store'), [
            'outlet_id' => $outletId,
            'party_name' => 'Walk-in party',
            'party_size' => 2,
            'mode' => 'seat',
            'dining_table_id' => $tableId,
        ])->assertRedirect(route('dine-in.bookings', ['outlet_id' => $outletId]));

        $currentBooking = DB::table('dine_in_bookings')
            ->where('party_name', 'Walk-in party')
            ->first();
        $this->assertSame('SEATED', $currentBooking->status);
        $this->assertSame($tableId, (int) $currentBooking->dining_table_id);

        $capacityRoute = route('owner.dining-tables.capacity', $tableId);
        $this->patch($capacityRoute, ['new_seating_capacity' => 6])->assertForbidden();
        $this->actingAs($owner)->from(route('owner.dining-tables'))
            ->patch($capacityRoute, ['new_seating_capacity' => 1])
            ->assertSessionHasErrors('new_seating_capacity');
        $this->patch($capacityRoute, ['new_seating_capacity' => 6])
            ->assertRedirect(route('owner.dining-tables'))
            ->assertSessionHas('status', 'Seating capacity updated.');
        $this->assertDatabaseHas('dining_tables', ['dining_table_id' => $tableId, 'seating_capacity' => 6]);

        $this->actingAs($staff)->from(route('dine-in.bookings', ['outlet_id' => $outletId]))
            ->post(route('dine-in.bookings.complete', ['booking_id' => $waitingBookingId]), [
                'outlet_id' => $outletId,
            ])
            ->assertSessionHasErrors('booking');
        $this->assertSame(
            (int) $currentBooking->booking_id,
            (int) DB::table('dine_in_bookings')->where('dining_table_id', $tableId)->where('status', 'SEATED')->value('booking_id'),
        );

        $this->actingAs($owner)
            ->from(route('owner.dining-tables'))
            ->post(route('owner.dining-tables.active', ['dining_table_id' => $tableId]), [
                'is_active' => '0',
            ])
            ->assertSessionHasErrors('is_active');

        $this->actingAs($staff)
            ->post(route('dine-in.bookings.complete', ['booking_id' => $currentBooking->booking_id]), [
                'outlet_id' => $outletId,
            ])->assertRedirect(route('dine-in.bookings', ['outlet_id' => $outletId]));

        $this->actingAs($owner)
            ->post(route('owner.dining-tables.active', ['dining_table_id' => $tableId]), [
                'is_active' => '0',
            ])->assertRedirect(route('owner.dining-tables'));
        $this->assertSame(0, (int) DB::table('dining_tables')->where('dining_table_id', $tableId)->value('is_active'));
    }

    public function test_waiting_list_party_can_be_cancelled_without_claiming_a_table(): void
    {
        $this->createSchema();
        $outletId = $this->createOutlet('Central Outlet');
        $staff = $this->createUser('OUTLET_STAFF', $outletId);
        $this->createTable($outletId, 'A1', 2);
        $bookingId = $this->createBooking($outletId, 'Cancelled party', 2, 'WAITING', $staff->user_id);

        $this->actingAs($staff)
            ->post(route('dine-in.bookings.cancel', ['booking_id' => $bookingId]), [
                'outlet_id' => $outletId,
            ])->assertRedirect(route('dine-in.bookings', ['outlet_id' => $outletId]));

        $booking = DB::table('dine_in_bookings')->where('booking_id', $bookingId)->first();
        $this->assertSame('CANCELLED', $booking->status);
        $this->assertNull($booking->dining_table_id);
        $this->assertSame($staff->user_id, (int) $booking->cancelled_by);
        $this->assertNotNull($booking->cancelled_at);
    }

    public function test_staff_can_find_or_create_a_walk_in_profile_for_a_booking(): void
    {
        $this->createSchema();
        $outletId = $this->createOutlet('Central Outlet');
        $staff = $this->createUser('OUTLET_STAFF', $outletId);
        $tableId = $this->createTable($outletId, 'A1', 4);

        $this->actingAs($staff)
            ->post(route('dine-in.bookings.customer-lookup'), [
                'outlet_id' => $outletId,
                'phone' => '077 123 4567',
                'party_size' => 2,
            ])
            ->assertRedirect(route('dine-in.bookings', ['outlet_id' => $outletId, 'party_size' => 2]))
            ->assertSessionHas('status', 'No profile matches that number. Create a walk-in profile to continue.');

        $this->get(route('dine-in.bookings', ['outlet_id' => $outletId, 'party_size' => 2]))
            ->assertRedirect(route('walk-in.checkout', ['outlet_id' => $outletId, 'section' => 'sale', 'party_size' => 2]))
            ->assertSessionHas('walk_in_checkout_lookup.normalized_phone', '+94771234567');

        $this->post(route('dine-in.bookings.store'), [
            'outlet_id' => $outletId,
            'customer_lookup_phone' => '+94771234567',
            'new_customer_name' => 'Walk-in Customer',
            'new_customer_phone' => '0771234567',
            'party_size' => 2,
            'mode' => 'seat',
            'dining_table_id' => $tableId,
        ])->assertRedirect(route('dine-in.bookings', ['outlet_id' => $outletId]));

        $profile = DB::table('customer_profiles')->where('normalized_phone', '+94771234567')->first();
        $booking = DB::table('dine_in_bookings')->first();
        $this->assertNotNull($profile);
        $this->assertNull($profile->user_id);
        $this->assertSame('Walk-in Customer', $profile->name);
        $this->assertSame((int) $profile->customer_profile_id, (int) $booking->customer_profile_id);
        $this->assertSame('Walk-in Customer', $booking->party_name);

        $this->post(route('dine-in.bookings.customer-lookup'), [
            'outlet_id' => $outletId,
            'phone' => '+94 77 123 4567',
            'party_size' => 2,
        ])->assertSessionHas('status', 'Customer profile found. Confirm the name before continuing.');

        $this->get(route('dine-in.bookings', ['outlet_id' => $outletId, 'party_size' => 2]))
            ->assertRedirect(route('walk-in.checkout', ['outlet_id' => $outletId, 'section' => 'sale', 'party_size' => 2]))
            ->assertSessionHas('walk_in_checkout_lookup.customer_profile_id', $profile->customer_profile_id);

        $this->post(route('dine-in.bookings.store'), [
            'outlet_id' => $outletId,
            'customer_profile_id' => $profile->customer_profile_id,
            'customer_lookup_phone' => '+94771234567',
            'confirm_profile' => '1',
            'party_size' => 2,
            'mode' => 'wait',
        ])->assertRedirect(route('dine-in.bookings', ['outlet_id' => $outletId]));

        $bookings = DB::table('dine_in_bookings')->orderBy('booking_id')->get();
        $this->assertCount(2, $bookings);
        $this->assertSame((int) $profile->customer_profile_id, (int) $bookings[1]->customer_profile_id);
        $this->assertSame('Walk-in Customer', $bookings[1]->party_name);
        $this->assertSame('Walk-in Customer', DB::table('customer_profiles')->where('customer_profile_id', $profile->customer_profile_id)->value('name'));
        $this->assertSame(1, DB::table('customer_profiles')->count());
    }

    public function test_owner_created_staff_can_sign_in_and_complete_the_walk_in_booking_flow(): void
    {
        $this->createSchema();
        $outletId = $this->createOutlet('Central Outlet');
        $owner = $this->createUser('BUSINESS_OWNER');

        $this->actingAs($owner)
            ->post(route('owner.users.store'), [
                'account_type' => 'OUTLET_STAFF',
                'email' => 'walkin.staff@example.test',
                'outlet_id' => $outletId,
                'password' => 'walkin-staff-password',
                'password_confirmation' => 'walkin-staff-password',
            ])
            ->assertRedirect(route('owner.users'));

        $this->post(route('staff.login.store'), [
            'email' => 'walkin.staff@example.test',
            'password' => 'walkin-staff-password',
        ])->assertRedirect(route('staff.dashboard'));

        $this->get(route('staff.dashboard'))
            ->assertOk()
            ->assertSee('Central Outlet staff dashboard')
            ->assertSee(route('walk-in.checkout', ['section' => 'tables']), false)
            ->assertSee(route('staff.inventory'), false);

        $this->post(route('dine-in.bookings.customer-lookup'), [
            'phone' => '0771234567',
            'party_size' => 2,
        ])->assertRedirect(route('dine-in.bookings', ['outlet_id' => $outletId, 'party_size' => 2]))
            ->assertSessionHas('status', 'No profile matches that number. Create a walk-in profile to continue.');

        $this->post(route('dine-in.bookings.store'), [
            'customer_lookup_phone' => '+94771234567',
            'new_customer_name' => 'Walk-in Demo',
            'new_customer_phone' => '0771234567',
            'party_size' => 2,
            'mode' => 'wait',
        ])->assertRedirect(route('dine-in.bookings', ['outlet_id' => $outletId]));

        $this->assertSame('Walk-in Demo', DB::table('customer_profiles')->value('name'));
        $this->assertSame('WAITING', DB::table('dine_in_bookings')->value('status'));
        $this->assertSame($outletId, (int) DB::table('dine_in_bookings')->value('outlet_id'));
    }

    private function createSchema(): void
    {
        Schema::create('outlets', function (Blueprint $table): void {
            $table->bigIncrements('outlet_id');
            $table->string('outlet_name', 150);
            $table->string('address', 255);
            $table->boolean('is_active')->default(true);
        });

        Schema::create('users', function (Blueprint $table): void {
            $table->bigIncrements('user_id');
            $table->string('email', 254)->unique();
            $table->string('password_hash', 255);
            $table->string('role');
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->unsignedBigInteger('outlet_id')->nullable();
            $table->boolean('is_active')->default(true);
        });

        Schema::create('suppliers', function (Blueprint $table): void {
            $table->bigIncrements('supplier_id');
            $table->string('name', 150);
            $table->string('contact_phone', 32)->nullable();
            $table->boolean('is_active')->default(true);
        });

        Schema::create('customer_orders', function (Blueprint $table): void {
            $table->bigIncrements('order_id');
            $table->string('customer_name', 150);
        });

        $migration = require base_path('database/migrations/2026_12_07_000000_create_dining_tables_and_bookings.php');
        $migration->up();
        $customerMigration = require base_path('database/migrations/2026_12_08_000000_add_customer_profiles_and_links.php');
        $customerMigration->up();
    }

    private function createOutlet(string $name, bool $isActive = true): int
    {
        return DB::table('outlets')->insertGetId([
            'outlet_name' => $name,
            'address' => 'Test address',
            'is_active' => $isActive,
        ], 'outlet_id');
    }

    private function createUser(
        string $role,
        ?int $outletId = null,
        bool $isActive = true,
        string $password = 'test-password-123',
    ): User {
        $userId = DB::table('users')->insertGetId([
            'email' => strtolower($role).'-'.uniqid().'@example.test',
            'password_hash' => Hash::make($password),
            'role' => $role,
            'supplier_id' => null,
            'outlet_id' => $outletId,
            'is_active' => $isActive,
        ], 'user_id');

        return User::query()->findOrFail($userId);
    }

    private function createTable(int $outletId, string $label, int $capacity, bool $isActive = true): int
    {
        return DB::table('dining_tables')->insertGetId([
            'outlet_id' => $outletId,
            'table_label' => $label,
            'seating_capacity' => $capacity,
            'is_active' => $isActive,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'dining_table_id');
    }

    private function createBooking(
        int $outletId,
        string $name,
        int $partySize,
        string $status,
        int $createdBy,
    ): int {
        return DB::table('dine_in_bookings')->insertGetId([
            'outlet_id' => $outletId,
            'dining_table_id' => null,
            'party_name' => $name,
            'party_size' => $partySize,
            'status' => $status,
            'created_by' => $createdBy,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'booking_id');
    }
}
