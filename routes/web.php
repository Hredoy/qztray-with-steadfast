<?php

use App\Http\Controllers\AssetController;
use App\Http\Controllers\BarcodeController;
use App\Http\Controllers\CashAccountController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\LookupController;
use App\Http\Controllers\OpeningBalanceController;
use App\Http\Controllers\OrderNoteController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductImportController;
use App\Http\Controllers\ProductLookupController;
use App\Http\Controllers\PurchaseImportController;
use App\Http\Controllers\Settings\DiscountLimitsController;
use App\Http\Controllers\Settings\LoyaltySettingsController;
use App\Http\Controllers\Settings\PreorderSettingsController;
use App\Http\Controllers\Settings\TaxSettingsController;
use App\Http\Controllers\StockCountController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\WholesaleController;
use Illuminate\Support\Facades\Route;

// Outside the web group: no session cookie, so the CDN can cache pictures.
Route::get('img/{width}/{path}', \App\Http\Controllers\ImageController::class)->whereNumber('width')->where('path', '.*')->withoutMiddleware('web')->name('image');

Route::get('photo/{width}', \App\Http\Controllers\ProductPhotoController::class)->whereNumber('width')->middleware('throttle:1200,1,photo')->name('product-photo');

Route::middleware('throttle:120,1,shop')->group(function () {
    Route::get('/', [\App\Http\Controllers\ShopController::class, 'home'])->name('home');
    Route::get('shop/p/{id}', [\App\Http\Controllers\ShopController::class, 'product'])->whereNumber('id')->name('shop.product');
    Route::get('shop/p/{id}/quick', [\App\Http\Controllers\ShopController::class, 'quick'])->whereNumber('id')->middleware('throttle:120,1,quick-view')->name('shop.quick');
    Route::post('shop/locale', [LocaleController::class, 'update'])->name('shop.locale');
    Route::get('checkout', [\App\Http\Controllers\CheckoutController::class, 'show'])->name('shop.checkout');
    Route::post('checkout/quote', [\App\Http\Controllers\CheckoutController::class, 'quote'])->name('shop.checkout.quote');
    Route::get('o/{token}', [\App\Http\Controllers\CheckoutController::class, 'order'])->name('shop.order');
    Route::get('pages/{slug}', [\App\Http\Controllers\ShopController::class, 'page'])->name('shop.page');
    Route::get('policy/{page}', [\App\Http\Controllers\ShopController::class, 'policy'])->name('shop.policy');
    Route::get('sitemap.xml', [\App\Http\Controllers\ShopController::class, 'sitemap'])->name('shop.sitemap');

    // Shoppers' accounts. Staff sign in at /login, which is a different system.
    Route::controller(\App\Http\Controllers\ShopAccountController::class)->prefix('account')->group(function () {
        Route::get('login', 'form')->name('shop.account.login');
        Route::get('register', 'form')->name('shop.account.register');
        Route::post('login', 'login')->middleware('throttle:20,1,account-login')->name('shop.account.signin');
        Route::post('register', 'register')->middleware('throttle:5,10,account-register')->name('shop.account.signup');
        Route::middleware('shop.customer')->group(function () {
            Route::get('/', 'orders')->name('shop.account');
            Route::get('payments', 'payments')->name('shop.account.payments');
            Route::get('favourites', 'favourites')->name('shop.account.favourites');
            Route::get('profile', 'profile')->name('shop.account.profile');
            Route::get('notifications', [\App\Http\Controllers\NotificationController::class, 'shopperPage'])->name('shop.account.notifications');
            Route::post('notifications/read', [\App\Http\Controllers\NotificationController::class, 'shopperRead'])->name('shop.account.notifications.read');
            Route::post('profile', 'updateProfile')->name('shop.account.update');
            Route::put('password', 'updatePassword')->middleware('throttle:6,1,account-password')->name('shop.account.password');
            Route::post('claim', 'claim')->middleware('throttle:10,10,account-claim')->name('shop.account.claim');
            Route::post('orders/{id}/cancel', 'cancel')->whereNumber('id')->name('shop.account.cancel');
            Route::post('favourites/{id}', 'toggleFavourite')->whereNumber('id')->name('shop.account.favourite');
            Route::post('logout', 'logout')->name('shop.account.logout');
        });
    });
});

