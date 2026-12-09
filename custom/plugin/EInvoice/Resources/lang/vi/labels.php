<?php

// Nhãn theo mã (server dịch, gửi cho trang Vue).

return [
    'status' => [
        'pending' => 'Chờ phát hành',
        'issuing' => 'Đang phát hành',
        'issued' => 'Đã phát hành',
        'failed' => 'Lỗi',
        'cancelled' => 'Đã huỷ',
        'replaced' => 'Đã thay thế',
    ],
    'kind' => [
        'original' => 'Hoá đơn',
        'adjustment' => 'Hoá đơn điều chỉnh giảm',
        'replacement' => 'Hoá đơn thay thế',
    ],
    'event' => [
        'requested' => 'lập yêu cầu',
        'issued' => 'đã phát hành',
        'recorded' => 'nhập số hoá đơn',
        'retrying' => 'lỗi tạm, sẽ thử lại',
        'retried' => 'thử lại',
        'failed' => 'phát hành lỗi',
        'cancelled' => 'huỷ',
        'replaced' => 'được thay thế',
        'buyer_updated' => 'sửa người mua',
    ],
];
