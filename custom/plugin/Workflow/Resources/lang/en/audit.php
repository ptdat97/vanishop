<?php

// Chữ của màn Nhật ký thao tác (Identity `AuditTexts`): mã hành động, loại đối tượng, khoá trong nội dung thay đổi.
return [
    'actions' => [
        'workflow.rule.created' => 'Created automation rule',
        'workflow.rule.updated' => 'Updated automation rule',
        'workflow.rule.deleted' => 'Deleted automation rule',
        'workflow.rule.enabled' => 'Enabled automation rule',
        'workflow.rule.disabled' => 'Disabled automation rule',
        'workflow.runs.cancelled' => 'Cancelled automation runs',
        'workflow.runs.retried' => 'Retried automation runs',
    ],
    'subjects' => [
        'workflow_rule' => 'Automation rule',
        'workflow_run' => 'Automation run',
    ],
    'fields' => [
        'template' => 'Template',
        'trigger' => 'Trigger',
    ],
];
