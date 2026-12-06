<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Persistence\Models\Category;
use Modules\Catalog\Persistence\Models\Product;
use Modules\Catalog\Persistence\Models\ProductCollection;
use Modules\Extension\Contracts\Extensions;
use Modules\Shared\Support\StoreLocale;
use Modules\Storefront\Application\Builder\BuilderEngine;
use Modules\Storefront\Application\Menus\MenuRepository;
use Modules\Storefront\Application\Theme\ThemeSettings;
use Modules\Tenancy\Contracts\Settings;

/**
 * Giao diện: trang chủ (trình chiếu, cam kết, hàng mới, lưới banner, tab sản phẩm, bán chạy, lookbook, tin tức, đã xem),
 * menu đầu trang / di động / chân trang, thông tin chân trang của theme. Chỉ ghi khi cửa hàng chưa cấu hình phần đó. Block của plugin chỉ dùng khi plugin đang bật, không thì dùng block Core thay thế.
 */
final class StorefrontSeeder extends Seeder
{
    public function run(BuilderEngine $builder, MenuRepository $menus, ThemeSettings $theme, Settings $settings): void
    {
        // Ngưỡng miễn phí giao ở trang sản phẩm (vani.shipping-flat-rate, mặc định tắt) — chỉ khi chưa ai đặt.
        if (ContentSeeder::enabled('vani.shipping-flat-rate') && ! array_key_exists('progress_on_pdp', $settings->explicit('vani.shipping-flat-rate'))) {
            $settings->set('vani.shipping-flat-rate', 'progress_on_pdp', true);
        }
        if ($builder->blocks() === null) {
            $this->call(HomeBlocksSeeder::class);
        }
        foreach ($this->menus() as $location => $items) {
            if (array_key_exists($location, $menus->locations()) && $menus->published($location) === null) {
                $menus->saveDraft($location, $items);
                $menus->publish($location);
            }
        }
        if (($theme->stored()['footer'] ?? []) === []) {
            $theme->save(['header' => ['announcement' => [], 'announcement_url' => null], 'footer' => [
                'contact_phone' => '1900 6868', 'contact_email' => 'hotro@vanistudio.vn', 'contact_address' => '12 Lê Lợi, Phường Bến Thành, TP. Hồ Chí Minh',
                'facebook_url' => 'https://facebook.com/vanistudio', 'instagram_url' => 'https://instagram.com/vanistudio', 'tiktok_url' => null, 'youtube_url' => null,
                'zalo_url' => 'https://zalo.me/19006868', 'payment_methods' => "COD\nChuyển khoản\nVNPay", 'copyright' => [StoreLocale::default() => '© Vani Studio — dữ liệu demo'],
            ]]);
        }
    }

    /**
     * Menu di động (danh mục chia đôi của vani-base, 3 cấp, ảnh mọi cấp): cấp 1 = cột trái (ảnh = banner), cấp 2 có con =
     * tiêu đề nhóm, mục lá = ô lưới có ảnh; cấp 1 không con (Lookbook, Tin tức) = link thẳng. Ảnh lấy từ sản phẩm demo.
     * Tạo lại trên cửa hàng đã có menu: `saveDraft('mobile', app(StorefrontSeeder::class)->mobileMenu())` rồi `publish`.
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
        $newArrivals = $categoryId(CatalogSeeder::NEW_ARRIVALS);
        $content = $this->contentLinks();

        return array_values(array_filter([
            $newArrivals === null ? null : $item(['type' => 'category', 'value' => (string) $newArrivals], null, $newest, $anyCover(), 'new'),
            $women === null ? null : $item(['type' => 'category', 'value' => (string) $women], null, array_values(array_filter([
                $clothing === [] ? null : $item(['type' => 'category', 'value' => (string) $women], 'Trang phục', $clothing),
                $collections === [] ? null : $item(null, 'Theo bộ sưu tập', $collections),
            ])), $anyCover()),
            $collections === [] ? null : $item(null, 'Bộ sưu tập', array_map(fn (array $entry): array => [...$entry, 'id' => (string) Str::ulid(), 'image_media_id' => $anyCover() ?? $entry['image_media_id']], $collections), $anyCover()),
            $brands === [] ? null : $item(['type' => 'route', 'value' => 'storefront.brands'], 'Thương hiệu', $brands, $anyCover()),
            ContentSeeder::enabled('vani.lookbook') ? $item(['type' => 'url', 'value' => '/lookbook'], 'Lookbook') : null,
            isset($content['news']) ? $item($content['news'], 'Tin tức') : null,
        ]));
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    private function menus(): array
    {
        $category = fn (string $slug): ?array => ($id = Category::query()->where('slug', $slug)->value('id')) === null ? null : ['type' => 'category', 'value' => (string) $id];
        $item = fn (?array $link, ?string $label = null, array $children = [], ?string $badge = null): array => [
            'id' => (string) Str::ulid(), 'link' => $link, 'label' => $label === null ? [] : [StoreLocale::default() => $label],
            'badge' => $badge, 'image_media_id' => null, 'enabled' => true, 'visible_from' => null, 'visible_to' => null, 'children' => $children,
        ];

        $women = array_values(array_filter(array_map(fn (string $slug): ?array => ($link = $category($slug)) === null ? null : $item($link), array_keys(CatalogSeeder::CATEGORIES))));
        $collections = ProductCollection::query()->orderBy('position')->pluck('id')->map(fn ($id): array => $item(['type' => 'collection', 'value' => (string) $id]))->all();
        $content = $this->contentLinks();
        $page = fn (string $key, string $label): ?array => isset($content[$key]) ? $item($content[$key], $label) : null;

        $header = array_values(array_filter([
            ($link = $category(CatalogSeeder::NEW_ARRIVALS)) === null ? null : $item($link, null, [], 'new'),
            ($link = $category('nu')) === null ? null : $item($link, null, $women),
            $collections === [] ? null : $item(null, 'Bộ sưu tập', $collections),
            ContentSeeder::enabled('vani.lookbook') ? $item(['type' => 'url', 'value' => '/lookbook'], 'Lookbook') : null,
            $page('news', 'Tin tức'),
        ]));

        $support = array_values(array_filter([
            $item(['type' => 'route', 'value' => 'storefront.track'], 'Tra cứu đơn hàng'),
            $page('returns', 'Đổi trả'), $page('size_guide', 'Chọn size'), $page('privacy', 'Bảo mật'),
        ]));
        $about = array_values(array_filter([
            $page('about', 'Giới thiệu'),
            $page('news', 'Tin tức'),
            $item(['type' => 'route', 'value' => 'storefront.brands'], 'Thương hiệu'),
        ]));

        return [
            'header' => $header,
            'mobile' => $this->mobileMenu(),
            // Cột chân trang một cấp: tiêu đề cột là tên vị trí trong theme.
            'footer_1' => $support,
            'footer_2' => $about,
        ];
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
