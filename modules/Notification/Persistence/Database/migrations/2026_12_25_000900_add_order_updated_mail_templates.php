<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Mẫu mail mặc định khi cửa hàng sửa đơn trước khi giao (`order_updated`, L117).
 */
return new class extends Migration
{
    /** @var array<string, array{string, string}> locale => [tiêu đề, nội dung] */
    private const array TEMPLATES = [
        'vi' => ['{{ store_name }}: đơn {{ order_number }} đã được cập nhật',
            "Chào {{ customer_name }},\n\nĐơn {{ order_number }} của bạn vừa được cửa hàng cập nhật: {{ change }}\n\nĐơn hiện gồm:\n{{ items }}\n\nTổng tiền (gồm phí giao): {{ total }}\n{{ total_note }}\n{{ payment_note }}\n\nXem đơn (nhập số điện thoại đặt hàng): {{ order_url }}\n\nNếu bạn không yêu cầu thay đổi này, hãy liên hệ với cửa hàng trước khi nhận hàng.\n\n{{ store_name }}"],
        'en' => ['{{ store_name }}: order {{ order_number }} updated',
            "Hi {{ customer_name }},\n\nThe store has just updated your order {{ order_number }}: {{ change }}\n\nYour order now contains:\n{{ items }}\n\nTotal (including shipping): {{ total }}\n{{ total_note }}\n{{ payment_note }}\n\nView your order (enter the phone number used to order): {{ order_url }}\n\nIf you did not ask for this change, please contact the store before accepting the delivery.\n\n{{ store_name }}"],
    ];

    public function up(): void
    {
        $now = now();
        foreach (self::TEMPLATES as $locale => [$subject, $body]) {
            $row = ['type' => 'order_updated', 'channel' => 'mail', 'locale' => $locale];
            if (! DB::table('notification_templates')->where($row)->exists()) {
                DB::table('notification_templates')->insert([...$row, 'subject' => $subject, 'body' => $body, 'meta' => null,
                    'active' => true, 'lock_version' => 0, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        DB::table('notification_templates')->where('type', 'order_updated')->delete();
    }
};
