<?php

declare(strict_types=1);

use Modules\Shared\Support\LocalizedUrls;
use Modules\Shared\Support\MoneyFormatter;
use Modules\Shared\Support\Phones;
use Modules\Shared\Support\StoreClock;

/*
| Hàm toàn cục cho view Blade của theme và plugin (ADR-037) — view không inject được và view plugin không gọi lớp Core.
| Danh sách đóng: thêm hàm phải sửa ADR-037 và arch test. Mỗi hàm chỉ gọi một phương thức của Core, không nghiệp vụ, không
| truy vấn. Class PHP (module, plugin) KHÔNG dùng: gọi thẳng LocalizedUrls / Phones / StoreClock hoặc inject MoneyFormatter.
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

if (! function_exists('vani_number')) {
    /**
     * Số nguyên (điểm, số lượng) với dấu nhóm nghìn của cửa hàng: `vani_number(1250000)` → "1.250.000" (VN).
     * Tiền không dùng hàm này: in `formatted` có sẵn trong dữ liệu.
     */
    function vani_number(int $value): string
    {
        return app(MoneyFormatter::class)->number($value);
    }
}

if (! function_exists('vani_date')) {
    /**
     * Thời điểm (ISO-8601 hoặc UTC như cột DB) theo múi giờ và định dạng của cửa hàng: `vani_date($at)` → "17/12/2026";
     * `$kind` là `date`, `datetime`, `datetime_seconds`, `short_datetime` (`vanishop.locale.formats`). null/"" → "".
     */
    function vani_date(DateTimeInterface|string|null $at, string $kind = 'date'): string
    {
        return StoreClock::format($at, $kind) ?? '';
    }
}
