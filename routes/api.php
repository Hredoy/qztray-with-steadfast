<?php

use App\Http\Controllers\API\CarrybeeWebhookController;
use App\Http\Controllers\API\FraudCheckController;
use App\Http\Controllers\API\Mobile\AuthController;
use App\Http\Controllers\API\Mobile\CustomerApiController;
use App\Http\Controllers\API\Mobile\DashboardController;
use App\Http\Controllers\API\Mobile\InvoiceApiController;
use App\Http\Controllers\API\Mobile\OrderNoteApiController;
use App\Http\Controllers\API\Mobile\ProductApiController;
use App\Http\Controllers\API\Mobile\PurchaseImportApiController;
use App\Http\Controllers\API\Mobile\SettingsApiController;
use App\Http\Controllers\API\PathaoWebhookController;
use App\Http\Controllers\ProductLookupController;
use Illuminate\Support\Facades\Route;

// Public and unauthenticated, so it is rate limited against number harvesting.
Route::post('/fraud-check', [FraudCheckController::class, 'check'])->middleware('throttle:10,1,fraud');

// Public: no mobile.auth. Verified via Pathao's own webhook signature instead.
Route::post('/webhooks/pathao', [PathaoWebhookController::class, 'handle'])->name('webhooks.pathao');

// Public: no mobile.auth. Verified via Carrybee's own webhook signature instead.
Route::post('/webhooks/carrybee', [CarrybeeWebhookController::class, 'handle'])->name('webhooks.carrybee');

// Public: Meta verifies with our token, then signs every delivery with the app secret.
Route::get('/webhooks/whatsapp', [\App\Http\Controllers\API\WhatsAppWebhookController::class, 'verify']);
Route::post('/webhooks/whatsapp', [\App\Http\Controllers\API\WhatsAppWebhookController::class, 'handle'])->name('webhooks.whatsapp');
Route::get('/webhooks/meta', [\App\Http\Controllers\API\MetaWebhookController::class, 'verify']);
Route::post('/webhooks/meta', [\App\Http\Controllers\API\MetaWebhookController::class, 'handle'])->name('webhooks.meta');

