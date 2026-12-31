<?php

return [
    'unsubscribe_footer' => 'Không muốn nhận email ưu đãi nữa? Huỷ nhận tin tại: :url',
    'delivery_saved' => 'Đã lưu cách gửi.',
    'channel_toggled' => 'Đã cập nhật kênh gửi.',
    'template_missing' => 'Kênh này chưa có mẫu cho sự kiện. Hãy tạo mẫu trước.',
    'saved' => 'Đã lưu mẫu tin.',
    'deleted' => 'Đã xoá mẫu tin.',
    'resent' => 'Đã xếp hàng gửi lại :count tin.',
    'nothing_to_resend' => 'Không có tin lỗi nào trong các tin đã chọn.',
    'stale' => 'Mẫu tin đã được người khác cập nhật. Vui lòng tải lại trang.',
    'duplicate' => 'Đã có mẫu tin cho loại tin, kênh và ngôn ngữ này.',
    'empty' => 'Cần nội dung (hoặc tham số của kênh).',
    'subject_required' => 'Email cần tiêu đề.',
    'import_duties_note' => 'Tổng tiền chưa gồm thuế nhập khẩu, thuế nội địa và phí hải quan tại nước nhận. Người nhận trả các khoản này.',
    // Biến của tin `order_updated`.
    'order_updated' => [
        'changes' => [
            'shipping_fee' => 'Phí giao hàng đã được điều chỉnh.',
            'lines_added' => 'Đã thêm hàng vào đơn.',
            'line_replaced' => 'Đã đổi một món sang mẫu khác.',
            'lines_cancelled' => 'Đã bớt hàng khỏi đơn.',
            'line_variant_changed' => 'Đã đổi size/màu của một món.',
        ],
        'total_increased' => 'Tổng tiền tăng :amount so với trước.',
        'total_decreased' => 'Tổng tiền giảm :amount so với trước.',
        'due_on_delivery' => 'Số tiền cần trả khi nhận hàng: :amount',
        'refund' => 'Nếu bạn đã trả thừa, cửa hàng sẽ hoàn lại phần chênh lệch.',
    ],
    // Biến `payment_note` của tin `staff_order_placed`.
    'staff_order_placed' => [
        'due_on_delivery' => 'Thu khi giao hàng: :amount',
        'paid' => 'Đã thanh toán.',
        'awaiting_payment' => 'Chưa thanh toán, đang chờ khách trả tiền.',
    ],
    // Dòng của biến `stock_items` trong tin `staff_low_stock`.
    'staff_low_stock' => [
        'out' => 'hết hàng',
        'left' => 'còn :count',
        'more' => '… và :count SKU khác, xem trong lưới tồn kho.',
    ],
    'order_placed' => [
        'awaiting_payment' => 'Đơn đang chờ bạn thanh toán.',
    ],
    'shipment' => [
        'package' => "Đơn này được giao làm nhiều kiện. Kiện này gồm:\n:items",
        'remaining' => 'Phần còn lại của đơn sẽ được giao riêng, cửa hàng sẽ báo bạn.',
    ],
    'order_cancelled' => [
        'payment_timeout' => 'Lý do: quá hạn thanh toán mà cửa hàng chưa nhận được tiền. Bạn vẫn có thể đặt lại trên website.',
    ],
    // Biến của tin `payment_request`.
    'payment_request' => [
        'bank' => 'Ngân hàng: :value',
        'account_number' => 'Số tài khoản: :value',
        'account_name' => 'Chủ tài khoản: :value',
        'transfer_content' => 'Nội dung chuyển khoản: :value',
        'deadline' => 'Vui lòng thanh toán trước :time, quá giờ đơn sẽ tự huỷ.',
    ],
    // Biến của tin đổi/trả.
    'return_updated' => [
        'address' => 'Địa chỉ nhận hàng trả: :value',
        'reject_reason' => 'Lý do: :value',
    ],
    // Dữ liệu mẫu cho xem trước mẫu tin.
    'sample' => [
        'customer_name' => 'Nguyễn Thị Lan',
        'product' => 'Đầm lụa',
        'carrier' => 'Đơn vị vận chuyển',
        'bank' => 'Ngân hàng của cửa hàng',
        'address' => '12 Nguyễn Trãi, Hà Nội',
        'return_reason' => 'Không vừa size',
        'reject_reason' => 'Sản phẩm đã qua sử dụng.',
    ],
];
