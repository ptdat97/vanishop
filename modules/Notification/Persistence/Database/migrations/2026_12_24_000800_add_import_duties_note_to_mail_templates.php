<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Email đặt đơn và đang giao có câu báo người nhận trả thuế nhập khẩu (ADR-061 §8); đơn trong nước biến này rỗng nên không
 * có dòng nào. Chỉ thay mẫu còn nguyên bản mặc định; mẫu nhân viên đã sửa giữ nguyên.
 */
return new class extends Migration
{
    private const string LINE = "{{ import_duties_note }}\n";

    /** @var list<array{string, string, string}> [loại tin, locale, nội dung mặc định trước đợt này, dùng `|` đánh dấu chỗ chèn] */
    private const array BODIES = [
        ['order_placed', 'vi', "Chào {{ customer_name }},\n\n{{ store_name }} đã nhận đơn {{ order_number }}.\n\n{{ items }}\n\nTổng cộng (gồm phí giao): {{ total }}\n|\nXem đơn (nhập số điện thoại đặt hàng): {{ order_url }}\n\nChúng tôi sẽ báo khi đơn được giao cho đơn vị vận chuyển.\n\nCảm ơn bạn đã mua sắm!"],
        ['order_placed', 'en', "Hi {{ customer_name }},\n\n{{ store_name }} has received order {{ order_number }}.\n\n{{ items }}\n\nTotal (including shipping): {{ total }}\n|\nView your order (enter the phone number used to order): {{ order_url }}\n\nWe will let you know when the order is handed to the carrier.\n\nThank you for shopping with us!"],
        ['shipment_shipped', 'vi', "Chào {{ customer_name }},\n\nĐơn {{ order_number }} đang trên đường giao tới bạn.\n\nVận chuyển: {{ carrier }}\nMã vận đơn: {{ tracking_number }}\n|\nXem đơn (nhập số điện thoại đặt hàng): {{ order_url }}\n\n{{ store_name }}"],
        ['shipment_shipped', 'en', "Hi {{ customer_name }},\n\nOrder {{ order_number }} is on its way to you.\n\nCarrier: {{ carrier }}\nTracking number: {{ tracking_number }}\n|\nView your order (enter the phone number used to order): {{ order_url }}\n\n{{ store_name }}"],
    ];

    public function up(): void
    {
        $this->replace('', self::LINE);
    }

    public function down(): void
    {
        $this->replace(self::LINE, '');
    }

    private function replace(string $from, string $to): void
    {
        foreach (self::BODIES as [$type, $locale, $body]) {
            DB::table('notification_templates')
                ->where('type', $type)->where('channel', 'mail')->where('locale', $locale)->where('body', str_replace('|', $from, $body))
                ->update(['body' => str_replace('|', $to, $body), 'updated_at' => now()]);
        }
    }
};
