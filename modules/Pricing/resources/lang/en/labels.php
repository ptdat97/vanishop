<?php

/*
| Nhãn hiển thị trong Admin (StatusBadge, Select) theo mã; mã chưa có nhãn hiển thị nguyên mã.
*/

return [
    'price_list_type' => ['base' => 'List price (base)', 'sale' => 'Sale', 'member' => 'Member'],
    'price_list_status' => ['active' => 'Active', 'inactive' => 'Inactive'],
    'explain' => ['no_price' => 'No price: no active price list has this SKU, or the lists that do are outside their hours or out of quota.'],
    'history' => ['system' => 'System', 'staff_removed' => 'Removed staff'],
    'matrix' => ['label' => 'Price', 'price' => 'Price (list)', 'compare_at' => 'Compare-at price', 'compare_at_help' => 'Strike-through price; leave empty when not discounted.'],
    'import_status' => ['change' => 'Price change', 'new' => 'Added to the price list', 'same' => 'Unchanged', 'invalid' => 'Price could not be read', 'compare' => 'Compare-at price must be greater than the price', 'unknown_sku' => 'SKU not found', 'duplicate' => 'Duplicate SKU, the later line is used'],
    'price_list_state' => ['running' => 'Running', 'scheduled' => 'Scheduled', 'expired' => 'Expired', 'disabled' => 'Disabled', 'outside_window' => 'Outside time window'],
    'bulk' => [
        'mode' => 'Method', 'value' => 'Value',
        'modes' => ['percent' => 'Percent off', 'amount' => 'Amount off', 'fixed' => 'Fixed price'],
        'warnings' => ['no_base' => 'No list price — skipped', 'zero' => 'Zero price', 'not_lower' => 'Not below list price', 'over_cap' => 'Over discount cap'],
    ],
];
