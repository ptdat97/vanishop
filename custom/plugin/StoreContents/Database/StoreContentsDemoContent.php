<?php

declare(strict_types=1);

namespace Plugin\StoreContents\Database;

use Modules\Extension\Contracts\DemoContent;
use Modules\Extension\Contracts\DemoStore;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Support\StoreLocale;
use Plugin\StoreContents\Infrastructure\ExtraContent;
use Plugin\StoreContents\Persistence\Banner;
use Plugin\StoreContents\StoreContentsServiceProvider;

/**
 * Dữ liệu demo (DemoSeeder, không chạy ở production): thanh thông báo, hộp ưu đãi, điểm nổi bật của 8 sản phẩm đầu,
 * banner đầu trang danh mục "dam", "set-do", "ao". Chạy lại không ghi đè nội dung cửa hàng đã tự cấu hình.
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
                $this->content->saveProduct($productId, [ExtraContent::highlightKey($locale) => "May tại xưởng ở TP. Hồ Chí Minh\nĐường may kỹ, có tem mác chính hãng\nĐổi size miễn phí trong 7 ngày"]);
            }
        }

        $banners = [
            'dam' => ['Đầm cho mọi dịp', 'Từ bàn làm việc tới buổi hẹn, **may tại xưởng** ở TP. Hồ Chí Minh.', 'VS-D04', '/bo-suu-tap/mac-dep-mot-mon'],
            'set-do' => ['Set phối sẵn', 'Mua cả set **rẻ hơn 10–15%** so với mua lẻ từng món.', 'VS-S02', '/bo-suu-tap/mac-dep-mot-mon'],
            'ao' => ['Áo dễ phối', 'Sơ mi lụa, polo dệt kim, áo thun cotton.', 'VS-A02', '/bo-suu-tap/cong-so-thanh-lich'],
        ];
        $images = $store->productImages();
        foreach ($banners as $slug => [$title, $markdown, $code, $link]) {
            $category = $store->categoryId($slug);
            if ($category === null || Banner::query()->where('subject_type', 'category')->where('subject_id', $category)->exists()) {
                continue;
            }
            $this->content->saveBanner(null, 'category', (int) $category, [
                'content' => [$locale => ['title' => $title, 'markdown' => $markdown, 'button_text' => 'Xem bộ sưu tập']],
                'button_url' => $link, 'desktop_media_id' => $images[$code][1] ?? $images[$code][0] ?? null, 'active' => true,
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
