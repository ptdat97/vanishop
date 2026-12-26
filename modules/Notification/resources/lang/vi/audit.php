<?php

// Chữ của màn Nhật ký thao tác (Identity `AuditTexts`): mã hành động, loại đối tượng, khoá trong nội dung thay đổi.
return [
    'actions' => [
        'notification.template.created' => 'Tạo mẫu tin',
        'notification.template.updated' => 'Sửa mẫu tin',
        'notification.delivery.updated' => 'Đổi cách gửi tin',
        'notification.channel.toggled' => 'Bật/tắt kênh gửi của loại tin',
        'notification.template.deleted' => 'Xoá mẫu tin',
        'notification.resent' => 'Gửi lại tin',
    ],
    'subjects' => [
        'notification_template' => 'Mẫu tin',
        'notification_log' => 'Tin đã gửi',
    ],
    'fields' => [
        'channel' => 'Kênh',
        'subject' => 'Tiêu đề',
        'body' => 'Nội dung',
    ],
];
