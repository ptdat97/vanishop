<?php

declare(strict_types=1);

namespace Plugin\Cms\Database;

use Modules\Catalog\Contracts\MediaDirectory;
use Modules\Extension\Contracts\DemoContent;
use Modules\Extension\Contracts\DemoStore;
use Plugin\Cms\Application\PolicyVersions;
use Plugin\Cms\Infrastructure\CmsMedia;
use Plugin\Cms\Persistence\Category as NewsCategory;
use Plugin\Cms\Persistence\Page;
use Plugin\Cms\Persistence\Post;

final class CmsDemoContent implements DemoContent
{
    public function __construct(private readonly MediaDirectory $media, private readonly PolicyVersions $policies) {}

    public function seed(DemoStore $store): void
    {
        $this->pages();
        if ($this->policies->currentNumber() === null) {
            $this->policies->publish(null);
        }
        $this->posts($this->media, $store);
    }

    public function links(): array
    {
        $slugs = [
            'about' => 'gioi-thieu', 'size_guide' => 'huong-dan-chon-size', 'terms' => 'dieu-khoan-giao-dich', 'payment' => 'chinh-sach-gia-thanh-toan',
            'shipping' => 'chinh-sach-giao-hang', 'returns' => 'chinh-sach-doi-tra', 'privacy' => 'chinh-sach-bao-mat', 'complaints' => 'giai-quyet-khieu-nai',
        ];
        $pages = Page::query()->whereIn('slug', array_values($slugs))->pluck('id', 'slug');
        $links = ['news' => ['type' => 'url', 'value' => '/tin-tuc']];
        foreach ($slugs as $key => $slug) {
            if (isset($pages[$slug])) {
                $links[$key] = ['type' => 'page', 'value' => (string) $pages[$slug]];
            }
        }

        return $links;
    }

    private function pages(): void
    {
        $pages = [
            'gioi-thieu' => ['Giới thiệu Vani Studio', "Vani Studio là thương hiệu thời trang nữ thiết kế tại Việt Nam.\n\n## Chúng tôi làm gì\n\n- Thiết kế **tối giản, dễ phối**, mặc được nhiều mùa.\n- Chất liệu chọn kỹ: lụa, linen, cotton, dệt kim.\n- May tại xưởng ở TP. Hồ Chí Minh.", false],
            'huong-dan-chon-size' => ['Hướng dẫn chọn size', "Xem **Bảng size** ở trang từng sản phẩm, hoặc nhập chiều cao/cân nặng để được gợi ý size.\n\n| Size | Ngực | Eo |\n|---|---|---|\n| S | 80–84 | 62–66 |\n| M | 84–88 | 66–70 |\n| L | 88–92 | 70–74 |", false],
        ];
        foreach (CmsDemoPolicies::pages() as $slug => [$title, $body]) {
            $pages[$slug] = [$title, $body, true];
        }
        $position = 0;
        foreach ($pages as $slug => [$title, $body, $footer]) {
            $content = ['title' => $title, 'body' => $body, 'show_in_footer' => $footer, 'requires_consent' => in_array($slug, CmsDemoPolicies::REQUIRES_CONSENT, true), 'sort_order' => $position++];
            $page = Page::query()->firstOrCreate(['slug' => $slug], [...$content, 'status' => 'published', 'published_at' => now()->subDays(30), 'show_in_header' => false]);
            // Chạy lại seed: trang chưa ai sửa thì theo bản mẫu mới; giữ mốc thời gian để lần sau vẫn nhận ra. Trang đã sửa giữ nguyên.
            if (! $page->wasRecentlyCreated && $page->updated_at?->equalTo($page->getAttribute('created_at'))) {
                Page::withoutTimestamps(fn () => $page->update($content));
            }
        }
    }

    private function posts(MediaDirectory $media, DemoStore $store): void
    {
        $categories = [];
        foreach (['xu-huong' => 'Xu hướng', 'phoi-do' => 'Phối đồ'] as $slug => $name) {
            $categories[$slug] = NewsCategory::query()->firstOrCreate(['slug' => $slug], ['name' => $name, 'sort_order' => count($categories)])->id;
        }
        // [slug, tiêu đề, chuyên mục, tóm tắt, nội dung, mã sản phẩm trong bài (ảnh bìa lấy từ mã đầu)].
        $posts = [
            ['mua-ca-set-hay-mua-le', 'Mua cả set hay mua lẻ từng món?', 'phoi-do', 'Set bán một giá, đến tay trong một kiện. Khi nào nên mua lẻ?', "## Mua cả set khi\n\nBạn mặc **cùng một size** cho áo và quần hoặc chân váy. Set rẻ hơn mua lẻ 10–15%.\n\n## Mua lẻ khi\n\nBạn cần hai size khác nhau, hoặc đã có sẵn một món. Mỗi món trong set đều có trang riêng.", ['VS-S01', 'VS-S02', 'VS-S04']],
            ['3-cach-that-khan-lua-vuong', '3 cách thắt khăn lụa vuông', 'phoi-do', 'Một chiếc khăn, ba kiểu: thắt cổ, buộc cạp quần, quấn quai túi.', "## 1. Thắt cổ\n\nGấp chéo, vòng qua cổ, thắt nút lệch một bên.\n\n## 2. Buộc cạp quần\n\nLuồn qua hai đai bên hông để làm điểm nhấn cho quần short hoặc váy jean.\n\n## 3. Quấn quai túi\n\nQuấn từ một đầu quai, thắt nơ ở đầu kia.", ['VS-K01', 'VS-Q01', 'VS-V03']],
            ['bi-quyet-chon-chan-vay', 'Chọn chân váy theo dáng người', 'xu-huong', 'Bút chì, xoè hay chữ A dài: chọn đúng dáng giúp bạn cao và gọn hơn.', "- **Bút chì**: tôn eo và hông, hợp đi làm.\n- **Xoè nhiều mảnh**: che hông, hợp dự tiệc.\n- **Chữ A dài**: kéo dài chân khi phối áo lửng.", ['VS-V02', 'VS-V01', 'VS-V03']],
        ];
        $images = $store->productImages();
        foreach ($posts as $index => [$slug, $title, $category, $excerpt, $body, $codes]) {
            if (Post::query()->where('slug', $slug)->exists()) {
                continue;
            }
            $post = Post::query()->create([
                'slug' => $slug, 'title' => $title, 'excerpt' => $excerpt, 'body' => $body, 'status' => 'published',
                'published_at' => now()->subDays(10 - $index * 3), 'category_id' => $categories[$category],
                'cover_media_id' => $images[$codes[0]][0] ?? null, 'product_ids' => array_values($store->activeProductIds($codes)),
            ]);
            if ($post->cover_media_id !== null) {
                $media->syncUsages(CmsMedia::POST, $post->id, 'cover', [$post->cover_media_id]);
            }
        }
    }

    public function homeBlocks(DemoStore $store): array
    {
        return [['type' => 'cms_latest_posts', 'config' => ['title' => 'Tin tức & phối đồ', 'limit' => 3], 'position' => 80]];
    }
}
