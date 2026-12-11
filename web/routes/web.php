<?php

use App\Http\Controllers\CatalogController;
use App\Http\Controllers\CustomerAccountController;
use App\Http\Controllers\CustomerCartController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\DineInBookingController;
use App\Http\Controllers\OutletStaffController;
use App\Http\Controllers\OutletStaffSessionController;
use App\Http\Controllers\OwnerCatalogController;
use App\Http\Controllers\OwnerDiningTableController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\OwnerOutletController;
use App\Http\Controllers\OwnerPosSaleImportController;
use App\Http\Controllers\OwnerSessionController;
use App\Http\Controllers\OwnerUserManagementController;
use App\Http\Controllers\OwnerCustomerController;
use App\Http\Controllers\StockAdjustmentController;
use App\Http\Controllers\StorefrontHomeController;
use App\Http\Controllers\SupplierOfferController;
use App\Http\Controllers\SupplierSessionController;
use App\Http\Controllers\WalkInCheckoutController;
use Illuminate\Support\Facades\Route;

Route::get('/', [StorefrontHomeController::class, 'index'])
    ->name('storefront.home');

Route::get('/catalog', [CatalogController::class, 'index'])
    ->name('catalog.index');

Route::get('/catalog/cart', [CustomerCartController::class, 'show'])
    ->name('catalog.cart');

Route::get('/catalog/checkout', [CustomerCartController::class, 'showCheckout'])
    ->name('catalog.checkout');

Route::get('/customer/register', [CustomerAccountController::class, 'showRegistration'])
    ->name('customer.register');

Route::post('/customer/register', [CustomerAccountController::class, 'register'])
    ->middleware('throttle:5,1')
    ->name('customer.register.store');

Route::get('/login', [LoginController::class, 'show'])
    ->name('login');

