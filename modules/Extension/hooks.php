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
    'vani.admin.page.*' => [
        'type' => 'filter',
        'visibility' => 'public',
        'stability' => 'experimental',
        'on_error' => 'skip',
        'since' => '0.3.8',
        'args' => ['props' => 'array<string, mixed>', 'component' => 'string'],
        'description' => 'Điểm tự động cho MỌI trang Admin (Inertia): sửa/thêm props trước khi render. Tên = component viết thường, "::" và "/" thành "." (Ordering::Orders/Show → vani.admin.page.ordering.orders.show). Thêm khoá dưới tên plugin; không xoá khoá của Core.',
    ],
];
