<?php

// Khai báo của plugin cho test kiến trúc của Core. Đường dẫn tính từ thư mục plugin.
return [
    // Việc chạy sau commit, phân loại theo R40 (tests/Architecture/AfterCommitRecoveryTest của Core).
    'after_commit' => [
        'CodServiceProvider.php: OrderPlaced → AutoConfirmCodOrder' => ['visible', 'đơn ở lại hàng đợi "Cần xác nhận"', 'Tests/Feature/CodAutoConfirmTest.php'],
    ],
];
