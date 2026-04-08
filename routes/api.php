<?php

use Illuminate\Support\Facades\Route;
use Zatiq\Courier\Http\Controllers\HealthCheckController;
use Zatiq\Courier\Http\Controllers\WebhookController;

/*
|--------------------------------------------------------------------------
| Courier Webhook Routes
|--------------------------------------------------------------------------
|
| These routes handle webhook callbacks from courier providers.
|
| SECURITY NOTES:
| - Webhooks are exempt from CSRF verification (stateless external APIs)
| - Rate limited to prevent abuse (60 requests per minute per IP)
| - Signature verification middleware for authentication
| - Provider whitelist validation to prevent injection attacks
|
| To exempt these routes from CSRF verification, add them to
| $except array in app/Http/Middleware/VerifyCsrfToken.php
|
*/

Route::prefix('api/webhooks/courier')
    ->middleware(['throttle:webhooks', 'courier.webhook.provider'])
    ->group(function () {
        Route::post('/{provider}', [WebhookController::class, 'handle'])
            ->name('webhooks.courier');
    });

/*
|--------------------------------------------------------------------------
| Health Check Routes
|--------------------------------------------------------------------------
|
| These routes provide health monitoring endpoints for the courier system.
| Used by load balancers, monitoring systems, and orchestration tools.
|
*/

Route::prefix('api/health/courier')
    ->group(function () {
        Route::get('/', [HealthCheckController::class, 'index'])
            ->name('health.courier');

        Route::get('/detailed', [HealthCheckController::class, 'detailed'])
            ->name('health.courier.detailed');

        Route::get('/couriers', [HealthCheckController::class, 'couriers'])
            ->name('health.courier.couriers');

        Route::get('/ping', [HealthCheckController::class, 'ping'])
            ->name('health.courier.ping');
    });
