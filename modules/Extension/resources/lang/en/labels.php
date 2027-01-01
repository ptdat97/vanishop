<?php

/*
| Nhãn hiển thị trong Admin (StatusBadge, Select) theo mã; mã chưa có nhãn hiển thị nguyên mã.
*/

return [
    'plugin_status' => ['discovered' => 'Not installed', 'installed' => 'Installed, not enabled', 'enabled' => 'Enabled', 'draining' => 'Draining', 'disabled' => 'Disabled', 'failed' => 'Failed'],
    'plugin_kind' => ['payment_gateway' => 'Payment', 'shipping_carrier' => 'Shipping carrier', 'shipping_rate' => 'Shipping rate', 'tax' => 'Tax', 'promotion' => 'Promotion', 'notification_channel' => 'Notification channel', 'search' => 'Search', 'integration' => 'Integration', 'image_format' => 'Image', 'video' => 'Video', 'marketing' => 'Marketing', 'analytics' => 'Analytics', 'customer_service' => 'Customer service', 'content' => 'Content', 'theme_extension' => 'Theme', 'language' => 'Language', 'feature' => 'Feature'],
    'operation_status' => ['ok' => 'OK', 'queued' => 'Queued', 'running' => 'Running', 'interrupted' => 'Interrupted', 'failed' => 'Failed', 'overdue' => 'Overdue', 'never' => 'Never run'],
    'operation_run_status' => ['succeeded' => 'Succeeded', 'failed' => 'Failed', 'skipped' => 'Skipped', 'running' => 'Running'],
    'operation_group' => ['orders' => 'Orders & payments', 'inventory' => 'Inventory', 'catalog' => 'Products & pricing', 'customers' => 'Customers', 'integration' => 'Integrations & automation', 'cleanup' => 'Data cleanup', 'monitoring' => 'Monitoring & backup'],
    'operation_trigger' => ['schedule' => 'Schedule / command line', 'manual' => 'Staff'],
    'operation_run_type' => ['now' => 'Runs now', 'background' => 'Background'],
    'cache_section' => ['pages' => 'Store pages', 'data' => 'Data'],
];
