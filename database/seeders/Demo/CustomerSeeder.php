<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Customer\Application\AddressBook;
use Modules\Customer\Application\ConsentService;
use Modules\Customer\Application\CustomerNoteService;
use Modules\Customer\Application\CustomerSegmentService;
use Modules\Customer\Persistence\Models\Customer;
use Modules\Customer\Persistence\Models\CustomerGroup;
use Modules\Pricing\Application\PriceListService;
use Modules\Pricing\Persistence\Models\PriceList;

/**
 * CRM cho khách của đơn demo: nhóm khách, nhãn, ghi chú, đồng ý nhận tin, sổ địa chỉ, ba khách có tài khoản đăng nhập và
 * bảng giá thành viên cho nhóm VIP. Chạy sau OrderSeeder (khách do đơn tạo ra).
 *
 * Đăng nhập storefront: `lan.nguyen@example.com` (VIP — thấy giá thành viên), `minhanh@example.com`, `khanhvy@example.com`;
 * mật khẩu {@see DemoPassword::LOCAL} ở máy dev, ngẫu nhiên ở môi trường khác.
 */
final class CustomerSeeder extends Seeder
{
    /** Mã nhóm VIP dùng chung với chiến dịch "Giá thành viên" demo. */
    public const VIP = 'demo-vip';

    /** mã => [tên, mô tả]. */
    private const GROUPS = [
        self::VIP => ['VIP demo', 'Mua từ 5 triệu trong năm: giá thành viên, ưu tiên đóng gói.'],
        'demo-than-thiet' => ['Thân thiết demo', 'Đã mua từ 2 đơn trở lên.'],
        'demo-nhan-vien' => ['Nhân viên demo', 'Nhân viên cửa hàng mua hàng.'],
    ];

    /** email hoặc SĐT E.164 => [nhóm, nhãn, ghi chú, có tài khoản, đồng ý email / sms]. */
    private const PROFILES = [
        '+84912345678' => [self::VIP, ['size-s', 'thich-lua'], 'Thích chất lụa, hay mua vào đợt hàng mới. Gọi sau 18h.', true, [true, true]],
        '+84987654321' => ['demo-than-thiet', ['size-m'], 'Làm văn phòng, hỏi nhiều về chân váy và áo sơ mi.', true, [true, false]],
        '+84966888999' => [null, ['khach-moi'], null, true, [false, false]],
        '+84938555666' => ['demo-than-thiet', ['hay-doi-size'], 'Tư vấn kỹ số đo trước khi chốt đơn.', false, [true, null]],
        '+84909222333' => [null, ['thich-set'], 'Hay mua set phối sẵn, từng trả một set vì khăn bị rút sợi.', false, [true, null]],
        '+84977123123' => [null, ['can-goi-xac-nhan'], 'Từng không nghe máy khi giao — gọi trước khi gửi hàng.', false, [null, null]],
    ];

    public function run(CustomerSegmentService $segments, CustomerNoteService $notes, ConsentService $consents, AddressBook $addressBook, PriceListService $priceLists, DemoOrders $orders): void
    {
        $groups = [];
        foreach (self::GROUPS as $code => [$name, $description]) {
            $groups[$code] = CustomerGroup::query()->where('code', $code)->first()
                ?? $segments->saveGroup(['code' => $code, 'name' => $name, 'description' => $description, 'position' => count($groups)]);
        }
        $this->seedMemberPrices($priceLists, $groups[self::VIP]->id);

        $address = $orders->address();
        foreach (self::PROFILES as $phone => [$group, $tags, $note, $hasAccount, [$email, $sms]]) {
            $customer = Customer::query()->where('phone_active', $phone)->first();
            // Đã có nhãn = đã nạp trước đó hoặc nhân viên đã chăm sóc: không ghi đè.
            if ($customer === null || $segments->tagsOf($customer->id) !== []) {
                continue;
            }
            DB::transaction(function () use ($customer, $segments, $notes, $consents, $addressBook, $groups, $group, $tags, $note, $hasAccount, $email, $sms, $address): void {
                $segments->assign($customer, $customer->customer_group_id ?? ($group === null ? null : $groups[$group]->id), $tags);
                if ($note !== null) {
                    $notes->add($customer->id, $note, 'staff');
                }
                foreach (['email' => $email, 'sms' => $sms] as $channel => $granted) {
                    if ($granted !== null) {
                        $consents->set($customer->id, $channel, 'marketing', $granted, $hasAccount ? 'account' : 'checkout');
                    }
                }
                if (! $hasAccount) {
                    return;
                }
                // Đăng ký thật đòi xác minh vì hồ sơ đã có đơn; demo đặt thẳng trạng thái "đã xác minh".
                if (! $customer->isRegistered()) {
                    $customer->forceFill(['password' => DemoPassword::value(), 'registered_at' => $customer->created_at, 'email_verified_at' => $customer->created_at, 'phone_verified_at' => $customer->created_at])->save();
                }
                if ($address !== null && $addressBook->all($customer->id) === []) {
                    $contact = ['full_name' => $customer->full_name, 'phone' => $customer->phone, ...$address];
                    $addressBook->add($customer->id, [...$contact, 'label' => 'Nhà', 'street_line' => '12 Lê Lợi', 'is_default' => true]);
                    $addressBook->add($customer->id, [...$contact, 'label' => 'Công ty', 'street_line' => 'Tầng 5, 72 Lê Thánh Tôn']);
                }
            });
        }
    }

    /** Giá thành viên giảm 10% so với giá niêm yết cho đầm và áo (khách VIP đăng nhập mới thấy). */
    private function seedMemberPrices(PriceListService $priceLists, int $groupId): void
    {
        if (PriceList::query()->where('code', 'demo-gia-vip')->exists()) {
            return;
        }
        $list = $priceLists->save(['code' => 'demo-gia-vip', 'name' => 'Giá VIP demo', 'type' => 'member', 'customer_group_id' => $groupId,
            'priority' => 5, 'starts_at' => null, 'ends_at' => null, 'status' => 'active']);
        $rows = DemoPrices::discounted(0.9, fn (string $productCode): bool => str_starts_with($productCode, 'VS-D') || str_starts_with($productCode, 'VS-A'));
        if ($rows !== []) {
            $priceLists->setPrices($list, $rows);
        }
    }
}
