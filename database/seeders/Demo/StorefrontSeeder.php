<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use Illuminate\Database\Seeder;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Support\StoreLocale;
use Modules\Storefront\Application\Builder\BuilderEngine;
use Modules\Storefront\Application\Theme\ThemeSettings;

/**
 * Giao diện: trang chủ (trình chiếu, cam kết, hàng mới, lưới banner, tab sản phẩm, bán chạy, lookbook, tin tức, đã xem),
 * menu ({@see MenuSeeder}), thông tin chân trang của theme. Chỉ ghi khi cửa hàng chưa cấu hình phần đó. Block của plugin chỉ dùng khi plugin đang bật, không thì dùng block Core thay thế.
 */
final class StorefrontSeeder extends Seeder
{
    public function run(BuilderEngine $builder, ThemeSettings $theme, Settings $settings): void
    {
        if ($builder->blocks() === null) {
            $this->call(HomeBlocksSeeder::class);
        }
        // Chỉ dựng vị trí chưa xuất bản; dựng lại cả menu đang có: chạy riêng MenuSeeder.
        $this->call(MenuSeeder::class, false, ['missingOnly' => true]);
        if (($theme->stored()['footer'] ?? []) === []) {
            $theme->save(['footer' => [
                'contact_phone' => '1900 6868', 'contact_email' => 'hotro@vanistudio.vn', 'contact_address' => '12 Lê Lợi, Phường Bến Thành, TP. Hồ Chí Minh',
                'facebook_url' => 'https://facebook.com/vanistudio', 'instagram_url' => 'https://instagram.com/vanistudio', 'tiktok_url' => null, 'youtube_url' => null,
                'zalo_url' => 'https://zalo.me/19006868', 'payment_methods' => "COD\nChuyển khoản", 'copyright' => [StoreLocale::default() => '© Vani Studio — dữ liệu demo'],
            ]]);
        }
    }
}