Route::prefix('mobile')->name('mobile.')->group(function () {
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:6,1,mobile-login');

    Route::middleware('mobile.auth')->group(function () {
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::controller(\App\Http\Controllers\NotificationController::class)->group(function () {
            Route::post('/push-token', 'registerStaff');
            Route::get('/notifications', 'staffFeed');
            Route::post('/notifications/read', 'staffRead');
            Route::match(['get', 'put'], '/notification-settings', 'staffSettings');
        });
        Route::middleware('can:inbox.use')->prefix('inbox')->group(base_path('routes/inbox.php'));
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/my-salary', [\App\Http\Controllers\SalaryController::class, 'api']);

        Route::get('/dashboard', [DashboardController::class, 'index']);
        Route::post('/fraud-check', [FraudCheckController::class, 'check']);

        Route::apiResource('customers', CustomerApiController::class);
        Route::apiResource('order-notes', OrderNoteApiController::class);
        Route::post('/order-notes/{orderNote}/convert', [OrderNoteApiController::class, 'convert']);

        Route::post('/sales/preview', \App\Http\Controllers\SalePreviewController::class);
        Route::get('/sale-quotations', [\App\Http\Controllers\API\Mobile\SaleQuotationApiController::class, 'index']);
        Route::post('/sale-quotations', [\App\Http\Controllers\API\Mobile\SaleQuotationApiController::class, 'store']);
        Route::get('/sale-quotations/{saleQuotation}', [\App\Http\Controllers\API\Mobile\SaleQuotationApiController::class, 'show']);
        Route::post('/sale-quotations/{saleQuotation}/status', [\App\Http\Controllers\API\Mobile\SaleQuotationApiController::class, 'transition']);
        Route::post('/sale-quotations/{saleQuotation}/convert', [\App\Http\Controllers\API\Mobile\SaleQuotationApiController::class, 'convert']);
        Route::get('/preorders', [\App\Http\Controllers\API\Mobile\PreorderApiController::class, 'index']);
        Route::post('/preorders/{invoice}/deposit', [\App\Http\Controllers\API\Mobile\PreorderApiController::class, 'deposit']);

        Route::get('/payments', [\App\Http\Controllers\API\Mobile\PaymentApiController::class, 'index']);
        Route::post('/payments', [\App\Http\Controllers\PaymentController::class, 'store']);
        Route::post('/payments/apply-advance', [\App\Http\Controllers\PaymentController::class, 'applyAdvance']);
        Route::put('/payments/{payment}', [\App\Http\Controllers\PaymentController::class, 'update']);
        Route::delete('/payments/{payment}', [\App\Http\Controllers\PaymentController::class, 'destroy'])->middleware('can:finance.manage');
        Route::post('/invoices/{invoice}/payments', [\App\Http\Controllers\ReceivableController::class, 'payInvoice']);

        Route::apiResource('invoices', InvoiceApiController::class);
        Route::post('/invoices/{invoice}/fulfillment/{action}', [InvoiceApiController::class, 'fulfillment']);
        Route::post('/invoices/{invoice}/steadfast', [InvoiceApiController::class, 'bookSteadfast']);
        Route::post('/invoices/{invoice}/pathao', [InvoiceApiController::class, 'bookPathao']);
        Route::get('/pathao/cities', [InvoiceApiController::class, 'pathaoCities']);
        Route::get('/pathao/cities/{cityId}/zones', [InvoiceApiController::class, 'pathaoZones']);
        Route::get('/pathao/zones/{zoneId}/areas', [InvoiceApiController::class, 'pathaoAreas']);
        Route::post('/invoices/{invoice}/carrybee', [InvoiceApiController::class, 'bookCarrybee']);
        Route::get('/carrybee/cities', [InvoiceApiController::class, 'carrybeeCities']);
        Route::get('/carrybee/cities/{cityId}/zones', [InvoiceApiController::class, 'carrybeeZones']);
        Route::get('/carrybee/cities/{cityId}/zones/{zoneId}/areas', [InvoiceApiController::class, 'carrybeeAreas']);
        Route::post('/invoices/{invoice}/refresh-tracking', [InvoiceApiController::class, 'refreshTracking']);
        Route::post('/invoices/{invoice}/direct-print', [InvoiceApiController::class, 'directPrint']);
        Route::post('/invoices/{invoice}/print-jobs', [InvoiceApiController::class, 'queuePrint']);
        Route::get('/invoices/{invoice}/print/a4', [InvoiceApiController::class, 'a4Pdf']);
        Route::get('/invoices/{invoice}/print/fulfillment', [InvoiceApiController::class, 'fulfillmentPdf']);
        Route::get('/invoices/{invoice}/share', [InvoiceApiController::class, 'share']);
        Route::get('/invoices/{invoice}/print/packaging-slip', [InvoiceApiController::class, 'packagingSlipPdf']);
        Route::get('/invoices/{invoice}/print/instruction-pdf', [InvoiceApiController::class, 'instructionPdf']);
        Route::get('/invoices/{invoice}/print/combined-receipt', [InvoiceApiController::class, 'combinedReceiptPdf']);
        Route::get('/invoices/{invoice}/print/logo-pdf', [InvoiceApiController::class, 'logoPdf']);

        Route::get('/products', [ProductApiController::class, 'index']);
        Route::post('/products', [ProductApiController::class, 'store']);
        Route::get('/products/search', [ProductApiController::class, 'search']);
        Route::get('/products/lookup', ProductLookupController::class);
        Route::get('/products/{product}', [ProductApiController::class, 'show'])->whereNumber('product');
        Route::put('/products/{product}', [ProductApiController::class, 'update'])->whereNumber('product');
        Route::controller(\App\Http\Controllers\Settings\ShopEditorController::class)->middleware('can:settings.manage')->prefix('shop-editor')->group(function () {
            Route::get('/', 'edit');
            Route::put('/', 'update');
            Route::post('image', 'upload');
        });
        Route::controller(\App\Http\Controllers\ProductMediaController::class)->prefix('products/{product}')->middleware('can:catalog.manage')->group(function () {
            Route::get('media', 'show')->withoutMiddleware('can:catalog.manage');
            Route::post('images', 'store');
            Route::delete('images/{image}', 'destroy');
            Route::post('images/{image}/original', 'original');
            Route::post('images/{image}/clean', 'clean')->middleware('throttle:30,1,clean');
            Route::post('video', 'storeVideo');
            Route::delete('video', 'destroyVideo');
        });

        Route::controller(\App\Http\Controllers\WebOrderController::class)->middleware('can:web_orders.manage')->prefix('web-orders')->group(function () {
            Route::get('/', 'index');
            Route::get('{webOrder}', 'show');
            Route::get('{webOrder}/proofs/{proof}', 'proof');
            Route::post('{webOrder}/approve', 'approve');
            Route::post('{webOrder}/reject', 'reject');
            Route::post('{webOrder}/proofs/{proof}/approve', 'approveBalance');
            Route::post('{webOrder}/proofs/{proof}/reject', 'rejectBalance');
        });

        Route::get('/purchase-imports', [PurchaseImportApiController::class, 'index']);
        Route::post('/purchase-imports/extract', [PurchaseImportApiController::class, 'extract']);
        Route::post('/purchase-imports/manual', [PurchaseImportApiController::class, 'store']);
        Route::post('/purchase-imports/{purchaseImport}/receive', [PurchaseImportApiController::class, 'receive']);
        Route::get('/purchase-imports/{purchaseImport}', [PurchaseImportApiController::class, 'show']);
        Route::post('/purchase-imports/{purchaseImport}/confirm', [PurchaseImportApiController::class, 'confirm']);

        Route::get('/settings/profile', [SettingsApiController::class, 'profile']);
        Route::put('/settings/profile', [SettingsApiController::class, 'updateProfile']);
        Route::put('/settings/password', [SettingsApiController::class, 'updatePassword']);
        Route::get('/business-settings/whatsapp', [SettingsApiController::class, 'whatsapp']);
        Route::put('/business-settings/whatsapp', [SettingsApiController::class, 'updateWhatsapp']);
    });
});

