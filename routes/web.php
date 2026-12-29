<?php

use App\Http\Controllers\Admin\AdminRoleController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Admin\ApiDocsController;
use App\Http\Controllers\Admin\AudienceController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\BannerController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\CouponController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\InventoryController;
use App\Http\Controllers\Admin\LocaleController;
use App\Http\Controllers\Admin\LoyaltyController;
use App\Http\Controllers\Admin\MerchantController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Admin\AppTextController;
use App\Http\Controllers\Admin\SeminarController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\PrizeCategoryController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\ProductImportController;
use App\Http\Controllers\Admin\QrCodeController;
use App\Http\Controllers\Admin\RankController;
use App\Http\Controllers\Admin\RewardController;
use App\Http\Controllers\Admin\RiskController;
use App\Http\Controllers\Admin\ScanController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\WhatsAppController;
use App\Http\Controllers\WazinderWebhookController;
use App\Http\Controllers\Store\CartController;
use App\Http\Controllers\Store\ChatController;
use App\Http\Controllers\Store\CheckoutController;
use App\Http\Controllers\Store\CustomerAuthController;
use App\Http\Controllers\Store\CustomerProfileController;
use App\Http\Controllers\Store\KashierPaymentController;
use App\Http\Controllers\Store\LocaleController as StoreLocaleController;
use App\Http\Controllers\Store\SpinController;
use App\Http\Controllers\Store\StorefrontController;
use App\Http\Controllers\Store\VisitorPermissionController;
use App\Http\Controllers\Store\WebPushController;
use App\Http\Middleware\EnsureUserIsAdmin;
use Illuminate\Support\Facades\Route;

// Storefront Public Routes
Route::get('/', [StorefrontController::class, 'home'])->name('store.home');
Route::get('/shop', [StorefrontController::class, 'shop'])->name('store.shop');
Route::get('/product/{product}', [StorefrontController::class, 'product'])->name('store.product');
Route::get('/about', [StorefrontController::class, 'about'])->name('store.about');
Route::get('/links', [\App\Http\Controllers\Store\LinkPageController::class, 'show'])->name('store.links');
Route::get('/links/go/{item}', [\App\Http\Controllers\Store\LinkPageController::class, 'go'])->name('store.links.go');
Route::get('/contact', [StorefrontController::class, 'contact'])->name('store.contact');
Route::post('/contact', [StorefrontController::class, 'submitContact'])->middleware('throttle:5,1')->name('store.contact.submit');
Route::get('/blog', [StorefrontController::class, 'blog'])->name('store.blog');
Route::get('/loyalty', [StorefrontController::class, 'loyalty'])->name('store.loyalty');
Route::get('/faq', [StorefrontController::class, 'faq'])->name('store.faq');
Route::get('/privacy', [StorefrontController::class, 'privacy'])->name('store.privacy');
Route::get('/delete-account', [StorefrontController::class, 'deleteAccount'])->name('store.delete-account');
Route::post('/delete-account', [StorefrontController::class, 'submitDeleteAccount'])->middleware('throttle:5,1')->name('store.delete-account.submit');
Route::get('/terms', [StorefrontController::class, 'terms'])->name('store.terms');
Route::get('/shipping', [StorefrontController::class, 'shipping'])->name('store.shipping');
Route::get('/returns', [StorefrontController::class, 'returns'])->name('store.returns');
Route::post('/locale', [StoreLocaleController::class, 'switch'])->name('store.locale');

// Support assistant (bot checks are inside the controller; these limits are the outer layer)
Route::get('/chat/challenge', [ChatController::class, 'challenge'])->middleware('throttle:30,1')->name('store.chat.challenge');
Route::post('/chat', [ChatController::class, 'send'])->middleware('throttle:8,1')->name('store.chat.send');

// Cart Routes
Route::prefix('cart')->name('store.cart.')->group(function () {
    Route::get('/', [CartController::class, 'index'])->name('index');
    Route::post('/add', [CartController::class, 'add'])->name('add');
    Route::post('/update', [CartController::class, 'update'])->name('update');
    Route::delete('/remove/{id}', [CartController::class, 'remove'])->name('remove');
    Route::post('/coupon', [CartController::class, 'applyCoupon'])->name('coupon.apply');
    Route::delete('/coupon', [CartController::class, 'removeCoupon'])->name('coupon.remove');
    Route::get('/count', [CartController::class, 'count'])->name('count');
});
Route::get('/cart', [CartController::class, 'index'])->name('store.cart');

// Checkout & Order Routes
Route::get('/checkout', [CheckoutController::class, 'index'])->middleware('active')->name('store.checkout');
// Guests may order, so this is also the cheapest way to create accounts and send WhatsApp messages: rate-limit it
Route::post('/checkout', [CheckoutController::class, 'process'])->middleware(['active', 'throttle:6,1'])->name('store.checkout.process');
Route::get('/order/confirmation/{orderNumber}', [CheckoutController::class, 'confirmation'])->name('store.order.confirmation');

