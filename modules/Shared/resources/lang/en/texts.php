<?php

// Chuỗi hiển thị từ server (ADR-049): nhãn định nghĩa, thông báo, lỗi — đọc bằng __('<namespace>::texts.<mục>.<khoá>').

return [
    // Người/nguồn làm việc trong lịch sử (ActorLabel).
    'actors' => ['staff' => 'Staff', 'customer' => 'Customer', 'guest' => 'Customer', 'system' => 'System', 'carrier' => 'Carrier', 'gateway' => 'Payment gateway', 'integration' => 'Connected system'],
    'alert' => [
        'high' => 'HIGH',
        'mail_details' => 'Severity: :severity · Code: :key',
        'mail_since' => 'Started: :at (:timezone)',
        'mail_website' => 'Website: :url',
        'normal' => 'NORMAL',
        'ongoing_level' => '[ONGOING] [:level]',
        'resolved_level' => '[RESOLVED] [:level]',
        'urgent' => 'URGENT',
    ],
    'app_service_provider' => [
        'phone_number_format' => 'Phone number format',
        'phone_policy_inactive' => 'The selected phone number policy (:code) has no effect because the plugin providing it is not enabled: domestic numbers are still accepted but prefixes are not checked. Enable the plugin, or set VANI_PHONE_POLICY=international.',
        'view_operations_dashboard_queues_performance' => 'View the operations dashboard (queues, performance)',
    ],
    'external_calls' => [
        'external_service_call_call_inside' => 'External service call [:call] inside an uncommitted DB transaction — move the call outside the transaction or use DB::afterCommit().',
    ],
    'idempotency_conflict' => [
        'idempotency_key_was_already_used' => 'The Idempotency-Key was already used for another request.',
        'request_idempotency_key_being_processed' => 'A request with this Idempotency-Key is being processed. Please try again later.',
    ],
    'weekly_schedule_invalid' => 'Invalid weekly schedule: pick at least one day, times as HH:MM, at most 3 windows.',
    'timezone' => [
        'label' => 'Store timezone',
        'help' => 'Times shown and entered in the Admin, emails, monthly order numbers, report periods and the time nightly jobs run. Saved data does not change (stored in UTC). Leave empty to use the default time zone.',
    ],
    'languages' => [
        'label' => 'Enable :language',
        'help' => 'Adds :language pages for customers and translation fields in the Admin. When off, those pages cannot be opened; saved translations are kept.',
    ],
    'markets' => [
        'unknown_country' => 'Invalid country codes: :countries.',
        'not_editable' => 'This market cannot be edited.',
        'country_taken' => 'Already in another market: :countries.',
        'country_required' => 'Choose at least one country before turning this market on.',
        'locale_unsupported' => 'This market\'s default language (:locale) is not enabled for the store.',
        'rate_required' => 'Enter a :currency exchange rate before turning this market on.',
        'currency_invalid' => 'Choose a currency other than :currency (the store currency).',
        'currency_locked' => 'Turn the market off before changing its currency.',
        'delete_active' => 'Turn the market off before deleting it.',
        'rate_currency' => 'Exchange rates must convert to :currency.',
    ],
    'operations' => [
        'page_cache' => ['label' => 'Refresh page cache', 'description' => 'Applies pending data changes to the public page cache. Run now clears the whole page cache.'],
        'prune_models' => ['label' => 'Prune old data', 'description' => 'Deletes data past its retention period for every module and enabled plugin (model:prune): abandoned carts, notification logs, operation task history, expired Idempotency-Keys, expired OTP codes, automation history…'],
        'alerts' => ['label' => 'Check alerts', 'description' => 'Evaluates operational alert conditions and notifies the on-call people by email or alert channels.'],
        'metrics' => ['label' => 'Snapshot operational metrics', 'description' => 'Records pending payments, outbox backlog… to Pulse and the scheduler heartbeat for /health.'],
        'durable_cache' => ['label' => 'Prune expired cache', 'description' => 'Deletes expired rows from the cache and cache_durable tables (tokens, import previews).'],
        'backup' => ['label' => 'Backup', 'description' => 'Backs up the database and data files to the backup storage. Run now creates a full backup.'],
        'backup_monitor' => ['label' => 'Check backups', 'description' => 'Checks that the backup storage has a recent backup and is within its size limit. Fails when the latest backup is too old: run the Backup task, then check again.'],
        'backup_clean' => ['label' => 'Clean old backups', 'description' => 'Deletes backups past their retention period. The latest backup is always kept.'],
        'backup_drill' => ['label' => 'Restore drill', 'description' => 'Creates a full backup, loads it into a temporary database and compares it with live data; live data is not touched. Run every quarter, outside peak hours. Runs in the background with no time limit.'],
    ],
    'cache_groups' => [
        'pages_all' => ['label' => 'All store pages', 'description' => 'Rebuilds every page shoppers see, menus and the sitemap. Use when many pages show old content.'],
        'settings' => ['label' => 'Settings and markets', 'description' => 'Reads settings, currencies and markets from the database again, then rebuilds every page. Use when saved settings do not show in the store.'],
    ],
];
