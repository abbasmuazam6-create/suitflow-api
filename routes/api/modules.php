<?php

use App\Http\Controllers\Api\V1\FabricController;
use App\Http\Controllers\Api\V1\FabricStockController;
use App\Http\Controllers\Api\V1\InventorySummaryController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\PurchaseController;
use App\Http\Controllers\Api\V1\StockItemController;
use App\Http\Controllers\Api\V1\StockMovementController;
use App\Http\Controllers\Api\V1\SupplierController;
use App\Http\Controllers\Api\V1\SupplierLedgerController;
use App\Http\Controllers\Api\V1\SupplierPaymentController;
use App\Http\Controllers\Api\V1\SupplierReturnController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Business modules
|--------------------------------------------------------------------------
|
| Included inside the ['auth:sanctum', 'tenant'] group of routes/api/v1.php.
|
*/

Route::prefix('suppliers')->name('suppliers.')->group(function () {
    Route::get('/', [SupplierController::class, 'index'])->name('index');
    Route::post('/', [SupplierController::class, 'store'])->name('store');
    Route::get('{supplier}', [SupplierController::class, 'show'])->whereNumber('supplier')->name('show');
    Route::match(['put', 'patch'], '{supplier}', [SupplierController::class, 'update'])->whereNumber('supplier')->name('update');
});

Route::prefix('fabrics')->middleware('feature:manufacturing')->name('fabrics.')->group(function () {
    Route::get('/', [FabricController::class, 'index'])->name('index');
    Route::post('/', [FabricController::class, 'store'])->name('store');
    Route::get('{fabric}', [FabricController::class, 'show'])->whereNumber('fabric')->name('show');
    Route::match(['put', 'patch'], '{fabric}', [FabricController::class, 'update'])->whereNumber('fabric')->name('update');
});

Route::prefix('products')->name('products.')->group(function () {
    Route::get('/', [ProductController::class, 'index'])->name('index');
    Route::post('/', [ProductController::class, 'store'])->name('store');
    Route::get('{product}', [ProductController::class, 'show'])->whereNumber('product')->name('show');
    Route::match(['put', 'patch'], '{product}', [ProductController::class, 'update'])->whereNumber('product')->name('update');
});

Route::get('suppliers/{supplier}/ledger', SupplierLedgerController::class)->whereNumber('supplier')->name('suppliers.ledger');

Route::get('purchases', [PurchaseController::class, 'index'])->name('purchases.index');
Route::post('purchases', [PurchaseController::class, 'store'])->name('purchases.store');
Route::get('purchases/{purchase}', [PurchaseController::class, 'show'])->whereNumber('purchase')->name('purchases.show');
Route::post('supplier-payments', [SupplierPaymentController::class, 'store'])->name('supplier-payments.store');
Route::post('supplier-returns', [SupplierReturnController::class, 'store'])->name('supplier-returns.store');

Route::post('fabrics/{fabric}/adjust', [FabricStockController::class, 'adjust'])->middleware('feature:manufacturing')->whereNumber('fabric')->name('fabrics.adjust');

Route::get('inventory/summary', InventorySummaryController::class)->name('inventory.summary');
Route::get('stock-items', [StockItemController::class, 'index'])->name('stock-items.index');
Route::get('stock-items/labels', [StockItemController::class, 'labels'])->name('stock-items.labels');
Route::post('stock-items/write-off', [StockItemController::class, 'writeOff'])->name('stock-items.write-off');
Route::get('stock-items/barcode/{barcode}', [StockItemController::class, 'barcode'])->name('stock-items.barcode');
Route::get('stock-items/{item}', [StockItemController::class, 'show'])->whereNumber('item')->name('stock-items.show');
Route::match(['put', 'patch'], 'stock-items/{item}', [StockItemController::class, 'update'])->whereNumber('item')->name('stock-items.update');
Route::get('stock-movements', [StockMovementController::class, 'index'])->name('stock-movements.index');
