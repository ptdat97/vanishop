<?php

/*
| Hook công khai của module Pricing. Danh mục tổng: docs/04-extension/extension-point-catalog.md
*/

return [
    'vani.pricing.bulk.warnings_batch' => [
        'type' => 'filter',
        'visibility' => 'public',
        'since' => '0.5.205',
        'on_error' => 'skip',
        'args' => ['warnings' => 'array<int, list<string>>', 'rows' => 'list<array{variant_id: int, list_amount: int|null, amount: int, price_list: string}>'],
        'description' => 'Cảnh báo thêm theo SKU trên trang làm việc bảng giá, tóm tắt bảng giá, xem trước "Áp giá…"/đổi giá niêm yết và tổng quan giá (EP v3 X4) — vd. "Dưới giá vốn", "Dưới giá tối thiểu thương hiệu". Một lượt cho cả tập dòng (tới vài nghìn): đọc dữ liệu theo lô, không truy vấn theo từng dòng. Trả chỉ số dòng → list<string> nhãn (chỉ thêm, giữ nhãn đã có; dòng không cảnh báo bỏ qua); cảnh báo Core luôn giữ; không chặn lưu. `list_amount` null khi không biết giá niêm yết (tổng quan giá). Thay `vani.pricing.bulk.warnings` (theo từng SKU, bỏ ở 0.5.205).',
    ],
    'vani.pricing.unit_costs' => [
        'type' => 'filter',
        'visibility' => 'public',
        'since' => '0.5.19',
        'transaction' => true,
        'on_error' => 'skip',
        'args' => ['costs' => 'array<int, int>', 'variantIds' => 'list<int>'],
        'description' => 'Giá vốn đơn vị theo variant id (đơn vị nhỏ nhất), chụp khi tạo đơn. Chỉ thêm khoá thuộc variantIds và giá nguyên không âm. Đọc theo lô trong transaction, không gọi mạng. Bỏ khoá nếu SKU chưa có giá vốn.',
    ],
];
