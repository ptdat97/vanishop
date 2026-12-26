<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Modules\Identity\Persistence\Models\StaffUser;

/** In sau khi seed: xem tính năng nào ở trang nào, và tài khoản để đăng nhập. Trang của plugin chưa bật thì không in. */
final class DemoTour
{
    public function print(Command $command): void
    {
        $routes = Route::getRoutes();
        $routes->refreshNameLookups();
        foreach ($this->sections() as $title => $rows) {
            $lines = [];
            foreach ($rows as [$feature, $route, $parameters]) {
                if ($routes->getByName($route) !== null && ! in_array(null, $parameters, true)) {
                    $lines[] = [$feature, route($route, $parameters)];
                }
            }
            $command->newLine();
            $command->info($title);
            $command->table(['Tính năng', 'Xem ở'], $lines);
        }

        $password = DemoPassword::isKnown() ? DemoPassword::LOCAL : 'ngẫu nhiên, đặt lại bằng "Quên mật khẩu"';
        $command->info("Tài khoản demo (mật khẩu: {$password})");
        // Ngoài máy dev, hoặc cửa hàng đã có chủ, StaffSeeder không tạo tài khoản chủ cửa hàng demo.
        $hasOwner = StaffUser::query()->where('email', StaffSeeder::OWNER)->exists();
        $command->table(['Vai trò', 'Đăng nhập'], [
            ...($hasOwner ? [['Chủ cửa hàng', StaffSeeder::OWNER]] : []), ['Xử lý đơn', StaffSeeder::ORDER_OPS], ['Marketing', 'marketing@example.com'], ['Nội dung', 'noi-dung@example.com'],
            ['Phân tích', 'phan-tich@example.com'], ['Khách VIP (giá riêng, điểm, yêu thích, giỏ có set)', DemoOrders::LAN], ['Khách thường (giỏ bỏ quên)', 'minhanh@example.com'],
        ]);
        if (! $hasOwner) {
            $command->line('Chưa có tài khoản chủ cửa hàng demo. Tạo chủ cửa hàng: php artisan vani:staff:create-owner <email> <tên>');
        }
    }

    /** @return array<string, list<array{string, string, array<int|string, mixed>}>> nhóm => [tính năng, tên route, tham số] */
    private function sections(): array
    {
        $product = fn (string $code): array => [DB::table('products')->where('product_code', $code)->value('slug')];
        $edit = fn (string $code): array => [DB::table('products')->where('product_code', $code)->value('id')];

        return [
            'Cửa hàng' => [
                ['Trang chủ: ảnh lớn, ưu đãi đếm ngược, danh mục lớn, dải bộ sưu tập, bán chạy, lưới chất liệu', 'storefront.home', []],
                ['Danh mục có banner và bộ lọc', 'storefront.category', ['dam']],
                ['Bộ sưu tập tự gom theo luật', 'storefront.collection', ['mac-dep-mot-mon']],
                ['Đánh giá có sao, ảnh, độ vừa size, trả lời của cửa hàng', 'storefront.product', $product('VS-A02')],
                ['Món chờ đánh giá (đăng nhập khách VIP)', 'storefront.p.vani-product-reviews.account.index', []],
                ['Set bán một SKU', 'storefront.product', $product('VS-S01')],
                ['Chọn màu × size: ảnh theo màu, SKU hết / sắp hết / ngừng bán', 'storefront.product', $product(DemoProducts::MULTI_COLOR)],
                ['Chọn ba trục: màu × size × chất liệu', 'storefront.product', $product(DemoProducts::THREE_AXIS)],
                ['Combo: mua đủ bộ thì giảm', 'storefront.product', $product('VS-V03')],
                ['Flash sale có suất, đếm ngược', 'storefront.product', $product('VS-D01')],
                ['Đặt trước, có ngày hàng về', 'storefront.product', $product(DemoProducts::INCOMING)],
                ['Hết hàng', 'storefront.product', $product(DemoProducts::SOLD_OUT)],
                ['Trang combo', 'storefront.p.vani-bundles.index', []],
                ['Trang ưu đãi: flash sale, hot deal, cuối tuần', 'storefront.p.vani-pricing-campaign.index', []],
                ['Lookbook', 'storefront.p.vani-lookbook.index', []],
                ['Tin tức', 'storefront.p.vani-cms.blog', []],
                ['Điểm thưởng (đăng nhập khách VIP)', 'storefront.p.vani-loyalty.account.index', []],
                ['Yêu thích (đăng nhập khách VIP)', 'storefront.p.vani-wishlist.account.index', []],
            ],
            'Quản trị' => [
                ['Tổng quan và báo cáo', 'admin.reports.index', []],
                ['Đơn: chờ xác nhận, đang giao, hoàn, huỷ', 'admin.orders.orders.index', []],
                ['Đổi trả: đủ trạng thái, set hỏng một món', 'admin.returns.returns.index', []],
                ['Vận đơn: tách kiện, giao không được, sao kê COD', 'admin.fulfillment.shipments.index', []],
                ['Thu tiền: COD, chuyển khoản', 'admin.payment.payments.index', []],
                ['Sửa set: món, số lượng, mức giảm', 'admin.catalog.products.edit', $edit('VS-S01')],
                ['Tồn kho', 'admin.inventory.stock.index', []],
                ['Phiếu nhập', 'admin.inventory.receipts.index', []],
                ['Kiểm kê', 'admin.inventory.counts.index', []],
                ['Bảng giá: niêm yết, sale, VIP, hẹn ngày', 'admin.pricing.price-lists.index', []],
                ['Khuyến mãi và mã', 'admin.promotion.promotions.index', []],
                ['Chiến dịch lên lịch', 'admin.promotion.campaigns.index', []],
                ['Khách: nhóm, nhãn, ghi chú', 'admin.customers.index', []],
                ['Chuyển kho', 'admin.plugins.vani-warehouse.transfers.index', []],
                ['Hoá đơn điện tử: chờ xuất, đã ghi số', 'admin.plugins.vani-einvoice.invoices.index', []],
                ['Tích điểm và hạng khách', 'admin.plugins.vani-loyalty.index', []],
                ['Đánh giá: chờ duyệt, từ chối, đã ẩn', 'admin.plugins.vani-product-reviews.index', []],
                ['Luật tự động', 'admin.plugins.vani-workflow.index', []],
                ['Trang chủ và khối nội dung', 'admin.storefront.builder.edit', []],
                ['Nhân viên và vai trò', 'admin.staff.index', []],
            ],
        ];
    }
}
