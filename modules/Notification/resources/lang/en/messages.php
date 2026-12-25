<?php

return [
    'unsubscribe_footer' => 'No longer want promotional emails? Unsubscribe here: :url',
    'saved' => 'Template saved.',
    'deleted' => 'Template deleted.',
    'stale' => 'This template was changed by someone else. Please reload.',
    'duplicate' => 'A template already exists for this type, channel and locale.',
    'empty' => 'Content (or channel parameters such as a ZNS template_id) is required.',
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
];
