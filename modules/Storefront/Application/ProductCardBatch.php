<?php

declare(strict_types=1);

namespace Modules\Storefront\Application;

use Closure;
use Modules\Catalog\Contracts\Data\ProductFilters;

/**
 * Thẻ sản phẩm dựng theo lô cho một lượt dựng trang (§6b L66): `PageBlocks` mở lô, `ProductViews` ghi/đọc thẻ và id theo
 * bộ lọc. Lô chỉ sống trong lúc dựng các khối — đóng lô thì bỏ hết, request/job sau không thấy thẻ cũ. Đăng ký `scoped`.
 */
final class ProductCardBatch
{
    private ?string $locale = null;

    /** @var array<int, array<string, mixed>|null> id → thẻ (null = sản phẩm không hiển thị) */
    private array $cards = [];

    /** @var array<string, list<int>> */
    private array $ids = [];

    public function active(string $locale): bool
    {
        return $this->locale === $locale;
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $run
     * @return T
     */
    public function open(string $locale, Closure $run): mixed
    {
        if ($this->locale !== null) {
            return $run(); // lồng nhau (khối render khối): dùng lô đang mở
        }
        $this->locale = $locale;
        try {
            return $run();
        } finally {
            $this->locale = null;
            $this->cards = [];
            $this->ids = [];
        }
    }

    /**
     * @param  list<int>  $productIds
     * @return list<int> id chưa có trong lô
     */
    public function missing(array $productIds): array
    {
        return array_values(array_filter(array_unique($productIds), fn (int $id): bool => ! array_key_exists($id, $this->cards)));
    }

    /**
     * @param  list<int>  $requested
     * @param  list<array<string, mixed>>  $cards  thẻ của các id hiển thị trong `$requested`
     */
    public function put(array $requested, array $cards): void
    {
        foreach ($requested as $id) {
            $this->cards[$id] = null;
        }
        foreach ($cards as $card) {
            $this->cards[(int) $card['id']] = $card;
        }
    }

    /**
     * @param  list<int>  $productIds
     * @return list<array<string, mixed>> theo thứ tự id, bỏ sản phẩm không hiển thị
     */
    public function cards(array $productIds): array
    {
        return array_values(array_filter(array_map(fn (int $id): ?array => $this->cards[$id] ?? null, $productIds)));
    }

    /**
     * Id theo bộ lọc, nhớ trong lô. Khoá bỏ `now`: khai báo và `resolve()` của cùng khối gọi `now()` cách nhau vài ms.
     *
     * @param  Closure(): list<int>  $query
     * @return list<int>
     */
    public function ids(ProductFilters $filters, string $locale, Closure $query): array
    {
        if (! $this->active($locale)) {
            return $query();
        }

        return $this->ids[serialize(['now' => null] + get_object_vars($filters))] ??= $query();
    }
}
