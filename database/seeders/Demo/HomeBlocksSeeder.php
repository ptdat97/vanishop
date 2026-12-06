<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use Illuminate\Database\Seeder;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Storefront\Application\Builder\BuilderEngine;
use Modules\Storefront\Application\PageBlocks;
use RuntimeException;

final class HomeBlocksSeeder extends Seeder
{
    public function run(CurrentContext $context, BuilderEngine $builder, PageBlocks $blocks): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('HomeBlocksSeeder không chạy ở production.');
        }

        $context->runAs(ContextScope::system('demo home blocks seeder'), fn () => $builder->save($this->homeBlocks($blocks)));
    }

    /** @return list<array{type: string, config: array<string, mixed>}> */
    private function homeBlocks(PageBlocks $blocks): array
    {
        $available = $blocks->types();
        $images = DemoCatalog::covers(6);
        $image = fn (int $index): ?int => $images[$index] ?? null;

        $candidates = [
            ['extras_slideshow', ['interval' => 5, 'slides' => [
                ['media' => $image(0), 'title' => 'Thu Đông 2026', 'text' => 'Len, dạ và lụa cho mùa se lạnh', 'link' => '/bo-suu-tap/thu-dong-2026', 'label' => 'Khám phá'],
                ['media' => $image(1), 'title' => 'Đầm cho mọi dịp', 'text' => 'Giảm đến 20% nhiều mẫu', 'link' => '/danh-muc/dam', 'label' => 'Mua ngay'],
                ['media' => $image(2), 'title' => 'Công sở thanh lịch', 'text' => 'Chỉn chu mà vẫn thoải mái', 'link' => '/bo-suu-tap/cong-so-thanh-lich', 'label' => 'Xem bộ sưu tập'],
            ]]],
            ['hero', ['title' => 'Thu Đông 2026', 'subtitle' => 'Len, dạ và lụa cho mùa se lạnh.', 'image' => $image(0), 'link_label' => 'Khám phá', 'link_url' => '/danh-muc/hang-moi-ve']],
            ['extras_features', ['items' => [
                ['icon' => 'truck', 'title' => 'Giao nhanh 2h', 'text' => 'Nội thành TP. HCM'],
                ['icon' => 'return', 'title' => 'Đổi trả 7 ngày', 'text' => 'Đổi size miễn phí'],
                ['icon' => 'shield', 'title' => 'Thanh toán an toàn', 'text' => 'COD, chuyển khoản, VNPay'],
                ['icon' => 'support', 'title' => 'Tư vấn chọn size', 'text' => 'Hotline 1900 6868'],
            ]]],
            ['product_grid', ['title' => 'Hàng mới về', 'source' => 'category', 'slug' => CatalogSeeder::NEW_ARRIVALS, 'limit' => 8]],
            ['extras_banner_grid', ['layout' => '3', 'cells' => [
                ['media' => $image(3), 'title' => 'Đầm', 'link' => '/danh-muc/dam'],
                ['media' => $image(4), 'title' => 'Áo', 'link' => '/danh-muc/ao'],
                ['media' => $image(5), 'title' => 'Chân váy', 'link' => '/danh-muc/chan-vay'],
            ]]],
            ['extras_product_tabs', ['title' => 'Gợi ý cho bạn', 'limit' => 8, 'tabs' => [
                ['label' => 'Đầm', 'source' => 'category', 'value' => 'dam'],
                ['label' => 'Áo', 'source' => 'category', 'value' => 'ao'],
                ['label' => 'Chân váy', 'source' => 'category', 'value' => 'chan-vay'],
            ]]],
            ['extras_bestsellers', ['title' => 'Bán chạy', 'limit' => 4, 'days' => '30']],
            ['lookbook_latest', ['title' => 'Lookbook', 'limit' => 3]],
            ['cms_latest_posts', ['title' => 'Tin tức & phối đồ', 'limit' => 3]],
        ];

        $result = [];
        foreach ($candidates as [$type, $config]) {
            if (! isset($available[$type]) || ($type === 'hero' && isset($available['extras_slideshow']))) {
                continue;
            }
            $result[] = ['type' => $type, 'config' => $config];
        }

        return $result;
    }
}
