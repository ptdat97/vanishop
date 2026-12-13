<?php

declare(strict_types=1);

namespace Plugin\StoreContents\Database;

use Modules\Extension\Contracts\DemoContent;
use Modules\Extension\Contracts\DemoStore;
use Modules\Shared\Support\StoreLocale;
use Modules\Tenancy\Contracts\Settings;
use Plugin\StoreContents\Infrastructure\ExtraContent;
use Plugin\StoreContents\Persistence\Banner;
use Plugin\StoreContents\StoreContentsServiceProvider;

/**
 * Dữ liệu demo (DemoSeeder, không chạy ở production): thanh thông báo, hộp ưu đãi, điểm nổi bật của 8 sản phẩm đầu,
 * banner đầu trang danh mục "dam", "ao". Chạy lại không ghi đè nội dung cửa hàng đã tự cấu hình.
 */
final class StoreContentsDemoContent implements DemoContent
{
    public function __construct(private readonly Settings $settings, private readonly ExtraContent $content) {}

    public function seed(DemoStore $store): void
    {
        $locale = StoreLocale::default();
        $group = StoreContentsServiceProvider::ID;
        // get() trả mặc định nên dùng explicit() để biết cửa hàng đã tự cấu hình chưa.
        if (! array_key_exists('announcement_enabled', $this->settings->explicit($group))) {
            $this->settings->set($group, 'announcement_enabled', true);
            $this->settings->set($group, "announcement_lines.{$locale}", "Miễn phí giao hàng cho đơn từ **500.000 ₫**\nNhập mã **CHAO10** giảm 10% đơn đầu tiên\nĐổi trả trong 7 ngày — [xem chính sách](/trang/chinh-sach-doi-tra)");
            $this->settings->set($group, 'promo_box_enabled', true);
            $this->settings->set($group, "promo_box_markdown.{$locale}", '**Ưu đãi:** nhập mã **GIAM50K** giảm 50.000 ₫ · Miễn phí giao từ 500.000 ₫ · Đổi size miễn phí trong 7 ngày.');
        }

        foreach (array_slice($store->productIds(), 0, 8) as $productId) {
            if ($this->content->productForm($productId)[ExtraContent::highlightKey($locale)] === '') {
                $this->content->saveProduct($productId, [ExtraContent::highlightKey($locale) => "Chất liệu mềm, thoáng mát\nĐường may tỉ mỉ, không xù\nĐổi size miễn phí trong 7 ngày"]);
            }
        }

        $banners = ['dam' => ['Đầm cho mọi dịp', 'Từ công sở tới dạo phố — **giảm 20%** nhiều mẫu.', 0], 'ao' => ['Áo dễ phối', 'Sơ mi lụa, len mỏng, blazer dáng dài.', 3]];
        foreach ($banners as $slug => [$title, $markdown, $offset]) {
            $category = $store->categoryId($slug);
            if ($category === null || Banner::query()->where('subject_type', 'category')->where('subject_id', $category)->exists()) {
                continue;
            }
            $this->content->saveBanner(null, 'category', (int) $category, [
                'content' => [$locale => ['title' => $title, 'markdown' => $markdown, 'button_text' => 'Xem bộ sưu tập']],
                'button_url' => '/bo-suu-tap/thu-dong-2026', 'desktop_media_id' => $store->covers(1, $offset)[0] ?? null, 'active' => true,
            ]);
        }
    }

    public function links(): array
    {
        return [];
    }

    public function homeBlocks(DemoStore $store): array
    {
        return [];
    }
}
