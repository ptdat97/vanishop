<?php

// Chữ của màn Nhật ký thao tác (Identity `AuditTexts`): mã hành động, loại đối tượng, khoá trong nội dung thay đổi.
return [
    'actions' => [
        'return.approved' => 'Duyệt đổi/trả',
        'return.rejected' => 'Từ chối đổi/trả',
        'return.cancelled' => 'Huỷ yêu cầu đổi/trả',
        'return.in_transit' => 'Hàng trả đang gửi về',
        'return.received' => 'Nhận hàng trả',
        'return.resolved' => 'Hoàn tất trả hàng',
        'return.exchanged' => 'Tạo đơn đổi hàng',
        'return.reason_saved' => 'Lưu lý do đổi/trả',
        'return.reason_deleted' => 'Xoá lý do đổi/trả',
    ],
    'subjects' => [
        'return_request' => 'Yêu cầu đổi/trả',
        'return_reason' => 'Lý do đổi/trả',
    ],
    'fields' => [
        'replacement' => 'Đơn thay thế',
        'payable' => 'Khách trả thêm',
        'refunded' => 'Đã hoàn',
        'tracking' => 'Mã vận đơn',
        'damaged' => 'Hư hỏng',
        'return_shipping_fee' => 'Phí gửi trả',
        'return_shipping_payer' => 'Bên trả phí gửi',
    ],
];
