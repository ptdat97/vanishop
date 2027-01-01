<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Modules\Extension\Http\Middleware\RedirectToInstaller;
use Modules\Identity\Http\Middleware\AdminGate;
use Modules\Identity\Http\Middleware\ConfigureAdminSession;
use Modules\Identity\Http\Middleware\ResolveStaffContext;
use Modules\Identity\Http\Middleware\UseAdminLocale;
use Modules\Shared\Domain\BusinessRuleViolation;
use Modules\Shared\Http\ApiErrorRenderer;
use Modules\Shared\Http\Middleware\AssignCorrelationId;
use Modules\Shared\Http\Middleware\ResolveStorefrontContext;
use Modules\Shared\Http\Middleware\StorefrontWebMode;
use Modules\Shared\Http\RequestMarket;
use Modules\Shared\Http\WebBusinessRuleRenderer;
use Modules\Shared\Support\AdminPath;
use Modules\Shared\Support\StorefrontOrigin;
use Modules\Storefront\Application\Maintenance;
use Modules\Storefront\Http\ExpiredCheckoutRenderer;
use Psr\Log\LogLevel;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(AssignCorrelationId::class);
        $middleware->append(SecurityHeaders::class);
        $middleware->append(RedirectToInstaller::class);
        // Phải chạy trước StartSession để Admin dùng cookie phiên riêng (ADR-020).
        // Chế độ headless (G35): route web `storefront.*` trả 404 — Blade tắt, storefront ngoài phục vụ khách.
        $middleware->web(prepend: [ConfigureAdminSession::class], append: [StorefrontWebMode::class]);
        // Cookie xem trước khi bảo trì tự ký HMAC; không mã hoá để Storefront API (nhóm `api`, không EncryptCookies) đọc được.
        // Cookie "Giao đến" chỉ là mã nước, do JS của theme ghi.
        $middleware->encryptCookies(except: [Maintenance::COOKIE, RequestMarket::COOKIE]);
        $middleware->alias(['vani.inertia' => HandleInertiaRequests::class]);
        // UseAdminLocale trước HandleInertiaRequests: props dùng chung (ngôn ngữ, định dạng tiền, bản dịch Vue) đọc ngôn ngữ lúc chia sẻ.
        $middleware->group('vani.admin', [AdminGate::class, UseAdminLocale::class, HandleInertiaRequests::class]);
        // CurrentContext (actor, locale) phải có TRƯỚC route model binding.
        foreach ([ResolveStaffContext::class, ResolveStorefrontContext::class] as $scopeMiddleware) {
            $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: $scopeMiddleware);
        }
        $middleware->redirectGuestsTo(fn (Request $request): string => AdminPath::matches($request) ? route('admin.login') : '/');
        $middleware->redirectUsersTo(fn (Request $request): string => AdminPath::matches($request) ? route('admin.dashboard') : '/');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash('values.'.StorefrontOrigin::KEYS_SETTING);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        // Vi phạm quy tắc nghiệp vụ (hết hàng, giỏ đã đóng, khoá idempotency trùng…) là phản hồi 4xx bình thường cho khách:
        // ghi mức info, không phải error — đợt flash sale không làm ngập log lỗi và che lỗi thật.
        $exceptions->level(BusinessRuleViolation::class, LogLevel::INFO);
        $exceptions->render(new ApiErrorRenderer);
        $exceptions->render(new WebBusinessRuleRenderer);
        $exceptions->render(new ExpiredCheckoutRenderer);
    })->create();
