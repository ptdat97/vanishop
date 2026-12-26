<?php

// Chữ của màn Nhật ký thao tác (Identity `AuditTexts`): mã hành động, loại đối tượng, khoá trong nội dung thay đổi.
return [
    'actions' => [
        'inventory.stock.adjusted' => 'Cộng/trừ tồn',
        'inventory.stock.counted' => 'Đặt tồn theo số đếm',
        'inventory.stock.safety_stock' => 'Đặt tồn an toàn',
        'inventory.stock.bulk' => 'Sửa tồn hàng loạt',
        'inventory.count.started' => 'Mở phiên kiểm kê',
        'inventory.count.applied' => 'Áp kết quả kiểm kê',
        'inventory.count.cancelled' => 'Huỷ phiên kiểm kê',
        'inventory.receipt.saved' => 'Lưu phiếu nhập',
        'inventory.receipt.received' => 'Nhập kho theo phiếu',
        'inventory.receipt.cancelled' => 'Huỷ phiếu nhập',
        'inventory.location.created' => 'Tạo kho',
        'inventory.location.updated' => 'Sửa kho',
        'inventory.hold.released' => 'Nhả hàng đang giữ',
        'inventory.hold.committed' => 'Trừ kho hàng đang giữ',
    ],
    'subjects' => [
        'stock_level' => 'Tồn kho',
        'stock_count' => 'Phiên kiểm kê',
        'stock_receipt' => 'Phiếu nhập',
        'location' => 'Kho',
        'inventory_reconciliation' => 'Đối soát tồn',
    ],
    'fields' => [
        'cause' => 'Loại lý do',
        'location' => 'Kho',
        'location_id' => 'Kho',
        'delta' => 'Cộng/trừ',
        'safety_stock' => 'Tồn an toàn',
        'units' => 'Số món',
        'reservation_key' => 'Mã giữ hàng',
    ],
];
