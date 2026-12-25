<?php

// Chữ của màn Nhật ký thao tác (Identity `AuditTexts`): mã hành động, loại đối tượng, khoá trong nội dung thay đổi.
return [
    'actions' => [
        'order.confirmed' => 'Confirmed order',
        'order.completed' => 'Completed order',
        'order.cancelled' => 'Cancelled order',
        'order.address_changed' => 'Changed delivery address',
        'order.phone_changed' => 'Changed order phone number',
        'order.lines_cancelled' => 'Cancelled order lines',
        'order.line_variant_changed' => 'Changed size/colour',
        'order.lines_added' => 'Added order lines',
        'order.line_replaced' => 'Replaced order line',
        'order.shipping_fee_changed' => 'Changed shipping fee',
        'order.status_action' => 'Ran order status action',
        'order.status_overridden' => 'Overrode order status',
        'orders.exported' => 'Exported orders',
        'orders.work_updated' => 'Updated order work',
    ],
    'subjects' => [
        'order' => 'Order',
    ],
    'fields' => [
        'added_labels' => 'Added labels',
        'removed_labels' => 'Removed labels',
        'by' => 'By',
        'cancellation' => 'Cancellation',
        'order_line_id' => 'Order line',
        'line_id' => 'Order line',
        'new_line_id' => 'New line',
        'promotion_clawback' => 'Promotion clawback',
        'mode' => 'Export mode',
        'filters' => 'Filters',
        'contacts' => 'Includes contacts',
    ],
];
