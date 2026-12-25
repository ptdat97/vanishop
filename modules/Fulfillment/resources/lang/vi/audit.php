<?php

// Chữ của màn Nhật ký thao tác (Identity `AuditTexts`): mã hành động, loại đối tượng, khoá trong nội dung thay đổi.
return [
    'actions' => [
        'payment.cod_statement.imported' => 'Nhập bảng kê COD',
        'fulfillment.carrier_fee_adjusted' => 'Sửa phí hãng vận chuyển',
        'fulfillment.shipment.split' => 'Tách vận đơn',
    ],
    'subjects' => [
        'shipment' => 'Vận đơn',
        'reconciliation' => 'Đối soát COD',
    ],
    'fields' => [
        'fees' => 'Dòng ghi phí',
        'matched' => 'Khớp',
        'skipped' => 'Bỏ qua',
        'mismatched' => 'Lệch',
        'overwrite_fees' => 'Ghi đè phí',
        'new_shipment' => 'Vận đơn mới',
        'cod_moved' => 'COD chuyển sang vận đơn mới',
    ],
];
