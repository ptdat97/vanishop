<?php

return [
    'already_handled' => 'Nothing changed: this review was already handled.',
    'approve_skip_missing' => 'This review no longer exists.',
    'approve_skip_published' => 'Already published, possibly just approved by someone else.',
    'approved' => 'Approved :count reviews.',
    'history' => [
        'edited' => 'Edited the review',
        'hidden' => 'Hidden',
        'photo_removed' => 'Photo removed',
        'published' => 'Published',
        'rejected' => 'Rejected',
        'replied' => 'Replied',
        'reply_removed' => 'Reply removed',
    ],
    'mail' => [
        'body' => 'Hi {{ customer_name }},

Your order {{ order_number }} has been delivered: {{ items }}.

How do you like it? Your review helps other customers pick the right size: {{ review_url }}

We only send this once per order.',
        'subject' => 'How do you like your order {{ order_number }}?',
        'type' => 'Review request after delivery',
    ],
    'menu' => 'Reviews',
    'operations' => [
        'backfill' => [
            'description' => 'Adds delivered orders to the list of purchases customers can review. Run once after installing; running again adds no duplicates and sends no invitations for old orders.',
            'label' => 'Load delivered orders for reviews',
        ],
        'invite' => [
            'description' => 'Sends review requests for orders that are due, one message per order.',
            'label' => 'Invite customers to review',
        ],
    ],
    'permission_moderate' => 'Approve, hide and reply to reviews',
    'permission_view' => 'View product reviews',
    'saved' => 'Saved.',
    'settings' => [
        'ask_fit' => 'Ask whether the size runs small, true or large',
        'blocked_words' => 'Words that need approval',
        'blocked_words_help' => 'One word or phrase per line. Reviews containing one always wait for approval.',
        'edit_days' => 'Days customers can edit a review',
        'invite_after_days' => 'Send the request after delivery (days)',
        'invite_after_days_help' => '0 = do not send.',
        'max_photos' => 'Maximum photos per review',
        'max_photos_help' => '0 = no photos.',
        'moderation' => 'Publishing reviews',
        'moderation_auto' => 'Publish right away unless a word needs approval',
        'moderation_manual' => 'Staff approve first',
        'review_window_days' => 'Time to review after delivery (days)',
    ],
    'status' => [
        'hidden' => 'Hidden',
        'pending' => 'Awaiting approval',
        'published' => 'Published',
        'rejected' => 'Rejected',
    ],
    'task_low' => '1–2 star reviews awaiting approval, consider contacting the customer',
    'task_pending' => 'Reviews awaiting approval',
];
