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
            ->assertOk()
            ->assertSee('Outlet staff sign in');
        $this->post(route('staff.login.store'), [
            'email' => $firstStaff->email,
            'password' => 'test-password-123',
        ])->assertRedirect(route('dine-in.bookings'));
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
        $this->actingAs($inactiveOwner)
            ->get(route('dine-in.bookings'))
            ->assertForbidden();
        $this->get(route('owner.dining-tables'))->assertForbidden();
        $this->actingAs($staffAtClosedOutlet)
            ->get(route('dine-in.bookings'))
            ->assertForbidden();

        $this->actingAs($owner)
            ->get(route('dine-in.bookings', ['outlet_id' => $firstOutletId]))
            ->assertOk()
            ->assertSee('Central-1')
            ->assertDontSee('Harbor-1');

        $this->actingAs($firstStaff)
            ->get(route('dine-in.bookings'))
            ->assertOk()
            ->assertSee('Central-1')
            ->assertDontSee('Harbor-1');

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
        $this->get(route('owner.dining-tables'))->assertForbidden();

        $this->actingAs($secondStaff)
            ->get(route('dine-in.bookings'))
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

        $this->from(route('dine-in.bookings', ['outlet_id' => $outletId]))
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

        $migration = require base_path('database/migrations/2026_12_07_000000_create_dining_tables_and_bookings.php');
        $migration->up();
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
