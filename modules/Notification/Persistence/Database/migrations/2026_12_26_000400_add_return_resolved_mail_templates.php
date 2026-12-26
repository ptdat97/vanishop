<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Yêu cầu trả hàng xử lý xong mà không có tiền hoàn: trước đây khách không nhận tin nào sau "đã nhận hàng, đang xử lý". */
return new class extends Migration
{
    private const array TEMPLATES = [
        'vi' => ['{{ store_name }}: đã xử lý xong yêu cầu {{ return_number }}',
            "Chào {{ customer_name }},\n\n{{ store_name }} đã xử lý xong yêu cầu trả hàng {{ return_number }} của đơn {{ order_number }}:\n{{ return_items }}\n\nSau khi kiểm tra hàng và trừ các khoản phí nếu có, yêu cầu này không có tiền hoàn.\n\nCần trao đổi thêm, bạn liên hệ cửa hàng nhé. Xem yêu cầu: {{ order_url }}"],
        'en' => ['{{ store_name }}: return request {{ return_number }} completed',
            "Hi {{ customer_name }},\n\n{{ store_name }} has completed return request {{ return_number }} for order {{ order_number }}:\n{{ return_items }}\n\nAfter checking the items and deducting any fees, there is no refund for this request.\n\nPlease contact us if you have any questions. View your request: {{ order_url }}"],
    ];

    public function up(): void
    {
        $now = now();
        foreach (self::TEMPLATES as $locale => [$subject, $body]) {
            $row = ['type' => 'return_resolved', 'channel' => 'mail', 'locale' => $locale];
            if (! DB::table('notification_templates')->where($row)->exists()) {
                DB::table('notification_templates')->insert([...$row, 'subject' => $subject, 'body' => $body, 'meta' => null,
                    'active' => true, 'lock_version' => 0, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        DB::table('notification_templates')->where('type', 'return_resolved')->delete();
    }
};
