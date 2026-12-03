<?php

declare(strict_types=1);

namespace Modules\Storefront\Contracts;

use Closure;
use DateTimeInterface;
use Illuminate\Http\Request;
use Modules\Shared\Contracts\PluginApi;

/** Mốc thay đổi sớm nhất của nội dung HTML trong request hiện tại. */
#[PluginApi]
final class PublicPageExpiry
{
    private const string ATTRIBUTE = 'vani.public_page_expires_at';

    public static function limit(Request $request, DateTimeInterface $at): void
    {
        $request->attributes->set(self::ATTRIBUTE, min($at->getTimestamp(), self::timestamp($request) ?? PHP_INT_MAX));
    }

    /**
     * Chạy `$run` với mốc riêng (0.5.128): trả kết quả và mốc `$run` đặt (null = không đặt); mốc của request vẫn là mốc
     * sớm nhất của cả hai. Dùng khi lưu dữ liệu để dùng lại ở trang khác (`SharedPageData`).
     *
     * @template T
     *
     * @param  Closure(): T  $run
     * @return array{0: T, 1: ?int}
     */
    public static function capture(Request $request, Closure $run): array
    {
        $outer = self::timestamp($request);
        $request->attributes->remove(self::ATTRIBUTE);
        $own = null;
        try {
            $result = $run();
            $own = self::timestamp($request);
        } finally {
            $merged = min($outer ?? PHP_INT_MAX, self::timestamp($request) ?? PHP_INT_MAX);
            $request->attributes->remove(self::ATTRIBUTE);
            if ($merged !== PHP_INT_MAX) {
                $request->attributes->set(self::ATTRIBUTE, $merged);
            }
        }

        return [$result, $own];
    }

    public static function timestamp(Request $request): ?int
    {
        return $request->attributes->get(self::ATTRIBUTE);
    }
}
