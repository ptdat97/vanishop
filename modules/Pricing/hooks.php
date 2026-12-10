<?php

/*
| Hook công khai của module Pricing. Danh mục tổng: docs/04-extension/extension-point-catalog.md
*/

return [
    'vani.service.pricing.prices' => [
        'type' => 'filter',
        'visibility' => 'public',
        'since' => '0.3.47',
        'transaction' => true,
        'args' => ['prices' => 'array<int, Modules\\Pricing\\Contracts\\Data\\ResolvedPrice>', 'context' => 'Modules\\Pricing\\Contracts\\Data\\PricingContext'],
        'description' => 'Giá hiệu lực theo variant id sau pricing strategy — một nguồn cho storefront, giỏ và checkout. Chỉ thay ResolvedPrice của variant có sẵn, không thêm/xoá khoá. Gọi rất nhiều lần: không truy vấn DB theo từng variant, không I/O mạng. Quy tắc giá cả cửa hàng nên làm PricingStrategy. Core kẹp kết quả theo trần giảm (0.5.190): giá không thấp hơn giá gốc của strategy × (1 − trần), giá gạch không cao hơn giá gốc đó.',
    ],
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
