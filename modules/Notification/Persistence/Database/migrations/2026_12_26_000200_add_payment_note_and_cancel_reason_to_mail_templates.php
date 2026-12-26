<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Email đặt đơn nói rõ đơn còn chờ tiền và hạn trả; email huỷ đơn nêu lý do khi đơn tự huỷ vì quá hạn thanh toán. Biến rỗng
 * thì dòng đó không hiện. Chỉ thay mẫu còn nguyên bản mặc định; mẫu nhân viên đã sửa giữ nguyên.
 */
return new class extends Migration
{
    /** @var list<array{string, string, string, string}> [loại tin, locale, đoạn cũ, đoạn mới] */
    private const array CHANGES = [
        ['order_placed', 'vi', "{{ total }}\n{{ import_duties_note }}\n", "{{ total }}\n{{ import_duties_note }}\n{{ payment_note }}\n"],
        ['order_placed', 'en', "{{ total }}\n{{ import_duties_note }}\n", "{{ total }}\n{{ import_duties_note }}\n{{ payment_note }}\n"],
        ['order_cancelled', 'vi', 'đã được huỷ. Nếu bạn', "đã được huỷ.\n{{ cancel_reason }}\n\nNếu bạn"],
        ['order_cancelled', 'en', 'has been cancelled. If you', "has been cancelled.\n{{ cancel_reason }}\n\nIf you"],
    ];

    /** Nội dung mặc định trước đợt này. */
    private const array BODIES = [
        'order_placed.vi' => "Chào {{ customer_name }},\n\n{{ store_name }} đã nhận đơn {{ order_number }}.\n\n{{ items }}\n\nTổng cộng (gồm phí giao): {{ total }}\n{{ import_duties_note }}\n\nXem đơn (nhập số điện thoại đặt hàng): {{ order_url }}\n\nChúng tôi sẽ báo khi đơn được giao cho đơn vị vận chuyển.\n\nCảm ơn bạn đã mua sắm!",
        'order_placed.en' => "Hi {{ customer_name }},\n\n{{ store_name }} has received order {{ order_number }}.\n\n{{ items }}\n\nTotal (including shipping): {{ total }}\n{{ import_duties_note }}\n\nView your order (enter the phone number used to order): {{ order_url }}\n\nWe will let you know when the order is handed to the carrier.\n\nThank you for shopping with us!",
        'order_cancelled.vi' => "Chào {{ customer_name }},\n\nĐơn {{ order_number }} đã được huỷ. Nếu bạn đã thanh toán, tiền sẽ được hoàn theo phương thức ban đầu.\n\n{{ store_name }}",
        'order_cancelled.en' => "Hi {{ customer_name }},\n\nOrder {{ order_number }} has been cancelled. If you have paid, the money will be refunded to your original payment method.\n\n{{ store_name }}",
    ];

    public function up(): void
    {
        foreach (self::CHANGES as [$type, $locale, $old, $new]) {
            $body = self::BODIES["{$type}.{$locale}"];
            $this->replace($type, $locale, $body, str_replace($old, $new, $body));
        }
    }

    public function down(): void
    {
        foreach (self::CHANGES as [$type, $locale, $old, $new]) {
            $body = self::BODIES["{$type}.{$locale}"];
            $this->replace($type, $locale, str_replace($old, $new, $body), $body);
        }
    }

    private function replace(string $type, string $locale, string $from, string $to): void
    {
        DB::table('notification_templates')
            ->where(['type' => $type, 'channel' => 'mail', 'locale' => $locale, 'body' => $from])
            ->update(['body' => $to, 'updated_at' => now()]);
    }
};
