<?php

return [
    'unsubscribe_footer' => 'No longer want promotional emails? Unsubscribe here: :url',
    'delivery_saved' => 'Delivery settings saved.',
    'channel_toggled' => 'Channel updated.',
    'template_missing' => 'This channel has no template for the event yet. Create one first.',
    'saved' => 'Template saved.',
    'deleted' => 'Template deleted.',
    'resent' => ':count messages queued to send again.',
    'nothing_to_resend' => 'None of the selected messages have failed.',
    'stale' => 'This template was changed by someone else. Please reload.',
    'duplicate' => 'A template already exists for this type, channel and locale.',
    'empty' => 'Content (or channel parameters) is required.',
    'subject_required' => 'Email templates need a subject.',
    'import_duties_note' => 'The total does not include import duties, taxes or customs fees charged in the destination country. The recipient pays these.',
    // Biến của tin `order_updated`.
    'order_updated' => [
        'changes' => [
            'shipping_fee' => 'The shipping fee was adjusted.',
            'lines_added' => 'Items were added to your order.',
            'line_replaced' => 'An item was replaced with a different product.',
            'lines_cancelled' => 'Items were removed from your order.',
            'line_variant_changed' => 'The size/colour of an item was changed.',
        ],
        'total_increased' => 'The total went up by :amount.',
        'total_decreased' => 'The total went down by :amount.',
        'due_on_delivery' => 'Amount due on delivery: :amount',
        'refund' => 'If you have overpaid, the store will refund the difference.',
    ],
    // Biến `payment_note` của tin `staff_order_placed`.
    'staff_order_placed' => [
        'due_on_delivery' => 'Collect on delivery: :amount',
        'paid' => 'Paid.',
        'awaiting_payment' => 'Not paid yet, waiting for the customer to pay.',
    ],
    // Dòng của biến `stock_items` trong tin `staff_low_stock`.
    'staff_low_stock' => [
        'out' => 'out of stock',
        'left' => ':count left',
        'more' => '… and :count more SKUs, see the stock grid.',
    ],
    'order_placed' => [
        'awaiting_payment' => 'Your order is awaiting payment.',
    ],
    'shipment' => [
        'package' => "This order ships in several parcels. This one contains:\n:items",
        'remaining' => 'The rest of your order will arrive separately. We will keep you posted.',
    ],
    'order_cancelled' => [
        'payment_timeout' => 'Reason: the payment deadline passed before the store received your payment. You are welcome to order again on our website.',
    ],
    // Variables of the `payment_request` message.
    'payment_request' => [
        'bank' => 'Bank: :value',
        'account_number' => 'Account number: :value',
        'account_name' => 'Account name: :value',
        'transfer_content' => 'Transfer message: :value',
        'deadline' => 'Please pay before :time, or the order will be cancelled automatically.',
    ],
    // Variables of the return messages.
    'return_updated' => [
        'address' => 'Return address: :value',
        'reject_reason' => 'Reason: :value',
    ],
    // Sample data for the template preview.
    'sample' => [
        'customer_name' => 'Jane Smith',
        'product' => 'Silk dress',
        'carrier' => 'Delivery company',
        'bank' => 'Store bank',
        'address' => '12 Nguyen Trai, Hanoi',
        'return_reason' => 'Does not fit',
        'reject_reason' => 'The item has been worn.',
    ],
];
