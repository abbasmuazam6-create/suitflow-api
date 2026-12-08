<?php

use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\CommissionRuleController;
use App\Http\Controllers\Api\V1\CustomerController;
use App\Http\Controllers\Api\V1\CustomerLedgerController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DistributionController;
use App\Http\Controllers\Api\V1\ExpenseController;
use App\Http\Controllers\Api\V1\FabricController;
use App\Http\Controllers\Api\V1\FabricStockController;
use App\Http\Controllers\Api\V1\InventorySummaryController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\ProductionBatchController;
use App\Http\Controllers\Api\V1\ProductionStageController;
use App\Http\Controllers\Api\V1\ProfitLossController;
use App\Http\Controllers\Api\V1\PurchaseController;
use App\Http\Controllers\Api\V1\RecoveryController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\RepresentativeAccountController;
use App\Http\Controllers\Api\V1\RepresentativeController;
use App\Http\Controllers\Api\V1\SaleController;
use App\Http\Controllers\Api\V1\SettlementController;
use App\Http\Controllers\Api\V1\StockItemController;
use App\Http\Controllers\Api\V1\StockMovementController;
use App\Http\Controllers\Api\V1\SupplierController;
use App\Http\Controllers\Api\V1\SupplierLedgerController;
use App\Http\Controllers\Api\V1\SupplierPaymentController;
use App\Http\Controllers\Api\V1\SupplierReturnController;
use App\Http\Controllers\Api\V1\SyncController;
use App\Http\Controllers\Api\V1\VillageController;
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
    Route::delete('{supplier}', [SupplierController::class, 'destroy'])->whereNumber('supplier')->name('destroy');
});

Route::prefix('fabrics')->middleware('feature:manufacturing')->name('fabrics.')->group(function () {
    Route::get('/', [FabricController::class, 'index'])->name('index');
    Route::post('/', [FabricController::class, 'store'])->name('store');
    Route::get('{fabric}', [FabricController::class, 'show'])->whereNumber('fabric')->name('show');
    Route::match(['put', 'patch'], '{fabric}', [FabricController::class, 'update'])->whereNumber('fabric')->name('update');
    Route::delete('{fabric}', [FabricController::class, 'destroy'])->whereNumber('fabric')->name('destroy');
});

Route::prefix('products')->name('products.')->group(function () {
    Route::get('/', [ProductController::class, 'index'])->name('index');
    Route::post('/', [ProductController::class, 'store'])->name('store');
    Route::get('{product}', [ProductController::class, 'show'])->whereNumber('product')->name('show');
    Route::match(['put', 'patch'], '{product}', [ProductController::class, 'update'])->whereNumber('product')->name('update');
    Route::delete('{product}', [ProductController::class, 'destroy'])->whereNumber('product')->name('destroy');
});

Route::get('suppliers/{supplier}/ledger', SupplierLedgerController::class)->whereNumber('supplier')->name('suppliers.ledger');

Route::get('purchases', [PurchaseController::class, 'index'])->name('purchases.index');
Route::post('purchases', [PurchaseController::class, 'store'])->name('purchases.store');
Route::get('purchases/{purchase}', [PurchaseController::class, 'show'])->whereNumber('purchase')->name('purchases.show');
Route::get('purchases/{purchase}/impact', [PurchaseController::class, 'impact'])->whereNumber('purchase')->name('purchases.impact');
Route::match(['put', 'patch'], 'purchases/{purchase}', [PurchaseController::class, 'update'])->whereNumber('purchase')->name('purchases.update');
Route::delete('purchases/{purchase}', [PurchaseController::class, 'destroy'])->whereNumber('purchase')->name('purchases.destroy');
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

Route::prefix('production/stages')->middleware('feature:manufacturing')->name('production.stages.')->group(function () {
    Route::get('/', [ProductionStageController::class, 'index'])->name('index');
    Route::post('/', [ProductionStageController::class, 'store'])->name('store');
    Route::get('{stage}', [ProductionStageController::class, 'show'])->whereNumber('stage')->name('show');
    Route::match(['put', 'patch'], '{stage}', [ProductionStageController::class, 'update'])->whereNumber('stage')->name('update');
    Route::delete('{stage}', [ProductionStageController::class, 'destroy'])->whereNumber('stage')->name('destroy');
});

