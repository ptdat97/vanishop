<?php

declare(strict_types=1);

namespace Plugin\StorefrontExtras\Database;

use Modules\Catalog\Contracts\CatalogLookup;
use Modules\Extension\Contracts\DemoContent;
use Modules\Extension\Contracts\DemoStore;
use Modules\Shared\Support\StoreLocale;

/**
 * Khối trang chủ demo của plugin: trình chiếu hết chiều ngang, cam kết có link, hàng mới về, ô danh mục lớn, dải bộ sưu tập, tab sản phẩm,
 * dải bán chạy, lưới chất liệu nền tối, dải câu chuyện phối đồ.
 */
final class StorefrontExtrasDemoContent implements DemoContent
{
    public function __construct(private readonly CatalogLookup $catalog) {}

    public function seed(DemoStore $store): void {}

    public function links(): array
    {
        return [];
    }

    public function homeBlocks(DemoStore $store): array
    {
        $images = $store->productImages();
        $image = fn (string $code, int $index = 0): ?int => $images[$code][$index] ?? null;
        $collections = array_map(fn (array $found): array => ['collection' => (string) $found['id']], $this->catalog->search('collection', '', StoreLocale::default(), 10));
        $story = fn (string $code, string $title, string $text, string $link = '', int $index = 0): array => ['media' => $image($code, $index), 'title' => $title, 'text' => $text, 'link' => $link];
        $category = fn (string $slug): string => (string) $store->categoryId($slug);

        return [
            ['type' => 'extras_slideshow', 'position' => 10, 'config' => ['layout' => 'cover', 'interval' => 5, 'slides' => [
                ['media' => $image('VS-S01'), 'title' => 'Set phối sẵn', 'text' => 'Mua cả set rẻ hơn mua lẻ, giao trong một kiện', 'link' => '/danh-muc/set-do', 'label' => 'Xem set'],
                ['media' => $image('VS-D02'), 'title' => 'Đầm cho mọi dịp', 'text' => 'Từ bàn làm việc tới buổi hẹn', 'link' => '/danh-muc/dam', 'label' => 'Mua ngay'],
                ['media' => $image('VS-S04'), 'title' => 'Công sở thanh lịch', 'text' => 'Chỉn chu mà vẫn thoải mái', 'link' => '/bo-suu-tap/cong-so-thanh-lich', 'label' => 'Xem bộ sưu tập'],
            ]]],
            ['type' => 'extras_features', 'position' => 20, 'config' => ['items' => [
                ['icon' => 'truck', 'title' => 'Giao nhanh 2h', 'text' => 'Nội thành TP. HCM', 'link' => '/tra-cuu-don'],
                ['icon' => 'return', 'title' => 'Đổi trả 7 ngày', 'text' => 'Đổi size miễn phí'],
                ['icon' => 'shield', 'title' => 'Thanh toán an toàn', 'text' => 'COD, chuyển khoản'],
                ['icon' => 'support', 'title' => 'Tư vấn chọn size', 'text' => 'Hotline 1900 6868', 'link' => 'https://zalo.me/19006868'],
            ]]],
            ['type' => 'extras_product_rail', 'position' => 30, 'config' => ['title' => 'Hàng mới về', 'source' => 'category', 'value' => 'hang-moi-ve', 'limit' => 8, 'layout' => 'grid']],
            ['type' => 'extras_category_tiles', 'position' => 40, 'config' => ['title' => 'Mua theo danh mục', 'tiles' => [
                ['category' => $category('nu'), 'media' => $image('VS-D04')],
                ['category' => $category('set-do'), 'media' => $image('VS-S01')],
            ]]],
            ...($collections === [] ? [] : [['type' => 'extras_collection_rail', 'position' => 45, 'config' => ['title' => 'Bộ sưu tập', 'collections' => $collections, 'links' => [['label' => 'Xem tất cả', 'link' => '/bo-suu-tap']]]]]),
            ['type' => 'extras_product_tabs', 'position' => 50, 'config' => ['title' => 'Gợi ý cho bạn', 'limit' => 8, 'tabs' => [
                ['label' => 'Set đồ', 'source' => 'category', 'value' => 'set-do'],
                ['label' => 'Đầm', 'source' => 'category', 'value' => 'dam'],
                ['label' => 'Áo', 'source' => 'category', 'value' => 'ao'],
            ]]],
            ['type' => 'extras_product_rail', 'position' => 60, 'config' => ['overline' => '30 ngày qua', 'title' => 'Bán chạy', 'source' => 'bestsellers', 'limit' => 12, 'tone' => 'warm', 'links' => [
                ['label' => 'Đầm', 'link' => '/danh-muc/dam'],
                ['label' => 'Áo', 'link' => '/danh-muc/ao'],
            ]]],
            ['type' => 'extras_story_grid', 'position' => 65, 'config' => ['overline' => 'Chất liệu', 'title' => 'Vải tốt, mặc lâu', 'layout' => 'mosaic', 'tone' => 'dark', 'stories' => [
                $story('VS-A04', 'Lụa', 'Mềm, rũ nhẹ và mát tay, cho sơ mi đi làm lẫn đầm đi tiệc.', '/tim-kiem?q=lụa'),
                $story('VS-Q01', 'Linen', 'Thoáng, thấm hút tốt'),
                $story('VS-A02', 'Dệt kim', 'Co giãn, giữ dáng'),
                $story('VS-A05', 'Organza', 'Nhẹ, đứng phom'),
                $story('VS-V03', 'Denim', 'Bền, càng mặc càng mềm'),
                $story('VS-D05', 'Tweed', 'Dày dặn, sang trọng'),
                $story('VS-D03', 'Voan', 'Bay và thoáng'),
            ]]],
            ['type' => 'extras_story_grid', 'position' => 75, 'config' => ['title' => 'Phối đồ mỗi ngày', 'layout' => 'rail', 'stories' => [
                $story('VS-S01', 'Dạo biển', 'Áo cổ tàu, quần short, khăn lụa', '/danh-muc/set-do'),
                $story('VS-S02', 'Xuống phố', 'Áo len sọc và chân váy jean', '/danh-muc/set-do'),
                $story('VS-S03', 'Cuối tuần', 'Polo dệt kim, quần ống rộng', '/danh-muc/quan'),
                $story('VS-S04', 'Đi làm', 'Sơ mi lụa và chân váy bút chì', '/bo-suu-tap/cong-so-thanh-lich'),
                $story('VS-S05', 'Dự tiệc', 'Organza xếp vai, chân váy xoè', '/danh-muc/set-do'),
            ]]],
        ];
    }
}
