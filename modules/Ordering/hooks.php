<?php

/*
| Hook công khai của module Ordering. Danh mục tổng: docs/04-extension/extension-point-catalog.md
*/

return [
    'vani.admin.order.sidebar' => [
        'type' => 'slot',
        'visibility' => 'public',
        'since' => '0.1',
        'args' => ['order' => 'Modules\\Ordering\\Contracts\\Data\\OrderDetail'],
        'description' => 'Panel bên phải trang đơn Admin. Listener trả về array{title: string, rows: list<array{label: string, value: string}>, link?: array{label: string, url: string, new_tab?: bool}, actions?: list<array{key: string, label: string, url?: string, copy?: string, data?: array<string, scalar>, fields?: list<array{key: string, label: string, required?: bool, placeholder?: string, value?: string}>, confirm?: string, tone?: \'primary\'|\'secondary\'|\'danger\', primary?: bool}>} — actions (0.3.96): nút POST ngay trên trang đơn (copy thay cho url: chép chuỗi này vào bộ nhớ tạm, không gọi máy chủ; fields → hộp nhập; primary → nút "bước tiếp theo" ở đầu trang); new_tab: mở tab mới, dùng cho trang in và trang không phải Inertia; module tự kiểm tra quyền.',
    ],
    'vani.admin.order.timeline' => [
        'type' => 'slot',
        'visibility' => 'public',
        'since' => '0.3.96',
        'args' => ['order' => 'Modules\\Ordering\\Contracts\\Data\\OrderDetail'],
        'description' => 'Sự kiện gộp vào lịch sử trang đơn Admin (vận đơn, thanh toán…). Listener trả list<array{ts: int, at: string, title: string, detail?: string|null, source?: string|null, kind?: \'status\'|\'payment\'|\'shipping\'|\'note\'|\'other\'}> (ts: giây UTC; kind — bộ lọc của lịch sử, thiếu/lạ → other) hoặc [] khi không có quyền.',
    ],
    'vani.admin.order.payment_methods' => [
        'type' => 'slot',
        'visibility' => 'internal',
        'since' => '0.3.96',
        'args' => [],
        'description' => 'Nhãn cách thanh toán cho bộ lọc/cột danh sách đơn Admin (Ordering không biết cổng nào được cài). Listener trả array<string, string> mã ⇒ nhãn. Internal: chỉ Payment góp (Payment đứng sau Ordering nên Ordering không gọi được contract của Payment; nhãn cổng của plugin đi qua GatewayRegistry).',
    ],
    'vani.order.before_create' => [
        'type' => 'filter',
        'visibility' => 'public',
        'since' => '0.3',
        'transaction' => true,
        'args' => ['meta' => 'array', 'request' => 'Modules\\Checkout\\Contracts\\Data\\CheckoutRequest', 'totals' => 'Modules\\Checkout\\Contracts\\Data\\Totals'],
        'description' => 'Chạy TRONG transaction đặt hàng (không I/O mạng): bổ sung orders.meta, khoá theo plugin id (vd. meta["vani.einvoice"]). Không sửa được giá/dòng. Dữ liệu khách nhập ở checkout nằm trong CheckoutRequest::$extra[<plugin id>] — kiểm tra bằng vani.checkout.before_validate.',
    ],
    'vani.order.before_confirm' => [
        'type' => 'validate',
        'visibility' => 'public',
        'since' => '0.4.60',
        'args' => ['order' => 'Modules\\Ordering\\Contracts\\Data\\OrderData'],
        'description' => 'Chặn xác nhận đơn (chốt ① ADR-046, EP v3 X2) — nhân viên bấm, xác nhận hàng loạt và tự động hoá (OrderActions, vani.cod) đều qua đây. Listener trả list<string> lý do; có lý do thì từ chối (order.confirm_blocked), đơn giữ "Cần xác nhận". Chỉ đọc, không I/O mạng chậm.',
    ],
];
