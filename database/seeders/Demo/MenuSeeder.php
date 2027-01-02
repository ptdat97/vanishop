<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Persistence\Models\Category;
use Modules\Catalog\Persistence\Models\Product;
use Modules\Catalog\Persistence\Models\ProductCollection;
use Modules\Extension\Contracts\DemoContent;
use Modules\Extension\Contracts\Extensions;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Support\StoreClock;
use Modules\Shared\Support\StoreLocale;
use Modules\Storefront\Application\Menus\MenuRepository;
use Modules\Storefront\Contracts\LinkResolver;
use RuntimeException;

/**
 * Menu demo cho mọi vị trí của theme, mỗi tính năng menu có ít nhất một mục minh hoạ:
 *
 * - đầu trang: link thẳng có huy hiệu ("Hàng mới về"), mega-menu có cột và hai banner ("Nữ"), mega-menu ba banner
 *   ("Bộ sưu tập"), danh sách thả xuống ba cấp ("Thương hiệu"), tiêu đề nhóm không link ("Khám phá"), mục hẹn giờ
 *   ("Ưu đãi sắp mở") và mục đang tắt ("Mục đang tắt") chỉ thấy trong Admin, một bản xuất bản trước để khôi phục;
 * - di động: nhóm mở tầng con có ảnh, banner có chữ, huy hiệu có chữ riêng;
 * - khung tìm kiếm: liên kết nhanh;
 * - chân trang: bốn cột có tiêu đề; cột 4 có thay đổi chưa xuất bản;
 * - thanh toán: link chính sách.
 *
 * Link dùng đủ loại: danh mục, bộ sưu tập, thương hiệu, sản phẩm, trang cửa hàng, URL (web, `tel:`, `mailto:`), trang và bài viết
 * của plugin nếu đang bật. Dựng lại menu đang có (bản cũ vào lịch sử, khôi phục được ở Admin → Giao diện → Menu):
 *
 *     php artisan db:seed --class="Database\Seeders\Demo\MenuSeeder"
 */
