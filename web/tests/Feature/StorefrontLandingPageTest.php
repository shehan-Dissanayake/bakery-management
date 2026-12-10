<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class StorefrontLandingPageTest extends TestCase
{
    public function test_showcase_uses_distinct_products_from_the_current_menu(): void
    {
        $this->createCatalogSchema();
        $plain = $this->createProduct('Plain Bun');
        $potato = $this->createProduct('Potato Bun');

        $this->addPrice($this->createVariant($plain, '60.000'), '60.00', now()->subDay());
        $this->addPrice($this->createVariant($plain, '100.000'), '80.00', now()->subDay());
        $this->addPrice($this->createVariant($potato, '120.000'), '120.00', now()->subDay());

        $this->get(route('storefront.home'))
            ->assertOk()
            ->assertViewHas('featuredProducts', fn ($products) => $products->pluck('name')->all() === ['Plain Bun', 'Potato Bun'])
            ->assertSee('data-hero-slideshow', false)
            ->assertSee('Current selection')
            ->assertSee('menu-photos/potato-bun.webp');
    }

    public function test_homepage_uses_the_live_current_catalog_and_existing_storefront_routes(): void
    {
        $this->createCatalogSchema();
        $plainBunId = $this->createProduct('Plain Bun');
        $sixtyGramVariantId = $this->createVariant($plainBunId, '60.000');
        $this->addPrice($sixtyGramVariantId, '58.00', now()->subDay());
        $this->addPrice($sixtyGramVariantId, '61.25', now());

        $hundredGramVariantId = $this->createVariant($plainBunId, '100.000');
        $this->addPrice($hundredGramVariantId, '95.00', now()->subDay());
        $this->addPrice($hundredGramVariantId, '120.00', now()->addDay());

        $inactiveProductId = $this->createProduct('Inactive Loaf', false);
        $inactiveVariantId = $this->createVariant($inactiveProductId, '200.000');
        $this->addPrice($inactiveVariantId, '400.00', now()->subDay());

        $response = $this->get(route('storefront.home'))
            ->assertOk()
            ->assertSee('Something warm')
            ->assertSee('is <em>waiting.</em>', false)
            ->assertSee('Plain Bun')
            ->assertSee('60 g')
            ->assertSee('Rs. 61.25')
            ->assertSee('100 g')
            ->assertSee('Rs. 95.00')
            ->assertDontSee('Rs. 58.00')
            ->assertDontSee('Rs. 120.00')
            ->assertDontSee('Inactive Loaf')
            ->assertSee('href="'.route('catalog.index').'"', false)
            ->assertSee('href="'.route('catalog.cart').'"', false)
            ->assertSee('href="'.route('customer.login').'"', false)
            ->assertSeeText('Powered by G SENTRY')
            ->assertSee('hello@flourroom.example')
            ->assertDontSee('href="'.route('staff.login').'"', false)
            ->assertDontSee('href="'.route('supplier.login').'"', false)
            ->assertDontSee('href="'.route('owner.login').'"', false)
            ->assertSee('id="dine-with-us"', false);

        $this->assertSame(
            [$sixtyGramVariantId, $hundredGramVariantId],
            $response->viewData('items')->pluck('variant_id')->map(fn ($id) => (int) $id)->all(),
        );
    }

    public function test_homepage_handles_an_empty_live_catalog_without_inventing_products(): void
    {
        $this->createCatalogSchema();

        $this->get(route('storefront.home'))
            ->assertOk()
            ->assertSee('The next good thing is on its way.')
            ->assertSee('Visit the menu')
            ->assertDontSee('Plain Bun')
            ->assertSee('href="'.route('catalog.index').'"', false);
    }

    public function test_shared_storefront_navigation_keeps_customer_access_and_hides_internal_logins(): void
    {
        $this->createCatalogSchema();

        $this->get(route('catalog.index'))
            ->assertOk()
            ->assertSee('href="'.route('login').'"', false)
            ->assertSee('href="'.route('catalog.index').'"', false)
            ->assertSee('href="'.route('catalog.cart').'"', false)
            ->assertDontSee('href="'.route('staff.login').'"', false)
            ->assertDontSee('href="'.route('supplier.login').'"', false)
            ->assertDontSee('href="'.route('owner.login').'"', false);
    }

    public function test_homepage_navigation_reflects_guest_customer_and_internal_sessions(): void
    {
        $this->createCatalogSchema();
        Schema::create('users', function (Blueprint $table): void {
            $table->bigIncrements('user_id');
            $table->string('email', 254)->unique();
            $table->string('password_hash', 255);
            $table->string('role');
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->unsignedBigInteger('outlet_id')->nullable();
            $table->boolean('is_active')->default(true);
        });

        $this->get(route('storefront.home'))
            ->assertOk()
            ->assertSee('Sign in')
            ->assertSee('href="'.route('login').'"', false)
            ->assertDontSee('My account')
            ->assertDontSee('My orders')
            ->assertDontSee('Return to your portal');

        $customer = \App\Models\User::query()->forceCreate([
            'email' => 'customer@bakery.test',
            'password_hash' => \Illuminate\Support\Facades\Hash::make('secret1234'),
            'role' => 'CUSTOMER',
            'is_active' => true,
        ]);

        $this->actingAs($customer)
            ->get(route('storefront.home'))
            ->assertOk()
            ->assertSee('My account')
            ->assertSee('href="'.route('customer.profile').'"', false)
            ->assertSee('My orders')
            ->assertSee('href="'.route('customer.orders').'"', false)
            ->assertSee('Sign out')
            ->assertSee('action="'.route('customer.logout').'"', false);

        $owner = \App\Models\User::query()->forceCreate([
            'email' => 'owner@bakery.test',
            'password_hash' => \Illuminate\Support\Facades\Hash::make('secret1234'),
            'role' => 'BUSINESS_OWNER',
            'is_active' => true,
        ]);

        $this->actingAs($owner)
            ->get(route('storefront.home'))
            ->assertOk()
            ->assertSee('Return to your portal')
            ->assertSee('href="'.route('owner.orders').'"', false)
            ->assertSee('Sign out')
            ->assertSee('action="'.route('owner.logout').'"', false)
            ->assertDontSee('My account');

        $staff = \App\Models\User::query()->forceCreate([
            'email' => 'staff@bakery.test',
            'password_hash' => \Illuminate\Support\Facades\Hash::make('secret1234'),
            'role' => 'OUTLET_STAFF',
            'outlet_id' => 1,
            'is_active' => true,
        ]);

        $this->actingAs($staff)
            ->get(route('storefront.home'))
            ->assertOk()
            ->assertSee('Return to your portal')
            ->assertSee('href="'.route('staff.dashboard').'"', false)
            ->assertSee('Sign out')
            ->assertSee('action="'.route('staff.logout').'"', false);

        $supplier = \App\Models\User::query()->forceCreate([
            'email' => 'supplier@bakery.test',
            'password_hash' => \Illuminate\Support\Facades\Hash::make('secret1234'),
            'role' => 'SUPPLIER',
            'supplier_id' => 1,
            'is_active' => true,
        ]);

        $this->actingAs($supplier)
            ->get(route('storefront.home'))
            ->assertOk()
            ->assertSee('Return to your portal')
            ->assertSee('href="'.route('supplier.offers').'"', false)
            ->assertSee('Sign out')
            ->assertSee('action="'.route('supplier.logout').'"', false);
    }

    private function createCatalogSchema(): void
    {
        Schema::create('products', function (Blueprint $table): void {
            $table->bigIncrements('product_id');
            $table->string('name', 150);
            $table->boolean('is_active');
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
    }

    private function createProduct(string $name, bool $isActive = true): int
    {
        return DB::table('products')->insertGetId([
            'name' => $name,
            'is_active' => $isActive,
        ], 'product_id');
    }

    private function createVariant(int $productId, string $weight): int
    {
        return DB::table('product_variants')->insertGetId([
            'product_id' => $productId,
            'weight_grams' => $weight,
        ], 'variant_id');
    }

    private function addPrice(int $variantId, string $price, $effectiveFrom): void
    {
        DB::table('retail_prices')->insert([
            'variant_id' => $variantId,
            'unit_price' => $price,
            'effective_from' => $effectiveFrom,
        ]);
    }
}
