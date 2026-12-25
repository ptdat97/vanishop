<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Mẫu mail mặc định cho tin thanh toán, hoàn tiền và đổi/trả gửi khách.
 */
return new class extends Migration
{
    /** @var array<string, array<string, array{string, string}>> loại tin => locale => [tiêu đề, nội dung] */
    private const array TEMPLATES = [
        'payment_request' => [
            'vi' => ['{{ store_name }}: đơn {{ order_number }} chờ thanh toán',
                "Chào {{ customer_name }},\n\nĐơn {{ order_number }} đang chờ thanh toán {{ amount_due }}.\n{{ payment_instructions }}\n{{ payment_deadline }}\n\nXem mã QR và tình trạng đơn: {{ order_url }}"],
            'en' => ['{{ store_name }}: order {{ order_number }} is awaiting payment',
                "Hi {{ customer_name }},\n\nOrder {{ order_number }} is awaiting payment of {{ amount_due }}.\n{{ payment_instructions }}\n{{ payment_deadline }}\n\nSee the QR code and order status: {{ order_url }}"],
        ],
        'payment_received' => [
            'vi' => ['{{ store_name }}: đã nhận tiền đơn {{ order_number }}',
                "Chào {{ customer_name }},\n\n{{ store_name }} đã nhận {{ paid_amount }} cho đơn {{ order_number }}. Cảm ơn bạn! Cửa hàng sẽ báo khi đơn được giao đi.\n\nXem đơn: {{ order_url }}"],
            'en' => ['{{ store_name }}: payment received for order {{ order_number }}',
                "Hi {{ customer_name }},\n\n{{ store_name }} has received {{ paid_amount }} for order {{ order_number }}. Thank you! We will let you know when it ships.\n\nView your order: {{ order_url }}"],
        ],
        'refund_completed' => [
            'vi' => ['{{ store_name }}: đã hoàn tiền đơn {{ order_number }}',
                "Chào {{ customer_name }},\n\n{{ store_name }} đã hoàn {{ refund_amount }} cho đơn {{ order_number }}. Tuỳ ngân hàng, tiền có thể mất vài ngày làm việc mới hiện trong tài khoản.\n\nXem đơn: {{ order_url }}"],
            'en' => ['{{ store_name }}: refund sent for order {{ order_number }}',
                "Hi {{ customer_name }},\n\n{{ store_name }} has refunded {{ refund_amount }} for order {{ order_number }}. Depending on your bank, it may take a few business days to appear in your account.\n\nView your order: {{ order_url }}"],
        ],
        'return_requested' => [
            'vi' => ['{{ store_name }}: đã nhận yêu cầu đổi/trả {{ return_number }}',
                "Chào {{ customer_name }},\n\n{{ store_name }} đã nhận yêu cầu đổi/trả {{ return_number }} của đơn {{ order_number }}:\n{{ return_items }}\n\nVui lòng chưa gửi hàng về. Cửa hàng sẽ xem và báo lại bạn.\n\nXem yêu cầu: {{ order_url }}"],
            'en' => ['{{ store_name }}: return request {{ return_number }} received',
                "Hi {{ customer_name }},\n\n{{ store_name }} has received return request {{ return_number }} for order {{ order_number }}:\n{{ return_items }}\n\nPlease do not send the items yet. We will review the request and get back to you.\n\nView your request: {{ order_url }}"],
        ],
        'return_approved' => [
            'vi' => ['{{ store_name }}: yêu cầu đổi/trả {{ return_number }} được duyệt',
                "Chào {{ customer_name }},\n\nYêu cầu đổi/trả {{ return_number }} của đơn {{ order_number }} đã được duyệt:\n{{ return_items }}\n\nVui lòng gửi hàng về cho cửa hàng và ghi mã {{ return_number }} lên gói hàng.\n{{ return_address }}\n\nGửi xong, bạn mở đơn để báo mã vận đơn: {{ order_url }}"],
            'en' => ['{{ store_name }}: return request {{ return_number }} approved',
                "Hi {{ customer_name }},\n\nReturn request {{ return_number }} for order {{ order_number }} has been approved:\n{{ return_items }}\n\nPlease send the items back and write {{ return_number }} on the parcel.\n{{ return_address }}\n\nOnce sent, open your order to add the tracking number: {{ order_url }}"],
        ],
        'return_received' => [
            'vi' => ['{{ store_name }}: đã nhận hàng đổi/trả {{ return_number }}',
                "Chào {{ customer_name }},\n\n{{ store_name }} đã nhận hàng bạn gửi về cho yêu cầu {{ return_number }} của đơn {{ order_number }} và đang xử lý.\n\nXem yêu cầu: {{ order_url }}"],
            'en' => ['{{ store_name }}: returned items received for {{ return_number }}',
                "Hi {{ customer_name }},\n\n{{ store_name }} has received the items you sent back for request {{ return_number }} (order {{ order_number }}) and is processing it.\n\nView your request: {{ order_url }}"],
        ],
        'return_rejected' => [
            'vi' => ['{{ store_name }}: yêu cầu đổi/trả {{ return_number }} không được duyệt',
                "Chào {{ customer_name }},\n\nRất tiếc, cửa hàng không thể nhận yêu cầu đổi/trả {{ return_number }} của đơn {{ order_number }}.\n{{ reject_reason }}\n\nCần trao đổi thêm, bạn liên hệ cửa hàng nhé. Xem đơn: {{ order_url }}"],
            'en' => ['{{ store_name }}: return request {{ return_number }} declined',
                "Hi {{ customer_name }},\n\nWe are sorry, we cannot accept return request {{ return_number }} for order {{ order_number }}.\n{{ reject_reason }}\n\nPlease contact us if you have any questions. View your order: {{ order_url }}"],
        ],
    ];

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
    }

    public function down(): void
    {
        DB::table('notification_templates')->whereIn('type', array_keys(self::TEMPLATES))->delete();
    }
};
