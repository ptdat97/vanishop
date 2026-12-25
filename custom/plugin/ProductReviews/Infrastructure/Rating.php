<?php

declare(strict_types=1);

namespace Plugin\ProductReviews\Infrastructure;

use Illuminate\Support\Facades\App;

final class Rating
{
    /** Điểm trung bình một chữ số lẻ, dấu thập phân theo ngôn ngữ đang xem: 4.6 → "4,6" (vi), "4.6" (en). */
    public static function label(float $average): string
    {
        return number_format($average, 1, (string) __('vani-product-reviews::storefront.decimal', locale: App::getLocale()), '');
    }
}
