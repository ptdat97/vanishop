<?php

// Chữ của màn Nhật ký thao tác (Identity `AuditTexts`): mã hành động, loại đối tượng, khoá trong nội dung thay đổi.
return [
    'actions' => [
        'fulfillment.carrier_fee_adjusted' => 'Adjusted carrier fee',
        'fulfillment.shipment.split' => 'Split shipment',
    ],
    'subjects' => [
        'shipment' => 'Shipment',
    ],
    'fields' => [
        'new_shipment' => 'New shipment',
        'cod_moved' => 'COD moved',
    ],
];
