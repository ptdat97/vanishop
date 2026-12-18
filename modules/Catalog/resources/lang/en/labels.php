<?php

/*
| Nhãn hiển thị trong Admin (StatusBadge, Select) theo mã; mã chưa có nhãn hiển thị nguyên mã.
*/

return [
    'import_action' => ['create' => 'Create (draft)', 'update' => 'Update', 'error' => 'Error — skipped'],
    'product_status' => ['draft' => 'Draft', 'active' => 'On sale', 'archived' => 'Archived'],
    'option' => ['color' => 'Colour', 'size' => 'Size'],
    'option_display' => ['swatch' => 'Swatches', 'button' => 'Buttons', 'dropdown' => 'Dropdown'],
    'variant_status' => ['active' => 'On sale', 'inactive' => 'Discontinued'],
    'variant_usage' => ['ordering' => 'orders', 'returns' => 'returns', 'cart' => 'cart lines', 'inventory' => 'stock / reservations', 'pricing' => 'price lists'],
    'visibility' => ['active' => 'Visible', 'hidden' => 'Hidden'],
    'attribute_kind' => ['spec' => 'Shown & filterable (spec)', 'internal' => 'Internal only'],
    'attribute_boolean' => ['yes' => 'Yes', 'no' => 'No'],
    'facet' => ['brand' => 'Brand', 'price' => 'Price'],
    'facet_display' => ['list' => 'List', 'swatch' => 'Swatches', 'range' => 'Price range (from – to)'],
    'color_family' => [
        'white' => 'White', 'black' => 'Black', 'grey' => 'Grey', 'beige' => 'Beige', 'brown' => 'Brown', 'red' => 'Red', 'pink' => 'Pink',
        'orange' => 'Orange', 'yellow' => 'Yellow', 'green' => 'Green', 'blue' => 'Blue', 'purple' => 'Purple', 'multi' => 'Multicolour', 'metallic' => 'Metallic',
    ],
];
