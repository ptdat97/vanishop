<?php

// Chữ của màn Nhật ký thao tác (Identity `AuditTexts`): mã hành động, loại đối tượng, khoá trong nội dung thay đổi.
return [
    'actions' => [
        'workflow.rule.created' => 'Tạo quy tắc tự động',
        'workflow.rule.updated' => 'Sửa quy tắc tự động',
        'workflow.rule.deleted' => 'Xoá quy tắc tự động',
        'workflow.rule.enabled' => 'Bật quy tắc tự động',
        'workflow.rule.disabled' => 'Tắt quy tắc tự động',
        'workflow.runs.cancelled' => 'Huỷ lượt chạy quy tắc',
        'workflow.runs.retried' => 'Chạy lại quy tắc',
    ],
    'subjects' => [
        'workflow_rule' => 'Quy tắc tự động',
        'workflow_run' => 'Lượt chạy quy tắc',
    ],
    'fields' => [
        'template' => 'Mẫu',
        'trigger' => 'Điều kiện kích hoạt',
    ],
];