Route::post('/login', [LoginController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('login.store');

Route::get('/customer/login', fn () => redirect()->route('login'))
    ->name('customer.login');

Route::post('/customer/login', [CustomerAccountController::class, 'login'])
    ->middleware('throttle:5,1')
    ->name('customer.login.store');

Route::get('/catalog/order-confirmation', [CustomerCartController::class, 'confirmation'])
    ->name('catalog.confirmation');

Route::post('/catalog/cart', [CustomerCartController::class, 'add'])
    ->name('catalog.cart.add');

Route::post('/catalog/cart/{variant_id}', [CustomerCartController::class, 'update'])
    ->name('catalog.cart.update');

Route::post('/catalog/cart/{variant_id}/remove', [CustomerCartController::class, 'remove'])
    ->name('catalog.cart.remove');

Route::post('/catalog/checkout', [CustomerCartController::class, 'checkout'])
    ->name('catalog.checkout.store');

Route::middleware(['auth', 'account.access:CUSTOMER'])->group(function () {
    Route::get('/customer/profile', [CustomerAccountController::class, 'profile'])
        ->name('customer.profile');

    Route::put('/customer/profile', [CustomerAccountController::class, 'updateProfile'])
        ->name('customer.profile.update');

    Route::get('/customer/orders', [CustomerAccountController::class, 'orders'])
        ->name('customer.orders');
});

Route::post('/customer/logout', [CustomerAccountController::class, 'logout'])
    ->middleware('auth')
    ->name('customer.logout');

Route::get('/owner/login', fn () => redirect()->route('login'))
    ->name('owner.login');

Route::post('/owner/login', [OwnerSessionController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('owner.login.store');

Route::get('/supplier/login', fn () => redirect()->route('login'))
    ->name('supplier.login');

Route::post('/supplier/login', [SupplierSessionController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('supplier.login.store');

Route::get('/staff/login', fn () => redirect()->route('login'))
    ->name('staff.login');

Route::post('/staff/login', [OutletStaffSessionController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('staff.login.store');

Route::middleware(['auth', 'account.access:BUSINESS_OWNER'])->group(function () {
    Route::get('/owner/orders', [OwnerSessionController::class, 'orders'])
        ->name('owner.orders');

    Route::get('/owner/users', [OwnerUserManagementController::class, 'index'])
        ->name('owner.users');

    Route::get('/owner/packaging', [\App\Http\Controllers\OwnerPackagingController::class, 'index'])->name('owner.packaging');
    Route::get('/owner/delivery', [\App\Http\Controllers\OwnerDeliveryController::class, 'index'])->name('owner.delivery');
    Route::post('/owner/delivery', [\App\Http\Controllers\OwnerDeliveryController::class, 'save'])->name('owner.delivery.store');
    Route::patch('/owner/delivery/{method}', [\App\Http\Controllers\OwnerDeliveryController::class, 'save'])
        ->whereNumber('method')->name('owner.delivery.update');
    Route::post('/owner/packaging', [\App\Http\Controllers\OwnerPackagingController::class, 'save'])->name('owner.packaging.store');
    Route::patch('/owner/packaging/{packaging}', [\App\Http\Controllers\OwnerPackagingController::class, 'save'])
        ->whereNumber('packaging')->name('owner.packaging.update');

    Route::get('/owner/customers', [OwnerCustomerController::class, 'index'])->name('owner.customers');
    Route::get('/owner/customers/{customer}', [OwnerCustomerController::class, 'show'])
        ->whereNumber('customer')->name('owner.customers.show');
    Route::patch('/owner/customers/{customer}', [OwnerCustomerController::class, 'update'])
        ->whereNumber('customer')->name('owner.customers.update');
    Route::patch('/owner/customers/{customer}/status', [OwnerCustomerController::class, 'updateStatus'])
        ->whereNumber('customer')->name('owner.customers.status');

    Route::post('/owner/users', [OwnerUserManagementController::class, 'store'])
        ->name('owner.users.store');

    Route::post('/owner/users/{user_id}/status', [OwnerUserManagementController::class, 'updateStatus'])
        ->whereNumber('user_id')
        ->name('owner.users.status');

    Route::get('/owner/inventory', [InventoryController::class, 'index'])
        ->name('owner.inventory');
    Route::get('/owner/inventory/outlets/{outlet}/variants/{variant}/batches', [InventoryController::class, 'batches'])
        ->whereNumber(['outlet', 'variant'])->name('owner.inventory.batches');

    Route::get('/owner/outlets', [OwnerOutletController::class, 'index'])->name('owner.outlets');
    Route::post('/owner/outlets', [OwnerOutletController::class, 'store'])->name('owner.outlets.store');
    Route::get('/owner/outlets/{outlet}', [OwnerOutletController::class, 'show'])
        ->whereNumber('outlet')->name('owner.outlets.show');
    Route::patch('/owner/outlets/{outlet}', [OwnerOutletController::class, 'update'])
        ->whereNumber('outlet')->name('owner.outlets.update');
    Route::patch('/owner/outlets/{outlet}/status', [OwnerOutletController::class, 'updateStatus'])
        ->whereNumber('outlet')->name('owner.outlets.status');
    Route::delete('/owner/outlets/{outlet}', [OwnerOutletController::class, 'destroy'])
        ->whereNumber('outlet')->name('owner.outlets.destroy');

    Route::get('/owner/replenishment', [OwnerSessionController::class, 'replenishment'])
        ->name('owner.replenishment');

    Route::post('/owner/replenishment', [OwnerSessionController::class, 'recordReplenishment'])
        ->name('owner.replenishment.store');

    Route::post('/owner/replenishment/purchase-lines/{purchase_line_id}/receive', [OwnerSessionController::class, 'receiveReplenishmentStock'])
        ->name('owner.replenishment.receive');

    Route::get('/owner/price-history', \App\Http\Controllers\OwnerPriceHistoryController::class)->name('owner.price-history');

    Route::get('/owner/catalog', [OwnerCatalogController::class, 'index'])
        ->name('owner.catalog');

    Route::post('/owner/catalog/products', [OwnerCatalogController::class, 'storeProduct'])
        ->name('owner.catalog.products.store');

    Route::patch('/owner/catalog/products/{product}/menu', [OwnerCatalogController::class, 'updateMenuVisibility'])
        ->whereNumber('product')
        ->name('owner.catalog.products.menu');

    Route::delete('/owner/catalog/products/{product}', [OwnerCatalogController::class, 'destroyProduct'])
        ->whereNumber('product')
        ->name('owner.catalog.products.destroy');

    Route::post('/owner/catalog/variants', [OwnerCatalogController::class, 'storeVariant'])
        ->name('owner.catalog.variants.store');

    Route::post('/owner/catalog/variants/{variant_id}/price', [OwnerCatalogController::class, 'storePrice'])
        ->name('owner.catalog.variants.price.store');

    Route::get('/owner/dining-tables', [OwnerDiningTableController::class, 'index'])
        ->name('owner.dining-tables');

    Route::post('/owner/dining-tables', [OwnerDiningTableController::class, 'store'])
        ->name('owner.dining-tables.store');

    Route::post('/owner/dining-tables/{dining_table_id}/active', [OwnerDiningTableController::class, 'updateStatus'])
        ->name('owner.dining-tables.active');

    Route::patch('/owner/dining-tables/{dining_table_id}/capacity', [OwnerDiningTableController::class, 'updateCapacity'])
        ->whereNumber('dining_table_id')
        ->name('owner.dining-tables.capacity');

    Route::get('/owner/orders/{order_reference}', [OwnerSessionController::class, 'orderDetails'])
        ->name('owner.orders.show');

    Route::prefix('/owner/orders/{reference}/allocations')->name('owner.allocations.')->controller(\App\Http\Controllers\SupplierAllocationController::class)->group(function (): void {
        Route::get('/', 'show')->name('show');
        Route::post('/schedule', 'schedule')->name('schedule');
        Route::post('/confirm', 'confirm')->name('confirm');
        Route::post('/lines/{lineId}', 'save')->whereNumber('lineId')->name('save');
        Route::delete('/{allocationId}', 'remove')->whereNumber('allocationId')->name('remove');
        Route::post('/{allocationId}/replace', 'replace')->whereNumber('allocationId')->name('replace');
        Route::post('/{allocationId}/receive', 'receive')->whereNumber('allocationId')->name('receive');
    });

    Route::post('/owner/orders/{order_reference}/lines/{order_line_id}/purchase', [OwnerSessionController::class, 'recordPurchase'])
        ->name('owner.orders.purchase.store');

    Route::post('/owner/orders/{order_reference}/purchase-lines/{purchase_line_id}/receive', [OwnerSessionController::class, 'receivePurchaseStock'])
        ->name('owner.orders.purchase-lines.receive');

    Route::post('/owner/orders/{order_reference}/confirm', [OwnerSessionController::class, 'confirmOrder'])
        ->name('owner.orders.confirm');

    Route::post('/owner/orders/{order_reference}/fulfill', [OwnerSessionController::class, 'fulfillOrder'])
        ->name('owner.orders.fulfill');

    Route::post('/owner/orders/{order_reference}/cancel', [OwnerSessionController::class, 'cancelOrder'])
        ->name('owner.orders.cancel');

});

Route::post('/owner/logout', [OwnerSessionController::class, 'destroy'])
    ->middleware('auth')
    ->name('owner.logout');

Route::middleware(['auth', 'account.access:BUSINESS_OWNER,OUTLET_STAFF'])->group(function () {
    Route::get('/walk-in/checkout', [WalkInCheckoutController::class, 'create'])
        ->name('walk-in.checkout');

    Route::post('/walk-in/checkout/customer-lookup', [WalkInCheckoutController::class, 'lookupCustomer'])
        ->middleware('throttle:30,1')
        ->name('walk-in.checkout.lookup');
    Route::post('/walk-in/checkout/customer', [WalkInCheckoutController::class, 'selectCustomer'])
        ->middleware('throttle:30,1')->name('walk-in.checkout.customer');

    Route::post('/walk-in/checkout/review', [WalkInCheckoutController::class, 'review'])
        ->name('walk-in.checkout.review.store');

    Route::get('/walk-in/checkout/review/{token}', [WalkInCheckoutController::class, 'showReview'])
        ->whereUuid('token')
        ->name('walk-in.checkout.review');

    Route::post('/walk-in/checkout/review/{token}/record', [WalkInCheckoutController::class, 'complete'])
        ->whereUuid('token')
        ->name('walk-in.checkout.complete');

    Route::post('/walk-in/checkout/waiting-list', [WalkInCheckoutController::class, 'storeWaitingList'])
        ->name('walk-in.checkout.waitlist');
    Route::post('/walk-in/checkout/seat', [WalkInCheckoutController::class, 'seat'])
        ->name('walk-in.checkout.seat');

    Route::get('/walk-in/sales/{sale_id}', [WalkInCheckoutController::class, 'showSale'])
        ->whereNumber('sale_id')
        ->name('walk-in.sales.show');

    Route::get('/dine-in/bookings', [DineInBookingController::class, 'index'])
        ->name('dine-in.bookings');

    Route::post('/dine-in/bookings', [DineInBookingController::class, 'store'])
        ->name('dine-in.bookings.store');

    Route::post('/dine-in/bookings/customer-lookup', [DineInBookingController::class, 'lookupCustomer'])
        ->middleware('throttle:30,1')
        ->name('dine-in.bookings.customer-lookup');

    Route::post('/dine-in/bookings/{booking_id}/seat', [DineInBookingController::class, 'seatWaiting'])
        ->name('dine-in.bookings.seat');

    Route::post('/dine-in/bookings/{booking_id}/cancel', [DineInBookingController::class, 'cancelWaiting'])
        ->name('dine-in.bookings.cancel');

    Route::post('/dine-in/bookings/{booking_id}/complete', [DineInBookingController::class, 'completeVisit'])
        ->name('dine-in.bookings.complete');
});

Route::middleware(['auth', 'account.access:SUPPLIER'])->group(function () {
    Route::get('/supplier/offers', [SupplierOfferController::class, 'index'])
        ->name('supplier.offers');

    Route::get('/supplier/assignments', [\App\Http\Controllers\SupplierAllocationController::class, 'supplier'])->name('supplier.assignments');
    Route::post('/supplier/assignments/{allocationId}/start', [\App\Http\Controllers\SupplierAllocationController::class, 'start'])->whereNumber('allocationId')->name('supplier.assignments.start');

    Route::get('/supplier/purchases', [SupplierOfferController::class, 'purchases'])
        ->name('supplier.purchases');

    Route::post('/supplier/offers', [SupplierOfferController::class, 'store'])
        ->name('supplier.offers.store');

});

Route::post('/supplier/logout', [SupplierSessionController::class, 'destroy'])
    ->middleware('auth')
    ->name('supplier.logout');

Route::middleware(['auth', 'account.access:OUTLET_STAFF'])->group(function () {
    Route::get('/staff/dashboard', [OutletStaffController::class, 'dashboard'])
        ->name('staff.dashboard');

    Route::get('/staff/inventory', [InventoryController::class, 'index'])
        ->name('staff.inventory');
    Route::get('/staff/inventory/outlets/{outlet}/variants/{variant}/batches', [InventoryController::class, 'batches'])
        ->whereNumber(['outlet', 'variant'])->name('staff.inventory.batches');

    Route::get('/staff/orders', [OwnerSessionController::class, 'orders'])->name('staff.orders');
    Route::get('/staff/orders/{order_reference}', [OwnerSessionController::class, 'orderDetails'])->name('staff.orders.show');
    Route::get('/staff/catalog', [OwnerCatalogController::class, 'index'])->name('staff.catalog');
    Route::get('/staff/dining-tables', [OwnerDiningTableController::class, 'index'])->name('staff.dining-tables');

});

Route::post('/staff/logout', [OutletStaffSessionController::class, 'destroy'])
    ->middleware('auth')
    ->name('staff.logout');

if (app()->environment('local', 'testing')) {
    Route::middleware(['auth', 'account.access:BUSINESS_OWNER'])->group(function () {
        Route::get('/owner/pos-sales/import', [OwnerPosSaleImportController::class, 'create'])
            ->name('owner.pos-sales-import.create');

        Route::post('/owner/pos-sales/import', [OwnerPosSaleImportController::class, 'store'])
            ->name('owner.pos-sales-import.store');
    });
}

if (app()->environment('local')) {
    Route::get('/preview/orders', function () {
        $orders = [
            ['reference' => 'ORD-001', 'item' => 'Plain Bun, 60 g', 'quantity' => 3, 'status' => 'Submitted'],
            ['reference' => 'ORD-002', 'item' => 'Chocolate Bun, 100 g', 'quantity' => 2, 'status' => 'Sourcing'],
            ['reference' => 'ORD-003', 'item' => 'Plain Bun, 100 g', 'quantity' => 5, 'status' => 'Fulfilled'],
        ];

        return view('owner.orders-preview', ['orders' => $orders]);
    });
}

Route::middleware('auth')->group(function () {
    Route::get('/inventory/batches/{batch}/adjust', [StockAdjustmentController::class, 'show'])
        ->whereNumber('batch')
        ->name('inventory.adjustment.show');
    Route::post('/inventory/batches/{batch}/adjust', [StockAdjustmentController::class, 'store'])
        ->whereNumber('batch')
        ->name('inventory.adjustment.store');
});
