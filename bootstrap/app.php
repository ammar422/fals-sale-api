<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })
    ->withSchedule(function ($schedule): void {
        // Run every minute to expire holds
        $schedule->command('holds:expire')->everyMinute();

        // Warm cache every 5 seconds during flash sale
        $schedule->command('cache:warm-product-stock')->everyFiveSeconds();

        // Clean up old data
        // $schedule->command('model:prune')->daily();
    })
    ->create();
