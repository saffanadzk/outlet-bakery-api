<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CashierController;
use App\Http\Controllers\Api\V1\CatalogController;
use App\Http\Controllers\Api\V1\CustomerOrderController;
use App\Http\Controllers\Api\V1\MidtransController;
use App\Http\Controllers\Api\V1\OwnerController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', fn () => response()->json(['ok' => true, 'service' => 'outlet-bakery-api']));

    // Auth
    Route::post('/auth/register', [AuthController::class, 'register']);
    Route::post('/auth/login', [AuthController::class, 'login']);
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);
    });

    // Katalog publik (dan staf bisa meminta include_unpublished=1 dengan token)
    Route::get('/categories', [CatalogController::class, 'categories']);
    Route::get('/products', [CatalogController::class, 'index']);
    Route::get('/products/{id}', [CatalogController::class, 'show']);

    // Pemesanan pelanggan (authenticated customer atau guest dengan tracking kode order)
    Route::post('/orders', [CustomerOrderController::class, 'store']);
    Route::post('/orders/track', [CustomerOrderController::class, 'track']);
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/customer/orders', [CustomerOrderController::class, 'index']);
    });

    // Midtrans Payment & Verification
    Route::post('/payments/midtrans/create', [MidtransController::class, 'create']);
    Route::post('/payments/midtrans/verify', [MidtransController::class, 'verify']);
    Route::post('/webhooks/midtrans', [MidtransController::class, 'webhook']);

    // Portal Kasir (Kasir & Owner)
    Route::prefix('cashier')
        ->middleware(['auth:sanctum', 'role:cashier,owner'])
        ->group(function () {
            Route::get('/orders', [CashierController::class, 'orders']);
            Route::post('/pos-orders', [CashierController::class, 'createPosOrder']);
            Route::patch('/orders/{id}/status', [CashierController::class, 'updateOrderStatus']);
            Route::get('/transactions', [CashierController::class, 'transactions']);
        });

    // Portal Owner (Khusus Owner)
    Route::prefix('owner')
        ->middleware(['auth:sanctum', 'role:owner'])
        ->group(function () {
            Route::get('/summary', [OwnerController::class, 'summary']);
            Route::get('/reports/export', [OwnerController::class, 'exportReport']);
            Route::get('/transactions', [OwnerController::class, 'transactions']);

            Route::get('/products', [OwnerController::class, 'products']);
            Route::post('/products', [OwnerController::class, 'storeProduct']);
            Route::patch('/products/{id}', [OwnerController::class, 'updateProduct']);
            Route::delete('/products/{id}', [OwnerController::class, 'destroyProduct']);

            Route::get('/inventory', [OwnerController::class, 'inventory']);
            Route::post('/inventory', [OwnerController::class, 'storeInventory']);
            Route::post('/inventory/{id}/movement', [OwnerController::class, 'recordInventoryMovement']);

            Route::get('/employees', [OwnerController::class, 'employees']);
            Route::post('/employees', [OwnerController::class, 'storeEmployee']);
            Route::patch('/employees/{id}', [OwnerController::class, 'updateEmployee']);
            Route::delete('/employees/{id}', [OwnerController::class, 'destroyEmployee']);
        });
});
