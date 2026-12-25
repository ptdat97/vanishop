<?php

// Chữ của màn Nhật ký thao tác (Identity `AuditTexts`): mã hành động, loại đối tượng, khoá trong nội dung thay đổi.
return [
    'actions' => [
        'integration.client.created' => 'Tạo hệ thống kết nối',
        'integration.client.updated' => 'Sửa hệ thống kết nối',
        'integration.client.key_issued' => 'Cấp khoá kết nối',
        'integration.client.key_revoked' => 'Thu hồi khoá kết nối',
        'integration.subscription.created' => 'Đăng ký webhook',
        'integration.subscription.resumed' => 'Bật lại webhook',
        'integration.order.acknowledged' => 'Hệ thống ngoài xác nhận đã nhận đơn',
        'integration.outbox.replayed' => 'Gửi lại tin tích hợp',
        'integration.inbox.replayed' => 'Xử lý lại tin tích hợp đã nhận',
    ],
    'subjects' => [
        'integration_client' => 'Hệ thống kết nối',
        'integration_webhook_subscription' => 'Webhook',
        'integration_outbox' => 'Tin tích hợp gửi đi',
        'integration_inbox' => 'Tin tích hợp nhận về',
    ],
    'fields' => [
        'external_id' => 'Mã ở hệ thống ngoài',
        'client' => 'Hệ thống kết nối',
        'event_types' => 'Loại sự kiện',
    ],
];
