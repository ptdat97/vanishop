<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Cart\Contracts\Carts;
use Modules\Customer\Persistence\Models\Customer;
use Modules\Extension\Application\Plugins\PluginActivation;

/**
 * Hàng đợi "hôm nay" của nhân viên, đặt sau khi plugin đã có chiến dịch, combo, mã giảm giá và luật tự động: đơn chờ xác nhận mỗi đơn
 * minh hoạ một thứ (set, flash sale, combo, mã, đặt trước, hoá đơn công ty, chuyển khoản chờ tiền, SĐT trong danh sách đen), một đơn
 * COD lớn đã xác nhận, và giỏ của hai khách có tài khoản (một giỏ đang mua, một giỏ bỏ quên hai ngày).
 */
final class TodaySeeder extends Seeder
{
    public const NOTE = '[demo] Đơn hôm nay';

    public function run(DemoOrders $demo, Carts $carts, PluginActivation $plugins): void
    {
        if ($demo->address() === null || DB::table('orders')->where('note', self::NOTE)->exists()) {
            return;
        }
        $company = ['vani.einvoice' => ['company_invoice' => true, 'company_name' => 'Công ty TNHH Hoa Mai (demo)', 'tax_code' => '0312345678', 'company_address' => '72 Lê Thánh Tôn, TP. Hồ Chí Minh', 'invoice_email' => 'ketoan@example.com']];

        // [khách, giỏ, số phút trước, thanh toán, mã giảm giá, trường của plugin].
        foreach ([
            'set' => [2, ['VS-S02-S' => 1], 170, 'cod', [], []],
            'bank-transfer' => [1, ['VS-V02-CRM-L' => 1], 130, DemoOrders::BANK_TRANSFER, [], []],
            'blacklisted' => [10, ['VS-A03-WHT-L-COT' => 2], 95, 'cod', [], []],
            'invoice' => [8, ['VS-S04-L' => 2], 80, 'cod', [], $company],
            'coupon' => [6, ['VS-A04-NUD-S' => 1], 55, 'cod', ['VANIDEMO30K'], []],
            'preorder' => [5, ['VS-D05-CRM-M' => 1], 40, 'cod', [], []],
            'combo' => [7, ['VS-A03-WHT-M-COT' => 1, 'VS-V02-CRM-M' => 1], 25, 'cod', [], []],
            'flash-sale' => [0, ['VS-D01-BUT-M' => 1], 10, 'cod', [], []],
        ] as $key => [$customer, $items, $minutesAgo, $payment, $vouchers, $extra]) {
            // Đơn dựa vào dữ liệu do plugin tạo (mã giảm giá, suất đặt trước) chỉ có khi plugin đó bật.
            $required = ['coupon' => 'vani.coupon-code', 'preorder' => 'vani.preorder'][$key] ?? null;
            if ($required !== null && ! $plugins->isActive($required)) {
                continue;
            }
            $demo->place($customer, $items, "demo-today-{$key}", self::NOTE, now()->subMinutes($minutesAgo), $payment, $vouchers, $extra);
        }

        // COD từ 2 triệu: luật tự động (vani.workflow) ghi chú nhắc gọi khách khi đơn được xác nhận.
        $demo->advance($demo->place(3, ['VS-D02-TEA-M' => 1, 'VS-D04-ESP-S' => 1], 'demo-today-high-value', self::NOTE, now()->subHours(4)), 'confirmed');

        $this->seedCart($carts, DemoOrders::LAN, ['VS-S01-M' => 1, 'VS-D02-TEA-S' => 1], 0);
        $this->seedCart($carts, 'minhanh@example.com', ['VS-A04-NUD-M' => 1, 'VS-V01-CRM-M' => 1], 2);
    }

    /** @param  array<string, int>  $items */
    private function seedCart(Carts $carts, string $email, array $items, int $daysAgo): void
    {
        $customerId = Customer::query()->where('email', $email)->value('id');
        if ($customerId === null) {
            return;
        }
        DemoClock::at(DemoClock::daysAgo($daysAgo, 8), function () use ($carts, $customerId, $items): void {
            if ($carts->forCustomer((int) $customerId, 'VND')->lines !== []) {
                return;
            }
            // Khách chọn hàng khi chưa đăng nhập; đăng nhập thì giỏ gộp vào tài khoản.
            $guest = $carts->create('VND')->key;
            foreach (DemoCatalog::variantIds(array_keys($items)) as $sku => $variantId) {
                $carts->addLine($guest, $variantId, $items[$sku]);
            }
            $carts->attachToCustomer($guest, (int) $customerId);
        });
    }
}
