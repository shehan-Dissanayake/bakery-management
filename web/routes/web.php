<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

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