final class MenuSeeder extends Seeder
{
    /**
     * @param  bool  $missingOnly  chỉ dựng vị trí chưa có menu xuất bản (DemoSeeder chạy lại không ghi đè)
     * @param  list<string>  $only  chỉ dựng các vị trí này; rỗng = mọi vị trí
     */
    public function run(CurrentContext $context, MenuRepository $menus, bool $missingOnly = false, array $only = []): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('MenuSeeder không chạy ở production.');
        }

        $context->runAs(ContextScope::system('demo menu seeder'), function () use ($menus, $missingOnly, $only): void {
            foreach ($this->menus() as $location => $menu) {
                if (($only !== [] && ! in_array($location, $only, true)) || ! isset($menus->locations()[$location]) || $menu['items'] === [] || ($missingOnly && $menus->published($location) !== null)) {
                    continue;
                }
                $title = isset($menu['title']) ? [StoreLocale::default() => $menu['title']] : null;
                if (isset($menu['previous']) && $menus->published($location) === null) {
                    $menus->saveDraft($location, $menu['previous'], $title);
                    $menus->publish($location);
                }
                $menus->saveDraft($location, $menu['items'], $title);
                $menus->publish($location);
                if (isset($menu['draft'])) {
                    $menus->saveDraft($location, $menu['draft'], $title);
                }
            }
        });
    }

    /**
     * Menu di động của vani-base (3 cấp): cấp 1 = tab kèm banner, cấp 2 có con = dòng mở tầng con, cấp 3 = dòng có ảnh;
     * cấp 1 không con (Ưu đãi, Lookbook, Tin tức) = link thẳng. Ảnh lấy từ sản phẩm demo.
     *
     * @return list<array<string, mixed>>
     */
    public function mobileMenu(): array
    {
        $covers = DemoCatalog::byProduct();
        $used = [];
        // Ảnh đầu tiên chưa dùng của các sản phẩm thoả điều kiện — mỗi ô một ảnh khác nhau.
        $cover = function (callable $scope) use ($covers, &$used): ?int {
            $codes = $scope(Product::query()->where('product_code', 'like', 'VS-%')->where('status', 'active'))->orderBy('id')->pluck('product_code');
            foreach ($codes as $code) {
                foreach ($covers[$code] ?? [] as $mediaId) {
                    if (! isset($used[$mediaId])) {
                        $used[$mediaId] = true;

                        return $mediaId;
                    }
                }
            }

            return null;
        };
        $anyCover = fn (): ?int => $cover(fn ($query) => $query);
        $item = fn (?array $link, ?string $label = null, array $children = [], ?int $image = null, ?string $badge = null): array => [
            'id' => (string) Str::ulid(), 'link' => $link, 'label' => $label === null ? [] : [StoreLocale::default() => $label],
            'badge' => $badge, 'image_media_id' => $image, 'enabled' => true, 'visible_from' => null, 'visible_to' => null, 'children' => $children,
        ];
        $categoryId = fn (string $slug): ?int => ($id = Category::query()->where('slug', $slug)->value('id')) === null ? null : (int) $id;
        $categoryItem = fn (string $slug, ?string $badge = null): ?array => ($id = $categoryId($slug)) === null ? null
            : $item(['type' => 'category', 'value' => (string) $id], null, [], $cover(fn ($query) => $query->where('primary_category_id', $id)) ?? $anyCover(), $badge);
        $productItem = fn (Product $product): array => $item(['type' => 'product', 'value' => (string) $product->id], null, [], $cover(fn ($query) => $query->whereKey($product->id)));

        $clothing = array_values(array_filter(array_map(fn (string $slug): ?array => $categoryItem($slug), array_keys(CatalogSeeder::CATEGORIES))));
        $newest = Product::query()->where('product_code', 'like', 'VS-%')->where('status', 'active')->latest('id')->limit(6)->get()->map($productItem)->all();
        $collections = ProductCollection::query()->orderBy('position')->get()
            ->map(fn (ProductCollection $collection): array => $item(['type' => 'collection', 'value' => (string) $collection->id], null, [],
                $cover(fn ($query) => $query->whereHas('collections', fn ($inner) => $inner->whereKey($collection->id))) ?? $anyCover()))->all();
        $brands = Brand::query()->where('status', Brand::ACTIVE)->orderBy('position')->get()
            ->map(fn (Brand $brand): array => $item(['type' => 'brand', 'value' => (string) $brand->id], null, [],
                $cover(fn ($query) => $query->where('brand_id', $brand->id)) ?? $anyCover()))->all();

        $women = $categoryId('nu');
        $sets = $categoryId('set-do');
        $banners = $this->present(ProductCollection::query()->where('status', 'active')->orderBy('position')->limit(3)->get()
            ->map(fn (ProductCollection $collection): ?array => $this->banner($anyCover(), ['type' => 'collection', 'value' => (string) $collection->id], $collection->translate('name')))->all());
        $newArrivals = $categoryId(CatalogSeeder::NEW_ARRIVALS);
        $content = $this->contentLinks();

        return array_values(array_filter([
            $newArrivals === null ? null : $item(['type' => 'category', 'value' => (string) $newArrivals], null, $newest, null, 'new'),
            $women === null ? null : [...$item(['type' => 'category', 'value' => (string) $women], null, array_values(array_filter([
                $clothing === [] ? null : $item(['type' => 'category', 'value' => (string) $women], 'Trang phục', $clothing),
                $collections === [] ? null : $item(null, 'Theo bộ sưu tập', $collections),
            ]))), 'banners' => $banners],
            $collections === [] ? null : $item(['type' => 'route', 'value' => 'storefront.collections'], 'Bộ sưu tập', array_map(fn (array $entry): array => [...$entry, 'id' => (string) Str::ulid(), 'image_media_id' => $anyCover() ?? $entry['image_media_id']], $collections)),
            $brands === [] ? null : $item(['type' => 'route', 'value' => 'storefront.brands'], 'Thương hiệu', $brands),
            $sets === null ? null : [...$item(['type' => 'category', 'value' => (string) $sets], 'Ưu đãi', badge: 'sale'), 'badge_label' => [StoreLocale::default() => '-10%']],
            isset($content['lookbook']) ? $item($content['lookbook'], 'Lookbook') : null,
            isset($content['news']) ? $item($content['news'], 'Tin tức') : null,
        ]));
    }

    /**
     * @return array<string, array{items: list<array<string, mixed>>, title?: string, previous?: list<array<string, mixed>>, draft?: list<array<string, mixed>>}>
     */
    private function menus(): array
    {
        $route = fn (string $name): array => ['type' => 'route', 'value' => $name];
        $url = fn (string $value): array => ['type' => 'url', 'value' => $value];
        $content = $this->contentLinks();
        $page = fn (string $key, string $label): ?array => isset($content[$key]) ? $this->item($content[$key], $label) : null;

        $footerContact = [
            $this->item($url('https://zalo.me/19006868'), 'Chat Zalo'),
            $this->item($url('tel:19006868'), 'Gọi 1900 6868'),
            $this->item($url('mailto:hotro@vanistudio.vn'), 'Gửi email'),
        ];

        return [
            'header' => ['items' => $this->headerMenu($content), 'previous' => $this->simpleHeaderMenu()],
            'mobile' => ['items' => $this->mobileMenu()],
            'search' => ['items' => $this->present([
                $this->item($route('storefront.track'), 'Tra cứu đơn hàng'), $page('returns', 'Đổi trả'), $page('size_guide', 'Hướng dẫn chọn size'), $page('about', 'Giới thiệu'),
            ])],
            'footer_1' => ['title' => 'Hỗ trợ khách hàng', 'items' => $this->present([
                // Trang chính sách nằm ở cột của plugin nội dung, không lặp ở đây.
                $this->item($route('storefront.track'), 'Tra cứu đơn hàng'), $page('size_guide', 'Hướng dẫn chọn size'),
            ])],
            'footer_2' => ['title' => 'Về Vani Studio', 'items' => $this->present([
                $page('about', 'Giới thiệu'), $page('news', 'Tin tức'),
                isset($content['lookbook']) ? $this->item($content['lookbook'], 'Lookbook', badge: 'new') : null,
                $this->item($route('storefront.brands'), 'Thương hiệu'),
            ])],
            'footer_3' => ['title' => 'Tài khoản', 'items' => [
                $this->item($route('storefront.account')), $this->item($route('storefront.account.orders')), $this->item($route('storefront.cart')),
            ]],
            // Bản nháp khác bản đang hiển thị: Admin báo "Có thay đổi chưa xuất bản", có nút bỏ thay đổi.
            'footer_4' => ['title' => 'Tư vấn nhanh', 'items' => $footerContact, 'draft' => [...$footerContact, $this->item($url('https://facebook.com/vanistudio'), 'Nhắn Facebook')]],
            'checkout' => ['items' => $this->present([$page('terms', 'Điều khoản'), $page('payment', 'Thanh toán'), $page('shipping', 'Giao hàng'), $page('returns', 'Đổi trả'), $page('privacy', 'Bảo mật'), $page('complaints', 'Khiếu nại')])],
        ];
    }

    /**
     * @param  array<string, array{type: string, value: string}>  $content
     * @return list<array<string, mixed>>
     */
    private function headerMenu(array $content): array
    {
        $covers = DemoCatalog::covers(5);
        $newArrivals = $this->category(CatalogSeeder::NEW_ARRIVALS);
        $women = $this->category('nu');
        $sets = $this->category('set-do');
        $collections = ProductCollection::query()->where('status', 'active')->orderBy('position')->limit(3)->pluck('id')
            ->map(fn (mixed $id): array => ['type' => 'collection', 'value' => (string) $id])->values()->all();
        $collectionItems = array_map(fn (array $link): array => $this->item($link), $collections);
        $clothing = $this->clothing();
        $products = $this->products(4);

        $womenMenu = $women === null ? null : [
            ...$this->item($women, null, $this->present([
                $newArrivals === null ? null : $this->item($newArrivals, badge: 'new'),
                $this->item(['type' => 'route', 'value' => 'storefront.search'], 'Tất cả sản phẩm'),
                $clothing === [] ? null : $this->item($women, 'Trang phục', $clothing),
                $products === [] ? null : $this->item(null, 'Sản phẩm nổi bật', $products),
            ])),
            'display' => MenuRepository::DISPLAY_MEGA,
            'banners' => $this->present([
                $sets === null ? null : $this->banner($covers[0] ?? null, $sets, 'Set phối sẵn — mua cả set rẻ hơn'),
                $newArrivals === null ? null : $this->banner($covers[1] ?? null, $newArrivals, 'Hàng mới về tuần này'),
            ]),
        ];
        // Banner không chữ: chữ thay ảnh lấy tên bộ sưu tập.
        $collectionMenu = $collections === [] ? null : [
            ...$this->item(['type' => 'route', 'value' => 'storefront.collections'], 'Bộ sưu tập', $collectionItems),
            'display' => MenuRepository::DISPLAY_MEGA,
            'banners' => $this->present(array_map(fn (int $index): ?array => $this->banner($covers[$index + 2] ?? null, $collections[$index], null), array_keys($collections))),
        ];
        $brands = Brand::query()->where('status', Brand::ACTIVE)->orderBy('position')->get()
            ->map(fn (Brand $brand): array => $this->item(['type' => 'brand', 'value' => (string) $brand->id], null, $this->products(3, $brand->id)))->values()->all();
        $discover = $this->present([
            isset($content['lookbook']) ? $this->item($content['lookbook'], 'Lookbook', badge: 'new') : null,
            isset($content['news']) ? $this->item($content['news'], 'Tin tức', $this->articles()) : null,
            isset($content['about']) ? $this->item($content['about'], 'Giới thiệu') : null,
            $this->item(['type' => 'url', 'value' => 'https://zalo.me/19006868'], 'Chat Zalo'),
        ]);

        return $this->present([
            $newArrivals === null ? null : $this->item($newArrivals, badge: 'new'),
            $womenMenu,
            $collectionMenu,
            $brands === [] ? null : $this->item(['type' => 'route', 'value' => 'storefront.brands'], 'Thương hiệu', $brands),
            $this->item(null, 'Khám phá', $discover),
            $sets === null ? null : [
                ...$this->item($sets, 'Ưu đãi sắp mở', badge: 'sale'),
                'visible_from' => StoreClock::toInput(now()->addDays(7)), 'visible_to' => StoreClock::toInput(now()->addDays(14)),
            ],
            [...$this->item(['type' => 'route', 'value' => 'storefront.search'], 'Mục đang tắt'), 'enabled' => false],
        ]);
    }

    /**
     * Bản đầu trang đơn giản xuất bản trước bản đầy đủ, để lịch sử có bản khôi phục được.
     *
     * @return list<array<string, mixed>>
     */
    private function simpleHeaderMenu(): array
    {
        $women = $this->category('nu');

        return $this->present([
            $women === null ? null : $this->item($women, null, $this->clothing()),
            $this->item(['type' => 'route', 'value' => 'storefront.brands'], 'Thương hiệu'),
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function clothing(): array
    {
        return $this->present(array_map(function (string $slug): ?array {
            $link = $this->category($slug);

            return $link === null ? null : $this->item($link, badge: $slug === 'set-do' ? 'sale' : null);
        }, array_keys(CatalogSeeder::CATEGORIES)));
    }

    /** @return list<array<string, mixed>> */
    private function products(int $limit, ?int $brandId = null): array
    {
        return Product::query()->where('product_code', 'like', 'VS-%')->where('product_code', '!=', DemoProducts::SCHEDULED)->where('status', 'active')
            ->when($brandId !== null, fn ($query) => $query->where('brand_id', $brandId))->latest('id')->limit($limit)->pluck('id')
            ->map(fn (mixed $id): array => $this->item(['type' => 'product', 'value' => (string) $id]))->values()->all();
    }

    /**
     * Bài viết của plugin nội dung đang bật (loại link `article`); không có → rỗng.
     *
     * @return list<array<string, mixed>>
     */
    private function articles(): array
    {
        $links = app(LinkResolver::class);
        if (! in_array('article', array_column($links->types(), 'type'), true)) {
            return [];
        }

        return array_map(fn (array $result): array => $this->item(['type' => 'article', 'value' => $result['value']]), $links->search('article', '', StoreLocale::default(), 2));
    }

    /** @return array{type: string, value: string}|null */
    private function category(string $slug): ?array
    {
        $id = DemoCatalog::categoryId($slug);

        return $id === null ? null : ['type' => 'category', 'value' => (string) $id];
    }

    /**
     * @param  array{type: string, value: string}|null  $link  null = tiêu đề nhóm
     * @param  string|null  $label  null = tên hiện tại của đối tượng
     * @param  list<array<string, mixed>>  $children
     * @return array<string, mixed>
     */
    private function item(?array $link, ?string $label = null, array $children = [], ?string $badge = null): array
    {
        return ['link' => $link, 'label' => $label === null ? [] : [StoreLocale::default() => $label], 'badge' => $badge, 'children' => $children];
    }

    /**
     * @param  array{type: string, value: string}  $link
     * @return array<string, mixed>|null null khi chưa có ảnh demo
     */
    private function banner(?int $mediaId, array $link, ?string $caption): ?array
    {
        return $mediaId === null ? null : ['image_media_id' => $mediaId, 'link' => $link, 'label' => $caption === null ? [] : [StoreLocale::default() => $caption]];
    }

    /**
     * @param  array<array-key, array<string, mixed>|null>  $items
     * @return list<array<string, mixed>>
     */
    private function present(array $items): array
    {
        return array_values(array_filter($items, fn (?array $item): bool => $item !== null));
    }

    /** @return array<string, array{type: string, value: string}> */
    private function contentLinks(): array
    {
        $links = [];
        foreach (app(Extensions::class)->tagged(DemoContent::TAG) as $content) {
            if ($content instanceof DemoContent) {
                $links += $content->links();
            }
        }

        return $links;
    }
}
