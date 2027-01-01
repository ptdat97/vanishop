<?php

use Illuminate\Support\Facades\Route;
use Modules\Shared\Support\InstalledLocales;
use Modules\Shared\Support\StoreLocale;
use Modules\Storefront\Http\Controllers\Web\AccountController;
use Modules\Storefront\Http\Controllers\Web\AccountSettingsController;
use Modules\Storefront\Http\Controllers\Web\CartController;
use Modules\Storefront\Http\Controllers\Web\CartLinkController;
use Modules\Storefront\Http\Controllers\Web\CatalogController;
use Modules\Storefront\Http\Controllers\Web\CheckoutController;
use Modules\Storefront\Http\Controllers\Web\HomeController;
use Modules\Storefront\Http\Controllers\Web\OrderController;
use Modules\Storefront\Http\Controllers\Web\PaymentReturnController;
use Modules\Storefront\Http\Controllers\Web\PhoneLoginController;
use Modules\Storefront\Http\Controllers\Web\ProductController;
use Modules\Storefront\Http\Controllers\Web\ReturnController;
use Modules\Storefront\Http\Controllers\Web\SeoController;
use Modules\Storefront\Http\Controllers\Web\SessionController;
use Modules\Storefront\Http\Controllers\Web\TrackOrderController;
use Modules\Storefront\Http\LocalizedPaths;
use Modules\Storefront\Http\Middleware\PublicPageCache;

/*
| Native storefront (SSR, ADR-025). Đoạn đầu đường dẫn nằm trong vanishop.reserved_paths (Admin không được trùng).
| Đăng ký một lần cho mỗi ngôn ngữ đã cài, đang tắt thì trả 404 (ADR-038): mặc định không tiền tố (`storefront.*`), ngôn ngữ khác dưới `/<locale>`
| (`storefront.<locale>.*`); đường dẫn theo bảng LocalizedPaths.
*/

