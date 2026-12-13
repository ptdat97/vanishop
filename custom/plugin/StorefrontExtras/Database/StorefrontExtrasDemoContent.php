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
        $images = $store->covers(6);
        $image = fn (int $index): ?int => $images[$index] ?? null;

        return [
            ['type' => 'extras_slideshow', 'position' => 10, 'config' => ['interval' => 5, 'slides' => [
                ['media' => $image(0), 'title' => 'Thu Đông 2026', 'text' => 'Len, dạ và lụa cho mùa se lạnh', 'link' => '/bo-suu-tap/thu-dong-2026', 'label' => 'Khám phá'],
                ['media' => $image(1), 'title' => 'Đầm cho mọi dịp', 'text' => 'Giảm đến 20% nhiều mẫu', 'link' => '/danh-muc/dam', 'label' => 'Mua ngay'],
                ['media' => $image(2), 'title' => 'Công sở thanh lịch', 'text' => 'Chỉn chu mà vẫn thoải mái', 'link' => '/bo-suu-tap/cong-so-thanh-lich', 'label' => 'Xem bộ sưu tập'],
            ]]],
            ['type' => 'extras_features', 'position' => 20, 'config' => ['items' => [
                ['icon' => 'truck', 'title' => 'Giao nhanh 2h', 'text' => 'Nội thành TP. HCM'],
                ['icon' => 'return', 'title' => 'Đổi trả 7 ngày', 'text' => 'Đổi size miễn phí'],
                ['icon' => 'shield', 'title' => 'Thanh toán an toàn', 'text' => 'COD, chuyển khoản, VNPay'],
                ['icon' => 'support', 'title' => 'Tư vấn chọn size', 'text' => 'Hotline 1900 6868'],
            ]]],
            ['type' => 'extras_banner_grid', 'position' => 40, 'config' => ['layout' => '3', 'cells' => [
                ['media' => $image(3), 'title' => 'Đầm', 'link' => '/danh-muc/dam'],
                ['media' => $image(4), 'title' => 'Áo', 'link' => '/danh-muc/ao'],
                ['media' => $image(5), 'title' => 'Chân váy', 'link' => '/danh-muc/chan-vay'],
            ]]],
            ['type' => 'extras_product_tabs', 'position' => 50, 'config' => ['title' => 'Gợi ý cho bạn', 'limit' => 8, 'tabs' => [
                ['label' => 'Đầm', 'source' => 'category', 'value' => 'dam'],
                ['label' => 'Áo', 'source' => 'category', 'value' => 'ao'],
                ['label' => 'Chân váy', 'source' => 'category', 'value' => 'chan-vay'],
            ]]],
            ['type' => 'extras_bestsellers', 'position' => 60, 'config' => ['title' => 'Bán chạy', 'limit' => 4, 'days' => '30']],
        ];
    }
}
