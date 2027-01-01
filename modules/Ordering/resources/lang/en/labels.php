<?php

/*
| Nhãn hiển thị trong Admin (StatusBadge, bộ lọc, lịch sử đơn) theo mã trạng thái; mã chưa có nhãn hiển thị nguyên mã.
*/

return [
    'customer_cancellation_reasons' => [
        'changed_mind' => 'I changed my mind',
        'ordered_by_mistake' => 'I placed this order by mistake',
        'delivery_timing' => 'Delivery timing does not work for me',
        'other' => 'Other reason',
    ],
    'status_reasons' => [
        'confirmed' => ['customer_confirmed' => 'Customer confirmed', 'staff_verified' => 'Staff verified the order', 'other' => 'Other'],
        'processing' => ['packing_started' => 'Packing started', 'external_processing' => 'Order is being processed externally', 'other' => 'Other'],
        'completed' => ['delivery_confirmed' => 'Full delivery confirmed', 'store_pickup' => 'Customer picked up in store', 'external_fulfillment' => 'Delivered outside the system', 'other' => 'Other'],
    ],
    'cancellation_reasons' => [
        'changed_mind' => 'Customer changed their mind',
        'ordered_by_mistake' => 'Customer placed the order by mistake',
        'delivery_timing' => 'Delivery timing unsuitable',
        'unreachable' => 'Customer unreachable',
        'out_of_stock' => 'Out of stock',
        'recreated' => 'Order recreated to add or swap items',
        'other' => 'Other',
    ],
    'cancellation_unclassified' => 'Unclassified',
    'order_status' => ['pending' => 'Pending', 'confirmed' => 'Confirmed', 'processing' => 'Processing', 'completed' => 'Completed', 'cancelled' => 'Cancelled'],
    'payment_status' => ['unpaid' => 'Unpaid', 'authorized' => 'Authorized', 'paid' => 'Paid', 'partially_refunded' => 'Partially refunded', 'refunded' => 'Full refund', 'cod_pending' => 'COD pending', 'cod_collected' => 'COD collected', 'failed' => 'Failed', 'voided' => 'Voided'],
    'fulfillment_status' => ['unfulfilled' => 'Unfulfilled', 'allocated' => 'Awaiting carrier', 'partially_shipped' => 'Partially shipped', 'shipped' => 'Shipping', 'delivered' => 'Delivered', 'returned_to_sender' => 'Returned to sender'],
    'return_status' => ['none' => 'None', 'requested' => 'Requested', 'in_progress' => 'In progress', 'partially_returned' => 'Partially returned', 'returned' => 'Returned'],
    // Lịch sử đơn: lý do dạng mã do hệ thống ghi (OrderShowData::reason).
    'event_reason' => ['switched_to_cod' => 'Customer switched to cash on delivery', 'late_transfer' => 'Bank transfer received after the switch', 'shipments_created' => 'Shipment created', 'shipments_changed' => 'From the shipment', 'returns_changed' => 'From the return request', 'payment_captured' => 'Payment received', 'payment_authorized' => 'Payment authorized by the gateway', 'payment_timeout' => 'Payment expired', 'stock_unavailable_after_payment' => 'Out of stock after payment', 'return_window_passed' => 'Return window passed', 'order_cancelled' => 'Order cancelled', 'exchange' => 'Exchange order', 'staff_confirmed' => 'Confirmed on the order page', 'staff_confirmed_bulk' => 'Bulk confirmed', 'customer_confirmed_received' => 'Customer confirmed receipt'],
    'event_type' => ['payment_method_changed' => 'Payment method changed', 'fulfillment_status_changed' => 'Fulfilment', 'return_status_changed' => 'Return/exchange', 'lines_cancelled' => 'Items cancelled', 'line_variant_changed' => 'Size/colour changed', 'lines_added' => 'Items added', 'line_replaced' => 'Item replaced', 'shipping_fee_changed' => 'Shipping fee changed', 'work_updated' => 'Labels and assignment updated', 'status_overridden' => 'Status changed out of sequence', 'placed' => 'Placed', 'status_changed' => 'Status changed', 'payment_status_changed' => 'Payment', 'address_changed' => 'Address changed', 'phone_changed' => 'Phone number changed', 'note' => 'Note', 'delivery_issue_changed' => 'Delivery issue'],
    'delivery_issue' => ['booking_failed' => 'Booking failed', 'failed_attempt' => 'Delivery attempt failed', 'returning' => 'Returning to sender', 'returned' => 'Returned to sender'],
    'stage' => ['to_confirm' => 'To confirm', 'awaiting_payment' => 'Awaiting payment', 'to_ship' => 'To pack', 'shipping' => 'Shipping', 'issue' => 'Delivery issue', 'returns' => 'Returns', 'delivered' => 'Delivered', 'completed' => 'Completed', 'cancelled' => 'Cancelled'],
    'source' => ['web' => 'Website', 'app' => 'App', 'zalo' => 'Zalo', 'admin' => 'Admin', 'pos' => 'Store', 'exchange' => 'Exchange'],
    // Trạng thái hiển thị cho khách (tính từ 4 chiều của đơn — CustomerStatus).
    'customer_status' => ['cancelled' => 'Cancelled', 'returning' => 'Return in progress', 'returned' => 'Returned', 'partially_returned' => 'Partly returned', 'completed' => 'Completed', 'delivered' => 'Delivered', 'shipping' => 'Shipping', 'delivery_failed' => 'Delivery failed', 'awaiting_payment' => 'Awaiting payment', 'awaiting_confirmation' => 'Awaiting confirmation', 'preparing' => 'Preparing'],
];
