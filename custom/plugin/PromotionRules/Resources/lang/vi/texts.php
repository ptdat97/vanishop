<?php

// Chuỗi hiển thị từ server (ADR-049): nhãn định nghĩa, thông báo, lỗi — đọc bằng __('<namespace>::texts.<mục>.<khoá>').

return [
    'buy_x_get_y' => [
        'label' => 'Mua X nhận Y',
        'product_ids' => ':field cần danh sách ID sản phẩm.',
        'quantity' => ':field phải là số nguyên dương.',
        'basis_points' => 'basis_points phải trong khoảng 1–10000. Dùng 10000 để tặng Y.',
    ],
    'free_shipping' => [
        'label' => 'Miễn phí vận chuyển',
        'shipping_methods' => 'shipping_methods cần danh sách mã phương thức giao hàng.',
        'max_shipping_fee' => 'max_shipping_fee phải là số nguyên dương.',
        'max_discount' => 'max_discount (giảm tối đa) phải là số nguyên dương.',
    ],
    'customer_has_tags_rule' => [
        'customer_has_tag' => 'Khách có tag',
        'enter_least_one_tag_tags' => 'Nhập ít nhất một tag (tags).',
        'match_must_any_all' => 'match phải là any hoặc all.',
    ],
    'first_order_only_rule' => [
        'first_order_only' => 'Chỉ áp dụng cho đơn đầu tiên',
        'rule_takes_no_settings' => 'Rule này không nhận cấu hình.',
    ],
    'in_brands_rule' => [
        'brand' => 'Thuộc thương hiệu',
        'every_slug_slugs_must_non' => 'Mỗi slug trong "slugs" phải là chuỗi không rỗng.',
        'non_empty_slugs_list_required' => 'Cần khai báo danh sách slug "slugs" không rỗng.',
    ],
    'in_collections_rule' => [
        'collection' => 'Thuộc bộ sưu tập',
        'every_slug_slugs_must_non' => 'Mỗi slug trong "slugs" phải là chuỗi không rỗng.',
        'non_empty_slugs_list_required' => 'Cần khai báo danh sách slug "slugs" không rỗng.',
    ],
    'in_customer_groups_rule' => [
        'choose_least_one_customer_group' => 'Chọn ít nhất một nhóm khách (groups).',
        'customer_group' => 'Khách thuộc nhóm',
        'customer_group_not_found' => 'Nhóm khách không tồn tại: ',
    ],
    'min_order_subtotal_rule' => [
        'basis_invalid' => 'Cách tính "basis" chỉ nhận after_discount (sau giảm) hoặc before_discount (trước giảm).',
        'buy_more' => 'Mua thêm :amount để dùng ưu đãi.',
        'min_subtotal_must_positive_number' => 'Cần khai báo "min_subtotal" là số dương.',
        'minimum_order_value' => 'Giá trị đơn tối thiểu',
    ],
    'min_quantity_rule' => [
        'buy_more' => 'Mua thêm :count sản phẩm để dùng ưu đãi.',
        'min_quantity_must_positive_integer' => 'Cần khai báo "min_quantity" là số nguyên dương.',
        'minimum_product_quantity' => 'Số lượng sản phẩm tối thiểu',
    ],
    'in_products_rule' => [
        'product' => 'Thuộc sản phẩm',
        'product_ids_required' => 'Chọn ít nhất một sản phẩm (product_ids).',
    ],
    'in_categories_rule' => [
        'category' => 'Thuộc danh mục',
        'category_ids_required' => 'Chọn ít nhất một danh mục (category_ids).',
    ],
    'exclude_on_sale_rule' => [
        'exclude_on_sale' => 'Không áp cho hàng đang giảm giá',
    ],
    'free_shipping_progress' => [
        'pending' => 'Hãy thêm {amount} để được miễn phí vận chuyển',
        'achieved' => 'Tuyệt vời! Đơn hàng của bạn đã được miễn phí vận chuyển',
        'enabled' => 'Hiện thanh tiến độ miễn phí giao',
        'enabled_help' => 'Theo khuyến mãi tự động "Miễn phí vận chuyển" có điều kiện đơn tối thiểu đang chạy; không có khuyến mãi như vậy thì không hiện.',
        'on_cart' => 'Thanh tiến độ ở trang giỏ',
        'on_checkout' => 'Thanh tiến độ ở trang thanh toán',
        'color' => 'Màu thanh tiến độ',
        'color_help' => 'Dạng #rrggbb; trống = màu nhấn của giao diện.',
        'message_pending' => 'Thông báo khi chưa đạt (:locale)',
        'message_pending_help' => 'Bắt buộc có {amount} — số tiền còn thiếu.',
        'message_achieved' => 'Thông báo khi đã đạt (:locale)',
    ],
];
