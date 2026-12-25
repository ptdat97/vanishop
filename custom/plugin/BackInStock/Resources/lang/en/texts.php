<?php

return [
    'cancelled' => 'Alert cancelled.',
    'csv' => [
        'available' => 'Available',
        'converted' => 'Bought after alert (30 days)',
        'notified' => 'Notified (30 days)',
        'oldest' => 'Waiting since',
        'options' => 'Options',
        'product' => 'Product',
        'sku' => 'SKU',
        'waiting' => 'Waiting',
    ],
    'mail' => [
        'body' => 'Hello,

{{ item_name }} is back in stock.

View and order: {{ product_url }}

Quantities are limited and we have not reserved one for you. This is the only message for this alert.

Stop this alert: {{ unsubscribe_url }}',
        'subject' => '{{ item_name }} is back in stock',
        'type' => 'Back in stock (requested by customer)',
    ],
    'menu' => 'Waiting customers',
    'nothing_sent' => 'No one was notified: there is not enough stock, or the waiting customers have no available channel.',
    'operations' => [
        'prune' => [
            'description' => 'Close alerts past their limit and delete the email and phone number of alerts closed for more than 180 days.',
            'label' => 'Clean up back in stock alerts',
        ],
        'sweep' => [
            'description' => 'Notify the next batch for SKUs still in stock, and SKUs whose earlier alert was missed. Safe to run again.',
            'label' => 'Notify waiting customers',
        ],
    ],
    'permission_manage' => 'View customers waiting for a SKU, notify now, cancel alerts',
    'permission_view' => 'View back in stock demand',
    'sent' => 'Notified :count customers.',
    'settings' => [
        'batch_interval_hours' => 'Hours between batches',
        'batch_interval_hours_help' => 'If there is still stock after this many hours, the next batch is notified.',
        'channel_both' => 'Email or phone number',
        'channel_email' => 'Email',
        'channel_phone' => 'Phone number',
        'enabled_channels' => 'Contact to ask for',
        'enabled_channels_help' => 'Only ask for a phone number once a plugin can message phone numbers and a template exists for "Back in stock" in Admin → Notifications; without one, customers who leave only a phone number get no message.',
        'expire_days' => 'Longest wait in days',
        'expire_days_help' => 'Alerts close on their own after this many days without stock.',
        'min_available' => 'Minimum stock to notify',
        'min_available_help' => 'The available quantity must reach this level to count as back in stock.',
        'notify_ratio' => 'Customers notified per item in stock',
        'notify_ratio_help' => 'With 2 items and a ratio of 3, the 6 earliest customers are notified. 0 = everyone at once.',
    ],
    'urgent' => 'Sold-out SKUs with :count or more waiting',
    'waiting' => 'Waiting',
];
