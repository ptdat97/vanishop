<?php

// Chuỗi hiển thị từ server (ADR-049): nhãn định nghĩa, thông báo, lỗi — đọc bằng __('<namespace>::texts.<mục>.<khoá>').

return [
    'base_price_importer' => [
        'list_price' => 'Giá niêm yết',
    ],
    'bulk_base_price' => [
        'list_price' => 'Giá niêm yết',
    ],
    'explain' => [
        'sku_not_found' => 'Không có SKU :sku.',
        'no_price' => 'SKU :sku chưa có giá trong bảng giá nào đang hiệu lực.',
        'price' => 'SKU :sku: giá bán :amount, giá gốc :compare_at.',
        'price_list' => 'Bảng giá',
        'type' => 'Loại',
        'priority' => 'Ưu tiên',
        'amount' => 'Giá',
        'result' => 'Kết quả',
        'reason' => [
            'only_price' => 'Lý do: bảng :list là bảng duy nhất có giá.',
            'lowest_price' => 'Lý do: bảng :list có giá thấp nhất trong các bảng khách được hưởng.',
            'priority_tiebreak' => 'Lý do: nhiều bảng cùng giá thấp nhất, bảng :list ưu tiên cao hơn.',
            'order_tiebreak' => 'Lý do: cùng giá và cùng ưu tiên, bảng :list tạo trước.',
            'strategy' => 'Lý do: do cách tính giá :strategy chọn (không có giải thích chi tiết).',
        ],
        'outcome' => [
            'selected' => 'Được chọn',
            'higher_price' => 'Đắt hơn',
            'lower_priority' => 'Ưu tiên thấp hơn',
            'later_list' => 'Tạo sau',
        ],
        'excluded' => [
            'outside_schedule' => 'Bảng :list không xét: ngoài khung giờ áp dụng.',
            'quota_exhausted' => 'Bảng :list không xét: hết suất giá hoặc khách đã dùng hết lượt.',
        ],
    ],
    'foreign_prices' => [
        'convert' => 'Quy đổi từ giá :currency',
        'convert_hint' => '% cộng thêm (0 = đúng tỷ giá)',
        'rounding_charm' => 'Đuôi lẻ (19,99 hoặc 1.999)',
        'rounding_whole' => 'Số chẵn (20,00)',
    ],
    'price_list_workspace' => [
        'list' => 'niêm yết ',
        'list_2' => 'trong bảng ',
        'no_list_price_yet' => 'chưa có giá niêm yết',
        'skus_already_list' => ' SKU đã có trong bảng',
    ],
    'pricing_service_provider' => [
        'edit_price_lists_selling_prices' => 'Sửa bảng giá và giá bán',
        'how_selling_price_chosen' => 'Cách chọn giá bán',
        'price_selection_strategy' => 'Chiến lược chọn giá',
        'pricingstrategy_used_store' => 'PricingStrategy dùng cho cửa hàng.',
        'selling_price' => 'Giá bán',
        'view_price_lists' => 'Xem bảng giá',
    ],
    'product_list_prices' => [
        'apply_price_list' => 'Áp giá theo bảng giá…',
        'list_rule_value' => 'Giá trị (% hoặc số tiền)',
        'no_rounding' => 'Không làm tròn',
        'plugin_rounding' => 'Làm tròn theo tiện ích (ưu tiên)',
        'change_price' => 'Đổi giá',
        'compare' => '
gạch ',
        'decrease' => 'Giảm theo %',
        'decrease_amount' => 'Giảm số tiền',
        'how_change' => 'Cách đổi',
        'increase' => 'Tăng theo %',
        'no' => 'Không',
        'no_price_yet' => 'Chưa có giá',
        'price_lists' => 'Bảng giá',
        'remove_compare_price_end_discount' => 'Bỏ giá gạch (kết thúc giảm giá)',
        'selling_price' => 'Giá bán',
        'set_new_price_every_size' => 'Đặt giá khách trả (mọi size)',
        'value_0_remove_compare_price' => 'Giá trị (₫ hoặc %; "Bỏ giá gạch" để 0)',
        'variants_without_price' => ' biến thể chưa có giá',
        'when_decreasing_show_old_price' => 'Khi giảm: hiện giá cũ gạch ngang',
        'yes' => 'Có',
    ],
    'settings' => [
        'max_discount_percent' => 'Mức giảm tối đa (%)',
        'max_discount_percent_help' => 'Giá sale và khuyến mãi không giảm quá % này so với giá niêm yết. 100 = không giới hạn. Để trống = theo quy định của nước cửa hàng, nếu có.',
    ],
    'tabs' => [
        'pricing_explain' => 'Giải thích giá',
        'pricing_price_lists' => 'Bảng giá',
        'pricing_history' => 'Lịch sử giá',
    ],
    'operations' => [
        'list_prices' => ['label' => 'Đồng bộ giá niêm yết', 'description' => 'Tính lại giá set theo giá các món, rồi ghi giá niêm yết thấp nhất của sản phẩm sang danh mục để lọc và sắp xếp theo giá.'],
        'sale_prices' => ['label' => 'Cập nhật giá bán theo lịch', 'description' => 'Tính lại giá bán khi bảng giá đến giờ bắt đầu hoặc kết thúc.'],
    ],
];
