<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Mẫu mail mặc định cho đơn đổi hàng (`exchange_placed`): khách không nhận "đã nhận đơn, tổng 0 ₫" cho đơn hệ thống tạo.
 */
return new class extends Migration
{
    /** @var array<string, array{string, string}> locale => [tiêu đề, nội dung] */
    private const array TEMPLATES = [
        'vi' => ['{{ store_name }}: đơn đổi hàng {{ order_number }} đã được tạo',
            "Chào {{ customer_name }},\n\nĐơn đổi hàng {{ order_number }} của bạn đã được tạo, thay cho hàng bạn trả ở đơn {{ original_order_number }}.\n\nHàng đổi:\n{{ items }}\n\nSố tiền cần trả khi nhận hàng: {{ total }}\n\nXem đơn (nhập số điện thoại đặt hàng): {{ order_url }}\n\nChúng tôi sẽ báo khi đơn được giao cho đơn vị vận chuyển.\n\n{{ store_name }}"],
        'en' => ['{{ store_name }}: exchange order {{ order_number }} created',
            "Hi {{ customer_name }},\n\nYour exchange order {{ order_number }} has been created to replace the items you returned from order {{ original_order_number }}.\n\nReplacement items:\n{{ items }}\n\nAmount due on delivery: {{ total }}\n\nView your order (enter the phone number used to order): {{ order_url }}\n\nWe will let you know when the order is handed to the carrier.\n\n{{ store_name }}"],
    ];

    public function up(): void
    {
        $now = now();
        foreach (self::TEMPLATES as $locale => [$subject, $body]) {
            $row = ['type' => 'exchange_placed', 'channel' => 'mail', 'locale' => $locale];
            if (! DB::table('notification_templates')->where($row)->exists()) {
                DB::table('notification_templates')->insert([...$row, 'subject' => $subject, 'body' => $body, 'meta' => null,
                    'active' => true, 'lock_version' => 0, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        DB::table('notification_templates')->where('type', 'exchange_placed')->delete();
    }
};
