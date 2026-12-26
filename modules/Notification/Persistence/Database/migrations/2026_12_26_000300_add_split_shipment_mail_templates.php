<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Đơn giao nhiều kiện: tin riêng khi mới giao một phần (trước đây mỗi kiện đều báo "đơn đã giao thành công"), tin chốt đơn
 * theo phần đã giao, và tin đang giao nói rõ kiện đó gồm gì. Mẫu nhân viên đã sửa giữ nguyên.
 */
return new class extends Migration
{
    private const array TEMPLATES = [
        'shipment_part_delivered' => [
            'vi' => ['{{ store_name }}: đã giao một phần đơn {{ order_number }}',
                "Chào {{ customer_name }},\n\nMột kiện hàng của đơn {{ order_number }} đã giao thành công, gồm:\n{{ shipment_items }}\n\n{{ remaining_note }}\n\nXem đơn (nhập số điện thoại đặt hàng): {{ order_url }}\n\n{{ store_name }}"],
            'en' => ['{{ store_name }}: part of order {{ order_number }} delivered',
                "Hi {{ customer_name }},\n\nOne parcel of order {{ order_number }} has been delivered, containing:\n{{ shipment_items }}\n\n{{ remaining_note }}\n\nView your order (enter the phone number used to order): {{ order_url }}\n\n{{ store_name }}"],
        ],
        'order_settled' => [
            'vi' => ['{{ store_name }}: đơn {{ order_number }} đã chốt theo hàng đã giao',
                "Chào {{ customer_name }},\n\nMột phần hàng của đơn {{ order_number }} không giao được và đã về lại cửa hàng, nên cửa hàng bỏ phần đó khỏi đơn.\n\nHàng đã giao cho bạn:\n{{ items }}\n\nTổng tiền (gồm phí giao): {{ total }}\n{{ total_note }}\n{{ payment_note }}\n\nXem đơn (nhập số điện thoại đặt hàng): {{ order_url }}\n\nNếu có gì chưa đúng, bạn liên hệ cửa hàng nhé.\n\n{{ store_name }}"],
            'en' => ['{{ store_name }}: order {{ order_number }} closed with the items delivered',
                "Hi {{ customer_name }},\n\nPart of order {{ order_number }} could not be delivered and has come back to the store, so we removed it from your order.\n\nItems delivered to you:\n{{ items }}\n\nTotal (including shipping): {{ total }}\n{{ total_note }}\n{{ payment_note }}\n\nView your order (enter the phone number used to order): {{ order_url }}\n\nPlease contact us if anything looks wrong.\n\n{{ store_name }}"],
        ],
    ];

    /** Mẫu `shipment_shipped` mặc định trước đợt này; `|` là chỗ chèn. */
    private const array SHIPPED = [
        'vi' => "Chào {{ customer_name }},\n\nĐơn {{ order_number }} đang trên đường giao tới bạn.\n\nVận chuyển: {{ carrier }}\nMã vận đơn: {{ tracking_number }}\n|{{ import_duties_note }}\n\nXem đơn (nhập số điện thoại đặt hàng): {{ order_url }}\n\n{{ store_name }}",
        'en' => "Hi {{ customer_name }},\n\nOrder {{ order_number }} is on its way to you.\n\nCarrier: {{ carrier }}\nTracking number: {{ tracking_number }}\n|{{ import_duties_note }}\n\nView your order (enter the phone number used to order): {{ order_url }}\n\n{{ store_name }}",
    ];

    private const string PACKAGE_LINE = "{{ package_note }}\n";

    public function up(): void
    {
        $now = now();
        foreach (self::TEMPLATES as $type => $locales) {
            foreach ($locales as $locale => [$subject, $body]) {
                $row = ['type' => $type, 'channel' => 'mail', 'locale' => $locale];
                if (! DB::table('notification_templates')->where($row)->exists()) {
                    DB::table('notification_templates')->insert([...$row, 'subject' => $subject, 'body' => $body, 'meta' => null,
                        'active' => true, 'lock_version' => 0, 'created_at' => $now, 'updated_at' => $now]);
                }
            }
        }
        $this->replaceShipped('', self::PACKAGE_LINE);
    }

    public function down(): void
    {
        DB::table('notification_templates')->whereIn('type', array_keys(self::TEMPLATES))->delete();
        $this->replaceShipped(self::PACKAGE_LINE, '');
    }

    private function replaceShipped(string $from, string $to): void
    {
        foreach (self::SHIPPED as $locale => $body) {
            DB::table('notification_templates')
                ->where(['type' => 'shipment_shipped', 'channel' => 'mail', 'locale' => $locale, 'body' => str_replace('|', $from, $body)])
                ->update(['body' => str_replace('|', $to, $body), 'updated_at' => now()]);
        }
    }
};