// Customer app. Its own tokens (`customer.token`); staff tokens are not accepted here and these never work on /mobile.
Route::prefix('shop')->middleware([\App\Http\Middleware\ApiLocale::class, 'throttle:120,1,shop-api'])->group(function () {
    $catalog = \App\Http\Controllers\API\Shop\CatalogController::class;
    $checkout = \App\Http\Controllers\API\Shop\CheckoutController::class;
    $account = \App\Http\Controllers\API\Shop\AccountController::class;
    $delivery = \App\Http\Controllers\API\Shop\DeliveryController::class;

    Route::get('config', [$catalog, 'config']);
    $notifications = \App\Http\Controllers\NotificationController::class;
    Route::post('devices', [$notifications, 'device'])->middleware(['customer.token:optional', 'throttle:30,1,devices']);
    Route::post('devices/settings', [$notifications, 'settings'])->middleware(['customer.token:optional', 'throttle:30,1,devices']);
    Route::post('notifications/open', [$notifications, 'opened'])->middleware('throttle:30,1,devices');
    Route::get('delivery/{token}', [$delivery, 'show'])->middleware('throttle:30,1,delivery');
    Route::post('delivery/{token}', [$delivery, 'store'])->middleware('throttle:30,1,delivery');

    Route::middleware('shop.open')->group(function () use ($catalog, $checkout, $account) {
        Route::get('home', [$catalog, 'home']);
        Route::get('products', [$catalog, 'products']);
        Route::get('products/{id}', [$catalog, 'product'])->where('id', '[0-9]{1,18}')->middleware('throttle:120,1,quick-view');
        Route::get('sections/{zone}', [$catalog, 'sections']);
        Route::get('pages/{slug}', [$catalog, 'page']);
        Route::get('policies/{page}', [$catalog, 'policy']);

        Route::post('quote', [$checkout, 'quote'])->middleware('shop.open:checkout');
        // Same throttle bucket as the website's checkout.
        Route::post('orders', [$checkout, 'store'])->middleware(['shop.open:checkout', 'customer.token:optional', 'throttle:10,10,checkout']);
        Route::get('orders/{token}', [$checkout, 'show']);
        Route::post('orders/{token}/payments', [$checkout, 'pay'])->middleware('throttle:10,10,checkout');

        Route::post('auth/register', [$account, 'register'])->middleware('throttle:5,10,account-register');
        Route::post('auth/login', [$account, 'login'])->middleware('throttle:20,1,account-login');

        Route::middleware('customer.token')->group(function () use ($account) {
            Route::post('auth/logout', [$account, 'logout']);
            Route::get('me', [$account, 'me']);
            Route::post('me', [$account, 'update']);
            Route::put('me/password', [$account, 'password'])->middleware('throttle:6,1,account-password');
            Route::get('me/orders', [$account, 'orders']);
            Route::post('me/orders/claim', [$account, 'claim'])->middleware('throttle:10,10,account-claim');
            Route::post('me/orders/{id}/cancel', [$account, 'cancel'])->where('id', '[0-9]{1,18}');
            Route::get('me/payments', [$account, 'payments']);
            Route::get('me/notifications', [\App\Http\Controllers\NotificationController::class, 'shopperFeed']);
            Route::post('me/notifications/read', [\App\Http\Controllers\NotificationController::class, 'shopperRead']);
            Route::get('me/favourites', [$account, 'favourites']);
            Route::post('me/favourites/{id}', [$account, 'toggleFavourite'])->where('id', '[0-9]{1,18}');
        });
    });
});
