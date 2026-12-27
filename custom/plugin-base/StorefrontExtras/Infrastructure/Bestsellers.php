<?php

declare(strict_types=1);

namespace Plugin\StorefrontExtras\Infrastructure;

use DateTimeImmutable;
use Illuminate\Support\Facades\Cache;
use Modules\Ordering\Contracts\OrderStatistics;

/**
 * Sản phẩm bán chạy (đặc tả §3.1): xếp theo số lượng đã bán trong N ngày (đơn huỷ/dòng huỷ không tính), chỉ sản phẩm còn
 * bán; thiếu dữ liệu → bù sản phẩm mới nhất. Danh sách id cache 1 giờ (không phụ thuộc khách). Bản dùng chung của một request.
 */
final class Bestsellers
{
    public const int DAYS = 30;

    /** Số id giữ trong cache: đủ cho khối 24 thẻ khi có sản phẩm đã ẩn. */
    private const int POOL = 60;

    /** @var array<int, list<int>> số ngày → id đã đọc trong request này */
    private array $idsByDays = [];

    public function __construct(
        private readonly OrderStatistics $statistics,
        private readonly Products $products,
    ) {}

    /**
     * Khai báo trước (Core dựng thẻ cả trang một lần): `$limit` sản phẩm bán chạy đầu, thiếu thì thêm phần bù sản phẩm mới
     * nhất đúng như {@see self::cards()} sẽ lấy khi mọi sản phẩm bán chạy còn hiển thị.
     *
     * @return list<int>
     */
    public function productIds(int $limit, string $locale, int $days = self::DAYS): array
    {
        $ids = $this->top($limit, $days);

        return count($ids) < $limit ? [...$ids, ...$this->products->ids('newest', '', $limit + count($ids), $locale)] : $ids;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function cards(int $limit, string $locale, int $days = self::DAYS): array
    {
        $ids = $this->top(self::POOL, $days);
        // `$limit` id đầu trước (đã dựng sẵn); chỉ khi có sản phẩm đã ẩn mới xét tiếp phần còn lại.
        $products = $this->products->byIds(array_slice($ids, 0, $limit), $locale);
        if (count($products) < $limit && count($ids) > $limit) {
            $products = array_slice([...$products, ...$this->products->byIds(array_slice($ids, $limit), $locale)], 0, $limit);
        }
        if (count($products) < $limit) {
            $taken = array_column($products, 'id');
            foreach ($this->products->from('newest', '', $limit + count($taken), $locale) as $card) {
                if (count($products) < $limit && ! in_array($card['id'], $taken, true)) {
                    $products[] = $card;
                }
            }
        }

        return $products;
    }

    /**
     * Id bán nhiều nhất, không bù. Tươi 1 giờ, sau đó trả bản cũ trong lúc tính lại nền (chống dồn tải, §6b L59).
     *
     * @return list<int>
     */
    public function top(int $limit, int $days = self::DAYS): array
    {
        $this->idsByDays[$days] ??= array_map('intval', Cache::flexible("vani-extras:bestsellers:{$days}", [3600, 7200], fn (): array => array_column(
            $this->statistics->topProducts(new DateTimeImmutable("-{$days} days"), new DateTimeImmutable, self::POOL),
            'product_id',
        ), ['seconds' => 60]));

        return array_slice($this->idsByDays[$days], 0, $limit);
    }
}
