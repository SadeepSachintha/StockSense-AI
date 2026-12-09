<?php

use App\Http\Controllers\POSIngestController;
use App\Http\Controllers\POSShiftController;
use App\Http\Controllers\ProductForecastController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\SupplierPOController;
use App\Http\Controllers\TenantController;
use Illuminate\Support\Facades\Route;

// Tenant-Scoped Application Routes (Authenticated Tenant Operator or Admin with Context)
Route::middleware(['tenant.auth', 'throttle:api'])->group(function () {
    // Active tenant settings (safe read-only metadata for active tenant)
    Route::get('/tenant/settings', [TenantController::class, 'currentSettings']);

    // Shared POS & Inventory Read/Checkout Routes (Owner & Cashier)
    Route::get('/products', [ProductForecastController::class, 'index']);
    Route::post('/products/ingest', [POSIngestController::class, 'ingest']);
    Route::get('/transactions', [POSIngestController::class, 'index']);
    Route::delete('/transactions/{receipt_id}', [POSIngestController::class, 'destroy']);

    // Register Shift Routes (Owner & Cashier)
    Route::get('/shifts/active', [POSShiftController::class, 'active']);
    Route::post('/shifts/open', [POSShiftController::class, 'open']);
    Route::post('/shifts/close', [POSShiftController::class, 'close']);

    // Owner-Only Catalog, Supplier, PO, and Forecast Management
    Route::middleware(['tenant.role:owner'])->group(function () {
        Route::post('/products', [ProductForecastController::class, 'store']);

        // Basic & Premium Tier Routes
        Route::middleware(['tier:basic'])->group(function () {
            Route::put('/products/{id}/replenish', [ProductForecastController::class, 'replenish']);
            Route::put('/products/{id}/price', [ProductForecastController::class, 'updatePrice']);

            // Supplier Management Routes
            Route::get('/suppliers', [SupplierController::class, 'index']);
            Route::post('/suppliers', [SupplierController::class, 'store']);

            // Supplier Purchase Orders Routes
            Route::get('/purchase-orders', [SupplierPOController::class, 'index']);
            Route::post('/purchase-orders', [SupplierPOController::class, 'dispatch']);
            Route::post('/purchase-orders/{id}/receive', [SupplierPOController::class, 'receive']);
        });

        // Premium Tier ONLY Routes
        Route::middleware(['tier:premium'])->group(function () {
            Route::get('/products/{id}/forecast', [ProductForecastController::class, 'showForecast'])
                ->middleware('throttle:forecast');
            Route::put('/products/{id}/safety-stock', [ProductForecastController::class, 'updateSafetyStock']);
        });
    });
});

// SaaS Platform Administration Routes (Strictly SaaS Admin Only)
Route::middleware(['saas.admin', 'throttle:api'])->group(function () {
    Route::get('/tenants', [TenantController::class, 'index']);
    Route::post('/tenants', [TenantController::class, 'store']);
    Route::get('/tenants/{id}', [TenantController::class, 'show']);
    Route::put('/tenants/{id}', [TenantController::class, 'update']);
    Route::delete('/tenants/{id}', [TenantController::class, 'destroy']);

    // Tenant User Provisioning Routes
    Route::get('/tenants/{id}/users', [TenantController::class, 'getUsers']);
    Route::post('/tenants/{id}/users', [TenantController::class, 'addUser']);
    Route::delete('/tenant-users/{id}', [TenantController::class, 'deleteUser']);
});
