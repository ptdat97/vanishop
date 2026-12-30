<?php

declare(strict_types=1);

namespace Database\Seeders;

use Database\Seeders\Demo\AfterSalesSeeder;
use Database\Seeders\Demo\CatalogExtrasSeeder;
use Database\Seeders\Demo\CatalogSeeder;
use Database\Seeders\Demo\ContentSeeder;
use Database\Seeders\Demo\CustomerSeeder;
use Database\Seeders\Demo\DemoTour;
use Database\Seeders\Demo\InventorySeeder;
use Database\Seeders\Demo\OrderSeeder;
use Database\Seeders\Demo\PromotionSeeder;
use Database\Seeders\Demo\StaffSeeder;
use Database\Seeders\Demo\StorefrontSeeder;
use Database\Seeders\Demo\StoreSeeder;
use Database\Seeders\Demo\TodaySeeder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Modules\Extension\Application\Plugins\ManifestRepository;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Extension\Domain\Plugin\PluginStatus;
use Modules\Extension\Persistence\Models\PluginRecord;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use RuntimeException;

/**
 * Cửa hàng demo để nhìn thấy mọi tính năng: 22 mẫu (18 đang bán) và 5 set bán một SKU, ảnh thật khớp tên, 45 ngày bán hàng, việc
 * đang chờ hôm nay, đổi trả, kho, khuyến mãi, nội dung, giao diện. Mọi bước đi qua service thật; plugin tự seed phần của mình
 * (`DemoContent`). Chạy xong in danh sách "xem ở đâu" ({@see DemoTour}) và tài khoản đăng nhập.
 *
 *     php artisan db:seed --class=DemoSeeder        # chạy lại an toàn: chỉ bổ sung phần còn thiếu
 *
 * Bật sẵn các plugin không cần khoá hay tài khoản của dịch vụ ngoài. Trong lúc seed, job chạy ngay và email không gửi ra ngoài.
 * Không chạy ở production.
 */
final class DemoSeeder extends Seeder
{
    /** Plugin dùng cho dữ liệu demo, không gọi dịch vụ ngoài. */
    public const PLUGINS = [
        'vani.tax-vn-vat', 'vani.provinces-vn', 'vani.phone-vn', 'vani.compliance-vn', 'vani.cod-statement',
        'vani.cms', 'vani.store-contents', 'vani.lookbook', 'vani.product-reviews', 'vani.size-chart', 'vani.storefront-extras', 'vani.scarcity-signals', 'vani.wishlist', 'vani.media-webp',
        'vani.reports', 'vani.bundles', 'vani.promotion-rules', 'vani.pricing-campaign', 'vani.coupon-code', 'vani.cost-price', 'vani.warehouse', 'vani.preorder',
        'vani.loyalty', 'vani.workflow', 'vani.einvoice', 'vani.cod-risk-guard', 'vani.bank-statement', 'vani.product-views', 'vani.search-terms', 'vani.recommendation', 'vani.abandoned-cart',
        'vani.tiptap-editor',
    ];

    public function run(CurrentContext $context, PluginManager $plugins, ManifestRepository $manifests): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('DemoSeeder không chạy ở production.');
        }

        $config = ['queue.default' => config('queue.default'), 'mail.default' => config('mail.default')];
        config(['queue.default' => 'sync', 'mail.default' => 'array']);
        try {
            $context->runAs(ContextScope::system('demo seeder'), function () use ($plugins, $manifests): void {
                $this->enablePlugins($plugins, $manifests);
                $this->call([
                    StoreSeeder::class, StaffSeeder::class, CatalogSeeder::class, CatalogExtrasSeeder::class, PromotionSeeder::class,
                    // Plugin lượt một: phần phải có trước khi khách đặt đơn (giá vốn, combo, luật tự động, mã).
                    ContentSeeder::class,
                    OrderSeeder::class, CustomerSeeder::class, AfterSalesSeeder::class, InventorySeeder::class,
                    // Plugin lượt hai: phần cần khách, đơn, hoá đơn. Giao diện cần link trang của plugin.
                    ContentSeeder::class, TodaySeeder::class, StorefrontSeeder::class,
                ]);
            });
        } finally {
            config($config);
        }

        // Tài nguyên tĩnh của plugin (JS thanh thông báo, trình chiếu…) + cache trạng thái plugin.
        Artisan::call('vani:plugin:cache');

        if (! StaffUser::query()->whereHas('roleAssignments.role', fn ($query) => $query->where('is_system', true))->exists()) {
            $this->command?->warn('Chưa có tài khoản chủ cửa hàng: php artisan vani:staff:create-owner <email> <tên>');
        }
        if ($this->command !== null) {
            $this->container->make(DemoTour::class)->print($this->command);
        }
    }

    private function enablePlugins(PluginManager $plugins, ManifestRepository $manifests): void
    {
        $system = $plugins->installSystem()['installed'];
        foreach ([...$system, ...self::PLUGINS] as $id) {
            $manifest = $manifests->find($id);
            if ($manifest === null) {
                continue; // plugin không có trong mã nguồn
            }
            $record = PluginRecord::query()->find($id);
            if ($record === null) {
                $plugins->install($id);
                $record = PluginRecord::query()->find($id);
            }
            if ($record !== null && $record->status !== PluginStatus::Enabled) {
                $plugins->enable($id);
            }
            // Provider của plugin vừa bật chưa nạp trong tiến trình này (cấu hình, slot, dịch vụ).
            if (app()->getProviders($manifest->provider) === []) {
                $this->container->register($manifest->provider);
            }
        }
    }
}
