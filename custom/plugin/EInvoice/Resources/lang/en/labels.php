<?php

// Code labels (translated server-side, sent to Vue pages).

return [
    'status' => [
        'pending' => 'Pending',
        'issuing' => 'Issuing',
        'issued' => 'Issued',
        'failed' => 'Failed',
        'cancelled' => 'Cancelled',
        'replaced' => 'Replaced',
    ],
    'kind' => [
        'original' => 'Invoice',
        'adjustment' => 'Adjustment invoice (decrease)',
        'replacement' => 'Replacement invoice',
    ],
    'event' => [
        'requested' => 'requested',
        'issued' => 'issued',
        'recorded' => 'invoice number recorded',
        'retrying' => 'temporary error, will retry',
        'retried' => 'retried',
        'failed' => 'issuing failed',
        'cancelled' => 'cancelled',
        'replaced' => 'replaced',
        'buyer_updated' => 'buyer updated',
    ],
];
