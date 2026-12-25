<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Mẫu mail mặc định báo nhân viên có đơn mới (`staff_order_placed`, L153).
 */
return new class extends Migration
{
    /** @var array<string, array{string, string}> locale => [tiêu đề, nội dung] */
    private const array TEMPLATES = [
        'vi' => ['Đơn mới {{ order_number }}: {{ total }}',
            "{{ store_name }} vừa có đơn mới {{ order_number }}.\n\nKhách: {{ customer_name }}\n{{ items }}\n\nTổng tiền (gồm phí giao): {{ total }}\n{{ payment_note }}\n\nMở đơn: {{ order_url }}"],
        'en' => ['New order {{ order_number }}: {{ total }}',
            "{{ store_name }} has a new order {{ order_number }}.\n\nCustomer: {{ customer_name }}\n{{ items }}\n\nTotal (including shipping): {{ total }}\n{{ payment_note }}\n\nOpen the order: {{ order_url }}"],
    ];

    public function up(): void
    {
        $now = now();
        foreach (self::TEMPLATES as $locale => [$subject, $body]) {
            $row = ['type' => 'staff_order_placed', 'channel' => 'mail', 'locale' => $locale];
            if (! DB::table('notification_templates')->where($row)->exists()) {
                DB::table('notification_templates')->insert([...$row, 'subject' => $subject, 'body' => $body, 'meta' => null,
                    'active' => true, 'lock_version' => 0, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        DB::table('notification_templates')->where('type', 'staff_order_placed')->delete();
    }
};
