<?php

use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CartRemovalController;
use App\Http\Controllers\Api\V1\CashCategoryController;
use App\Http\Controllers\Api\V1\CashMovementController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\OutletController;
use App\Http\Controllers\Api\V1\OutletPriceController;
use App\Http\Controllers\Api\V1\ProductBarcodeController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\ProductLookupController;
use App\Http\Controllers\Api\V1\PromoController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\SaleController;
use App\Http\Controllers\Api\V1\ShiftController;
use App\Http\Controllers\Api\V1\StockController;
use App\Http\Controllers\Api\V1\StockMinimumController;
use App\Http\Controllers\Api\V1\StockOpnameController;
use App\Http\Controllers\Api\V1\StockReceiptController;
use App\Http\Controllers\Api\V1\SupplierController;
use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::post('/auth/login', [AuthController::class, 'login'])
        ->middleware('throttle:login');
    Route::post('/auth/login-pin', [AuthController::class, 'loginWithPin'])
        ->middleware('throttle:login-pin');

    // outlet.access: user non-admin hanya bisa menyentuh data gerainya sendiri.
    Route::middleware(['auth:sanctum', 'outlet.access'])->group(function (): void {
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);

        Route::apiResource('outlets', OutletController::class)->except('destroy');
        Route::apiResource('users', UserController::class)->except('destroy');

        // Master data
        Route::apiResource('categories', CategoryController::class);
        Route::get('/products/lookup', ProductLookupController::class);
        Route::apiResource('products', ProductController::class)->except('destroy');
        Route::post('/products/{product}/barcodes', [ProductBarcodeController::class, 'store']);
        Route::patch('/barcodes/{barcode}', [ProductBarcodeController::class, 'update']);
        Route::delete('/barcodes/{barcode}', [ProductBarcodeController::class, 'destroy']);

        // Supplier. Tidak ada hapus: dihentikan dengan is_active = false.
        Route::apiResource('suppliers', SupplierController::class)->only(['index', 'store', 'update']);

        // Harga per gerai
        Route::get('/outlets/{outlet}/prices', [OutletPriceController::class, 'index']);
        Route::put('/outlets/{outlet}/prices', [OutletPriceController::class, 'upsert']);
        Route::delete('/outlets/{outlet}/prices/{product}', [OutletPriceController::class, 'destroy']);

        // Promo (BP-05). Tidak ada hapus: promo dihentikan dengan is_active = false.
        Route::apiResource('promos', PromoController::class)->only(['index', 'store', 'update']);

        // Shift kasir
        Route::get('/shifts', [ShiftController::class, 'index']);
        Route::get('/shifts/current', [ShiftController::class, 'current']);
        Route::get('/shifts/{shift}/summary', [ShiftController::class, 'summary']);
        Route::post('/shifts', [ShiftController::class, 'store']);
        Route::post('/shifts/{shift}/close', [ShiftController::class, 'close']);

        // Kas masuk/keluar di luar penjualan
        Route::get('/cash-categories', [CashCategoryController::class, 'index']);
        Route::post('/cash-categories', [CashCategoryController::class, 'store']);
        Route::patch('/cash-categories/{cashCategory}', [CashCategoryController::class, 'update']);
        Route::get('/shifts/{shift}/cash-movements', [CashMovementController::class, 'index']);
        Route::post('/shifts/{shift}/cash-movements', [CashMovementController::class, 'store']);
        Route::post('/cash-movements/{cashMovement}/cancel', [CashMovementController::class, 'cancel']);

        // Penjualan
        Route::get('/sales', [SaleController::class, 'index']);
        Route::post('/sales', [SaleController::class, 'store']);
        Route::get('/sales/{sale}', [SaleController::class, 'show']);
        Route::post('/sales/{sale}/void', [SaleController::class, 'void'])->middleware('throttle:void');

        // Barang dihapus dari keranjang sebelum dibayar (dikirim layar kasir di latar belakang)
        Route::post('/cart-removals', [CartRemovalController::class, 'store']);

        // Laporan harian (BP-11)
        Route::get('/reports/daily-outlet', [ReportController::class, 'dailyOutlet']);
        Route::get('/reports/daily-cashier', [ReportController::class, 'dailyCashier']);
        Route::get('/reports/cart-removals', [ReportController::class, 'cartRemovals']);
        Route::get('/reports/cash-movements', [ReportController::class, 'cashMovements']);

        // Log aktivitas (admin dan owner). Tidak ada edit/hapus per baris.
        Route::get('/audit-logs', [AuditLogController::class, 'index']);
        Route::get('/audit-logs/actions', [AuditLogController::class, 'actions']);
        Route::get('/audit-logs/export', [AuditLogController::class, 'export']);
        Route::get('/audit-logs/purgeable', [AuditLogController::class, 'purgeable']);
        Route::post('/audit-logs/purge', [AuditLogController::class, 'purge'])->middleware('throttle:audit-purge');

        // Stok
        Route::get('/outlets/{outlet}/stock', [StockController::class, 'index']);
        Route::get('/outlets/{outlet}/stock/movements', [StockController::class, 'movements']);
        Route::post('/outlets/{outlet}/stock/initial', [StockController::class, 'initialize']);
        Route::put('/outlets/{outlet}/stock/minimums/{product}', [StockMinimumController::class, 'update']);
        Route::delete('/outlets/{outlet}/stock/minimums/{product}', [StockMinimumController::class, 'destroy']);
        Route::get('/outlets/{outlet}/stock/receipts', [StockReceiptController::class, 'index']);
        Route::post('/outlets/{outlet}/stock/receipts', [StockReceiptController::class, 'store']);
        Route::get('/outlets/{outlet}/stock/receipts/{receipt}', [StockReceiptController::class, 'show']);
        Route::get('/outlets/{outlet}/stock/opnames', [StockOpnameController::class, 'index']);
        Route::post('/outlets/{outlet}/stock/opnames', [StockOpnameController::class, 'store']);
        Route::get('/outlets/{outlet}/stock/opnames/{opname}', [StockOpnameController::class, 'show']);
    });
});
