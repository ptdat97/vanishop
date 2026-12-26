<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Mẫu mail mặc định báo nhân viên việc đang chờ: yêu cầu đổi/trả, khoản hoàn phải tự chuyển, hàng sắp hết. */
return new class extends Migration
{
    /** @var array<string, array<string, array{string, string}>> loại tin => locale => [tiêu đề, nội dung] */
    private const array TEMPLATES = [
        'staff_return_requested' => [
            'vi' => ['Yêu cầu đổi/trả {{ return_number }}', "{{ store_name }} vừa nhận yêu cầu đổi/trả {{ return_number }} của đơn {{ order_number }}.\n\nLý do: {{ return_reason }}\n{{ return_items }}\n\nXử lý yêu cầu: {{ return_url }}"],
            'en' => ['Return request {{ return_number }}', "{{ store_name }} has a new return request {{ return_number }} for order {{ order_number }}.\n\nReason: {{ return_reason }}\n{{ return_items }}\n\nHandle the request: {{ return_url }}"],
        ],
        'staff_refund_waiting' => [
            'vi' => ['Cần hoàn {{ refund_amount }} cho đơn {{ order_number }}', "Đơn {{ order_number }} có khoản hoàn {{ refund_amount }} đang chờ nhân viên chuyển trả khách.\n\nChuyển xong, bấm \"Đã chuyển trả\" để khách nhận tin.\n\nKhoản chờ hoàn: {{ refunds_url }}\nMở đơn: {{ order_url }}"],
            'en' => ['Refund {{ refund_amount }} for order {{ order_number }}', "Order {{ order_number }} has a refund of {{ refund_amount }} waiting for staff to transfer to the customer.\n\nOnce transferred, mark it as paid out so the customer is told.\n\nPending refunds: {{ refunds_url }}\nOpen the order: {{ order_url }}"],
        ],
        'staff_low_stock' => [
            'vi' => ['{{ stock_count }} SKU sắp hết hoặc hết hàng', "{{ store_name }} có thêm {{ stock_count }} SKU đang bán sắp hết hoặc đã hết hàng:\n\n{{ stock_items }}\n\nXem lưới tồn kho: {{ stock_url }}"],
            'en' => ['{{ stock_count }} SKUs low or out of stock', "{{ store_name }} has {{ stock_count }} more SKUs on sale that are low or out of stock:\n\n{{ stock_items }}\n\nOpen the stock grid: {{ stock_url }}"],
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
