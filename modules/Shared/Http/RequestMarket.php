<?php

declare(strict_types=1);

namespace Modules\Shared\Http;

use Illuminate\Http\Request;
use Modules\Shared\Contracts\Data\Market;
use Modules\Shared\Contracts\Markets;

/**
 * Thị trường của một request storefront (ADR-061 §2): header `X-Vani-Market` (chỉ Storefront API), rồi nước khách chọn ở "Giao
 * đến" (cookie), rồi mặc định của ngôn ngữ đang xem. Không đoán theo IP. Mã lạ hoặc thị trường đang tắt thì bỏ qua.
 */
final class RequestMarket
{
    public const string HEADER = 'X-Vani-Market';

    /** Mã nước ISO; theme ghi bằng JS nên không mã hoá (`bootstrap/app.php`). */
    public const string COOKIE = 'vani_ship_to';

    public function __construct(private readonly Markets $markets) {}

    /**
     * @param  bool  $api  trang HTML bỏ qua header: `Vary` của trang không có header này nên cache dùng chung sẽ lẫn thị trường
     */
    public function resolve(Request $request, string $locale, bool $api): Market
    {
        $header = $api ? $request->headers->get(self::HEADER) : null;
        $country = $request->cookies->get(self::COOKIE);

        return (is_string($header) ? $this->markets->find($header) : null)
            ?? (is_string($country) ? $this->markets->forCountry($country) : null)
            ?? $this->markets->forLocale($locale);
    }

    /**
     * Nội dung chỉ phụ thuộc URL và các header trong `Vary` nên CDN dùng chung được; khách đã đổi "Giao đến" sang thị trường
     * khác mặc định thì không.
     */
    public function sharedByUrl(Request $request, Market $market, string $locale, bool $api): bool
    {
        return ($api && $market->code === $request->headers->get(self::HEADER)) || $market->code === $this->markets->forLocale($locale)->code;
    }
}