// Kashier Payment Gateway Callback & Webhook Routes
Route::get('/payment/kashier/callback', [KashierPaymentController::class, 'callback'])->name('payment.kashier.callback');
// Same return for payments made inside the mobile app; it starts with the web one on purpose,
// because the app recognises the return by that prefix
Route::get('/payment/kashier/callback/app', [KashierPaymentController::class, 'appCallback'])->name('payment.kashier.callback.app');
Route::post('/payment/kashier/webhook', [KashierPaymentController::class, 'webhook'])->name('payment.kashier.webhook');
Route::post('/api/webhooks/kashier', [KashierPaymentController::class, 'webhook'])->name('api.webhooks.kashier');

// Incoming WhatsApp messages from Wazinder (signature is checked inside)
Route::post('/api/webhooks/wazinder', WazinderWebhookController::class)->name('api.webhooks.wazinder');

// Customer Authentication
Route::middleware('guest')->group(function () {
    Route::get('/login', [CustomerAuthController::class, 'showLogin'])->name('store.login');
    Route::post('/login', [CustomerAuthController::class, 'login'])->middleware('throttle:10,1')->name('store.login.submit');
    Route::get('/login/whatsapp', [CustomerAuthController::class, 'showWhatsApp'])->name('store.login.whatsapp');
    Route::post('/login/whatsapp/check', [CustomerAuthController::class, 'checkWhatsApp'])->middleware('throttle:30,1')->name('store.login.whatsapp.check');
    Route::post('/login/whatsapp/verify', [CustomerAuthController::class, 'verifyWhatsApp'])->middleware('throttle:10,1')->name('store.login.whatsapp.verify');
    Route::get('/register', [CustomerAuthController::class, 'showRegister'])->name('store.register');
    Route::post('/register', [CustomerAuthController::class, 'register'])->middleware('throttle:6,1')->name('store.register.submit');
});
Route::post('/logout', [CustomerAuthController::class, 'logout'])->name('store.logout');

// Customer Profile
Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/profile', [CustomerProfileController::class, 'index'])->name('store.profile');
    Route::put('/profile', [CustomerProfileController::class, 'update'])->name('store.profile.update');
    // TEMPORARY / EXPERIMENTAL (تجريبي مؤقت): website lucky wheel, see Store\SpinController
    Route::get('/spin', [SpinController::class, 'show'])->name('store.spin');
    Route::post('/spin', [SpinController::class, 'spin'])->middleware('throttle:20,1')->name('store.spin.play');
    Route::post('/account/permissions', [VisitorPermissionController::class, 'store'])->middleware('throttle:20,1')->name('store.permissions.store');
});

// Browser push: must be served from the site root so it can control every page
Route::get('/firebase-messaging-sw.js', [WebPushController::class, 'serviceWorker'])->name('store.push.sw');

