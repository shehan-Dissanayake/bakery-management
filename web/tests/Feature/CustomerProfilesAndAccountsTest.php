<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\SriLankanMobilePhone;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CustomerProfilesAndAccountsTest extends TestCase
{
    public function test_registration_normalizes_local_phone_and_preserves_a_guest_cart(): void
    {
        $this->createSchema();
        $this->withSession(['customer_cart' => [9 => 2]])
            ->post(route('customer.register.store'), [
                'name' => 'Nimali Perera',
                'phone' => '077 123 4567',
                'email' => 'Nimali@example.test',
                'password' => 'customer-password-123',
                'password_confirmation' => 'customer-password-123',
            ])
            ->assertRedirect(route('catalog.checkout'))
            ->assertSessionHas('customer_cart', [9 => 2]);
        $this->assertAuthenticated();

        $user = User::query()->where('email', 'nimali@example.test')->firstOrFail();
        $profile = DB::table('customer_profiles')->where('user_id', $user->user_id)->first();

        $this->assertSame('CUSTOMER', $user->role);
        $this->assertTrue(Hash::check('customer-password-123', $user->password_hash));
        $this->assertSame('Nimali Perera', $profile->name);
        $this->assertSame('+94771234567', $profile->phone);
        $this->assertSame('+94771234567', $profile->normalized_phone);
        $this->assertNotNull($profile->created_at);
        $this->assertNotNull($profile->updated_at);
        $this->assertSame('+94771234567', SriLankanMobilePhone::normalize('+94 77 123 4567'));
    }

    public function test_customer_account_forms_and_profile_pages_render(): void
    {
        $this->createSchema();
        $this->get(route('customer.register'))
            ->assertOk()
            ->assertSee('Create an account')
            ->assertSee('Sri Lankan mobile number');
        $this->get(route('customer.login'))
            ->assertRedirect(route('login'));

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Welcome back');

        [$customer] = $this->createCustomer('customer@example.test', 'Customer', '0773333333');
        $this->actingAs($customer)
            ->get(route('customer.profile'))
            ->assertOk()
            ->assertSeeText('My account.')
            ->assertSee('customer@example.test')
            ->assertSee('Customer since')
            ->assertSee('Orders placed')
            ->assertSee('+94773333333')
            ->assertSee('View my orders');
        $this->get(route('customer.orders'))
            ->assertOk()
            ->assertSee('No orders just yet.');
    }

    public function test_phone_match_does_not_claim_or_overwrite_a_walk_in_profile(): void
    {
        $this->createSchema();
        $walkInId = $this->createProfile('Walk-in Customer', '0771234567');

        $this->from(route('customer.register'))
            ->post(route('customer.register.store'), [
                'name' => 'New Account',
                'phone' => '+94771234567',
                'email' => 'new@example.test',
                'password' => 'customer-password-123',
                'password_confirmation' => 'customer-password-123',
            ])
            ->assertRedirect(route('customer.register'))
            ->assertSessionHasErrors('phone');
        $this->assertGuest();

        $this->assertSame(0, DB::table('users')->where('role', 'CUSTOMER')->count());
        $profile = DB::table('customer_profiles')->where('customer_profile_id', $walkInId)->first();
        $this->assertSame('Walk-in Customer', $profile->name);
        $this->assertNull($profile->user_id);
    }

    public function test_customer_profile_updates_and_order_history_are_private(): void
    {
        $this->createSchema();
        [$firstUser, $firstProfileId] = $this->createCustomer('first@example.test', 'First Customer', '0771111111');
        [, $secondProfileId] = $this->createCustomer('second@example.test', 'Second Customer', '0772222222');
        $walkInProfileId = $this->createProfile('Existing Walk-in', '0774444444');
        $firstOrder = $this->createOrder($firstProfileId, 'ORD-FIRST', '+94771111111');
        $this->createOrder($secondProfileId, 'ORD-SECOND', '+94772222222');
        $this->createOrder(null, 'ORD-HISTORIC', '+94771111111');

        foreach (['ORD-FIRST' => 'Plain Bun', 'ORD-SECOND' => 'Private Pastry'] as $reference => $name) {
            $productId = DB::table('products')->insertGetId(['name' => $name], 'product_id');
            $variantId = DB::table('product_variants')->insertGetId([
                'product_id' => $productId,
                'weight_grams' => 60,
            ], 'variant_id');
            DB::table('customer_order_lines')->insert([
                'order_id' => DB::table('customer_orders')->where('order_reference', $reference)->value('order_id'),
                'variant_id' => $variantId,
                'quantity_ordered' => 3,
                'selling_unit_price' => 60,
            ]);
        }

        $this->actingAs($firstUser)
            ->get(route('customer.orders'))
            ->assertOk()
            ->assertSee('ORD-00001')
            ->assertSee('Plain Bun')
            ->assertSeeText('3 × Rs. 60.00')
            ->assertSeeText('Rs. 180.00')
            ->assertDontSee('Private Pastry')
            ->assertDontSee('ORD-00002')
            ->assertDontSee($firstOrder)
            ->assertDontSee('ORD-SECOND')
            ->assertDontSee('ORD-HISTORIC');

        $this->put(route('customer.profile.update'), [
            'name' => 'Updated Customer',
            'phone' => '+94771111111',
        ])->assertRedirect(route('customer.profile'))
            ->assertSessionHas('status');

        $this->assertSame('Updated Customer', DB::table('customer_profiles')->where('customer_profile_id', $firstProfileId)->value('name'));
        $this->assertSame('+94771111111', DB::table('customer_orders')->where('order_reference', $firstOrder)->value('customer_phone'));
        $this->assertSame('Order Snapshot', DB::table('customer_orders')->where('order_reference', $firstOrder)->value('customer_name'));

        $this->from(route('customer.profile'))
            ->put(route('customer.profile.update'), [
                'name' => 'Attempted Claim',
                'phone' => '+94774444444',
            ])
            ->assertRedirect(route('customer.profile'))
            ->assertSessionHasErrors('phone');
        $this->assertSame('Existing Walk-in', DB::table('customer_profiles')->where('customer_profile_id', $walkInProfileId)->value('name'));
        $this->assertSame('+94771111111', DB::table('customer_profiles')->where('customer_profile_id', $firstProfileId)->value('normalized_phone'));
    }

    public function test_customer_role_cannot_enter_staff_surfaces_and_guest_login_keeps_cart(): void
    {
        $this->createSchema();
        [$customer] = $this->createCustomer('customer@example.test', 'Customer', '0773333333');
        $owner = User::query()->findOrFail($this->createUser('BUSINESS_OWNER', 'owner@example.test'));

        $this->withSession(['customer_cart' => [23 => 1]])
            ->post(route('customer.login.store'), [
                'email' => 'customer@example.test',
                'password' => 'customer-password-123',
            ])
            ->assertRedirect(route('catalog.checkout'))
            ->assertSessionHas('customer_cart', [23 => 1]);
        $this->assertAuthenticatedAs($customer);

        $this->get(route('dine-in.bookings'))->assertForbidden();
        $this->post(route('customer.logout'))->assertRedirect(route('storefront.home'));
        $this->assertGuest();

        $this->actingAs($owner)
            ->get(route('customer.profile'))
            ->assertForbidden();
    }

    public function test_checkout_rechecks_the_customer_assignment(): void
    {
        $this->createSchema();
        [$customer] = $this->createCustomer('assignment@example.test', 'Assigned Customer', '+94771234567');
        $this->actingAs($customer);
        $customer->forceFill(['outlet_id' => 1]);

        $this->get(route('catalog.checkout'))->assertForbidden();
        $this->post(route('catalog.checkout.store'))->assertForbidden();
        $this->assertDatabaseCount('customer_orders', 0);
    }

    public function test_revoked_customer_session_can_sign_out_but_cannot_access_account_pages(): void
    {
        $this->createSchema();
        [$customer] = $this->createCustomer('revoked@example.test', 'Revoked Customer', '+94771234567');
        $this->actingAs($customer);
        $customer->forceFill(['is_active' => false])->save();

        $this->get(route('customer.profile'))->assertForbidden();
        $this->get(route('customer.orders'))->assertForbidden();
        $this->post(route('customer.logout'))->assertRedirect(route('storefront.home'));
        $this->assertGuest();
    }

    public function test_local_and_international_mobile_forms_normalize_to_the_same_value(): void
    {
        $this->assertSame('+94771234567', SriLankanMobilePhone::normalize('0771234567'));
        $this->assertSame('+94771234567', SriLankanMobilePhone::normalize('+94771234567'));
        $this->assertSame('+94771234567', SriLankanMobilePhone::normalize('94 77 123 4567'));
        $this->assertNull(SriLankanMobilePhone::normalize('071234567'));
        $this->assertNull(SriLankanMobilePhone::normalize('+947712345678'));
    }

    public function test_non_customer_session_sees_account_switch_page_and_can_sign_out_to_customer_login(): void
    {
        $this->createSchema();

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Good to')
            ->assertSee(route('login.store'), false);

        $staff = User::query()->forceCreate([
            'email' => 'counter.staff@bakery.test',
            'password_hash' => Hash::make('secret1234'),
            'role' => 'OUTLET_STAFF',
            'outlet_id' => 1,
            'is_active' => true,
        ]);

        $this->actingAs($staff)
            ->get(route('customer.profile'))
            ->assertForbidden();

        $this->actingAs($staff)
            ->post(route('staff.logout'), ['redirect_to' => 'customer.login'])
            ->assertRedirect(route('customer.login'));

        $this->assertGuest();

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Good to')
            ->assertSee(route('login.store'), false);
    }

    public function test_owner_customer_directory_filters_pages_and_excludes_other_roles(): void
    {
        $this->createCustomerHistorySchema();
        [$customer, $profile] = $this->createCustomer('online@example.test', 'Online Customer', '0771234567');
        $walkIn = $this->createProfile('Walk-in profile', '0775555555');
        $details = route('owner.customers.show', $profile);
        $this->get(route('owner.customers'))->assertRedirect(route('login'));
        foreach ([$customer, (new User)->forceFill(['role' => 'OUTLET_STAFF', 'is_active' => true]),
            (new User)->forceFill(['role' => 'SUPPLIER', 'is_active' => true])] as $actor) {
            $this->actingAs($actor)->get(route('owner.customers'))->assertForbidden();
            $this->get($details)->assertForbidden();
            $this->patch(route('owner.customers.update', $profile))->assertForbidden();
            $this->patch(route('owner.customers.status', $profile))->assertForbidden();
        }

        for ($i = 0; $i < 21; $i++) {
            $this->createProfile(sprintf('Sample %02d', $i), sprintf('077800%04d', $i));
        }
        $this->actingAs(User::findOrFail($this->createUser('BUSINESS_OWNER', 'owner@example.test')));
        $this->get(route('owner.customers', ['q' => '077 123 4567', 'type' => 'online', 'status' => 'active']))
            ->assertOk()->assertSee('Online Customer')->assertDontSee('Walk-in profile')->assertSee($details, false);
        $filters = ['q' => 'sample', 'type' => 'walk-in'];
        $response = $this->get(route('owner.customers', $filters))->assertOk()->assertDontSee('Sample 20');
        $this->assertSame(21, $response->viewData('customers')->total());
        $this->get($response->viewData('customers')->nextPageUrl())->assertOk()->assertSee('Sample 20')->assertDontSee('Online Customer');
        $this->get(route('owner.customers.show', $walkIn))->assertOk()->assertSee('Walk-in-only profile')->assertDontSee('Deactivate login');
        $this->patch(route('owner.customers.status', $walkIn), ['is_active' => false])->assertNotFound();
    }

    public function test_owner_can_update_profiles_and_revoke_an_existing_customer_session(): void
    {
        $this->createCustomerHistorySchema();
        [$customer, $profile] = $this->createCustomer('online@example.test', 'Online Customer', '0771234567');
        $this->createProfile('Other customer', '0775555555');
        $reference = $this->createOrder($profile, 'ORD-snapshot', '+94771234567');
        $owner = User::findOrFail($this->createUser('BUSINESS_OWNER', 'owner@example.test'));
        $statusUrl = route('owner.customers.status', $profile);
        $updateUrl = route('owner.customers.update', $profile);

        $sessionKey = auth()->guard()->getName();
        $this->withSession([$sessionKey => $customer->getKey()])->get(route('customer.profile'))->assertOk();
        $this->actingAs($owner)->patch($updateUrl, ['name' => 'Edited customer', 'phone' => '077 555 5555'])
            ->assertSessionHasErrors('phone');
        $this->patch($updateUrl, ['name' => 'Edited customer', 'phone' => '077 765 4321', 'user_id' => $owner->getKey()])->assertRedirect();
        $this->assertDatabaseHas('customer_profiles', [
            'customer_profile_id' => $profile, 'name' => 'Edited customer', 'normalized_phone' => '+94777654321',
            'user_id' => $customer->getKey(),
        ]);
        $this->assertDatabaseHas('customer_orders', [
            'order_reference' => $reference, 'customer_name' => 'Order Snapshot', 'customer_phone' => '+94771234567',
        ]);

        $this->patch($statusUrl, ['is_active' => false])->assertRedirect();
        $this->get(route('owner.customers', ['status' => 'inactive']))->assertOk()->assertSee('Edited customer')->assertDontSee('Other customer');
        app('auth')->forgetGuards();
        $this->get(route('customer.profile'))->assertForbidden();
        $this->get(route('customer.orders'))->assertForbidden();
        $this->get(route('catalog.checkout'))->assertForbidden();
        $this->actingAs($owner)->patch($statusUrl, ['is_active' => true])->assertRedirect();
        app('auth')->forgetGuards();
        $this->get(route('customer.profile'))->assertOk()->assertSee('Edited customer');
    }

    public function test_purchase_history_counts_linked_pos_fulfillment_only_once(): void
    {
        $this->createCustomerHistorySchema();
        $profile = $this->createProfile('History customer', '0771234567');
        foreach (['ORD-pos', 'ORD-direct', 'ORD-cancelled'] as $reference) {
            $this->createOrder($profile, $reference, '+94771234567');
            $order = DB::table('customer_orders')->where('order_reference', $reference);
            $id = $order->value('order_id');
            $order->update(['status' => $reference === 'ORD-cancelled' ? 'CANCELLED' : 'FULFILLED']);
            DB::table('customer_order_lines')->insert([
                'order_line_id' => $id, 'order_id' => $id, 'variant_id' => 1, 'quantity_ordered' => 2, 'selling_unit_price' => 60,
            ]);
        }
        DB::table('stock_reservations')->insert([
            'order_line_id' => 2, 'status' => 'FULFILLED', 'closed_at' => '2026-12-08 09:00:00',
        ]);
        DB::table('dine_in_bookings')->insert(['booking_id' => 1, 'party_name' => 'Visit snapshot', 'status' => 'COMPLETED']);
        foreach ([[1, 1, null, '2026-12-09 09:00:00', 105], [2, null, null, '2026-12-07 09:00:00', 55],
            [3, null, 1, '2026-12-06 09:00:00', 65]] as [$id, $order, $booking, $date, $price]) {
            DB::table('pos_sales')->insert([
                'sale_id' => $id, 'outlet_id' => 1, 'order_id' => $order, 'dine_in_booking_id' => $booking,
                'customer_profile_id' => $profile, 'sold_at' => $date,
            ]);
            DB::table('pos_sale_lines')->insert(['sale_id' => $id, 'quantity_sold' => 1, 'actual_unit_price' => $price]);
        }
        $this->actingAs(User::findOrFail($this->createUser('BUSINESS_OWNER', 'owner@example.test')));
        $row = $this->get(route('owner.customers'))->assertOk()->viewData('customers')->items()[0];
        $this->assertSame(4, (int) $row->purchase_count);
        $this->assertSame('2026-12-09 09:00:00', $row->last_purchase_at);
        $this->get(route('owner.customers.show', $profile))->assertOk()->assertSee('Cancelled')
            ->assertSee('Rs. 105.00')->assertSee('Rs. 120.00')->assertSee('Rs. 55.00')->assertSee('Rs. 65.00')
            ->assertSee('Dine-in')->assertSee('Takeaway')->assertSee('Dec 8, 2026')->assertDontSee('SALE-00001');
        $this->patch(route('owner.customers.update', $profile), ['name' => 'Updated customer', 'phone' => '0777654321'])
            ->assertRedirect();
        $this->assertDatabaseHas('pos_sales', ['sale_id' => 3, 'customer_profile_id' => $profile, 'dine_in_booking_id' => 1]);
        $this->assertDatabaseHas('pos_sale_lines', ['sale_id' => 3, 'quantity_sold' => 1, 'actual_unit_price' => 65]);
        $this->assertDatabaseHas('dine_in_bookings', ['booking_id' => 1, 'party_name' => 'Visit snapshot']);
    }

    private function createCustomerHistorySchema(): void
    {
        $this->createSchema();
        Schema::table('dine_in_bookings', fn (Blueprint $table) => $table->string('status')->nullable());
        Schema::create('stock_reservations', function (Blueprint $table): void {
            $table->unsignedBigInteger('order_line_id');
            $table->string('status');
            $table->dateTime('closed_at')->nullable();
        });
        Schema::create('outlets', function (Blueprint $table): void {
            $table->id('outlet_id');
            $table->string('outlet_name');
        });
        Schema::create('pos_sales', function (Blueprint $table): void {
            $table->id('sale_id');
            $table->unsignedBigInteger('outlet_id');
            $table->unsignedBigInteger('order_id')->nullable();
            $table->dateTime('sold_at');
        });
        Schema::create('pos_sale_lines', function (Blueprint $table): void {
            $table->unsignedBigInteger('sale_id');
            $table->unsignedInteger('quantity_sold');
            $table->decimal('actual_unit_price', 12, 2);
        });
        (require database_path('migrations/2026_12_09_000000_add_walk_in_links_to_pos_sales.php'))->up();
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

        Schema::create('customer_orders', function (Blueprint $table): void {
            $table->bigIncrements('order_id');
            $table->string('order_reference', 64)->unique();
            $table->string('customer_name', 150);
            $table->string('customer_phone', 32);
            $table->string('status', 32);
            $table->dateTime('submitted_at', 6);
        });

        Schema::create('dine_in_bookings', function (Blueprint $table): void {
            $table->bigIncrements('booking_id');
            $table->string('party_name', 150);
        });

        Schema::create('products', function (Blueprint $table): void {
            $table->bigIncrements('product_id');
            $table->string('name', 150);
        });
        Schema::create('product_variants', function (Blueprint $table): void {
            $table->bigIncrements('variant_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('weight_grams', 10, 3);
        });
        Schema::create('customer_order_lines', function (Blueprint $table): void {
            $table->bigIncrements('order_line_id');
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('variant_id');
            $table->unsignedInteger('quantity_ordered');
            $table->decimal('selling_unit_price', 12, 2);
        });

        $migration = require base_path('database/migrations/2026_12_08_000000_add_customer_profiles_and_links.php');
        $migration->up();
    }

    private function createProfile(string $name, string $phone, ?int $userId = null): int
    {
        $normalizedPhone = SriLankanMobilePhone::normalize($phone);
        $this->assertNotNull($normalizedPhone);

        return DB::table('customer_profiles')->insertGetId([
            'name' => $name,
            'phone' => $normalizedPhone,
            'normalized_phone' => $normalizedPhone,
            'user_id' => $userId,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'customer_profile_id');
    }

    private function createCustomer(string $email, string $name, string $phone): array
    {
        $userId = $this->createUser('CUSTOMER', $email);
        $profileId = $this->createProfile($name, $phone, $userId);

        return [User::query()->findOrFail($userId), $profileId];
    }

    private function createUser(string $role, string $email): int
    {
        return DB::table('users')->insertGetId([
            'email' => $email,
            'password_hash' => Hash::make('customer-password-123'),
            'role' => $role,
            'supplier_id' => null,
            'outlet_id' => null,
            'is_active' => true,
        ], 'user_id');
    }

    private function createOrder(?int $profileId, string $reference, string $phone): string
    {
        DB::table('customer_orders')->insert([
            'order_reference' => $reference,
            'customer_profile_id' => $profileId,
            'customer_name' => 'Order Snapshot',
            'customer_phone' => $phone,
            'status' => 'SUBMITTED',
            'submitted_at' => now(),
        ]);

        return $reference;
    }
}
