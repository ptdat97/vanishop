<?php

declare(strict_types=1);

use Modules\Extension\Application\Hooks\HookManager;
use Modules\Extension\Contracts\PluginDirectory;
use Modules\Shared\Context\Actor;
use Modules\Shared\Context\ActorType;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Support\LocalizedUrls;
use Modules\Shared\Support\MoneyFormatter;
use Modules\Shared\Support\Phones;
use Modules\Tenancy\Contracts\Settings;

/*
| `vani_filter()`: Core phát filter tại kết quả service (ADR-036), qua HookManager nên hook phải khai báo và kết quả được
| kiểm kiểu. Plugin nghe hook bằng `$this->onFilter()`, `onAction()`, `onValidate()`, `onSlot()` của PluginServiceProvider.
*/

if (! function_exists('vani_filter')) {
    /**
     * Áp các filter đã đăng ký lên $value. `vani_filter('vani.service.catalog.product_detail', $product, $slug, $locale)`.
     */
    function vani_filter(string $hook, mixed $value, mixed ...$args): mixed
    {
        return app(HookManager::class)->filter($hook, $value, ...$args);
    }
}

/*
| URL storefront theo ngôn ngữ (ADR-037/038) — cho view theme, view và code plugin. Class trong modules/ dùng
| Modules\Shared\Support\LocalizedUrls trực tiếp.
*/

if (! function_exists('vani_route')) {
    /**
     * URL storefront theo ngôn ngữ hiện hành (hoặc `$locale`): `vani_route('storefront.product', $slug)` → `/san-pham/…`
     * trên trang tiếng Việt, `/en/products/…` trên trang tiếng Anh. Route chưa có bản theo ngôn ngữ → URL mặc định.
     */
    function vani_route(string $name, mixed $parameters = [], ?string $locale = null, bool $absolute = true): string
    {
        return LocalizedUrls::route($name, $parameters, $locale, $absolute);
    }
}

/*
| Helper ngắn cho plugin và theme (ADR-037, danh sách đóng — thêm helper phải sửa ADR). Mỗi helper chỉ lấy một contract
| từ container rồi gọi một phương thức. Class trong modules/ KHÔNG dùng các helper này (inject contract) — arch test chặn.
*/

if (! function_exists('vani_setting')) {
    /**
     * Cấu hình cửa hàng: `vani_setting('core', 'storefront.per_page', 24)`; plugin dùng plugin id làm namespace.
     */
    function vani_setting(string $namespace, string $key, mixed $default = null): mixed
    {
        return app(Settings::class)->get($namespace, $key, $default);
    }
}

if (! function_exists('vani_money')) {
    /**
     * Số tiền (đơn vị nhỏ nhất) theo tiền tệ và định dạng của cửa hàng: `vani_money(250000)` → "250.000 ₫".
     */
    function vani_money(int $amount): string
    {
        return app(MoneyFormatter::class)->formatAmount($amount, (string) config('vanishop.currency'));
    }
}

if (! function_exists('vani_phone')) {
    /**
     * Số điện thoại để hiển thị / điền sẵn vào ô nhập: dạng trong nước theo luật thị trường của cửa hàng
     * (`vani_phone('+84912345678')` → "0912345678"). Chuỗi không đọc được là số điện thoại thì giữ nguyên; null → "".
     */
    function vani_phone(?string $phone): string
    {
        return Phones::display($phone);
    }
}

if (! function_exists('vani_staff')) {
    /**
     * Nhân viên đang thao tác (Admin), null ở nơi khác.
     */
    function vani_staff(): ?Actor
    {
        $context = app(CurrentContext::class);
        $actor = $context->has() ? $context->actor() : null;

        return $actor?->type === ActorType::Staff ? $actor : null;
    }
}

if (! function_exists('vani_asset')) {
    /**
     * URL tài nguyên tĩnh của plugin (manifest `assets`, tên file có hash): `vani_asset('vani.size-chart', 'css/chart.css')`.
     * Chuỗi rỗng khi file không có hoặc chưa publish (`php artisan vani:plugin:cache`).
     */
    function vani_asset(string $pluginId, string $path): string
    {
        return app(PluginDirectory::class)->asset($pluginId, $path) ?? '';
    }
}
