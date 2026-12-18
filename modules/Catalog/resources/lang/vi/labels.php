<?php

/*
| Nhãn hiển thị trong Admin (StatusBadge, Select) theo mã; mã chưa có nhãn hiển thị nguyên mã.
*/

return [
    'import_action' => ['create' => 'Tạo mới (nháp)', 'update' => 'Cập nhật', 'error' => 'Lỗi — bỏ qua'],
    'product_status' => ['draft' => 'Nháp', 'active' => 'Đang bán', 'archived' => 'Lưu trữ'],
    'option' => ['color' => 'Màu', 'size' => 'Size'],
    'option_display' => ['swatch' => 'Ô màu', 'button' => 'Nút', 'dropdown' => 'Danh sách thả xuống'],
    'variant_status' => ['active' => 'Đang bán', 'inactive' => 'Ngừng bán'],
    // Loại lịch sử khiến SKU không xoá được (mã nhà cung cấp VariantUsage); mã plugin không có ở đây thì hiện nguyên mã.
    'variant_usage' => ['ordering' => 'đơn hàng', 'returns' => 'đổi trả', 'cart' => 'trong giỏ hàng', 'inventory' => 'tồn kho / giữ hàng', 'pricing' => 'bảng giá'],
    'visibility' => ['active' => 'Hiển thị', 'hidden' => 'Ẩn'],
    'attribute_kind' => ['spec' => 'Hiển thị & lọc (spec)', 'internal' => 'Chỉ nội bộ (internal)'],
    'attribute_boolean' => ['yes' => 'Có', 'no' => 'Không'],
    // Bộ lọc storefront (§3.5-1): tên facet + nhóm màu, theo ngôn ngữ trang.
    'facet' => ['brand' => 'Thương hiệu', 'price' => 'Giá'],
    'facet_display' => ['list' => 'Danh sách', 'swatch' => 'Ô màu', 'range' => 'Khoảng giá (từ – đến)'],
    'color_family' => [
        'white' => 'Trắng', 'black' => 'Đen', 'grey' => 'Xám', 'beige' => 'Be', 'brown' => 'Nâu', 'red' => 'Đỏ', 'pink' => 'Hồng',
        'orange' => 'Cam', 'yellow' => 'Vàng', 'green' => 'Xanh lá', 'blue' => 'Xanh dương', 'purple' => 'Tím', 'multi' => 'Nhiều màu', 'metallic' => 'Ánh kim',
    ],
];
