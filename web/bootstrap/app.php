<?php

use App\Http\Middleware\EnsureAccountAccess;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'account.access' => EnsureAccountAccess::class,
        ]);

        $middleware->redirectGuestsTo(function (Request $request): string {
            if ($request->is('customer/*')) {
                return route('customer.login');
            }

            return $request->is('supplier/*')
                ? route('supplier.login')
                : route('login');
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