Route::prefix('admin')->name('admin.')->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('login', [AuthController::class, 'showLogin'])->name('login');
        Route::post('login', [AuthController::class, 'login'])->name('login.submit');
    });

    Route::post('logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');
    Route::post('locale', [LocaleController::class, 'switch'])->name('locale');

    Route::middleware(['auth', EnsureUserIsAdmin::class, 'admin.module'])->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('search', [DashboardController::class, 'search'])->name('search');

        Route::get('customers/export', [CustomerController::class, 'export'])->name('customers.export');
        Route::get('customers', [CustomerController::class, 'index'])->name('customers.index');
        Route::get('customers/create', [CustomerController::class, 'create'])->name('customers.create');
        Route::post('customers', [CustomerController::class, 'store'])->name('customers.store');
        Route::get('customers/{customer}', [CustomerController::class, 'show'])->name('customers.show');
        Route::get('customers/{customer}/edit', [CustomerController::class, 'edit'])->name('customers.edit');
        Route::put('customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
        Route::delete('customers/{customer}', [CustomerController::class, 'destroy'])->name('customers.destroy');
        Route::post('customers/{customer}/adjust-points', [CustomerController::class, 'adjustPoints'])->name('customers.adjust-points');
        Route::post('customers/{customer}/freeze', [CustomerController::class, 'freeze'])->name('customers.freeze');
        Route::post('customers/{customer}/unfreeze', [CustomerController::class, 'unfreeze'])->name('customers.unfreeze');

        Route::get('audience', [AudienceController::class, 'index'])->name('audience.index');
        Route::get('audience/export', [AudienceController::class, 'export'])->name('audience.export');

        Route::get('merchants/export', [MerchantController::class, 'export'])->name('merchants.export');
        Route::get('merchants/inbox', [MerchantController::class, 'inbox'])->name('merchants.inbox');
        Route::resource('merchants', MerchantController::class);
        Route::post('merchants/{merchant}/approve', [MerchantController::class, 'approve'])->name('merchants.approve');
        Route::post('merchants/{merchant}/reject', [MerchantController::class, 'reject'])->name('merchants.reject');

        Route::resource('ranks', RankController::class)->except(['show']);
        Route::resource('categories', CategoryController::class)->except(['show']);
        Route::post('categories/{category}/toggle', [CategoryController::class, 'toggle'])->name('categories.toggle');
        Route::resource('prize-categories', PrizeCategoryController::class)->except(['show']);
        Route::get('products/export', [ProductController::class, 'export'])->name('products.export');
        Route::get('products/sku-suggest', [ProductController::class, 'suggestSku'])->name('products.sku-suggest');
        Route::get('products/barcode-preview', [ProductController::class, 'barcodePreview'])->name('products.barcode-preview');
        Route::get('products/barcodes/export', [ProductController::class, 'exportBarcodes'])->name('products.barcodes.export');
        Route::get('products/{product}/barcode', [ProductController::class, 'barcode'])->name('products.barcode');
        Route::resource('products', ProductController::class)->except(['show']);
        Route::get('products-import', [ProductImportController::class, 'create'])->name('products.import');
        Route::get('products-import/template', [ProductImportController::class, 'template'])->name('products.import.template');
        Route::post('products-import', [ProductImportController::class, 'store'])->name('products.import.store');

        Route::get('banners', [BannerController::class, 'index'])->name('banners.index');
        Route::post('banners', [BannerController::class, 'store'])->name('banners.store');
        Route::post('banners/{banner}/toggle', [BannerController::class, 'toggle'])->name('banners.toggle');
        Route::delete('banners/{banner}', [BannerController::class, 'destroy'])->name('banners.destroy');

        Route::get('qr-codes', [QrCodeController::class, 'index'])->name('qr-codes.index');
        Route::get('qr-codes/tracker', [QrCodeController::class, 'tracker'])->name('qr-codes.tracker');
        Route::post('qr-codes/mark-printed', [QrCodeController::class, 'markPrinted'])->name('qr-codes.mark-printed');
        Route::post('qr-codes/mark-sold', [QrCodeController::class, 'markSold'])->name('qr-codes.mark-sold');
        Route::get('qr-codes/generate', [QrCodeController::class, 'create'])->name('qr-codes.create');
        Route::post('qr-codes/generate', [QrCodeController::class, 'store'])->name('qr-codes.store');
        Route::get('qr-codes/status/{batchId}', [QrCodeController::class, 'status'])->name('qr-codes.status');
        Route::post('qr-codes/rebuild/{batchId}', [QrCodeController::class, 'rebuild'])->name('qr-codes.rebuild');
        Route::get('qr-codes/download/{batchId}', [QrCodeController::class, 'download'])->name('qr-codes.download');
        Route::get('qr-codes/download-json/{batchId}', [QrCodeController::class, 'downloadJson'])->name('qr-codes.download-json');
        Route::post('qr-codes/restore', [QrCodeController::class, 'restore'])->name('qr-codes.restore');
        Route::delete('qr-codes/batches/{batchId}', [QrCodeController::class, 'destroyBatch'])->name('qr-codes.destroy-batch');
        Route::delete('qr-codes/{qr_code}', [QrCodeController::class, 'destroy'])->name('qr-codes.destroy');

        Route::get('scans/export', [ScanController::class, 'export'])->name('scans.export');
        Route::get('scans', [ScanController::class, 'index'])->name('scans.index');
        Route::post('scans/simulate', [ScanController::class, 'simulate'])->name('scans.simulate');
        Route::get('scans/repair', [ScanController::class, 'repair'])->name('scans.repair');
        Route::post('scans/repair', [ScanController::class, 'runRepair'])->name('scans.repair.run');

        Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
        Route::get('orders/{order}', [OrderController::class, 'show'])->name('orders.show');
        Route::patch('orders/{order}/status', [OrderController::class, 'updateStatus'])->name('orders.status');

        Route::resource('coupons', CouponController::class)->except(['show']);
        Route::get('rewards', [RewardController::class, 'index'])->name('rewards.index');
        Route::post('rewards/{reward}/revoke', [RewardController::class, 'revoke'])->name('rewards.revoke');

        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::get('notifications/create', [NotificationController::class, 'create'])->name('notifications.create');
        Route::post('notifications', [NotificationController::class, 'store'])->name('notifications.store');

        Route::resource('seminars', SeminarController::class);
        Route::get('links', [\App\Http\Controllers\Admin\LinkPageController::class, 'index'])->name('links.index');
        Route::post('links', [\App\Http\Controllers\Admin\LinkPageController::class, 'store'])->name('links.store');
        Route::post('links/bio', [\App\Http\Controllers\Admin\LinkPageController::class, 'bio'])->name('links.bio');
        Route::put('links/{link}', [\App\Http\Controllers\Admin\LinkPageController::class, 'update'])->name('links.update');
        Route::delete('links/{link}', [\App\Http\Controllers\Admin\LinkPageController::class, 'destroy'])->name('links.destroy');
        Route::post('seminars/{seminar}/draw', [SeminarController::class, 'draw'])->name('seminars.draw');
        Route::post('seminars/{seminar}/draw-all', [SeminarController::class, 'drawAll'])->name('seminars.draw-all');

        Route::get('loyalty/transactions/export', [LoyaltyController::class, 'exportTransactions'])->name('loyalty.transactions.export');
        Route::get('loyalty/transactions', [LoyaltyController::class, 'transactions'])->name('loyalty.transactions');
        Route::get('loyalty/spins', [LoyaltyController::class, 'spins'])->name('loyalty.spins');
        Route::post('loyalty/wheel-toggle', [LoyaltyController::class, 'toggleWheel'])->name('loyalty.wheel-toggle');
        Route::post('loyalty/wheel-simulate', [LoyaltyController::class, 'simulateSpin'])->name('loyalty.wheel-simulate');
        Route::post('loyalty/wheel-prizes', [LoyaltyController::class, 'storePrize'])->name('loyalty.wheel-prizes.store');
        Route::put('loyalty/wheel-prizes/{prize}', [LoyaltyController::class, 'updatePrize'])->name('loyalty.wheel-prizes.update');
        Route::delete('loyalty/wheel-prizes/{prize}', [LoyaltyController::class, 'destroyPrize'])->name('loyalty.wheel-prizes.destroy');
        Route::post('loyalty/wheel-prizes/{prize}/toggle', [LoyaltyController::class, 'togglePrize'])->name('loyalty.wheel-prizes.toggle');

        Route::get('inventory', [InventoryController::class, 'index'])->name('inventory.index');
        Route::post('inventory/{product}/adjust', [InventoryController::class, 'adjust'])->name('inventory.adjust');

        Route::get('risk', [RiskController::class, 'index'])->name('risk.index');
        Route::post('risk/{user}/freeze', [RiskController::class, 'freeze'])->name('risk.freeze');
        Route::post('risk/{user}/unfreeze', [RiskController::class, 'unfreeze'])->name('risk.unfreeze');

        Route::resource('admins', AdminUserController::class)->except(['show', 'destroy']);
        Route::resource('admin-roles', AdminRoleController::class)->except(['index', 'show'])
            ->parameters(['admin-roles' => 'adminRole']);

        Route::get('merchant-change-requests', [\App\Http\Controllers\Admin\MerchantChangeRequestController::class, 'index'])->name('merchant-change-requests.index');
        Route::post('merchant-change-requests/{merchantChangeRequest}/approve', [\App\Http\Controllers\Admin\MerchantChangeRequestController::class, 'approve'])->name('merchant-change-requests.approve');
        Route::post('merchant-change-requests/{merchantChangeRequest}/reject', [\App\Http\Controllers\Admin\MerchantChangeRequestController::class, 'reject'])->name('merchant-change-requests.reject');

        Route::get('app-texts', [AppTextController::class, 'index'])->name('app-texts.index');
        Route::put('app-texts', [AppTextController::class, 'update'])->name('app-texts.update');
        Route::get('settings', [SettingController::class, 'index'])->name('settings.index');
        Route::put('settings', [SettingController::class, 'update'])->name('settings.update');

        Route::get('api-docs', [ApiDocsController::class, 'index'])->name('api-docs.index');
        Route::get('api-docs/openapi.yaml', [ApiDocsController::class, 'spec'])->name('api-docs.spec');

        Route::get('whatsapp', [WhatsAppController::class, 'index'])->name('whatsapp.index');
        Route::get('whatsapp/status', [WhatsAppController::class, 'status'])->name('whatsapp.status');
        Route::post('whatsapp/connect', [WhatsAppController::class, 'connect'])->name('whatsapp.connect');
        Route::delete('whatsapp/disconnect', [WhatsAppController::class, 'disconnect'])->name('whatsapp.disconnect');
        Route::post('whatsapp/reset', [WhatsAppController::class, 'reset'])->name('whatsapp.reset');
    });
});

// Storage fallback route for shared hosts where symlink may be missing or restricted
Route::get('/storage/{path}', function (string $path) {
    if (str_contains($path, '..')) {
        abort(404);
    }

    $fullPath = storage_path('app/public/'.$path);
    if (! file_exists($fullPath) || ! is_file($fullPath)) {
        abort(404);
    }

    return response()->file($fullPath, [
        'Cache-Control' => 'public, max-age=31536000',
    ]);
})->where('path', '.*');
