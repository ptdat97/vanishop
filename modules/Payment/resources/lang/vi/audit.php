<?php

// Chữ của màn Nhật ký thao tác (Identity `AuditTexts`): mã hành động, loại đối tượng, khoá trong nội dung thay đổi.
return [
    'actions' => [
        'payment.retried' => 'Đổi cách thanh toán',
        'payment.switched_to_cod' => 'Đổi sang trả khi nhận hàng',
        'payment.confirmed_manually' => 'Xác nhận đã nhận tiền',
        'payment.cod_collected_manually' => 'Ghi nhận đã thu COD',
        'payment.reconciliation_resolved' => 'Xử lý dòng đối soát lệch',
        'payment.refund_account_saved' => 'Lưu tài khoản nhận tiền hoàn',
        'payment.amount_due_changed' => 'Đổi số tiền phải thu',
        'payment.supplement_opened' => 'Mở khoản thu thêm',
        'payment.refund_created' => 'Tạo hoàn tiền',
        'payment.refund_requested' => 'Yêu cầu hoàn tiền',
        'payment.refund_approved' => 'Duyệt hoàn tiền',
        'payment.refund_rejected' => 'Từ chối hoàn tiền',
        'payment.refund_superseded' => 'Thay yêu cầu hoàn bằng hoàn toàn bộ',
        'payment.refund_completed' => 'Hoàn tất hoàn tiền',
        'payment.refund_gateway_failed' => 'Hoàn tiền qua cổng bị lỗi',
    ],
    'subjects' => [
        'payment' => 'Khoản thanh toán',
        'refund' => 'Khoản hoàn tiền',
        'reconciliation_entry' => 'Dòng đối soát',
    ],
    'fields' => [
        'change' => 'Lý do đổi',
        'resolution' => 'Cách xử lý',
        'bank' => 'Ngân hàng',
        'gateway' => 'Cổng thanh toán',
        'refund' => 'Khoản hoàn',
    ],
];
