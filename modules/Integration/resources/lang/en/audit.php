<?php

// Chữ của màn Nhật ký thao tác (Identity `AuditTexts`): mã hành động, loại đối tượng, khoá trong nội dung thay đổi.
return [
    'actions' => [
        'integration.client.created' => 'Created integration client',
        'integration.client.updated' => 'Updated integration client',
        'integration.client.key_issued' => 'Issued integration key',
        'integration.client.key_revoked' => 'Revoked integration key',
        'integration.subscription.created' => 'Created webhook subscription',
        'integration.subscription.resumed' => 'Resumed webhook subscription',
        'integration.order.acknowledged' => 'Order acknowledged externally',
        'integration.outbox.replayed' => 'Replayed outbound message',
        'integration.inbox.replayed' => 'Replayed inbound message',
    ],
    'subjects' => [
        'integration_client' => 'Integration client',
        'integration_webhook_subscription' => 'Webhook',
        'integration_outbox' => 'Outbound message',
        'integration_inbox' => 'Inbound message',
    ],
    'fields' => [
        'external_id' => 'External ID',
        'client' => 'Integration client',
        'event_types' => 'Event types',
    ],
];
