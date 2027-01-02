<?php

// Chuỗi hiển thị từ server (ADR-049): nhãn định nghĩa, thông báo, lỗi — đọc bằng __('<namespace>::texts.<mục>.<khoá>').

return [
    'base_price_importer' => [
        'list_price' => 'List price',
    ],
    'bulk_base_price' => [
        'list_price' => 'List price',
    ],
    'explain' => [
        'sku_not_found' => 'SKU :sku does not exist.',
        'no_price' => 'SKU :sku has no price in any active price list.',
        'price' => 'SKU :sku: selling price :amount, compare-at price :compare_at.',
        'price_list' => 'Price list',
        'type' => 'Type',
        'priority' => 'Priority',
        'amount' => 'Price',
        'result' => 'Result',
        'reason' => [
            'only_price' => 'Reason: list :list is the only list with a price.',
            'lowest_price' => 'Reason: list :list has the lowest price among the lists the customer qualifies for.',
            'priority_tiebreak' => 'Reason: several lists share the lowest price; list :list has the higher priority.',
            'order_tiebreak' => 'Reason: same price and priority; list :list was created first.',
            'strategy' => 'Reason: chosen by pricing strategy :strategy (no detailed explanation).',
        ],
        'outcome' => [
            'selected' => 'Selected',
            'higher_price' => 'Higher price',
            'lower_priority' => 'Lower priority',
            'later_list' => 'Created later',
        ],
        'excluded' => [
            'outside_schedule' => 'List :list skipped: outside its active hours.',
            'quota_exhausted' => 'List :list skipped: price quota used up or the customer reached their limit.',
        ],
    ],
    'foreign_prices' => [
        'convert' => 'Convert from :currency price',
        'convert_hint' => '% to add (0 = exact rate)',
        'rounding_charm' => 'Ends in 9 (19.99 or 1,999)',
        'rounding_whole' => 'Whole amount',
    ],
    'price_list_workspace' => [
        'list' => 'list',
        'list_2' => 'in the list',
        'no_list_price_yet' => 'no list price yet',
        'skus_already_list' => ' SKUs already in the list',
    ],
    'pricing_service_provider' => [
        'edit_price_lists_selling_prices' => 'Edit price lists and selling prices',
        'how_selling_price_chosen' => 'How the selling price is chosen',
        'price_selection_strategy' => 'Price selection strategy',
        'pricingstrategy_used_store' => 'PricingStrategy used by the store.',
        'selling_price' => 'Selling price',
        'view_price_lists' => 'View price lists',
    ],
    'product_list_prices' => [
        'apply_price_list' => 'Apply price list…',
        'list_rule_value' => 'Value (percentage or amount)',
        'no_rounding' => 'Do not round',
        'plugin_rounding' => 'Plugin rounding (overrides standard rounding)',
        'change_price' => 'Change price',
        'compare' => '
compare-at',
        'decrease' => 'Decrease by %',
        'decrease_amount' => 'Decrease by amount',
        'how_change' => 'How to change',
        'increase' => 'Increase by %',
        'no' => 'No',
        'no_price_yet' => 'No price yet',
        'price_lists' => 'Price lists',
        'remove_compare_price_end_discount' => 'Remove compare-at price (end the discount)',
        'selling_price' => 'Selling price',
        'set_new_price_every_size' => 'Set the price customers pay (every size)',
        'value_0_remove_compare_price' => 'Value (₫ or %; 0 for "Remove compare-at price")',
        'variants_without_price' => ' variants without a price',
        'when_decreasing_show_old_price' => 'When decreasing: show the old price struck through',
        'yes' => 'Yes',
    ],
    'settings' => [
        'max_discount_percent' => 'Maximum discount (%)',
        'max_discount_percent_help' => 'Sale prices and promotions cannot go below the list price by more than this. 100 = no limit. Leave empty = follow the rules of the store’s country, if any.',
    ],
    'tabs' => [
        'pricing_explain' => 'Explain price',
        'pricing_price_lists' => 'Price lists',
        'pricing_history' => 'Price history',
    ],
    'operations' => [
        'list_prices' => ['label' => 'Sync list prices', 'description' => 'Recalculates set prices from their items, then copies each product\'s lowest list price to the catalog for price filters and sorting.'],
        'sale_prices' => ['label' => 'Sync scheduled sale prices', 'description' => 'Recalculates selling prices when a price list starts or ends.'],
    ],
];
