<?php

// Chuỗi hiển thị từ server (ADR-049): __('vani-back-in-stock::texts.<khoá>').

return [
    'cancelled' => 'Đã huỷ đăng ký.',
    'csv' => [
        'available' => 'Tồn bán được',
        'converted' => 'Đã mua sau khi báo (30 ngày)',
        'notified' => 'Đã báo (30 ngày)',
        'oldest' => 'Chờ lâu nhất từ',
        'options' => 'Phân loại',
        'product' => 'Sản phẩm',
        'sku' => 'SKU',
        'waiting' => 'Khách chờ',
    ],
    'mail' => [
        'body' => 'Xin chào,

{{ item_name }} bạn chờ đã có hàng lại.

Xem và đặt mua: {{ product_url }}

Số lượng có hạn và chúng tôi chưa giữ hàng cho bạn. Đây là tin duy nhất cho lần đăng ký này.

Không muốn nhận tin: {{ unsubscribe_url }}',
        'subject' => '{{ item_name }} đã có hàng lại',
        'type' => 'Báo có hàng lại (khách đăng ký)',
    ],
    'menu' => 'Khách chờ hàng',
    'nothing_sent' => 'Chưa báo được khách nào: SKU chưa đủ hàng, hoặc khách chưa có kênh nhận tin.',
    'operations' => [
        'prune' => [
            'description' => 'Đóng đăng ký chờ quá hạn và xoá email, số điện thoại của đăng ký đã đóng quá 180 ngày.',
            'label' => 'Dọn đăng ký chờ hàng',
        ],
        'sweep' => [
            'description' => 'Báo lô khách kế tiếp cho SKU vẫn còn hàng, và SKU có hàng mà lần báo trước bị lỡ. Chạy lại không gửi trùng.',
            'label' => 'Báo khách chờ hàng',
        ],
    ],
    'permission_manage' => 'Xem khách chờ theo SKU, báo ngay, huỷ đăng ký chờ hàng',
    'permission_view' => 'Xem thống kê khách chờ hàng',
    'sent' => 'Đã báo :count khách.',
    'settings' => [
        'batch_interval_hours' => 'Số giờ giữa hai lô báo',
        'batch_interval_hours_help' => 'Vẫn còn hàng sau ngần này giờ thì báo lô khách kế tiếp.',
        'channel_both' => 'Email hoặc số điện thoại',
        'channel_email' => 'Email',
        'channel_phone' => 'Số điện thoại',
        'enabled_channels' => 'Khách để lại',
        'enabled_channels_help' => 'Chỉ bật số điện thoại khi đã có plugin gửi tin tới số điện thoại và mẫu cho loại tin "Báo có hàng lại" ở Admin → Thông báo; chưa có mẫu thì khách chỉ để số sẽ không nhận được tin.',
        'expire_days' => 'Số ngày chờ tối đa',
        'expire_days_help' => 'Quá hạn mà chưa có hàng thì đăng ký tự đóng.',
        'min_available' => 'Tồn tối thiểu để báo',
        'min_available_help' => 'Số bán được phải đạt mức này mới coi là có hàng lại.',
        'notify_ratio' => 'Số khách báo cho mỗi sản phẩm còn hàng',
        'notify_ratio_help' => 'Có 2 sản phẩm và hệ số 3 thì báo 6 khách đăng ký sớm nhất. 0 = báo tất cả cùng lúc.',
    ],
    'urgent' => 'SKU hết hàng có từ :count khách chờ',
    'waiting' => 'Khách chờ',
];