foreach (InstalledLocales::codes() as $locale) {
    $p = fn (string $key): string => LocalizedPaths::path($key, $locale);

    Route::middleware(['vani.storefront-context:'.$locale, 'vani.customer-session', 'vani.theme', 'vani.maintenance'])
        ->prefix(LocalizedPaths::prefix($locale))
        ->name(LocalizedPaths::namePrefix($locale))
        ->group(function () use ($locale, $p): void {
            // Trang công khai: không phiên, CDN cache được (storefront §5); phần riêng của khách qua GET /_vani/phien.
            Route::withoutMiddleware(PublicPageCache::SESSIONLESS)->middleware('vani.page-cache')->group(function () use ($p): void {
                Route::get($p('home'), HomeController::class)->name('home');
                Route::get($p('categories'), [CatalogController::class, 'categories'])->name('categories');
                Route::get($p('category'), [CatalogController::class, 'category'])->name('category');
                Route::get($p('collections'), [CatalogController::class, 'collections'])->name('collections');
                Route::get($p('collection'), [CatalogController::class, 'collection'])->name('collection');
                Route::get($p('brands'), [CatalogController::class, 'brands'])->name('brands');
                Route::get($p('brand'), [CatalogController::class, 'brand'])->name('brand');
                Route::get($p('search'), [CatalogController::class, 'search'])->name('search');
                Route::get($p('product'), [ProductController::class, 'show'])->name('product');
            });
            if ($locale === StoreLocale::default()) {
                Route::get('/_vani/phien', SessionController::class)->withoutMiddleware('vani.theme')
                    ->middleware('vani.read-only')->name('session');
                // Return URL chung của cổng thanh toán (`HandlesReturn`): chỉ đưa khách về trang đơn, không ghi nhận thanh toán.
                Route::get('/_vani/payments/{gateway}/return', PaymentReturnController::class)->where('gateway', '[a-z0-9_.-]+')->name('payment.return');
            }

            // Ẩn giá với khách chưa đăng nhập (`storefront.price_visibility`): giỏ và checkout chuyển sang đăng nhập.
            Route::middleware('vani.prices-visible')->group(function () use ($p): void {
                Route::get($p('cart'), [CartController::class, 'show'])->middleware('vani.read-only')->name('cart');
                Route::middleware(['throttle:vani-cart-create', 'vani.same-origin'])->post($p('cart'), [CartController::class, 'add'])->name('cart.add');
                Route::post($p('cart.update'), [CartController::class, 'update'])->whereNumber('line')->name('cart.update');
                Route::post($p('cart.remove'), [CartController::class, 'remove'])->whereNumber('line')->name('cart.remove');
                Route::post($p('cart.select'), [CartController::class, 'select'])->name('cart.select');
                Route::middleware('throttle:vani-voucher')->post($p('cart.voucher'), [CartController::class, 'voucher'])->name('cart.voucher');
                // Link giỏ dựng sẵn: mở link không đổi giỏ. Có kèm mã giảm giá nên lệnh thêm dùng giới hạn của ô mã.
                Route::get($p('cart.link'), [CartLinkController::class, 'show'])->middleware('vani.read-only')->name('cart.link');
                Route::middleware('throttle:vani-voucher')->post($p('cart.link'), [CartLinkController::class, 'add'])->name('cart.link.add');

                Route::get($p('checkout'), [CheckoutController::class, 'show'])->middleware(['vani.checkout-sign-in', 'vani.read-only'])->name('checkout');
                Route::middleware(['vani.checkout-sign-in', 'throttle:vani-checkout'])->post($p('checkout'), [CheckoutController::class, 'store'])->name('checkout.store');
            });

            Route::get($p('order'), [OrderController::class, 'show'])->name('order');
            Route::middleware('throttle:10,1,order-pay')->post($p('order.pay'), [OrderController::class, 'pay'])->name('order.pay');
            Route::middleware('throttle:10,1,order-pay')->post($p('order.cod'), [OrderController::class, 'switchToCod'])->name('order.cod');
            Route::middleware('throttle:10,1,order-received')->post($p('order.received'), [OrderController::class, 'received'])->name('order.received');
            // Đổi/trả (khách): quyền theo token đơn trong phiên hoặc tài khoản sở hữu đơn.
            Route::middleware('throttle:10,1,order-returns')->group(function () use ($p): void {
                Route::post($p('order.returns.store'), [ReturnController::class, 'store'])->name('order.returns.store');
                Route::post($p('order.returns.cancel'), [ReturnController::class, 'cancel'])->name('order.returns.cancel');
                Route::post($p('order.returns.shipped'), [ReturnController::class, 'shipped'])->name('order.returns.shipped');
                Route::post($p('order.returns.photos'), [ReturnController::class, 'photos'])->name('order.returns.photos');
            });

            Route::get($p('track'), [TrackOrderController::class, 'show'])->name('track');
            Route::middleware('throttle:vani-order-track')->post($p('track'), [TrackOrderController::class, 'search'])->name('track.search');

            Route::get($p('account.login'), [AccountController::class, 'login'])->name('account.login');
            Route::get($p('account.register'), [AccountController::class, 'register'])->name('account.register');
            Route::get($p('account.password.forgot'), [AccountController::class, 'forgotPassword'])->name('account.password.forgot');
            Route::get($p('account.password.reset'), [AccountController::class, 'resetPasswordForm'])->name('account.password.reset');
            Route::middleware('throttle:vani-customer-auth')->group(function () use ($p): void {
                Route::post($p('account.login'), [AccountController::class, 'authenticate'])->name('account.authenticate');
                Route::get($p('account.login.phone'), [PhoneLoginController::class, 'show'])->name('account.login.phone');
                Route::post($p('account.login.phone'), [PhoneLoginController::class, 'sendCode'])->name('account.login.phone.code');
                Route::post($p('account.login.phone.verify'), [PhoneLoginController::class, 'verify'])->name('account.login.phone.verify');
                Route::post($p('account.register'), [AccountController::class, 'storeRegistration'])->name('account.register.store');
                Route::get($p('account.register.verify'), [AccountController::class, 'verifyRegistration'])->name('account.register.verify');
                Route::get($p('account.register.otp'), [AccountController::class, 'registerOtp'])->name('account.register.otp');
                Route::post($p('account.register.otp'), [AccountController::class, 'verifyRegistrationOtp'])->name('account.register.otp.verify');
                // Link xác minh email sau khi đổi email (0.5.32): mở được trên máy khác, không cần đăng nhập — token đủ.
                Route::get($p('account.email.verify'), [AccountSettingsController::class, 'verifyEmail'])->name('account.email.verify');
                Route::post($p('account.password.forgot'), [AccountController::class, 'sendPasswordReset'])->name('account.password.email');
                Route::post($p('account.password.reset'), [AccountController::class, 'resetPassword'])->name('account.password.update-forgotten');
                // Link huỷ nhận tin trong email marketing: có chữ ký, không cần đăng nhập. GET chỉ hỏi lại, POST mới huỷ
                // (trình quét link của hộp thư không vô tình huỷ).
                Route::middleware('signed')->group(function () use ($p): void {
                    Route::get($p('account.unsubscribe'), [AccountSettingsController::class, 'unsubscribeForm'])->where('channel', '[a-z][a-z0-9_]{1,31}')->name('account.unsubscribe');
                    Route::post($p('account.unsubscribe'), [AccountSettingsController::class, 'unsubscribe'])->where('channel', '[a-z][a-z0-9_]{1,31}')->name('account.unsubscribe.confirm');
                });
            });
            // GET của tài khoản chỉ hiển thị: phạm vi chỉ đọc (giỏ ở đầu trang, khuyến mãi… đọc một lần); PUT/POST không bị ảnh hưởng.
            Route::middleware(['vani.customer-session:required', 'vani.read-only'])->group(function () use ($p): void {
                Route::get($p('account.orders'), [AccountController::class, 'orders'])->name('account.orders');
                Route::get($p('account.order'), [AccountController::class, 'order'])->name('account.order');
                Route::post($p('account.order.cancel'), [AccountController::class, 'cancelOrder'])->name('account.order.cancel');
                Route::put($p('account.marketing'), [AccountSettingsController::class, 'updateMarketing'])->name('account.marketing.update');
                Route::get($p('account.export'), [AccountSettingsController::class, 'export'])->middleware('throttle:vani-customer-auth')->name('account.export');
                Route::get($p('account.delete'), [AccountSettingsController::class, 'deletion'])->name('account.delete');
                Route::post($p('account.delete'), [AccountSettingsController::class, 'destroyAccount'])->middleware('throttle:vani-customer-auth')->name('account.delete.confirm');
                Route::post($p('account.delete.code'), [AccountSettingsController::class, 'sendDeletionCode'])->middleware('throttle:vani-customer-auth')->name('account.delete.code');
                Route::post($p('account.logout'), [AccountController::class, 'logout'])->name('account.logout');
                Route::get($p('account'), [AccountController::class, 'dashboard'])->name('account');
                Route::get($p('account.addresses'), [AccountController::class, 'addresses'])->name('account.addresses');
                Route::get($p('account.profile'), [AccountSettingsController::class, 'profile'])->name('account.profile');
                Route::put($p('account.profile'), [AccountSettingsController::class, 'updateProfile'])->name('account.profile.update');
                Route::post($p('account.email.resend'), [AccountSettingsController::class, 'resendEmailVerification'])->middleware('throttle:vani-customer-auth')->name('account.email.resend');
                Route::post($p('account.phone.code'), [AccountSettingsController::class, 'sendPhoneCode'])->middleware('throttle:vani-customer-auth')->name('account.phone.code');
                Route::post($p('account.phone.verify'), [AccountSettingsController::class, 'verifyPhone'])->middleware('throttle:vani-customer-auth')->name('account.phone.verify');
                Route::put($p('account.password'), [AccountSettingsController::class, 'updatePassword'])->middleware('throttle:vani-customer-auth')->name('account.password.update');
                Route::get($p('account.addresses.create'), [AccountSettingsController::class, 'createAddress'])->name('account.addresses.create');
                Route::post($p('account.addresses'), [AccountSettingsController::class, 'storeAddress'])->name('account.addresses.store');
                Route::get($p('account.addresses.edit'), [AccountSettingsController::class, 'editAddress'])->whereNumber('address')->name('account.addresses.edit');
                Route::put($p('account.addresses.item'), [AccountSettingsController::class, 'updateAddress'])->whereNumber('address')->name('account.addresses.update');
                Route::post($p('account.addresses.default'), [AccountSettingsController::class, 'defaultAddress'])->whereNumber('address')->name('account.addresses.default');
                Route::delete($p('account.addresses.item'), [AccountSettingsController::class, 'destroyAddress'])->whereNumber('address')->name('account.addresses.destroy');
            });
        });
}

// SEO: không cần phiên/theme; không chặn khi bảo trì (crawler vẫn đọc được robots/sitemap).
Route::middleware('vani.storefront-context')->group(function (): void {
    Route::get('/robots.txt', [SeoController::class, 'robots'])->name('storefront.robots');
    Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('storefront.sitemap');
    Route::get('/sitemap/{page}.xml', [SeoController::class, 'sitemapPage'])->whereNumber('page')->name('storefront.sitemap.page');
});
