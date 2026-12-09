<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UnifiedLoginTest extends TestCase
{
    public function test_legacy_get_login_urls_redirect_to_shared_login(): void
    {
        $this->get(route('customer.login'))->assertRedirect(route('login'));
        $this->get(route('owner.login'))->assertRedirect(route('login'));
        $this->get(route('staff.login'))->assertRedirect(route('login'));
        $this->get(route('supplier.login'))->assertRedirect(route('login'));
    }

    public function test_all_four_roles_sign_in_and_route_to_their_workspaces(): void
    {
        $this->createSchema();

        $outletId = DB::table('outlets')->insertGetId([
            'name' => 'Main Outlet',
            'is_active' => true,
        ]);

        $supplierId = DB::table('suppliers')->insertGetId([
            'name' => 'Flour Mill',
            'is_active' => true,
        ]);

        $customer = User::query()->forceCreate([
            'email' => 'customer@bakery.test',
            'password_hash' => Hash::make('secret1234'),
            'role' => 'CUSTOMER',
            'is_active' => true,
        ]);

        DB::table('customer_profiles')->insert([
            'user_id' => $customer->user_id,
            'full_name' => 'Test Customer',
            'phone' => '+94771234567',
        ]);

        $owner = User::query()->forceCreate([
            'email' => 'owner@bakery.test',
            'password_hash' => Hash::make('secret1234'),
            'role' => 'BUSINESS_OWNER',
            'is_active' => true,
        ]);

        $staff = User::query()->forceCreate([
            'email' => 'staff@bakery.test',
            'password_hash' => Hash::make('secret1234'),
            'role' => 'OUTLET_STAFF',
            'outlet_id' => $outletId,
            'is_active' => true,
        ]);

        $supplier = User::query()->forceCreate([
            'email' => 'supplier@bakery.test',
            'password_hash' => Hash::make('secret1234'),
            'role' => 'SUPPLIER',
            'supplier_id' => $supplierId,
            'is_active' => true,
        ]);

        $this->post(route('login.store'), [
            'email' => 'customer@bakery.test',
            'password' => 'secret1234',
        ])->assertRedirect(route('storefront.home'));
        $this->get(route('login'))->assertRedirect(route('storefront.home'));
        $this->post(route('customer.logout'));

        $this->post(route('login.store'), [
            'email' => 'owner@bakery.test',
            'password' => 'secret1234',
        ])->assertRedirect(route('owner.orders'));
        $this->get(route('login'))->assertRedirect(route('owner.orders'));
        $this->post(route('owner.logout'));

        $this->post(route('login.store'), [
            'email' => 'staff@bakery.test',
            'password' => 'secret1234',
        ])->assertRedirect(route('staff.dashboard'));
        $this->get(route('login'))->assertRedirect(route('staff.dashboard'));
        $this->actingAs($staff)->get(route('owner.orders'))->assertForbidden();
        $this->post(route('staff.logout'));

        $this->post(route('login.store'), [
            'email' => 'supplier@bakery.test',
            'password' => 'secret1234',
        ])->assertRedirect(route('supplier.offers'));
        $this->get(route('login'))->assertRedirect(route('supplier.offers'));

        $this->post(route('supplier.logout'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->get(route('login'))->assertOk()->assertSee('Customers, owners, outlet staff, and suppliers');
        $this->post(route('login.store'), [
            'email' => 'owner@bakery.test',
            'password' => 'secret1234',
        ])->assertRedirect(route('owner.orders'));
        $this->assertAuthenticatedAs($owner);
    }

    public function test_invalid_credentials_inactive_accounts_and_inactive_assignments_are_rejected(): void
    {
        $this->createSchema();

        $inactiveOutletId = DB::table('outlets')->insertGetId([
            'name' => 'Closed Outlet',
            'is_active' => false,
        ]);

        $inactiveSupplierId = DB::table('suppliers')->insertGetId([
            'name' => 'Closed Supplier',
            'is_active' => false,
        ]);

        User::query()->forceCreate([
            'email' => 'inactive@bakery.test',
            'password_hash' => Hash::make('secret1234'),
            'role' => 'BUSINESS_OWNER',
            'is_active' => false,
        ]);

        User::query()->forceCreate([
            'email' => 'staff.closed@bakery.test',
            'password_hash' => Hash::make('secret1234'),
            'role' => 'OUTLET_STAFF',
            'outlet_id' => $inactiveOutletId,
            'is_active' => true,
        ]);

        User::query()->forceCreate([
            'email' => 'supplier.closed@bakery.test',
            'password_hash' => Hash::make('secret1234'),
            'role' => 'SUPPLIER',
            'supplier_id' => $inactiveSupplierId,
            'is_active' => true,
        ]);

        $this->post(route('login.store'), [
            'email' => 'unknown@bakery.test',
            'password' => 'wrong',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post(route('login.store'), [
            'email' => 'inactive@bakery.test',
            'password' => 'secret1234',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post(route('login.store'), [
            'email' => 'staff.closed@bakery.test',
            'password' => 'secret1234',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post(route('login.store'), [
            'email' => 'supplier.closed@bakery.test',
            'password' => 'secret1234',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_guest_cart_survives_customer_login_from_checkout(): void
    {
        $this->createSchema();

        $customer = User::query()->forceCreate([
            'email' => 'cart.customer@bakery.test',
            'password_hash' => Hash::make('secret1234'),
            'role' => 'CUSTOMER',
            'is_active' => true,
        ]);

        DB::table('customer_profiles')->insert([
            'user_id' => $customer->user_id,
            'full_name' => 'Cart Customer',
            'phone' => '+94771234568',
        ]);

        $this->withSession(['customer_cart' => [1 => 2]])
            ->post(route('catalog.checkout.store'))
            ->assertRedirect(route('customer.login'));

        $this->post(route('login.store'), [
            'email' => 'cart.customer@bakery.test',
            'password' => 'secret1234',
        ])->assertRedirect(route('catalog.checkout'));

        $this->assertSame([1 => 2], session('customer_cart'));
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

        Schema::create('customer_profiles', function (Blueprint $table): void {
            $table->bigIncrements('customer_profile_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('full_name', 150);
            $table->string('phone', 20)->unique();
        });

        Schema::create('outlets', function (Blueprint $table): void {
            $table->bigIncrements('outlet_id');
            $table->string('name', 150);
            $table->boolean('is_active')->default(true);
        });

        Schema::create('suppliers', function (Blueprint $table): void {
            $table->bigIncrements('supplier_id');
            $table->string('name', 150);
            $table->boolean('is_active')->default(true);
        });

        Schema::create('products', function (Blueprint $table): void {
            $table->bigIncrements('product_id');
            $table->string('name', 150);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_on_menu')->default(true);
        });

        Schema::create('product_variants', function (Blueprint $table): void {
            $table->bigIncrements('variant_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('weight_grams', 10, 3);
        });

        Schema::create('retail_prices', function (Blueprint $table): void {
            $table->bigIncrements('retail_price_id');
            $table->unsignedBigInteger('variant_id');
            $table->decimal('unit_price', 12, 2);
            $table->dateTime('effective_from');
        });

        $productId = DB::table('products')->insertGetId([
            'name' => 'Plain Bun',
            'is_active' => true,
        ]);

        $variantId = DB::table('product_variants')->insertGetId([
            'product_id' => $productId,
            'weight_grams' => 60,
        ]);

        DB::table('retail_prices')->insert([
            'variant_id' => $variantId,
            'unit_price' => '60.00',
            'effective_from' => '2026-01-01 00:00:00',
        ]);
    }
}
