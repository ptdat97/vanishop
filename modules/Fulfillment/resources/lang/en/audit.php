<?php

// Chữ của màn Nhật ký thao tác (Identity `AuditTexts`): mã hành động, loại đối tượng, khoá trong nội dung thay đổi.
return [
    'actions' => [
        'payment.cod_statement.imported' => 'Imported COD statement',
        'fulfillment.carrier_fee_adjusted' => 'Adjusted carrier fee',
        'fulfillment.shipment.split' => 'Split shipment',
    ],
    'subjects' => [
        'shipment' => 'Shipment',
        'reconciliation' => 'COD reconciliation',
    ],
    'fields' => [
        'fees' => 'Fee lines',
        'matched' => 'Matched',
        'skipped' => 'Skipped',
        'mismatched' => 'Mismatched',
        'overwrite_fees' => 'Overwrite fees',
        'new_shipment' => 'New shipment',
        'cod_moved' => 'COD moved',
    ],
];
