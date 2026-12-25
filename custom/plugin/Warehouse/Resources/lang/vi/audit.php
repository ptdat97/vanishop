<?php

// Chữ của màn Nhật ký thao tác (Identity `AuditTexts`): mã hành động, loại đối tượng, khoá trong nội dung thay đổi.
return [
    'actions' => [
        'inventory.transfer.created' => 'Tạo phiếu chuyển kho',
        'inventory.transfer.shipped' => 'Gửi hàng chuyển kho',
        'inventory.transfer.received' => 'Nhận hàng chuyển kho',
        'inventory.transfer.cancelled' => 'Huỷ phiếu chuyển kho',
    ],
    'subjects' => [
        'stock_transfer' => 'Phiếu chuyển kho',
    ],
    'fields' => [
        'restocked' => 'Đã nhập lại kho',
    ],
];
