<?php

// Chuỗi hiển thị từ server (ADR-049): __('vani-product-reviews::texts.<khoá>').

return [
    'already_handled' => 'Không đổi gì: đánh giá đã được xử lý trước đó.',
    'approve_skip_missing' => 'Không còn đánh giá này.',
    'approve_skip_published' => 'Đánh giá đang đăng rồi, có thể người khác vừa duyệt.',
    'approved' => 'Đã duyệt :count đánh giá.',
    'history' => [
        'edited' => 'Sửa đánh giá',
        'hidden' => 'Ẩn',
        'photo_removed' => 'Xoá ảnh',
        'published' => 'Đăng',
        'rejected' => 'Từ chối',
        'replied' => 'Trả lời',
        'reply_removed' => 'Gỡ trả lời',
    ],
    'mail' => [
        'body' => 'Xin chào {{ customer_name }},

Đơn {{ order_number }} đã tới tay bạn: {{ items }}.

Bạn thấy sản phẩm thế nào? Đánh giá của bạn giúp khách khác chọn đúng size: {{ review_url }}

Chúng tôi chỉ gửi tin này một lần cho mỗi đơn.',
        'subject' => 'Bạn thấy sản phẩm trong đơn {{ order_number }} thế nào?',
        'type' => 'Mời đánh giá sau khi giao',
    ],
    'menu' => 'Đánh giá',
    'operations' => [
        'backfill' => [
            'description' => 'Đưa đơn đã giao vào danh sách khách được đánh giá. Chạy một lần sau khi cài; chạy lại không tạo trùng và không gửi tin mời cho đơn cũ.',
            'label' => 'Nạp đơn đã giao để đánh giá',
        ],
        'invite' => [
            'description' => 'Gửi tin mời đánh giá cho đơn tới hạn, mỗi đơn một tin.',
            'label' => 'Mời khách đánh giá',
        ],
    ],
    'permission_moderate' => 'Duyệt, ẩn, trả lời đánh giá',
    'permission_view' => 'Xem đánh giá sản phẩm',
    'saved' => 'Đã lưu.',
    'settings' => [
        'ask_fit' => 'Hỏi khách size chật, vừa hay rộng',
        'blocked_words' => 'Từ phải duyệt',
        'blocked_words_help' => 'Mỗi dòng một từ hoặc cụm từ. Đánh giá có từ này luôn phải chờ duyệt.',
        'edit_days' => 'Số ngày khách được sửa đánh giá',
        'invite_after_days' => 'Gửi tin mời sau khi giao (ngày)',
        'invite_after_days_help' => '0 = không gửi.',
        'max_photos' => 'Số ảnh tối đa mỗi đánh giá',
        'max_photos_help' => '0 = không nhận ảnh.',
        'moderation' => 'Đăng đánh giá',
        'moderation_auto' => 'Đăng ngay, trừ khi có từ phải duyệt',
        'moderation_manual' => 'Nhân viên duyệt trước',
        'review_window_days' => 'Hạn đánh giá sau khi giao (ngày)',
    ],
    'status' => [
        'hidden' => 'Đã ẩn',
        'pending' => 'Chờ duyệt',
        'published' => 'Đang đăng',
        'rejected' => 'Đã từ chối',
    ],
    'task_low' => 'Đánh giá 1–2 sao chờ duyệt, nên liên hệ khách',
    'task_pending' => 'Đánh giá chờ duyệt',
];
