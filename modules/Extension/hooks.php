<?php

/*
| Hook công khai của module Extension. Danh mục tổng: docs/04-extension/extension-point-catalog.md
*/

return [
    'vani.admin.dashboard.tasks' => [
        'type' => 'slot',
        'visibility' => 'public',
        'since' => '0.3.101',
        'args' => [],
        'description' => 'Ô "Việc cần làm" đầu trang tổng quan Admin (hàng đợi có số đếm, bấm vào tới danh sách đã lọc — SME, vision §2.1). Listener trả list<array{key: string, label: string, count: int, url: string, tone?: \'warning\'|\'danger\'|\'info\', hint?: string, order?: int}>; tự kiểm tra quyền (không có quyền → []).',
    ],
    'vani.admin.rich_text.editor' => [
        'type' => 'filter',
        'visibility' => 'public',
        'since' => '0.5.175',
        'args' => ['editor' => 'string', 'available' => 'list<string>'],
        'description' => 'Chọn component RichTextEditor từ danh sách editor đang hoạt động. Trả chuỗi rỗng để dùng textarea.',
    ],
];
