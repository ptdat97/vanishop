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
        'description' => 'Panel bên phải trang đơn Admin. Listener trả về array{title: string, rows: list<array{label: string, value: string}>, link?: array{label: string, url: string}, actions?: list<array{key: string, label: string, url: string, data?: array<string, scalar>, fields?: list<array{key: string, label: string, required?: bool, placeholder?: string, value?: string}>, confirm?: string, tone?: \'primary\'|\'secondary\'|\'danger\', primary?: bool}>} — actions (0.3.96): nút POST ngay trên trang đơn (fields → hộp nhập; primary → nút "bước tiếp theo" ở đầu trang); module tự kiểm tra quyền.',
    ],
    'vani.admin.order.timeline' => [
        'type' => 'slot',
        'visibility' => 'public',
        'since' => '0.3.96',
        'args' => ['order' => 'Modules\\Ordering\\Contracts\\Data\\OrderDetail'],
        'description' => 'Sự kiện gộp vào lịch sử trang đơn Admin (vận đơn, thanh toán…). Listener trả list<array{ts: int, at: string, title: string, detail?: string|null, source?: string|null}> (ts: giây UTC) hoặc [] khi không có quyền.',
    ],
    'vani.admin.order.list_columns' => [
        'type' => 'slot',
        'visibility' => 'internal',
        'since' => '0.3.96',
        'args' => ['orderIds' => 'list<int>'],
        'description' => 'Cột thêm ở danh sách đơn Admin (module Core, vd. Fulfillment: vận đơn). Listener trả array{key: string, label: string, values: array<int, string>} (id đơn => chữ) hoặc null khi nhân viên không có quyền. Internal (0.5.146): chỉ module Core góp; plugin dùng registry `adminColumn`/`adminAction`/`adminTool` (AdminScreen).',
    ],
    'vani.admin.order.bulk_actions' => [
        'type' => 'slot',
        'visibility' => 'internal',
        'since' => '0.3.96',
        'args' => [],
        'description' => 'Thao tác hàng loạt ở danh sách đơn Admin (module Core). Listener trả list<array{key: string, label: string, url: string, confirm: bool}> — nút POST {ids: list<int>} tới url; tự kiểm tra quyền. Internal (0.5.146): chỉ module Core góp; plugin dùng registry `adminColumn`/`adminAction`/`adminTool` (AdminScreen).',
    ],
    'vani.admin.order.list_tools' => [
        'type' => 'slot',
        'visibility' => 'internal',
        'since' => '0.3.97',
        'args' => [],
        'description' => 'Công cụ tải file lên ở đầu danh sách đơn Admin (vd. Fulfillment: nhập mã vận đơn). Listener trả list<array{key: string, label: string, url: string, accept?: string, help?: string, fields?: list<array{key: string, label: string, placeholder?: string}>}> — form POST multipart `file` + fields; tự kiểm tra quyền. Internal (0.5.146): chỉ module Core góp; plugin dùng registry `adminColumn`/`adminAction`/`adminTool` (AdminScreen).',
    ],
    'vani.admin.order.payment_methods' => [
        'type' => 'slot',
        'visibility' => 'internal',
        'since' => '0.3.96',
        'args' => [],
        'description' => 'Nhãn cách thanh toán cho bộ lọc/cột danh sách đơn Admin (Ordering không biết cổng nào được cài). Listener trả array<string, string> mã ⇒ nhãn. Internal (0.5.146): chỉ module Core góp; plugin dùng registry `adminColumn`/`adminAction`/`adminTool` (AdminScreen).',
    ],
    'vani.service.ordering.order_detail' => [
        'type' => 'filter',
        'visibility' => 'public',
        'since' => '0.3.47',
        'on_error' => 'skip',
        'args' => ['detail' => 'Modules\\Ordering\\Contracts\\Data\\OrderDetail', 'order' => 'Modules\\Ordering\\Persistence\\Models\\Order', 'masked' => 'bool'],
        'description' => 'Chi tiết đơn cho Admin và khách (masked = true: trang tra cứu công khai). Chỉ hiển thị — không ghi DB; số tiền đã chốt trên đơn.',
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
    'vani.order.cancellation_reasons' => [
        'type' => 'filter',
        'visibility' => 'public',
        'since' => '0.5.72',
        'on_error' => 'skip',
        'args' => ['reasons' => 'array<string, string>', 'builtIn' => 'array<string, string>'],
        'description' => 'Thêm mã lý do huỷ và nhãn theo ngôn ngữ. Chỉ thêm mã mới, giữ mã do Core hoặc Admin khai báo.',
    ],
];