Route::prefix('production/batches')->middleware('feature:manufacturing')->name('production.batches.')->group(function () {
    Route::get('/', [ProductionBatchController::class, 'index'])->name('index');
    Route::post('/', [ProductionBatchController::class, 'store'])->name('store');
    Route::get('{batch}', [ProductionBatchController::class, 'show'])->whereNumber('batch')->name('show');
    Route::get('{batch}/impact', [ProductionBatchController::class, 'impact'])->whereNumber('batch')->name('impact');
    Route::match(['put', 'patch'], '{batch}', [ProductionBatchController::class, 'update'])->whereNumber('batch')->name('update');
    Route::delete('{batch}', [ProductionBatchController::class, 'destroy'])->whereNumber('batch')->name('destroy');
    Route::post('{batch}/fabric', [ProductionBatchController::class, 'issueFabric'])->whereNumber('batch')->name('fabric');
    Route::post('{batch}/stages', [ProductionBatchController::class, 'addStage'])->whereNumber('batch')->name('stages');
    Route::post('{batch}/complete', [ProductionBatchController::class, 'complete'])->whereNumber('batch')->name('complete');
    Route::post('{batch}/cancel', [ProductionBatchController::class, 'cancel'])->whereNumber('batch')->name('cancel');
});

Route::prefix('villages')->name('villages.')->group(function () {
    Route::get('/', [VillageController::class, 'index'])->name('index');
    Route::post('/', [VillageController::class, 'store'])->name('store');
    Route::get('{village}', [VillageController::class, 'show'])->whereNumber('village')->name('show');
    Route::match(['put', 'patch'], '{village}', [VillageController::class, 'update'])->whereNumber('village')->name('update');
    Route::delete('{village}', [VillageController::class, 'destroy'])->whereNumber('village')->name('destroy');
});

Route::get('representatives/me', [RepresentativeController::class, 'me'])->name('representatives.me');

Route::prefix('representatives')->name('representatives.')->group(function () {
    Route::get('/', [RepresentativeController::class, 'index'])->name('index');
    Route::post('/', [RepresentativeController::class, 'store'])->name('store');
    Route::get('{representative}', [RepresentativeController::class, 'show'])->whereNumber('representative')->name('show');
    Route::match(['put', 'patch'], '{representative}', [RepresentativeController::class, 'update'])->whereNumber('representative')->name('update');
    Route::delete('{representative}', [RepresentativeController::class, 'destroy'])->whereNumber('representative')->name('destroy');
});

Route::prefix('customers')->name('customers.')->group(function () {
    Route::get('/', [CustomerController::class, 'index'])->name('index');
    Route::post('/', [CustomerController::class, 'store'])->name('store');
    Route::get('{customer}', [CustomerController::class, 'show'])->whereNumber('customer')->name('show');
    Route::match(['put', 'patch'], '{customer}', [CustomerController::class, 'update'])->whereNumber('customer')->name('update');
    Route::delete('{customer}', [CustomerController::class, 'destroy'])->whereNumber('customer')->name('destroy');
});

Route::prefix('distributions')->name('distributions.')->group(function () {
    Route::get('/', [DistributionController::class, 'index'])->name('index');
    Route::post('/', [DistributionController::class, 'store'])->name('store');
    Route::get('{distribution}', [DistributionController::class, 'show'])->whereNumber('distribution')->name('show');
    Route::get('{distribution}/impact', [DistributionController::class, 'impact'])->whereNumber('distribution')->name('impact');
    Route::match(['put', 'patch'], '{distribution}', [DistributionController::class, 'update'])->whereNumber('distribution')->name('update');
    Route::delete('{distribution}', [DistributionController::class, 'destroy'])->whereNumber('distribution')->name('destroy');
});

Route::get('customers/{customer}/ledger', [CustomerLedgerController::class, 'show'])->whereNumber('customer')->name('customers.ledger');

