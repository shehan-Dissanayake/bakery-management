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
            ->assertOk()
            ->assertSee('Welcome back');

        [$customer] = $this->createCustomer('customer@example.test', 'Customer', '0773333333');
        $this->actingAs($customer)
            ->get(route('customer.profile'))
            ->assertOk()
            ->assertSeeText('Your profile.')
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

        $this->actingAs($firstUser)
            ->get(route('customer.orders'))
            ->assertOk()
            ->assertSee($firstOrder)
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

        $this->get(route('customer.login'))
            ->assertOk()
            ->assertSee('Good to')
            ->assertSee(route('customer.login.store'), false);

        $staff = User::query()->forceCreate([
            'email' => 'counter.staff@bakery.test',
            'password_hash' => Hash::make('secret1234'),
            'role' => 'OUTLET_STAFF',
            'outlet_id' => 1,
            'is_active' => true,
        ]);

        $this->actingAs($staff)
            ->get(route('customer.login'))
            ->assertOk()
            ->assertSee('Return to your portal')
            ->assertSee(route('staff.dashboard'), false)
            ->assertSee('Sign out and continue to customer login')
            ->assertSee(route('staff.logout'), false);

        $this->actingAs($staff)
            ->get(route('customer.profile'))
            ->assertForbidden();

        $this->actingAs($staff)
            ->post(route('staff.logout'), ['redirect_to' => 'customer.login'])
            ->assertRedirect(route('customer.login'));

        $this->assertGuest();

        $this->get(route('customer.login'))
            ->assertOk()
            ->assertSee('Good to')
            ->assertSee(route('customer.login.store'), false);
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