// Browser notifications for shoppers, guests included.
Route::controller(\App\Http\Controllers\NotificationController::class)->prefix('push')->group(function () {
    Route::post('device', 'device')->middleware('throttle:30,1,devices')->name('push.device');
    Route::post('settings', 'settings')->middleware('throttle:30,1,devices')->name('push.settings');
    Route::get('open/{send}', 'open')->middleware('signed:relative')->name('push.open');
});

Route::redirect('staff', '/login');

// The old public wholesale page listed other customers' orders; the shop replaces it.
Route::redirect('customer-dashboard', '/');

Route::middleware('throttle:30,1')->group(function () {
    Route::get('/d/{token}', [\App\Http\Controllers\PublicDeliveryController::class, 'show']);
    Route::post('/d/{token}', [\App\Http\Controllers\PublicDeliveryController::class, 'store']);
});

Route::post('checkout', [\App\Http\Controllers\CheckoutController::class, 'store'])->middleware('throttle:10,10,checkout')->name('shop.checkout.store');
Route::post('o/{token}/pay', [\App\Http\Controllers\CheckoutController::class, 'pay'])->middleware('throttle:10,10,checkout')->name('shop.order.pay');

Route::get('/i/{invoice}/pdf', [InvoiceController::class, 'publicPdf'])
    ->middleware('signed')->name('invoices.public.pdf');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::post('locale', [LocaleController::class, 'update'])->name('locale.update');
    Route::get('inbox', function () {
        abort_unless(app(\App\Services\Inbox\Channels\ChannelRegistry::class)->connected() !== [], 404);

        return \Inertia\Inertia::render('inbox/Index');
    })->middleware('can:inbox.use')->name('inbox.index');
    Route::middleware('can:inbox.use')->prefix('inbox/data')->group(base_path('routes/inbox.php'));
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::controller(\App\Http\Controllers\NotificationController::class)->prefix('notifications')->name('notifications.')->group(function () {
        Route::get('/', 'staffPage')->name('index');
        Route::post('read', 'staffRead')->name('read');
        Route::put('settings', 'staffSettings')->name('settings');
        Route::post('device', 'registerStaff')->name('device');
    });
    Route::controller(\App\Http\Controllers\CampaignController::class)->middleware('can:campaigns.manage')->prefix('campaigns')->name('campaigns.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('limits', 'limits')->name('limits');
        Route::post('{campaign}/cancel', 'cancel')->name('cancel');
    });
    Route::middleware('can:web_orders.manage')->prefix('web-orders')->name('web-orders.')->group(function () {
        Route::get('/', [\App\Http\Controllers\WebOrderController::class, 'index'])->name('index');
        Route::get('accounts', [\App\Http\Controllers\CustomerAccountController::class, 'index'])->name('accounts');
        Route::post('accounts/{account}/reset', [\App\Http\Controllers\CustomerAccountController::class, 'reset'])->name('accounts.reset');
        Route::post('accounts/{account}/toggle', [\App\Http\Controllers\CustomerAccountController::class, 'toggle'])->name('accounts.toggle');
        Route::get('{webOrder}', [\App\Http\Controllers\WebOrderController::class, 'show'])->name('show');
        Route::get('{webOrder}/proofs/{proof}', [\App\Http\Controllers\WebOrderController::class, 'proof'])->name('proof');
        Route::post('{webOrder}/approve', [\App\Http\Controllers\WebOrderController::class, 'approve'])->name('approve');
        Route::post('{webOrder}/reject', [\App\Http\Controllers\WebOrderController::class, 'reject'])->name('reject');
        Route::post('{webOrder}/proofs/{proof}/approve', [\App\Http\Controllers\WebOrderController::class, 'approveBalance'])->name('proofs.approve');
        Route::post('{webOrder}/proofs/{proof}/reject', [\App\Http\Controllers\WebOrderController::class, 'rejectBalance'])->name('proofs.reject');
    });

    // Component gallery: local development only.
    if (app()->environment('local')) {
        Route::inertia('dev/ui', 'dev/Ui')->name('dev.ui');
    }
    Route::get('dashboard/sales-series', [DashboardController::class, 'salesSeries'])->name('dashboard.sales-series');
    Route::get('receivables', [\App\Http\Controllers\ReceivableController::class, 'index'])->name('receivables.index')->middleware('can:finance.manage');
    Route::post('customers/{customer}/collect', [\App\Http\Controllers\ReceivableController::class, 'collect'])->name('receivables.collect');
    Route::get('customers/{customer}/statement', [\App\Http\Controllers\ReceivableController::class, 'statement'])->name('receivables.statement');
    Route::get('customers/{customer}/statement/pdf', [\App\Http\Controllers\ReceivableController::class, 'statementPdf'])->name('receivables.statement.pdf');
    // Day 81: Team & Access (users, roles, departments, designations)
    Route::middleware('can:roles.manage')->prefix('settings/access')->name('settings.access.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Settings\AccessController::class, 'index'])->name('index');
        Route::post('users', [\App\Http\Controllers\Settings\AccessController::class, 'storeUser'])->name('users.store');
        Route::post('users/{user}', [\App\Http\Controllers\Settings\AccessController::class, 'updateUser'])->name('users.update');
        Route::post('roles', [\App\Http\Controllers\Settings\AccessController::class, 'storeRole'])->name('roles.store');
        Route::put('roles/{role}', [\App\Http\Controllers\Settings\AccessController::class, 'updateRole'])->name('roles.update');
        Route::delete('roles/{role}', [\App\Http\Controllers\Settings\AccessController::class, 'destroyRole'])->name('roles.destroy');
        Route::post('{kind}', [\App\Http\Controllers\Settings\AccessController::class, 'storeLookup'])->whereIn('kind', ['departments', 'designations'])->name('lookups.store');
        Route::put('{kind}/{id}', [\App\Http\Controllers\Settings\AccessController::class, 'updateLookup'])->whereIn('kind', ['departments', 'designations'])->name('lookups.update');
        Route::delete('{kind}/{id}', [\App\Http\Controllers\Settings\AccessController::class, 'destroyLookup'])->whereIn('kind', ['departments', 'designations'])->name('lookups.destroy');
    });
    // HR: own salary is open to every staff user; everything else needs payroll.manage.
    Route::get('my-salary', [\App\Http\Controllers\SalaryController::class, 'mine'])->name('salary.mine');
    Route::get('payslips/{payslip}', [\App\Http\Controllers\SalaryController::class, 'payslip'])->whereNumber('payslip')->name('salary.payslip');
    Route::controller(\App\Http\Controllers\HrController::class)->middleware('can:payroll.manage')->prefix('hr')->name('hr.')->group(function () {
        Route::get('payroll', 'payroll')->name('payroll');
        Route::post('payroll/generate', 'generate')->name('payroll.generate');
        Route::post('payslips/{payslip}/pay', 'pay')->name('payslips.pay');
        Route::delete('payslips/{payslip}', 'reopen')->name('payslips.reopen');
        Route::post('adjustments', 'addAdjustment')->name('adjustments.store');
        Route::delete('adjustments/{adjustment}', 'deleteAdjustment')->name('adjustments.destroy');
        Route::get('employees', 'employees')->name('employees');
        Route::put('employees/{user}', 'saveEmployee')->name('employees.update');
        Route::put('templates/{designation}', 'saveTemplate')->name('templates.update');
        Route::get('report', 'report')->name('report');
        Route::get('report/export', 'export')->name('report.export');
    });
    // Menu entries that are views of existing pages.
    Route::redirect('fulfillment', '/invoices?fulfillment=fulfilling');
    Route::redirect('inventory/alerts', '/reports/inventory.low_stock');
    Route::get('pos', [\App\Http\Controllers\PosController::class, 'index'])->name('pos.index');
    Route::get('pos/register', [\App\Http\Controllers\PosController::class, 'summary'])->name('pos.register.summary');
    Route::post('pos/register/open', [\App\Http\Controllers\PosController::class, 'open'])->name('pos.register.open');
    Route::post('pos/register/close', [\App\Http\Controllers\PosController::class, 'close'])->name('pos.register.close');
    Route::post('pos/checkout', [\App\Http\Controllers\PosController::class, 'checkout'])->name('pos.checkout');
    Route::post('pos/hold', [\App\Http\Controllers\PosController::class, 'hold'])->name('pos.hold');
    Route::get('pos/held', [\App\Http\Controllers\PosController::class, 'held'])->name('pos.held');
    Route::post('pos/held/{held}/resume', [\App\Http\Controllers\PosController::class, 'resume'])->name('pos.held.resume');
    Route::delete('pos/held/{held}', [\App\Http\Controllers\PosController::class, 'discard'])->name('pos.held.discard');
    Route::get('pos/customers', [\App\Http\Controllers\PosController::class, 'customers'])->name('pos.customers');
    Route::get('reports', [\App\Http\Controllers\ReportController::class, 'index'])->name('reports.index');
    Route::post('reports/reorder', [\App\Http\Controllers\ReorderController::class, 'store'])->name('reports.reorder');
    Route::get('reports/{key}', [\App\Http\Controllers\ReportController::class, 'show'])->where('key', '[a-z_]+\.[a-z_]+')->name('reports.show');
    Route::get('reports/{key}/export/{format}', [\App\Http\Controllers\ReportController::class, 'export'])->where('key', '[a-z_]+\.[a-z_]+')->name('reports.export');
    Route::get('customers/segments', \App\Http\Controllers\CustomerSegmentController::class)->name('customers.segments');
    Route::post('receivables/template', [\App\Http\Controllers\ReceivableController::class, 'saveTemplate'])->name('receivables.template')->middleware('can:finance.manage');
    Route::post('receivables/{customer}/remind', [\App\Http\Controllers\ReceivableController::class, 'remind'])->name('receivables.remind')->middleware('can:finance.manage');
    Route::get('customers/duplicates', [CustomerController::class, 'duplicates'])->name('customers.duplicates');
    Route::post('customers/merge', [CustomerController::class, 'merge'])->name('customers.merge');
    Route::resource('customers', CustomerController::class);
    Route::resource('customer-groups', \App\Http\Controllers\CustomerGroupController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::middleware(\App\Http\Middleware\RedirectOrderNotes::class)->group(function () {
        Route::resource('order-notes', OrderNoteController::class);
        Route::post('/order-notes/{orderNote}/convert', [OrderNoteController::class, 'convert'])
            ->name('order-notes.convert');
    });
    Route::resource('sale-quotations', \App\Http\Controllers\SaleQuotationController::class)->except(['destroy']);
    Route::post('sale-quotations/{sale_quotation}/status', [\App\Http\Controllers\SaleQuotationController::class, 'transition'])->name('sale-quotations.status');
    Route::post('sale-quotations/{sale_quotation}/convert', [\App\Http\Controllers\SaleQuotationController::class, 'convert'])->name('sale-quotations.convert');
    Route::get('sale-quotations/{sale_quotation}/pdf', [\App\Http\Controllers\SaleQuotationController::class, 'pdf'])->name('sale-quotations.pdf');
    Route::redirect('preorders', '/invoices?sale_type=preorder')->name('preorders.index');
    Route::resource('invoices', InvoiceController::class);
    Route::get('products', [ProductController::class, 'index'])->name('products.index');
    Route::get('products/lookup', ProductLookupController::class)->name('products.lookup');
    Route::get('products/search', [ProductController::class, 'search'])->name('products.search');
    Route::get('products/import', [ProductImportController::class, 'show'])->name('products.import');
    Route::get('products/export', [ProductImportController::class, 'export'])->name('products.export');
    Route::post('products/import/preview', [ProductImportController::class, 'preview'])->name('products.import.preview');
    Route::post('products/import/apply', [ProductImportController::class, 'apply'])->name('products.import.apply');
    Route::controller(\App\Http\Controllers\ProductMediaController::class)->prefix('products/{product}')->middleware('can:catalog.manage')->group(function () {
        Route::post('images', 'store')->name('products.images.store');
        Route::put('images/{image}', 'assign')->name('products.images.assign');
        Route::delete('images/{image}', 'destroy')->name('products.images.destroy');
        Route::post('images/{image}/original', 'original')->name('products.images.original');
        Route::post('images/{image}/clean', 'clean')->middleware('throttle:30,1,clean')->name('products.images.clean');
        Route::post('video', 'storeVideo')->name('products.video.store');
        Route::delete('video', 'destroyVideo')->name('products.video.destroy');
    });
    Route::get('products/create', [ProductController::class, 'create'])->name('products.create');
    Route::post('products', [ProductController::class, 'store'])->name('products.store');
    Route::post('products/bulk', [ProductController::class, 'bulk'])->name('products.bulk');
    Route::get('products/{product}/edit', [ProductController::class, 'edit'])->name('products.edit');
    Route::put('products/{product}', [ProductController::class, 'update'])->name('products.update');
    Route::post('product-variants/{variant}/adjust-stock', [ProductController::class, 'adjustStock'])->name('product-variants.adjust-stock');
    Route::get('products/barcodes', [BarcodeController::class, 'index'])->name('products.barcodes');
    Route::get('products/barcodes/generate', [BarcodeController::class, 'generate'])->name('products.barcodes.generate');
    Route::post('products/barcodes/generate-all', [BarcodeController::class, 'generateAll'])->name('products.barcodes.generate-all');
    Route::post('products/barcodes/print-pdf', [BarcodeController::class, 'printPdf'])->name('products.barcodes.print-pdf');
    Route::get('prices', [\App\Http\Controllers\PriceController::class, 'index'])->name('prices.index');
    Route::post('prices', [\App\Http\Controllers\PriceController::class, 'update'])->name('prices.update');
    Route::post('prices/copy', [\App\Http\Controllers\PriceController::class, 'copy'])->name('prices.copy');
    Route::get('prices/history', [\App\Http\Controllers\PriceController::class, 'history'])->name('prices.history');
    Route::get('prices/export', [\App\Http\Controllers\PriceController::class, 'export'])->name('prices.export');
    Route::post('prices/import/preview', [\App\Http\Controllers\PriceController::class, 'importPreview'])->name('prices.import.preview');
    Route::post('prices/import/apply', [\App\Http\Controllers\PriceController::class, 'importApply'])->name('prices.import.apply');
    Route::resource('categories', CategoryController::class)->only(['index', 'store', 'update', 'destroy'])->middlewareFor(['store', 'update', 'destroy'], 'can:catalog.manage');
    Route::post('collections/preview', [\App\Http\Controllers\CollectionController::class, 'preview'])->name('collections.preview');
    Route::post('promotions/{promotion}/toggle', [\App\Http\Controllers\PromotionController::class, 'toggle'])->name('promotions.toggle');
    Route::resource('promotions', \App\Http\Controllers\PromotionController::class);
    Route::resource('collections', \App\Http\Controllers\CollectionController::class)->only(['index', 'store', 'update', 'destroy']);
    foreach (['brands', 'units', 'taxes'] as $kind) {
        Route::get($kind, [LookupController::class, 'index'])->defaults('kind', $kind)->name("$kind.index");
        Route::post($kind, [LookupController::class, 'store'])->defaults('kind', $kind)->name("$kind.store")->middleware('can:catalog.manage');
        Route::put("$kind/{id}", [LookupController::class, 'update'])->defaults('kind', $kind)->name("$kind.update")->middleware('can:catalog.manage');
        Route::delete("$kind/{id}", [LookupController::class, 'destroy'])->defaults('kind', $kind)->name("$kind.destroy")->middleware('can:catalog.manage');
    }
    Route::middleware('can:settings.manage')->group(function () {
        Route::get('settings/tax', [TaxSettingsController::class, 'edit'])->name('settings.tax');
        Route::put('settings/tax', [TaxSettingsController::class, 'update'])->name('settings.tax.update');
    });
    Route::middleware('can:settings.manage')->group(function () {
        Route::get('settings/discount-limits', [DiscountLimitsController::class, 'edit'])->name('settings.discount-limits');
        Route::put('settings/discount-limits', [DiscountLimitsController::class, 'update'])->name('settings.discount-limits.update');
    });
    Route::post('sales/preview', \App\Http\Controllers\SalePreviewController::class)->name('sales.preview');
    Route::middleware('can:settings.manage')->group(function () {
        Route::get('settings/loyalty', [LoyaltySettingsController::class, 'edit'])->name('settings.loyalty');
        Route::put('settings/loyalty', [LoyaltySettingsController::class, 'update'])->name('settings.loyalty.update');
        Route::post('settings/loyalty/backfill', [LoyaltySettingsController::class, 'backfill'])->name('settings.loyalty.backfill');
    });
    Route::get('loyalty', [\App\Http\Controllers\LoyaltyController::class, 'index'])->name('loyalty.index');
    Route::post('customers/{customer}/loyalty', [\App\Http\Controllers\LoyaltyController::class, 'adjust'])->name('loyalty.adjust');
    Route::middleware('can:settings.manage')->group(function () {
        Route::get('settings/preorder', [PreorderSettingsController::class, 'edit'])->name('settings.preorder');
        Route::put('settings/preorder', [PreorderSettingsController::class, 'update'])->name('settings.preorder.update');
        Route::get('settings/storefront', [\App\Http\Controllers\Settings\StorefrontSettingsController::class, 'edit'])->name('settings.storefront');
        Route::put('settings/storefront', [\App\Http\Controllers\Settings\StorefrontSettingsController::class, 'update'])->name('settings.storefront.update');
        Route::get('settings/shop-editor', [\App\Http\Controllers\Settings\ShopEditorController::class, 'edit'])->name('settings.shop-editor');
        Route::put('settings/shop-editor', [\App\Http\Controllers\Settings\ShopEditorController::class, 'update'])->name('settings.shop-editor.update');
        Route::post('settings/shop-editor/image', [\App\Http\Controllers\Settings\ShopEditorController::class, 'upload'])->name('settings.shop-editor.image');
    });

    Route::redirect('purchases', '/purchase-imports'); // list lives at purchase-imports (imports + manual)
    Route::resource('purchases', \App\Http\Controllers\PurchaseController::class)->only(['create', 'store', 'show', 'edit', 'update'])->parameters(['purchases' => 'purchase']);

    Route::post('purchases/{purchase}/receive', [\App\Http\Controllers\PurchaseController::class, 'receive'])->name('purchases.receive');

    Route::get('purchase-imports', [PurchaseImportController::class, 'index'])->name('purchase-imports.index');
    Route::get('purchase-imports/create', [PurchaseImportController::class, 'create'])->name('purchase-imports.create');
    Route::post('purchase-imports/extract', [PurchaseImportController::class, 'extract'])->name('purchase-imports.extract');
    Route::get('purchase-imports/{purchaseImport}', [PurchaseImportController::class, 'show'])->name('purchase-imports.show');
    Route::post('purchase-imports/{purchaseImport}/confirm', [PurchaseImportController::class, 'confirm'])->name('purchase-imports.confirm');
    Route::delete('purchase-imports/{purchaseImport}', [PurchaseImportController::class, 'destroy'])->name('purchase-imports.destroy')->middleware('can:inventory.manage');
    Route::post('purchase-imports/{purchaseImport}/costs', [PurchaseImportController::class, 'storeCost'])->name('purchase-imports.costs.store');
    Route::delete('purchase-imports/{purchaseImport}/costs/{cost}', [PurchaseImportController::class, 'destroyCost'])->name('purchase-imports.costs.destroy');

    Route::get('demand-pool', [\App\Http\Controllers\DemandPoolController::class, 'index'])->name('demand-pool.index');
    Route::post('demand-pool/supplier-failed', [\App\Http\Controllers\PreorderCancelController::class, 'supplierFailed'])->name('demand-pool.supplier-failed');
    Route::post('invoices/{invoice}/preorder-deposit', [\App\Http\Controllers\PreorderCancelController::class, 'deposit'])->name('invoices.preorder-deposit');
    Route::post('invoices/{invoice}/preorder-cancel', [\App\Http\Controllers\PreorderCancelController::class, 'cancel'])->name('invoices.preorder-cancel');
    Route::post('demand-pool/request-quotation', [\App\Http\Controllers\DemandPoolController::class, 'requestQuotation'])->name('demand-pool.request-quotation');
    Route::resource('purchase-quotations', \App\Http\Controllers\PurchaseQuotationController::class)->except(['destroy']);
    Route::post('purchase-quotations/{purchase_quotation}/status', [\App\Http\Controllers\PurchaseQuotationController::class, 'transition'])->name('purchase-quotations.status');
    Route::post('purchase-quotations/{purchase_quotation}/accept', [\App\Http\Controllers\PurchaseQuotationController::class, 'accept'])->name('purchase-quotations.accept');
    Route::get('purchase-quotations/{purchase_quotation}/pdf', [\App\Http\Controllers\PurchaseQuotationController::class, 'pdf'])->name('purchase-quotations.pdf');

    Route::resource('sale-returns', \App\Http\Controllers\SaleReturnController::class)->only(['index', 'create', 'store', 'show'])->parameters(['sale-returns' => 'saleReturn']);
    Route::get('sale-returns/{saleReturn}/pdf', [\App\Http\Controllers\SaleReturnController::class, 'pdf'])->name('sale-returns.pdf');
    Route::resource('purchase-returns', \App\Http\Controllers\PurchaseReturnController::class)->only(['index', 'create', 'store', 'show']);

    Route::resource('suppliers', SupplierController::class)->except(['destroy']);
    Route::get('suppliers/{supplier}/statement', [SupplierController::class, 'statement'])->name('suppliers.statement');
    Route::get('suppliers/{supplier}/statement/pdf', [SupplierController::class, 'statementPdf'])->name('suppliers.statement.pdf');
    Route::post('suppliers/{supplier}/bulk-payment', [SupplierController::class, 'bulkPayment'])->name('suppliers.bulk-payment');

    Route::get('admin/purchase-line-fix', [\App\Http\Controllers\PurchaseLineFixController::class, 'index'])->name('purchase-line-fix.index');
    Route::post('admin/purchase-line-fix', [\App\Http\Controllers\PurchaseLineFixController::class, 'apply'])->name('purchase-line-fix.apply');

    Route::resource('expenses', ExpenseController::class)->except(['show'])->middleware('can:finance.manage');
    Route::resource('assets', AssetController::class)->except(['show', 'edit']);

    Route::get('cash-accounts', [CashAccountController::class, 'index'])->name('cash-accounts.index')->middleware('can:finance.manage');
    Route::get('cash-accounts/create', [CashAccountController::class, 'create'])->name('cash-accounts.create')->middleware('can:finance.manage');
    Route::post('cash-accounts', [CashAccountController::class, 'store'])->name('cash-accounts.store')->middleware('can:finance.manage');
    Route::post('cash-accounts/{cashAccount}/capital-transactions', [CashAccountController::class, 'storeCapitalTransaction'])->name('cash-accounts.capital-transactions.store')->middleware('can:finance.manage');

    // Investor funding: funders (owner + investors), payouts, capital-in and bulk product assignment. No delete route.
    Route::middleware('can:finance.manage')->group(function () {
        Route::get('funders/assign', [\App\Http\Controllers\FunderController::class, 'assign'])->name('funders.assign');
        Route::post('funders/assign', [\App\Http\Controllers\FunderController::class, 'assignStore'])->name('funders.assign.store');
        Route::post('funders/{funder}/pay', [\App\Http\Controllers\FunderController::class, 'pay'])->name('funders.pay');
        Route::post('funders/{funder}/capital-in', [\App\Http\Controllers\FunderController::class, 'capitalIn'])->name('funders.capital-in');
        Route::post('funders/{funder}/adjustments', [\App\Http\Controllers\FunderController::class, 'adjust'])->name('funders.adjust');
        Route::resource('funders', \App\Http\Controllers\FunderController::class)->except(['destroy']);
    });

    Route::get('inventory', [\App\Http\Controllers\InventoryOverviewController::class, 'overview'])->name('inventory.overview');
    Route::get('inventory/movements', [\App\Http\Controllers\InventoryOverviewController::class, 'movements'])->name('inventory.movements');
    Route::get('inventory/stock-count', [StockCountController::class, 'show'])->name('inventory.stock-count.show')->middleware('can:inventory.manage');
    Route::get('inventory/stock-count/template', [StockCountController::class, 'template'])->name('inventory.stock-count.template')->middleware('can:inventory.manage');
    Route::post('inventory/stock-count/preview', [StockCountController::class, 'preview'])->name('inventory.stock-count.preview')->middleware('can:inventory.manage');
    Route::post('inventory/stock-count/apply', [StockCountController::class, 'apply'])->name('inventory.stock-count.apply')->middleware('can:inventory.manage');
    Route::get('inventory/transfers', [\App\Http\Controllers\StockTransferController::class, 'index'])->name('inventory.transfers.index')->middleware('can:inventory.manage');
    Route::post('inventory/transfers', [\App\Http\Controllers\StockTransferController::class, 'store'])->name('inventory.transfers.store')->middleware('can:inventory.manage');

    Route::get('finance/opening-balances', [OpeningBalanceController::class, 'show'])->name('finance.opening-balances.show')->middleware('can:finance.manage');
    Route::get('finance/opening-balances/template', [OpeningBalanceController::class, 'template'])->name('finance.opening-balances.template')->middleware('can:finance.manage');
    Route::post('finance/opening-balances/preview', [OpeningBalanceController::class, 'preview'])->name('finance.opening-balances.preview')->middleware('can:finance.manage');
    Route::post('finance/opening-balances/apply', [OpeningBalanceController::class, 'apply'])->name('finance.opening-balances.apply')->middleware('can:finance.manage');

    Route::get('wholesale-products', [WholesaleController::class, 'index'])->name('wholesale-products.index');
    Route::put('wholesale-orders/{wholesaleOrder}', [WholesaleController::class, 'updateOrder'])->name('wholesale-orders.update')->middleware(\App\Http\Middleware\WholesaleReadOnly::class);

    Route::post('/invoice-fulfillment/bulk', [\App\Http\Controllers\InvoiceFulfillmentController::class, 'bulk'])->name('invoices.fulfillment.bulk');
    Route::get('/invoice-shipping', [\App\Http\Controllers\InvoiceFulfillmentController::class, 'shipList'])->name('invoices.ship.list');
    Route::post('/invoice-shipping', [\App\Http\Controllers\InvoiceFulfillmentController::class, 'shipBulk'])->name('invoices.ship.bulk');
    Route::get('/invoice-receipts', [InvoiceController::class, 'receiptsBulk'])->name('invoices.receipts.bulk');
    Route::get('/fulfillment-slips', [InvoiceController::class, 'fulfillmentBulk'])->name('invoices.fulfillment-slips.bulk');
    Route::post('/invoices/{invoice}/fulfillment/{action}', [\App\Http\Controllers\InvoiceFulfillmentController::class, 'transition'])->name('invoices.fulfillment');
    Route::post('/invoices/{invoice}/payments', [\App\Http\Controllers\ReceivableController::class, 'payInvoice'])->name('invoices.payments.store');
    Route::put('/invoices/{invoice}/payments/{payment}', [\App\Http\Controllers\ReceivableController::class, 'updatePayment'])->name('invoices.payments.update');
    Route::post('payments/apply-advance', [\App\Http\Controllers\PaymentController::class, 'applyAdvance'])->name('payments.apply-advance');
    Route::resource('payments', \App\Http\Controllers\PaymentController::class)->only(['index', 'store', 'update']);
    Route::delete('payments/{payment}', [\App\Http\Controllers\PaymentController::class, 'destroy'])->name('payments.destroy')->middleware('can:finance.manage');
    Route::post('/invoices/{invoice}/ship', [\App\Http\Controllers\InvoiceFulfillmentController::class, 'ship'])->name('invoices.ship');
    Route::post('/shipments/{shipment}/track', [\App\Http\Controllers\InvoiceFulfillmentController::class, 'track'])->name('shipments.track');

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

    Route::get('/invoices/{invoice}/print/document/{type}', [InvoiceController::class, 'invoicePdf'])
        ->whereIn('type', ['a4', 'thermal', 'fulfillment'])->name('invoices.print.document');

    Route::get('/invoices/{invoice}/share', [InvoiceController::class, 'share'])->name('invoices.share');

    Route::get('/invoices/{invoice}/print/packaging-slip', [InvoiceController::class, 'packagingSlipPdf'])
        ->name('invoices.print.packagingSlip');

    Route::get('/packaging-slips', function () {
        $ids = request('ids', []);

        return app(InvoiceController::class)->packagingSlipPdfBulk($ids);
    })->name('invoices.packaging-slips.bulk');
    Route::get('/logo-labels', function () {
        $ids = request('ids', []);

        return app(InvoiceController::class)->logoPdfBulkByInvoiceIds($ids);
    })->name('invoices.logo-labels.bulk');
});

require __DIR__.'/settings.php';