Route::prefix('sales')->name('sales.')->group(function () {
    Route::get('/', [SaleController::class, 'index'])->name('index');
    Route::post('/', [SaleController::class, 'store'])->name('store');
    Route::get('{sale}', [SaleController::class, 'show'])->whereNumber('sale')->name('show');
    Route::get('{sale}/impact', [SaleController::class, 'impact'])->whereNumber('sale')->name('impact');
    Route::match(['put', 'patch'], '{sale}', [SaleController::class, 'update'])->whereNumber('sale')->name('update');
    Route::delete('{sale}', [SaleController::class, 'destroy'])->whereNumber('sale')->name('destroy');
    Route::post('{sale}/returns', [SaleController::class, 'storeReturn'])->whereNumber('sale')->middleware('feature:sale_returns')->name('returns.store');
});

Route::prefix('recoveries')->middleware('feature:credit_sales')->name('recoveries.')->group(function () {
    Route::get('/', [RecoveryController::class, 'index'])->name('index');
    Route::post('/', [RecoveryController::class, 'store'])->name('store');
    Route::get('{recovery}', [RecoveryController::class, 'show'])->whereNumber('recovery')->name('show');
    Route::match(['put', 'patch'], '{recovery}', [RecoveryController::class, 'update'])->whereNumber('recovery')->name('update');
    Route::delete('{recovery}', [RecoveryController::class, 'destroy'])->whereNumber('recovery')->name('destroy');
});

Route::prefix('sync')->middleware('feature:offline_sync')->name('sync.')->group(function () {
    Route::get('pull', [SyncController::class, 'pull'])->name('pull');
    Route::post('push', [SyncController::class, 'push'])->name('push');
});

Route::prefix('commission-rules')->middleware('feature:commission')->name('commission-rules.')->group(function () {
    Route::get('/', [CommissionRuleController::class, 'index'])->name('index');
    Route::post('/', [CommissionRuleController::class, 'store'])->name('store');
    Route::get('{rule}', [CommissionRuleController::class, 'show'])->whereNumber('rule')->name('show');
    Route::match(['put', 'patch'], '{rule}', [CommissionRuleController::class, 'update'])->whereNumber('rule')->name('update');
    Route::delete('{rule}', [CommissionRuleController::class, 'destroy'])->whereNumber('rule')->name('destroy');
});

Route::prefix('expenses')->middleware('feature:expenses')->name('expenses.')->group(function () {
    Route::get('/', [ExpenseController::class, 'index'])->name('index');
    Route::post('/', [ExpenseController::class, 'store'])->name('store');
    Route::get('{expense}', [ExpenseController::class, 'show'])->whereNumber('expense')->name('show');
    Route::match(['put', 'patch'], '{expense}', [ExpenseController::class, 'update'])->whereNumber('expense')->name('update');
    Route::delete('{expense}', [ExpenseController::class, 'destroy'])->whereNumber('expense')->name('destroy');
});

Route::get('representatives/{representative}/account', [RepresentativeAccountController::class, 'show'])
    ->whereNumber('representative')->name('representatives.account');

Route::prefix('settlements')->middleware('feature:settlements')->name('settlements.')->group(function () {
    Route::get('/', [SettlementController::class, 'index'])->name('index');
    Route::post('/', [SettlementController::class, 'store'])->name('store');
    Route::get('{settlement}', [SettlementController::class, 'show'])->whereNumber('settlement')->name('show');
    Route::match(['put', 'patch'], '{settlement}', [SettlementController::class, 'update'])->whereNumber('settlement')->name('update');
    Route::delete('{settlement}', [SettlementController::class, 'destroy'])->whereNumber('settlement')->name('destroy');
});

Route::get('reports/profit-loss', [ProfitLossController::class, 'show'])->middleware('feature:profit_reports')->name('reports.profit-loss');

Route::get('dashboard', [DashboardController::class, 'show'])->name('dashboard');

Route::prefix('reports')->middleware('feature:reports')->name('reports.')->group(function () {
    Route::get('sales', [ReportController::class, 'sales'])->name('sales');
    Route::get('stock', [ReportController::class, 'stock'])->name('stock');
    Route::get('receivables', [ReportController::class, 'receivables'])->name('receivables');
    Route::get('representatives', [ReportController::class, 'representatives'])->name('representatives');
});

Route::get('audit-logs', [AuditLogController::class, 'index'])->middleware('feature:audit_log')->name('audit-logs.index');
