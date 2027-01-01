<?php

/*
| Nhãn hiển thị trong Admin (StatusBadge, Select) theo mã; mã chưa có nhãn hiển thị nguyên mã.
*/

return [
    'plugin_status' => ['discovered' => 'Chưa cài', 'installed' => 'Đã cài, chưa bật', 'enabled' => 'Đang bật', 'draining' => 'Đang ngừng', 'disabled' => 'Đã tắt', 'failed' => 'Lỗi'],
    'plugin_kind' => ['payment_gateway' => 'Thanh toán', 'shipping_carrier' => 'Hãng vận chuyển', 'shipping_rate' => 'Phí giao hàng', 'tax' => 'Thuế', 'promotion' => 'Khuyến mãi', 'notification_channel' => 'Kênh thông báo', 'search' => 'Tìm kiếm', 'integration' => 'Tích hợp', 'image_format' => 'Ảnh', 'video' => 'Video', 'marketing' => 'Marketing', 'analytics' => 'Phân tích', 'customer_service' => 'Chăm sóc khách', 'content' => 'Nội dung', 'theme_extension' => 'Giao diện', 'language' => 'Ngôn ngữ', 'feature' => 'Tính năng'],
    'operation_status' => ['ok' => 'Bình thường', 'queued' => 'Đang chờ', 'running' => 'Đang chạy', 'interrupted' => 'Bị ngắt', 'failed' => 'Lỗi', 'overdue' => 'Trễ lịch', 'never' => 'Chưa chạy'],
    'operation_run_status' => ['succeeded' => 'Thành công', 'failed' => 'Lỗi', 'skipped' => 'Bỏ qua', 'running' => 'Đang chạy'],
    'operation_group' => ['orders' => 'Đơn hàng & thanh toán', 'inventory' => 'Kho', 'catalog' => 'Sản phẩm & giá', 'customers' => 'Khách hàng', 'integration' => 'Tích hợp & tự động hoá', 'cleanup' => 'Dọn dữ liệu', 'monitoring' => 'Giám sát & sao lưu'],
    'operation_trigger' => ['schedule' => 'Lịch / dòng lệnh', 'manual' => 'Nhân viên'],
    'operation_run_type' => ['now' => 'Chạy luôn', 'background' => 'Chạy ngầm'],
    'cache_section' => ['pages' => 'Trang cửa hàng', 'data' => 'Dữ liệu'],
];
