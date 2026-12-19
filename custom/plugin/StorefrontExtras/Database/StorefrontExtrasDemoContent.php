<?php

declare(strict_types=1);

namespace Plugin\StorefrontExtras\Database;

use Modules\Extension\Contracts\DemoContent;
use Modules\Extension\Contracts\DemoStore;

/** Khối trang chủ demo của plugin: trình chiếu, cam kết, lưới banner danh mục, tab sản phẩm, bán chạy. */
final class StorefrontExtrasDemoContent implements DemoContent
{
    public function seed(DemoStore $store): void {}

    public function links(): array
    {
        return [];
    }

    public function homeBlocks(DemoStore $store): array
    {
        $images = $store->productImages();
        $image = fn (string $code, int $index = 0): ?int => $images[$code][$index] ?? null;

        return [
            ['type' => 'extras_slideshow', 'position' => 10, 'config' => ['interval' => 5, 'slides' => [
                ['media' => $image('VS-S01'), 'title' => 'Set phối sẵn', 'text' => 'Mua cả set rẻ hơn mua lẻ, giao trong một kiện', 'link' => '/danh-muc/set-do', 'label' => 'Xem set'],
                ['media' => $image('VS-D02'), 'title' => 'Đầm cho mọi dịp', 'text' => 'Từ bàn làm việc tới buổi hẹn', 'link' => '/danh-muc/dam', 'label' => 'Mua ngay'],
                ['media' => $image('VS-S04'), 'title' => 'Công sở thanh lịch', 'text' => 'Chỉn chu mà vẫn thoải mái', 'link' => '/bo-suu-tap/cong-so-thanh-lich', 'label' => 'Xem bộ sưu tập'],
            ]]],
            ['type' => 'extras_features', 'position' => 20, 'config' => ['items' => [
                ['icon' => 'truck', 'title' => 'Giao nhanh 2h', 'text' => 'Nội thành TP. HCM'],
                ['icon' => 'return', 'title' => 'Đổi trả 7 ngày', 'text' => 'Đổi size miễn phí'],
                ['icon' => 'shield', 'title' => 'Thanh toán an toàn', 'text' => 'COD, chuyển khoản'],
                ['icon' => 'support', 'title' => 'Tư vấn chọn size', 'text' => 'Hotline 1900 6868'],
            ]]],
            ['type' => 'extras_banner_grid', 'position' => 40, 'config' => ['layout' => '3', 'cells' => [
                ['media' => $image('VS-D04'), 'title' => 'Đầm', 'link' => '/danh-muc/dam'],
                ['media' => $image('VS-A02'), 'title' => 'Áo', 'link' => '/danh-muc/ao'],
                ['media' => $image('VS-V03'), 'title' => 'Chân váy', 'link' => '/danh-muc/chan-vay'],
            ]]],
            ['type' => 'extras_product_tabs', 'position' => 50, 'config' => ['title' => 'Gợi ý cho bạn', 'limit' => 8, 'tabs' => [
                ['label' => 'Set đồ', 'source' => 'category', 'value' => 'set-do'],
                ['label' => 'Đầm', 'source' => 'category', 'value' => 'dam'],
                ['label' => 'Áo', 'source' => 'category', 'value' => 'ao'],
            ]]],
            ['type' => 'extras_bestsellers', 'position' => 60, 'config' => ['title' => 'Bán chạy', 'limit' => 4, 'days' => '30']],
        ];
    }
}
