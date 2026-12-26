<?php

/*
| Nhãn hiển thị trong Admin (StatusBadge, Select) theo mã; mã chưa có nhãn hiển thị nguyên mã.
*/

return [
    'count_status' => ['counting' => 'Counting', 'applied' => 'Applied', 'cancelled' => 'Cancelled'],
    'receipt_status' => ['draft' => 'Draft', 'received' => 'Received', 'cancelled' => 'Cancelled'],
    'bulk_action' => ['set' => 'Set on hand =', 'adjust' => 'Add/remove stock', 'zero' => 'Sold out (on hand = 0)', 'safety' => 'Set safety stock ='],
    'import_status' => ['change' => 'Change', 'same' => 'Unchanged', 'unknown_sku' => 'Unknown SKU', 'set' => 'Set has no stock of its own', 'unknown_location' => 'Unknown location', 'external' => 'Managed by an external system', 'duplicate' => 'Duplicate of an earlier row', 'invalid' => 'Invalid quantity'],
    'default_location' => 'Main warehouse',
    'location_type' => ['warehouse' => 'Warehouse', 'store' => 'Store', 'virtual' => 'Virtual (dropship, partner)'],
    'location_status' => ['active' => 'Active', 'inactive' => 'Inactive'],
    'stock_action' => ['adjust' => 'Add/remove stock', 'count' => 'Stock count (set counted)', 'safety' => 'Safety stock'],
    // Loại lý do khi tồn giảm mà không do bán (ReductionCause).
    'reduction_cause' => ['damaged' => 'Damaged', 'lost' => 'Lost', 'sample' => 'Sample or gift', 'other' => 'Other', 'count' => 'Counted less'],
    'transfer_status' => ['pending' => 'Pending', 'shipped' => 'In transit', 'received' => 'Received', 'cancelled' => 'Cancelled'],
    'discrepancy' => ['external_mismatch' => 'External ≠ VaniShop', 'reserved_mismatch' => 'Holds ≠ reserved', 'reserved_off_ledger' => 'Reserved off ledger', 'on_hand_off_ledger' => 'On hand off ledger', 'negative_on_hand' => 'Negative on hand', 'orphan_hold' => 'Held for a closed order'],
    'resolution' => ['repaired' => 'Reserved repaired', 'applied' => 'Source applied', 'rejected' => 'Rejected — see note', 'settled' => 'Released / deducted'],
    'matrix' => ['label' => 'Stock', 'on_hand' => 'On hand at :location', 'reason' => 'Stock edited in the variant matrix'],
    'movement_type' => ['sync' => 'Sync', 'reserve' => 'Reserved', 'release' => 'Released', 'commit' => 'Shipped', 'return' => 'Returned to stock', 'adjust' => 'Adjustment', 'receive' => 'Received', 'transfer_out' => 'Transfer out', 'transfer_in' => 'Transfer in', 'safety_stock' => 'Safety stock', 'reconcile' => 'Reserved corrected'],
    // Lý do dạng mã do hệ thống ghi trong sổ biến động (MovementHistory).
    'movement_reason' => ['order_cancelled' => 'Order cancelled', 'order_lines_cancelled' => 'Items cancelled', 'order_line_variant_changed' => 'Size/colour changed', 'orphan_hold_released' => 'Released from reconciliation', 'customer_return' => 'Customer return', 'returned_to_sender' => 'Returned by carrier', 'transfer' => 'Transfer', 'safety_stock' => 'Safety stock set', 'untracked_top_up' => 'Stock not tracked', 'payment_timeout' => 'Payment expired', 'stock_unavailable_after_payment' => 'Out of stock after payment'],
];
