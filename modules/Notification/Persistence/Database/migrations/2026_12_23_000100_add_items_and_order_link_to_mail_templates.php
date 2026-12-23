<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Email đơn hàng mặc định có thêm danh sách món và link tra cứu đơn. Chỉ thay mẫu còn nguyên bản mặc định cũ; mẫu nhân viên
 * đã sửa giữ nguyên.
 */
return new class extends Migration
{
    /** @var array<string, array<string, array{string, string}>> locale => loại tin => [nội dung cũ, nội dung mới] */
    private const array BODIES = [
        'vi' => [
            'order_placed' => [
                "Chào {{ customer_name }},\n\n{{ store_name }} đã nhận đơn {{ order_number }}, tổng {{ total }}.\nChúng tôi sẽ báo khi đơn được giao cho đơn vị vận chuyển.\n\nCảm ơn bạn đã mua sắm!",
                "Chào {{ customer_name }},\n\n{{ store_name }} đã nhận đơn {{ order_number }}.\n\n{{ items }}\n\nTổng cộng (gồm phí giao): {{ total }}\n\nXem đơn (nhập số điện thoại đặt hàng): {{ order_url }}\n\nChúng tôi sẽ báo khi đơn được giao cho đơn vị vận chuyển.\n\nCảm ơn bạn đã mua sắm!",
            ],
            'shipment_shipped' => [
                "Chào {{ customer_name }},\n\nĐơn {{ order_number }} đã được giao cho {{ carrier }}. Mã vận đơn: {{ tracking_number }}.\n\n{{ store_name }}",
                "Chào {{ customer_name }},\n\nĐơn {{ order_number }} đang trên đường giao tới bạn.\n\nVận chuyển: {{ carrier }}\nMã vận đơn: {{ tracking_number }}\n\nXem đơn (nhập số điện thoại đặt hàng): {{ order_url }}\n\n{{ store_name }}",
            ],
            'shipment_delivered' => [
                "Chào {{ customer_name }},\n\nĐơn {{ order_number }} đã giao thành công. Cảm ơn bạn và hẹn gặp lại!\n\n{{ store_name }}",
                "Chào {{ customer_name }},\n\nĐơn {{ order_number }} đã giao thành công. Cảm ơn bạn và hẹn gặp lại!\n\nXem đơn (nhập số điện thoại đặt hàng): {{ order_url }}\n\n{{ store_name }}",
            ],
        ],
        'en' => [
            'order_placed' => [
                "Hi {{ customer_name }},\n\n{{ store_name }} has received order {{ order_number }}, total {{ total }}.\nWe will let you know when the order is handed to the carrier.\n\nThank you for shopping with us!",
                "Hi {{ customer_name }},\n\n{{ store_name }} has received order {{ order_number }}.\n\n{{ items }}\n\nTotal (including shipping): {{ total }}\n\nView your order (enter the phone number used to order): {{ order_url }}\n\nWe will let you know when the order is handed to the carrier.\n\nThank you for shopping with us!",
            ],
            'shipment_shipped' => [
                "Hi {{ customer_name }},\n\nOrder {{ order_number }} has been handed to {{ carrier }}. Tracking number: {{ tracking_number }}.\n\n{{ store_name }}",
                "Hi {{ customer_name }},\n\nOrder {{ order_number }} is on its way to you.\n\nCarrier: {{ carrier }}\nTracking number: {{ tracking_number }}\n\nView your order (enter the phone number used to order): {{ order_url }}\n\n{{ store_name }}",
            ],
            'shipment_delivered' => [
                "Hi {{ customer_name }},\n\nOrder {{ order_number }} has been delivered. Thank you, and see you again!\n\n{{ store_name }}",
                "Hi {{ customer_name }},\n\nOrder {{ order_number }} has been delivered. Thank you, and see you again!\n\nView your order (enter the phone number used to order): {{ order_url }}\n\n{{ store_name }}",
            ],
        ],
    ];

    public function up(): void
    {
        $this->replace(0, 1);
    }

    public function down(): void
    {
        $this->replace(1, 0);
    }

    private function replace(int $from, int $to): void
    {
        foreach (self::BODIES as $locale => $types) {
            foreach ($types as $type => $bodies) {
                DB::table('notification_templates')
                    ->where('type', $type)->where('channel', 'mail')->where('locale', $locale)->where('body', $bodies[$from])
                    ->update(['body' => $bodies[$to], 'updated_at' => now()]);
            }
        }
    }
};
