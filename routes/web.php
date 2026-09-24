<?php

use App\Http\Controllers\BarcodeController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\OrderNoteController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\PurchaseImportController;
use App\Http\Controllers\WholesaleController;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;

Route::inertia('/', 'Welcome', [
    'canRegister' => Features::enabled(Features::registration()),
])->name('home');

Route::get('customer-dashboard', [WholesaleController::class, 'customerDashboard'])->name('customer-dashboard');
Route::post('customer-dashboard/orders', [WholesaleController::class, 'storeCustomerOrder'])->name('customer-dashboard.orders.store');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
    Route::resource('customers', CustomerController::class);
    Route::resource('order-notes', OrderNoteController::class);
    Route::post('/order-notes/{orderNote}/convert', [OrderNoteController::class, 'convert'])
        ->name('order-notes.convert');
    Route::resource('invoices', InvoiceController::class);
    Route::get('products', [ProductController::class, 'index'])->name('products.index');
    Route::get('products/search', [ProductController::class, 'search'])->name('products.search');
    Route::get('products/barcodes', [BarcodeController::class, 'index'])->name('products.barcodes');
    Route::post('products/barcodes/generate-all', [BarcodeController::class, 'generateAll'])->name('products.barcodes.generate-all');
    Route::post('products/barcodes/print-pdf', [BarcodeController::class, 'printPdf'])->name('products.barcodes.print-pdf');
    Route::get('purchase-imports', [PurchaseImportController::class, 'index'])->name('purchase-imports.index');
    Route::get('purchase-imports/create', [PurchaseImportController::class, 'create'])->name('purchase-imports.create');
    Route::post('purchase-imports/extract', [PurchaseImportController::class, 'extract'])->name('purchase-imports.extract');
    Route::get('purchase-imports/{purchaseImport}', [PurchaseImportController::class, 'show'])->name('purchase-imports.show');
    Route::post('purchase-imports/{purchaseImport}/confirm', [PurchaseImportController::class, 'confirm'])->name('purchase-imports.confirm');
    Route::get('wholesale-products', [WholesaleController::class, 'index'])->name('wholesale-products.index');
    Route::put('wholesale-orders/{wholesaleOrder}', [WholesaleController::class, 'updateOrder'])->name('wholesale-orders.update');

    Route::post('/invoices/{invoice}/steadfast', [InvoiceController::class, 'bookSteadfast'])
        ->name('invoices.steadfast');
    Route::post('/invoices/{invoice}/pathao', [InvoiceController::class, 'bookPathao'])
        ->name('invoices.pathao');
    Route::post('/invoices/{invoice}/carrybee', [InvoiceController::class, 'bookCarrybee'])
        ->name('invoices.carrybee');
    Route::post('/invoices/{invoice}/refresh-tracking', [InvoiceController::class, 'refreshTracking'])
        ->name('invoices.refresh-tracking');

    Route::get('/pathao/cities', [InvoiceController::class, 'pathaoCities'])->name('pathao.cities');
    Route::get('/pathao/cities/{cityId}/zones', [InvoiceController::class, 'pathaoZones'])->name('pathao.zones');
    Route::get('/pathao/zones/{zoneId}/areas', [InvoiceController::class, 'pathaoAreas'])->name('pathao.areas');

    Route::get('/carrybee/cities', [InvoiceController::class, 'carrybeeCities'])->name('carrybee.cities');
    Route::get('/carrybee/cities/{cityId}/zones', [InvoiceController::class, 'carrybeeZones'])->name('carrybee.zones');
    Route::get('/carrybee/cities/{cityId}/zones/{zoneId}/areas', [InvoiceController::class, 'carrybeeAreas'])->name('carrybee.areas');

    Route::post('/invoices/{invoice}/direct-print', [InvoiceController::class, 'directPrint'])
        ->name('invoices.direct-print');
    Route::post('/invoices/{invoice}/print-jobs', [InvoiceController::class, 'queuePrint'])
        ->name('invoices.print-jobs.store');
    Route::post('/invoices/print-jobs/bulk', [InvoiceController::class, 'queuePrintBulk'])
        ->name('invoices.print-jobs.bulk');
    Route::post('/print-jobs/{printJob}/retry', [InvoiceController::class, 'retryPrintJob'])
        ->name('print-jobs.retry');

    Route::get('/invoices/{invoice}/print/instruction', [InvoiceController::class, 'printInstruction'])
        ->name('invoices.print.instruction');

    Route::get('/invoices/{invoice}/print/instruction-pdf', [InvoiceController::class, 'instructionPdf'])
        ->name('invoices.print.instructionPdf');

    Route::get('/invoices/{invoice}/print/combined-receipt', [InvoiceController::class, 'combinedReceiptPdf'])
        ->name('invoices.print.combinedReceipt');

    Route::get('/invoices/{invoice}/print/logo', [InvoiceController::class, 'printLogo'])
        ->name('invoices.print.logo');

    Route::get('/invoices/{invoice}/print/logo-pdf', [InvoiceController::class, 'logoPdf'])
        ->name('invoices.print.logoPdf');

    Route::get('/invoices/{invoice}/print/packaging-slip', [InvoiceController::class, 'packagingSlipPdf'])
        ->name('invoices.print.packagingSlip');
});

Route::get('/packaging-slips', function () {
    $ids = request('ids', []);

    return app(InvoiceController::class)->packagingSlipPdfBulk($ids);
})->name('invoices.packaging-slips.bulk');
Route::get('/logo-labels', function () {
    $ids = request('ids', []);

    return app(InvoiceController::class)->logoPdfBulkByInvoiceIds($ids);
})->name('invoices.logo-labels.bulk');

require __DIR__.'/settings.php';
