<?php

/*
| Điểm mở rộng Core mở cho plugin ngoài: trong repo này chưa có nơi dùng. Thêm mục ở đây khi mở điểm mở rộng cho plugin ngoài;
| gỡ mục (và cả điểm mở rộng, ADR-055) khi không còn plugin nào dùng. Repo plugin kiểm mỗi mục có người dùng thật.
*/

return [
    'contracts' => [
        'Modules\\Catalog\\Contracts\\ImageFormat', 'Modules\\Catalog\\Contracts\\VideoDriver',
        'Modules\\Extension\\Contracts\\DashboardWidget', 'Modules\\Extension\\Contracts\\ReportProvider',
        'Modules\\Extension\\Contracts\\PluginHealthCheck',
        'Modules\\Inventory\\Contracts\\BackorderPolicy', 'Modules\\Inventory\\Contracts\\StockPageLink',
        'Modules\\Ordering\\Contracts\\OrderRiskSignal', 'Modules\\Pricing\\Contracts\\BulkPriceMode',
        'Modules\\Pricing\\Contracts\\PriceRounding', 'Modules\\Promotion\\Contracts\\PromotionRule',
    ],
    'hooks' => [
        'vani.checkout.after_validate', 'vani.checkout.before_validate', 'vani.checkout.context', 'vani.fulfillment.before_push',
        'vani.inventory.low_stock_threshold', 'vani.order.before_confirm', 'vani.order.before_create', 'vani.pricing.bulk.warnings_batch',
        'vani.pricing.unit_costs', 'vani.service.checkout.totals', 'vani.service.notification.request', 'vani.storefront.structured_data.product',
    ],
];
