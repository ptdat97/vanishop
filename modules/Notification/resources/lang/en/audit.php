<?php

// Chữ của màn Nhật ký thao tác (Identity `AuditTexts`): mã hành động, loại đối tượng, khoá trong nội dung thay đổi.
return [
    'actions' => [
        'notification.template.created' => 'Created message template',
        'notification.template.updated' => 'Updated message template',
        'notification.delivery.updated' => 'Changed message delivery',
        'notification.channel.toggled' => 'Toggled a message channel',
        'notification.template.deleted' => 'Deleted message template',
        'notification.resent' => 'Resent messages',
    ],
    'subjects' => [
        'notification_template' => 'Message template',
        'notification_log' => 'Sent message',
    ],
    'fields' => [
        'channel' => 'Channel',
        'subject' => 'Subject',
        'body' => 'Body',
    ],
];
