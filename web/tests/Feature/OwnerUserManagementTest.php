<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OwnerUserManagementTest extends TestCase
{
    public function test_owner_can_create_deactivate_and_reactivate_only_staff_and_supplier_accounts(): void
    {
        $this->createSchema();
        $outletId = $this->createOutlet('Central Outlet');
        $inactiveOutletId = $this->createOutlet('Closed Outlet', false);
        $supplierId = $this->createSupplier('Harbor Flour Company');
        $inactiveSupplierId = $this->createSupplier('Inactive Supplier', false);
        $owner = $this->createUser('BUSINESS_OWNER');

        $this->get(route('owner.users'))
            ->assertRedirect(route('login'));

        $this->actingAs($owner)
            ->get(route('owner.orders'))
            ->assertOk()
            ->assertSee(route('owner.users'), false);

        $this->actingAs($owner)
            ->get(route('owner.users'))
            ->assertOk()
            ->assertSee('Harbor Flour Company — supplier record #'.$supplierId)
            ->assertSee('Existing login accounts');

        $this->post(route('owner.users.store'), [
            'account_type' => 'OUTLET_STAFF',
            'email' => ' FrontDesk@Example.test ',
            'outlet_id' => $outletId,
            'password' => 'frontdesk-password-2026',
            'password_confirmation' => 'frontdesk-password-2026',
        ])->assertRedirect(route('owner.users'))
            ->assertSessionHas('status', 'Account created.');

        $staff = User::query()->where('email', 'frontdesk@example.test')->firstOrFail();
        $this->assertSame('OUTLET_STAFF', $staff->role);
        $this->assertSame($outletId, (int) $staff->outlet_id);
        $this->assertNull($staff->supplier_id);
        $this->assertTrue(Hash::check('frontdesk-password-2026', $staff->password_hash));

        $this->post(route('owner.users.store'), [
            'account_type' => 'SUPPLIER',
            'email' => 'supplier-login@example.test',
            'supplier_id' => $supplierId,
            'password' => 'supplier-login-password',
            'password_confirmation' => 'supplier-login-password',
        ])->assertRedirect(route('owner.users'));

        $supplierAccount = User::query()->where('email', 'supplier-login@example.test')->firstOrFail();
        $this->assertSame('SUPPLIER', $supplierAccount->role);
        $this->assertSame($supplierId, (int) $supplierAccount->supplier_id);
        $this->assertNull($supplierAccount->outlet_id);
        $this->get(route('owner.users'))
            ->assertOk()
            ->assertSee('Supplier login account')
            ->assertSee('Supplier business: Harbor Flour Company');

        $this->from(route('owner.users'))
            ->post(route('owner.users.store'), [
                'account_type' => 'BUSINESS_OWNER',
                'email' => 'not-allowed@example.test',
                'password' => 'owner-password-2026',
                'password_confirmation' => 'owner-password-2026',
            ])
            ->assertSessionHasErrors('account_type');

        $this->from(route('owner.users'))
            ->post(route('owner.users.store'), [
                'account_type' => 'CUSTOMER',
                'email' => 'customer-not-allowed@example.test',
                'password' => 'customer-password-2026',
                'password_confirmation' => 'customer-password-2026',
            ])
            ->assertSessionHasErrors('account_type');

        $this->from(route('owner.users'))
            ->post(route('owner.users.store'), [
                'account_type' => 'OUTLET_STAFF',
                'email' => 'role-override@example.test',
                'outlet_id' => $outletId,
                'role' => 'BUSINESS_OWNER',
                'password' => 'role-override-password',
                'password_confirmation' => 'role-override-password',
            ])
            ->assertSessionHasErrors('role');

        $this->from(route('owner.users'))
            ->post(route('owner.users.store'), [
                'account_type' => 'OUTLET_STAFF',
                'email' => 'closed-outlet@example.test',
                'outlet_id' => $inactiveOutletId,
                'password' => 'closed-outlet-password',
                'password_confirmation' => 'closed-outlet-password',
            ])
            ->assertSessionHasErrors('outlet_id');

        $this->from(route('owner.users'))
            ->post(route('owner.users.store'), [
                'account_type' => 'SUPPLIER',
                'email' => 'inactive-supplier@example.test',
                'supplier_id' => $inactiveSupplierId,
                'password' => 'inactive-supplier-password',
                'password_confirmation' => 'inactive-supplier-password',
            ])
            ->assertSessionHasErrors('supplier_id');

        $this->post(route('owner.users.status', ['user_id' => $staff->user_id]), [
            'is_active' => '0',
            'role' => 'BUSINESS_OWNER',
        ])->assertSessionHasErrors('role');

        $this->post(route('owner.users.status', ['user_id' => $staff->user_id]), [
            'is_active' => '0',
        ])->assertRedirect(route('owner.users'))
            ->assertSessionHas('status', 'Account deactivated.');
        $this->assertFalse((bool) DB::table('users')->where('user_id', $staff->user_id)->value('is_active'));
        $this->assertSame('OUTLET_STAFF', DB::table('users')->where('user_id', $staff->user_id)->value('role'));

        $this->post(route('owner.users.status', ['user_id' => $staff->user_id]), [
            'is_active' => '1',
        ])->assertRedirect(route('owner.users'))
            ->assertSessionHas('status', 'Account reactivated.');
        $this->assertTrue((bool) DB::table('users')->where('user_id', $staff->user_id)->value('is_active'));

        $this->post(route('owner.users.status', ['user_id' => $supplierAccount->user_id]), [
            'is_active' => '0',
        ])->assertRedirect(route('owner.users'));
        DB::table('suppliers')->where('supplier_id', $supplierId)->update(['is_active' => false]);
        $this->post(route('owner.users.status', ['user_id' => $supplierAccount->user_id]), [
            'is_active' => '1',
        ])->assertSessionHasErrors('is_active');
        $this->get(route('owner.users'))
            ->assertOk()
            ->assertSee('Supplier record inactive or unavailable; sign-in is blocked.');
        DB::table('suppliers')->where('supplier_id', $supplierId)->update(['is_active' => true]);
        $this->post(route('owner.users.status', ['user_id' => $supplierAccount->user_id]), [
            'is_active' => '1',
        ])->assertRedirect(route('owner.users'));

        $this->assertSame(2, DB::table('users')->whereIn('role', ['OUTLET_STAFF', 'SUPPLIER'])->count());

        $customerId = DB::table('users')->insertGetId([
            'email' => 'existing-customer@example.test',
            'password_hash' => Hash::make('customer-password-2026'),
            'role' => 'CUSTOMER',
            'supplier_id' => null,
            'outlet_id' => null,
            'is_active' => true,
        ], 'user_id');
        $this->post(route('owner.users.status', ['user_id' => $customerId]), [
            'is_active' => '0',
        ])->assertNotFound();
    }

    public function test_only_valid_role_assignments_can_sign_in_and_deactivation_ends_protected_access(): void
    {
        $this->createSchema();
        $outletId = $this->createOutlet('Central Outlet');
        $closedOutletId = $this->createOutlet('Closed Outlet', false);
        $activeSupplierId = $this->createSupplier('Active Supplier');
        $inactiveSupplierId = $this->createSupplier('Inactive Supplier', false);
        $owner = $this->createUser('BUSINESS_OWNER');
        $staff = $this->createUser('OUTLET_STAFF', $outletId, true, 'valid-staff-password');
        $closedOutletStaff = $this->createUser('OUTLET_STAFF', $closedOutletId, true, 'closed-staff-password');
        $supplier = $this->createUser('SUPPLIER', null, true, 'valid-supplier-password', $activeSupplierId);
        $inactiveSupplier = $this->createUser('SUPPLIER', null, true, 'inactive-supplier-password', $inactiveSupplierId);
        $misassignedOwner = $this->createUser('BUSINESS_OWNER', $outletId, true, 'misassigned-owner-password');

        $this->post(route('staff.login.store'), [
            'email' => $owner->email,
            'password' => 'test-password-123',
        ])->assertSessionHasErrors('email');

        $this->post(route('staff.login.store'), [
            'email' => $closedOutletStaff->email,
            'password' => 'closed-staff-password',
        ])->assertSessionHasErrors('email');

        $this->post(route('supplier.login.store'), [
            'email' => $inactiveSupplier->email,
            'password' => 'inactive-supplier-password',
        ])->assertSessionHasErrors('email');

        $this->post(route('owner.login.store'), [
            'email' => $misassignedOwner->email,
            'password' => 'misassigned-owner-password',
        ])->assertSessionHasErrors('email');

        $this->actingAs($supplier)
            ->get(route('staff.dashboard'))
            ->assertForbidden();
        $this->actingAs($supplier)
            ->get(route('owner.users'))
            ->assertForbidden();
        $this->actingAs($staff)
            ->get(route('owner.users'))
            ->assertForbidden();

        $this->post(route('staff.login.store'), [
            'email' => $staff->email,
            'password' => 'valid-staff-password',
        ])->assertRedirect(route('staff.dashboard'));
        $this->get(route('staff.dashboard'))->assertOk();

        DB::table('users')->where('user_id', $staff->user_id)->update(['is_active' => false]);

        $this->app['auth']->forgetGuards();
        $this->get(route('staff.dashboard'))
            ->assertForbidden();

        $this->actingAs($owner)
            ->get(route('owner.users'))
            ->assertOk();

        $this->assertSame($activeSupplierId, (int) $supplier->supplier_id);
    }

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->bigIncrements('user_id');
            $table->string('email', 254)->unique();
            $table->string('password_hash', 255);
            $table->string('role');
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->unsignedBigInteger('outlet_id')->nullable();
            $table->boolean('is_active')->default(true);
        });

        Schema::create('outlets', function (Blueprint $table): void {
            $table->bigIncrements('outlet_id');
            $table->string('outlet_name', 150);
            $table->string('address', 255);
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
            $table->string('order_reference', 64)->unique();
            $table->string('status', 32);
            $table->dateTime('submitted_at');
        });
    }

    private function createOutlet(string $name, bool $isActive = true): int
    {
        return DB::table('outlets')->insertGetId([
            'outlet_name' => $name,
            'address' => 'Test address',
            'is_active' => $isActive,
        ], 'outlet_id');
    }

    private function createSupplier(string $name, bool $isActive = true): int
    {
        return DB::table('suppliers')->insertGetId([
            'name' => $name,
            'contact_phone' => null,
            'is_active' => $isActive,
        ], 'supplier_id');
    }

    private function createUser(
        string $role,
        ?int $outletId = null,
        bool $isActive = true,
        string $password = 'test-password-123',
        ?int $supplierId = null,
    ): User {
        $userId = DB::table('users')->insertGetId([
            'email' => strtolower($role).'-'.uniqid().'@example.test',
            'password_hash' => Hash::make($password),
            'role' => $role,
            'supplier_id' => $supplierId,
            'outlet_id' => $outletId,
            'is_active' => $isActive,
        ], 'user_id');

        return User::query()->findOrFail($userId);
    }
}
