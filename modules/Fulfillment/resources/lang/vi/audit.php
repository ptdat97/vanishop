<?php

// Chữ của màn Nhật ký thao tác (Identity `AuditTexts`): mã hành động, loại đối tượng, khoá trong nội dung thay đổi.
return [
    'actions' => [
        'fulfillment.carrier_fee_adjusted' => 'Sửa phí hãng vận chuyển',
        'fulfillment.shipment.split' => 'Tách vận đơn',
    ],
    'subjects' => [
        'shipment' => 'Vận đơn',
    ],
    'fields' => [
        'new_shipment' => 'Vận đơn mới',
        'cod_moved' => 'COD chuyển sang vận đơn mới',
    ],
];
