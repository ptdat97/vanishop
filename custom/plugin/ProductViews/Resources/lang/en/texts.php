<?php

return [
    'product_views_service_provider' => [
        'views_30_days' => 'Views (30 days)',
    ],
    'flush_views_command' => [
        'flushed' => 'Recorded :count views.',
        'compacted' => 'Compacted :count hourly rows.',
    ],
    'operations' => [
        'flush' => ['label' => 'Flush product views', 'description' => 'Writes product view counts buffered in the cache to the database.'],
        'compact' => ['label' => 'Compact product views', 'description' => 'Rolls hourly view counts older than 30 days into daily totals.'],
    ],
];
