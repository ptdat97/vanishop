<?php

// Chuỗi hiển thị từ server (ADR-049): nhãn định nghĩa, thông báo, lỗi — đọc bằng __('<namespace>::texts.<mục>.<khoá>').

return [
    'order_payment_panel' => [
        'supplement' => ':label (extra)',
        'awaiting_payout' => ' (awaiting payout',
        'capture' => 'Capture',
        'cash_collected' => 'Cash collected',
        'cod_collected' => 'COD collected',
        'confirm_money_received' => 'Confirm money received',
        'confirm_payment' => 'Confirm payment',
        'gateway_reported_result' => 'Gateway reported the result',
        'no_payments_yet' => 'No payments yet',
        'note_bank_transaction_id_checked' => 'Note (bank transaction ID, checked by…)',
        'note_collected_store_delivered_itself' => 'Note (collected by, store delivered itself, carrier has not reported delivery…)',
        'note_refund_transfer_transaction_id' => 'Note (refund transfer transaction ID)',
        'payment' => 'Payment',
        'payment_2' => 'Payment:',
        'payment_management' => 'Payment management',
        'reason' => 'Reason',
        'refund' => 'Refund',
        'refund_amount_most' => 'Refund amount (at most',
        'refund_paid' => 'Refund paid',
        'refunded' => 'Refunded',
    ],
    'payment_dashboard_tasks' => [
        'reconciliation_mismatches' => 'Reconciliation mismatches',
        'refund_awaiting_payout' => 'Refund awaiting payout',
        'statement_does_not_match_order' => 'Statement or payment gateway does not match the order',
    ],
    'payment_service_provider' => [
        'confirm_money_received_manual_bank' => 'Confirm money received (manual bank transfer)',
        'no_cash_delivery_gateway_collectsondelivery' => 'No cash-on-delivery gateway (collectsOnDelivery) is accepting new transactions — exchanges requiring a top-up will be rejected. Enable vani.cod or a similar gateway.',
        'open_payments_still_pending_authorised' => ':open payments are still pending/authorised via gateway :code',
        'payment' => 'Payment',
        'payment_gateways' => 'Payment gateways',
        'refund' => 'Refund',
        'view_payments' => 'View payments',
    ],
    'payment_settlement' => [
        'authorised_amount_does_not_match' => 'Authorised amount does not match the payment',
        'captured_amount_does_not_match' => 'Captured amount does not match the payment',
    ],
    'authorization_commands' => [
        'capture_done' => 'Authorised payment captured',
        'capture_failed' => 'The goods have shipped or staff requested capture, but the gateway has not captured the authorised payment',
        'void_done' => 'Authorisation voided',
        'void_failed' => 'The gateway has not released the customer\'s authorised payment; void it in the gateway portal',
    ],
    'payment_verifier' => [
        'amount_mismatch' => 'The amount captured at :gateway differs from the recorded amount',
        'gateway_not_captured' => 'Gateway :gateway does not show this payment as captured',
        'refund_mismatch' => 'The amount refunded at :gateway differs from the recorded refund',
    ],
    'unrefunded_payments' => [
        'collected_twice' => 'The order was paid by another payment and this duplicate has no refund',
        'order_cancelled' => 'The order was cancelled but its payment is still held without a refund',
    ],
    'refund_service' => [
        'pay_out_via_label' => 'Pay out via :label',
    ],
    'settings' => [
        'capture_on' => 'Capture authorized online payments',
        'capture_on_help' => 'For gateways that authorize first (cards): when the customer is actually charged.',
        'capture_on_manual' => 'When staff click "Capture"',
        'capture_on_shipped' => 'When the shipment leaves the warehouse',
    ],
    'operations' => [
        'expire' => ['label' => 'Expire unpaid orders', 'description' => 'Cancels online-payment orders past their payment deadline, releases stock and restores promotion usage.'],
        'reconcile' => ['label' => 'Query pending payments', 'description' => 'Asks the payment gateway for the status of payments without a result (missing IPN).'],
        'refunds' => ['label' => 'Sync refunds', 'description' => 'Asks the payment gateway for the status of refunds in progress.'],
        'authorizations' => ['label' => 'Capture or void authorised payments', 'description' => 'Resends unfinished capture and void requests to the payment gateway. Refused requests go to reconciliation.'],
        'verify' => ['label' => 'Verify payments', 'description' => 'Compares payments captured in the last 7 days with the gateway and finds money owed to customers without a refund. Records differences without fixing them.'],
    ],
    'refund_account' => [
        'title' => 'Refund account',
        'add' => 'Add refund account',
        'edit' => 'Edit refund account',
        'bank_name' => 'Bank',
        'account_number' => 'Account number',
        'account_holder' => 'Account holder',
    ],
];
