<?php

/*
| Chỗ chạy sau commit của plugin tuỳ chọn, phân loại theo R40. Ý nghĩa từng loại: tests/Architecture/AfterCommitRecoveryTest.php
| (test đó nạp file này).
*/

return [
    'custom/plugin/AbandonedCart/AbandonedCartServiceProvider.php: CartAbandoned → CartReminder' => ['none', 'tin gửi khách'],
    'custom/plugin/BackInStock/BackInStockServiceProvider.php: AvailabilityChanged → closure' => ['none', 'tin báo có hàng, lệnh vani:back-in-stock:sweep báo bù'],
    'custom/plugin/BackInStock/BackInStockServiceProvider.php: CustomerAnonymized → closure' => ['none', 'đăng ký chờ hàng'],
    'custom/plugin/BackInStock/BackInStockServiceProvider.php: CustomerMerged → closure' => ['none', 'đăng ký chờ hàng'],
    'custom/plugin/BackInStock/BackInStockServiceProvider.php: OrderPlaced → closure' => ['none', 'thống kê khách mua sau khi được báo'],
    'custom/plugin/CodRiskGuard/CodRiskGuardServiceProvider.php: ShipmentStatusChanged → closure' => ['none', 'nhãn và ghi chú khách'],
    'custom/plugin/EInvoice/Application/Invoices.php: afterCommit ×1' => ['swept', 'vani:einvoice:process', 'custom/plugin/EInvoice/Tests/Feature/EInvoiceTest.php'],
    'custom/plugin/EInvoice/EInvoiceServiceProvider.php: OrderCancelled → closure' => ['swept', 'vani:einvoice:process', 'custom/plugin/EInvoice/Tests/Feature/EInvoiceTest.php'],
    'custom/plugin/EInvoice/EInvoiceServiceProvider.php: OrderCompleted → closure' => ['swept', 'vani:einvoice:verify', 'custom/plugin/EInvoice/Tests/Feature/EInvoiceTest.php'],
    'custom/plugin/EInvoice/EInvoiceServiceProvider.php: OrderDelivered → closure' => ['swept', 'vani:einvoice:verify', 'custom/plugin/EInvoice/Tests/Feature/EInvoiceTest.php'],
    'custom/plugin/EInvoice/EInvoiceServiceProvider.php: ReturnResolved → closure' => ['swept', 'vani:einvoice:verify', 'custom/plugin/EInvoice/Tests/Feature/EInvoiceTest.php'],
    'custom/plugin/Loyalty/LoyaltyServiceProvider.php: CustomerAnonymized → closure' => ['swept', 'vani:customers:replay', 'custom/plugin/Loyalty/Tests/Feature/LoyaltyPluginTest.php'],
    'custom/plugin/Loyalty/LoyaltyServiceProvider.php: CustomerMerged → closure' => ['swept', 'vani:customers:replay', 'custom/plugin/Loyalty/Tests/Feature/LoyaltyPluginTest.php'],
    'custom/plugin/Loyalty/LoyaltyServiceProvider.php: OrderAmountChanged → OrderPoints@amountChanged' => ['swept', 'vani:loyalty:replay', 'custom/plugin/Loyalty/Tests/Feature/MissedEventsTest.php'],
    'custom/plugin/Loyalty/LoyaltyServiceProvider.php: OrderCancelled → OrderPoints@cancelled' => ['swept', 'vani:loyalty:replay', 'custom/plugin/Loyalty/Tests/Feature/MissedEventsTest.php'],
    'custom/plugin/Loyalty/LoyaltyServiceProvider.php: OrderCompleted → OrderPoints@completed' => ['swept', 'vani:loyalty:replay', 'custom/plugin/Loyalty/Tests/Feature/MissedEventsTest.php'],
    'custom/plugin/Loyalty/LoyaltyServiceProvider.php: OrderLinesCancelled → OrderPoints@linesCancelled' => ['swept', 'vani:loyalty:replay', 'custom/plugin/Loyalty/Tests/Feature/MissedEventsTest.php'],
    'custom/plugin/Loyalty/LoyaltyServiceProvider.php: ReturnResolved → OrderPoints@returnResolved' => ['swept', 'vani:loyalty:replay', 'custom/plugin/Loyalty/Tests/Feature/MissedEventsTest.php'],
    'custom/plugin/Preorder/PreorderServiceProvider.php: StockAdjusted → closure' => ['swept', 'vani:preorder:replay', 'custom/plugin/Preorder/Tests/Feature/PreorderTest.php'],
    'custom/plugin/PricingCampaign/PricingCampaignServiceProvider.php: PriceChanged → closure' => ['swept', 'vani:pricing-campaign:sync', 'custom/plugin/PricingCampaign/Tests/Feature/PricingCampaignPluginTest.php'],
    'custom/plugin/ProductReviews/ProductReviewsServiceProvider.php: CustomerAnonymized → closure' => ['none', 'tên và ảnh trong đánh giá'],
    'custom/plugin/ProductReviews/ProductReviewsServiceProvider.php: CustomerMerged → closure' => ['none', 'đánh giá của khách'],
    'custom/plugin/ProductReviews/ProductReviewsServiceProvider.php: OrderDelivered → closure' => ['none', 'sổ món được đánh giá, lệnh vani:product-reviews:backfill nạp bù hằng ngày'],
    'custom/plugin/TrackingPixels/TrackingPixelsServiceProvider.php: OrderPlaced → QueueServerPurchase' => ['none', 'đo quảng cáo'],
    'custom/plugin/Wishlist/WishlistServiceProvider.php: AvailabilityChanged → closure' => ['none', 'danh sách yêu thích và tin báo'],
    'custom/plugin/Wishlist/WishlistServiceProvider.php: CustomerAnonymized → closure' => ['none', 'danh sách yêu thích và tin báo'],
    'custom/plugin/Wishlist/WishlistServiceProvider.php: CustomerMerged → closure' => ['none', 'danh sách yêu thích và tin báo'],
    'custom/plugin/Wishlist/WishlistServiceProvider.php: PriceChanged → closure' => ['none', 'danh sách yêu thích và tin báo'],
    'custom/plugin/Workflow/Application/EventIntake.php: afterCommit ×1' => ['swept', 'vani:workflow:run-due', 'custom/plugin/Workflow/Tests/Feature/WorkflowPluginTest.php'],
    'custom/plugin/Workflow/Application/RunAdministration.php: afterCommit ×1' => ['swept', 'vani:workflow:run-due', 'custom/plugin/Workflow/Tests/Feature/WorkflowPluginTest.php'],
    'custom/plugin/Workflow/WorkflowServiceProvider.php: $event → EventListeners@handle' => ['swept', 'vani:workflow:catch-up', 'custom/plugin/Workflow/Tests/Feature/MissedTriggersTest.php'],
    'custom/plugin/Workflow/WorkflowServiceProvider.php: CustomerAnonymized → EventListeners@anonymized' => ['none', 'dừng lượt chạy của khách đã ẩn danh'],
    'custom/plugin/Workflow/WorkflowServiceProvider.php: CustomerMerged → EventListeners@merged' => ['swept', 'vani:customers:replay', 'custom/plugin/Workflow/Tests/Feature/WorkflowPluginTest.php'],
];
