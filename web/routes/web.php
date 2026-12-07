<?php

use App\Http\Controllers\CatalogController;
use App\Http\Controllers\CustomerCartController;
use App\Http\Controllers\OwnerCatalogController;
use App\Http\Controllers\OwnerInventoryController;
use App\Http\Controllers\OwnerPosSaleImportController;
use App\Http\Controllers\OwnerSessionController;
use App\Http\Controllers\SupplierOfferController;
use App\Http\Controllers\SupplierSessionController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/catalog', [CatalogController::class, 'index'])
    ->name('catalog.index');

Route::get('/catalog/cart', [CustomerCartController::class, 'show'])
    ->name('catalog.cart');

Route::post('/catalog/cart', [CustomerCartController::class, 'add'])
    ->name('catalog.cart.add');

Route::post('/catalog/cart/{variant_id}', [CustomerCartController::class, 'update'])
    ->name('catalog.cart.update');

Route::post('/catalog/cart/{variant_id}/remove', [CustomerCartController::class, 'remove'])
    ->name('catalog.cart.remove');

Route::post('/catalog/checkout', [CustomerCartController::class, 'checkout'])
    ->name('catalog.checkout.store');

Route::get('/owner/login', [OwnerSessionController::class, 'create'])
    ->name('login');

Route::post('/owner/login', [OwnerSessionController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('owner.login.store');

Route::get('/supplier/login', [SupplierSessionController::class, 'create'])
    ->name('supplier.login');

Route::post('/supplier/login', [SupplierSessionController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('supplier.login.store');

Route::middleware('auth')->group(function () {
    Route::get('/owner/orders', [OwnerSessionController::class, 'orders'])
        ->name('owner.orders');

    Route::get('/owner/inventory', [OwnerInventoryController::class, 'index'])
        ->name('owner.inventory');

    Route::get('/owner/replenishment', [OwnerSessionController::class, 'replenishment'])
        ->name('owner.replenishment');

    Route::post('/owner/replenishment', [OwnerSessionController::class, 'recordReplenishment'])
        ->name('owner.replenishment.store');

    Route::post('/owner/replenishment/purchase-lines/{purchase_line_id}/receive', [OwnerSessionController::class, 'receiveReplenishmentStock'])
        ->name('owner.replenishment.receive');

    Route::get('/owner/catalog', [OwnerCatalogController::class, 'index'])
        ->name('owner.catalog');

    Route::post('/owner/catalog/products', [OwnerCatalogController::class, 'storeProduct'])
        ->name('owner.catalog.products.store');

    Route::post('/owner/catalog/variants', [OwnerCatalogController::class, 'storeVariant'])
        ->name('owner.catalog.variants.store');

    Route::post('/owner/catalog/variants/{variant_id}/price', [OwnerCatalogController::class, 'storePrice'])
        ->name('owner.catalog.variants.price.store');

    Route::get('/owner/orders/{order_reference}', [OwnerSessionController::class, 'orderDetails'])
        ->name('owner.orders.show');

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

    Route::post('/owner/logout', [OwnerSessionController::class, 'destroy'])
        ->name('owner.logout');

    Route::get('/supplier/offers', [SupplierOfferController::class, 'index'])
        ->name('supplier.offers');

    Route::post('/supplier/offers', [SupplierOfferController::class, 'store'])
        ->name('supplier.offers.store');

    Route::post('/supplier/logout', [SupplierSessionController::class, 'destroy'])
        ->name('supplier.logout');
});

if (app()->environment('local', 'testing')) {
    Route::middleware('auth')->group(function () {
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
