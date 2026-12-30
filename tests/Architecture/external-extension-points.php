<?php

/*
| Điểm mở rộng Core mở cho plugin ngoài: trong repo này chưa có nơi dùng. Thêm mục ở đây khi mở điểm mở rộng cho plugin ngoài;
| gỡ mục (và cả điểm mở rộng, ADR-055) khi không còn plugin nào dùng. Repo plugin kiểm mỗi mục có người dùng thật.
|
| `unimplemented`: chưa plugin nào cài đặt (R26), giữ có lý do — chỉ được ngắn lại. Có plugin cài đặt thì gỡ khỏi đây; vẫn không ai
| dùng sau khi mở bán chính thức thì gỡ điểm mở rộng, trước khi `contract_stage` thành `stable`.
*/

return [
    'unimplemented' => [
        'Modules\\Cart\\Contracts\\CartLineOption' => 'Tuỳ chọn riêng của dòng giỏ (gói quà, khắc tên)',
        'Modules\\Checkout\\Contracts\\FeeProvider' => 'Phụ phí ở checkout (phí thu hộ COD, gói quà)',
        'Modules\\Customer\\Contracts\\AuthProvider' => 'Khách đăng nhập bằng tài khoản ngoài',
        'Modules\\Fulfillment\\Contracts\\CarrierAssignment' => 'Tự chọn hãng khi cửa hàng dùng nhiều hãng',
        'Modules\\Integration\\Contracts\\Connector' => 'Khung gửi đi của outbox, chờ kết nối ngoài đầu tiên',
        'Modules\\Integration\\Contracts\\InboundHandler' => 'Khung nhận về của inbox, chờ kết nối ngoài đầu tiên',
        'Modules\\Ordering\\Contracts\\ConfirmationChannel' => 'Xác nhận đơn COD qua kênh tin nhắn (ADR-046 chốt ①)',
        'Modules\\Ordering\\Contracts\\OrderStatusAction' => 'Plugin gắn việc vào thao tác đổi trạng thái đơn',
        'Modules\\Ordering\\Contracts\\PackingSlipTemplate' => 'Mẫu phiếu giao riêng của cửa hàng',
        'Modules\\Payment\\Contracts\\RefundPayout' => 'Chuyển trả tự động qua ngân hàng, cần khi mở cổng online (cổng C)',
        'Modules\\Shared\\Contracts\\AlertChannel' => 'Kênh cảnh báo ngoài email',
    ],
    'contracts' => [
        'Modules\\Catalog\\Contracts\\ImageFormat', 'Modules\\Catalog\\Contracts\\VideoDriver',
        'Modules\\Extension\\Contracts\\DashboardWidget', 'Modules\\Extension\\Contracts\\ReportProvider',
        'Modules\\Extension\\Contracts\\PluginHealthCheck',
        'Modules\\Inventory\\Contracts\\BackorderPolicy', 'Modules\\Inventory\\Contracts\\StockPageLink',
        'Modules\\Ordering\\Contracts\\OrderRiskSignal', 'Modules\\Pricing\\Contracts\\BulkPriceMode',
        'Modules\\Pricing\\Contracts\\PriceRounding', 'Modules\\Promotion\\Contracts\\PromotionRule',
    ],
    /* Chạy được bộ contract test trong Core bằng bản mẫu, cài đặt thật chỉ có ở plugin tuỳ chọn. */
    'implementations' => [
        'Modules\\Shared\\Contracts\\AddressDirectory', 'Modules\\Shared\\Contracts\\SettingDefaults',
    ],
    'hooks' => [
        'vani.checkout.after_validate', 'vani.checkout.before_validate', 'vani.checkout.context', 'vani.fulfillment.before_push',
        'vani.inventory.low_stock_threshold', 'vani.order.before_confirm', 'vani.order.before_create', 'vani.pricing.bulk.warnings_batch',
        'vani.pricing.unit_costs', 'vani.service.checkout.totals', 'vani.service.notification.request', 'vani.storefront.structured_data.product',
    ],
];
