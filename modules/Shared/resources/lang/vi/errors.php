<?php

/*
| Thông điệp lỗi chung của /api/* (ApiErrorRenderer) — không lộ tên class, câu mặc định tiếng Anh của framework.
*/
return [
    'validation' => 'Dữ liệu không hợp lệ.',
    'validation_row' => 'dòng :number',
    'busy' => 'Hệ thống đang bận, vui lòng thử lại.',
    'server' => 'Đã có lỗi xảy ra. Vui lòng thử lại sau.',
    // Trang lỗi 500 (resources/views/errors/500.blade.php).
    'page' => [
        'title' => 'Cửa hàng đang gặp trục trặc',
        'message' => 'Rất xin lỗi vì sự bất tiện. Vui lòng thử lại sau ít phút. Nếu bạn vừa đặt hàng, hãy kiểm tra email hoặc tra cứu đơn trước khi đặt lại.',
        'reference' => 'Mã lỗi để gửi cửa hàng: :id',
        'retry' => 'Thử lại',
        'home' => 'Về trang chủ',
    ],
    'http' => [
        400 => 'Yêu cầu không hợp lệ.',
        401 => 'Cần đăng nhập.',
        403 => 'Không có quyền thực hiện thao tác này.',
        404 => 'Không tìm thấy.',
        405 => 'Phương thức không được hỗ trợ.',
        409 => 'Xung đột dữ liệu, vui lòng thử lại.',
        413 => 'Dữ liệu gửi lên quá lớn.',
        415 => 'Định dạng dữ liệu không được hỗ trợ.',
        419 => 'Phiên làm việc đã hết hạn. Tải lại trang rồi thử lại.',
        429 => 'Quá nhiều yêu cầu, vui lòng thử lại sau.',
        503 => 'Hệ thống đang bảo trì, vui lòng quay lại sau.',
    ],
];
