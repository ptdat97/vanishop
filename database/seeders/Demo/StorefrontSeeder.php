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
 * menu ({@see MenuSeeder}), liên hệ và thông tin chủ quản ở chân trang của theme. Chỉ ghi khi cửa hàng chưa cấu hình phần đó. Block của plugin chỉ dùng khi plugin đang bật, không thì dùng block Core thay thế.
 */
final class StorefrontSeeder extends Seeder
{
    private const string EMAIL = 'hotro@vanistudio.vn';

    public function run(BuilderEngine $builder, ThemeSettings $theme, Settings $settings): void
    {
        if ($builder->blocks() === null) {
            $this->call(HomeBlocksSeeder::class);
        }
        // Chỉ dựng vị trí chưa xuất bản; dựng lại cả menu đang có: chạy riêng MenuSeeder.
        $this->call(MenuSeeder::class, false, ['missingOnly' => true]);
        // Cửa hàng đã nhập liên hệ của mình thì không đụng tới; chân trang demo cũ được điền thêm ô còn trống.
        $stored = array_filter($theme->stored()['footer'] ?? [], fn (mixed $value): bool => array_filter((array) $value) !== []);
        if ($stored === [] || ($stored['contact_email'] ?? null) === self::EMAIL) {
            $theme->save(['footer' => $stored + $this->footer()]);
        }
    }

    /**
     * Số liệu minh hoạ, khớp pháp nhân demo ở {@see StoreSeeder}; không phải doanh nghiệp hay giấy chứng nhận thật.
     *
     * @return array<string, mixed>
     */
    private function footer(): array
    {
        $text = fn (string $value): array => [StoreLocale::default() => $value];

        return [
            'contact_phone' => '1900 6868', 'contact_email' => self::EMAIL, 'contact_address' => $text('12 Lê Lợi, Phường Bến Thành, TP. Hồ Chí Minh'),
            'company_name' => $text('Công ty TNHH Vani Studio (demo)'), 'legal_representative' => 'Nguyễn Văn Demo',
            'registration_number' => '0100000000', 'registration_date' => '2024-01-15', 'registration_place' => $text('Sở Tài chính TP. Hồ Chí Minh'),
            'moit_url' => 'https://online.gov.vn',
            'facebook_url' => 'https://facebook.com/vanistudio', 'instagram_url' => 'https://instagram.com/vanistudio', 'tiktok_url' => null, 'youtube_url' => null,
            'zalo_url' => 'https://zalo.me/19006868', 'payment_methods' => "COD\nChuyển khoản", 'copyright' => $text('© Vani Studio — dữ liệu demo'),
        ];
    }
}
