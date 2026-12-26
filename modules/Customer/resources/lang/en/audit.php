<?php

// Chữ của màn Nhật ký thao tác (Identity `AuditTexts`): mã hành động, loại đối tượng, khoá trong nội dung thay đổi.
return [
    'actions' => [
        'customer.merged' => 'Merged customers',
        'customer.anonymized' => 'Anonymized customer',
        'customer.data_exported' => 'Exported customer personal data',
        'customer.segment_changed' => 'Changed customer segment',
        'customer.group_changed' => 'Changed customer group',
        'customer.tagged' => 'Tagged customer',
        'customer.untagged' => 'Untagged customer',
        'customer.group.created' => 'Created customer group',
        'customer.group.updated' => 'Updated customer group',
        'customer.group.deleted' => 'Deleted customer group',
    ],
    'subjects' => [
        'customer' => 'Customer',
        'customer_group' => 'Customer group',
    ],
    'fields' => [
        'orders' => 'Orders',
        'group' => 'Group',
        'tag' => 'Tag',
        'tags' => 'Tags',
    ],
];
