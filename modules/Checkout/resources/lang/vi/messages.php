<?php

return [
    'invalid' => 'Thông tin đặt hàng chưa hợp lệ.',
    'voucher_rejected' => 'Mã giảm giá :codes không còn dùng được cho đơn này. Bỏ mã rồi đặt lại.',
    'totals_changed' => 'Tổng tiền đơn hàng đã thay đổi (giá, khuyến mãi hoặc phí giao). Vui lòng xem lại và xác nhận.',
    'cart_changed' => 'Giỏ hàng đã thay đổi từ lúc bạn mở trang thanh toán (ở tab khác, hoặc đơn vừa được đặt). Vui lòng xem lại và xác nhận.',
    'cart_not_ready' => 'Giỏ hàng có sản phẩm hết hàng hoặc ngừng bán. Vui lòng cập nhật giỏ.',
    'name_required' => 'Vui lòng nhập họ tên người nhận.',
    'phone_required' => 'Vui lòng nhập số điện thoại.',
    'phone_invalid' => 'Số điện thoại không đúng, vui lòng kiểm tra lại.',
    'country_unavailable' => 'Cửa hàng chưa giao tới nước này.',
    'country_currency_mismatch' => 'Giỏ hàng đang tính bằng :currency nên không giao được tới nước này. Vui lòng đổi "Giao đến" sang nước này để giỏ được tính lại.',
    'address_invalid' => 'Địa chỉ không hợp lệ, vui lòng chọn lại :region và :city.',
    'address_missing' => [
        'region_code' => 'Vui lòng chọn :region.',
        'city_code' => 'Vui lòng chọn :city.',
        'street_line' => 'Vui lòng nhập số nhà, tên đường.',
        'city' => 'Vui lòng nhập thành phố.',
        'region' => 'Vui lòng nhập tỉnh/bang/vùng.',
        'postal_code' => 'Vui lòng nhập mã bưu chính.',
    ],
    'shipping_unavailable' => 'Phương thức giao hàng không khả dụng.',
    'payment_unavailable' => 'Phương thức thanh toán không khả dụng.',
    'no_payment_method' => 'Cửa hàng chưa có phương thức thanh toán nào khả dụng.',
    'idempotency_key_required' => 'Thiếu header Idempotency-Key.',
    'sign_in_required' => 'Vui lòng đăng nhập để đặt hàng.',
];
