<?php

declare(strict_types=1);

namespace Plugin\StorefrontExtras\Infrastructure\Blocks;

use DateTimeImmutable;
use Illuminate\Support\Facades\Cache;
use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Ordering\Contracts\OrderStatistics;
use Modules\Storefront\Contracts\PrefetchesProductCards;
use Modules\Storefront\Contracts\StorefrontBlock;
use Plugin\StorefrontExtras\Infrastructure\Products;

/**
 * Bán chạy (đặc tả §3.1): xếp theo số lượng đã bán trong N ngày (đơn huỷ/dòng huỷ không tính), chỉ sản phẩm còn bán;
 * thiếu dữ liệu → bù sản phẩm mới nhất. Danh sách id cache 1 giờ (không phụ thuộc khách).
 */
final class BestsellersBlock implements PrefetchesProductCards, StorefrontBlock
{
    /** @var array<int, list<int>> số ngày → id đã đọc; khối được tạo mới mỗi lần dựng trang nên không giữ qua request */
    private array $idsByDays = [];

    public function __construct(
        private readonly OrderStatistics $statistics,
        private readonly Products $products,
    ) {}

    public function type(): string
    {
        return 'extras_bestsellers';
    }

    public function label(): string
    {
        return __('vani-storefront-extras::texts.bestsellers_block.best_sellers');
    }

    public function fields(): array
    {
        return [
            FieldDefinition::string('title', __('vani-storefront-extras::texts.bestsellers_block.title'), max: 120),
            FieldDefinition::int('limit', __('vani-storefront-extras::texts.bestsellers_block.number_products_1_24'), help: __('vani-storefront-extras::texts.bestsellers_block.default_8')),
            FieldDefinition::select('days', __('vani-storefront-extras::texts.bestsellers_block.calculated_over'), ['7' => __('vani-storefront-extras::texts.bestsellers_block.text_7_days'), '30' => __('vani-storefront-extras::texts.bestsellers_block.text_30_days'), '90' => __('vani-storefront-extras::texts.bestsellers_block.text_90_days')]),
        ];
    }

    /**
     * Khai báo trước (Core dựng thẻ cả trang một lần): `limit` sản phẩm bán chạy đầu, thiếu thì thêm phần bù sản phẩm mới
     * nhất đúng như `resolve()` sẽ lấy khi mọi sản phẩm bán chạy còn hiển thị.
     */
    public function productIds(array $config, string $locale): array
    {
        $limit = self::limit($config);
        $ids = array_slice($this->bestsellerIds($config), 0, $limit);

        return count($ids) < $limit ? [...$ids, ...$this->products->ids('newest', '', $limit + count($ids), $locale)] : $ids;
    }

    public function resolve(array $config, string $locale): array
    {
        $limit = self::limit($config);
        $ids = array_slice($this->bestsellerIds($config), 0, 60);
        // `limit` id đầu trước (đã dựng sẵn); chỉ khi có sản phẩm đã ẩn mới xét tiếp phần còn lại.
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

        return ['title' => (string) ($config['title'] ?? ''), 'products' => $products];
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private static function limit(array $config): int
    {
        return max(1, min(24, (int) ($config['limit'] ?? 8) ?: 8));
    }

    /**
     * Tươi 1 giờ, sau đó trả bản cũ trong lúc tính lại nền (chống dồn tải, §6b L59). `productIds()` và `resolve()` của
     * cùng lần dựng trang chỉ đọc cache một lần.
     *
     * @param  array<string, mixed>  $config
     * @return list<int>
     */
    private function bestsellerIds(array $config): array
    {
        $days = in_array((string) ($config['days'] ?? '30'), ['7', '30', '90'], true) ? (int) $config['days'] : 30;

        return $this->idsByDays[$days] ??= array_map('intval', Cache::flexible("vani-extras:bestsellers:{$days}", [3600, 7200], fn (): array => array_column(
            $this->statistics->topProducts(new DateTimeImmutable("-{$days} days"), new DateTimeImmutable, 60),
            'product_id',
        ), ['seconds' => 60]));
    }

    public function view(): string
    {
        return 'vani-storefront-extras::blocks.products';
    }
}
