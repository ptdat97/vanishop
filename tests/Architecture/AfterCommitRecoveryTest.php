<?php

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/*
| R40 (roadmap P1-7): tác vụ sau commit mất khi tiến trình dừng ngay sau commit (deploy, hết RAM, mất điện). Tác vụ ảnh hưởng
| tiền, hàng hoặc điểm phải để lại bản ghi hoặc có lệnh quét thấy được phần bị mất.
|
| Danh sách dưới gồm MỌI chỗ chạy sau commit. Chỗ mới làm test đỏ cho tới khi được phân loại:
|   swept   — lệnh quét bù hoặc phát hiện, kèm test có chạy lệnh đó
|   visible — việc chưa làm vẫn nằm ở trạng thái/hàng đợi nhân viên đang dùng, kèm test
|   gap     — ảnh hưởng tiền, hàng, điểm mà CHƯA có cơ chế; phải có mục backlog. Danh sách này chỉ được ngắn lại
|   none    — không đụng tiền, hàng, điểm; kèm lý do
*/
const AFTER_COMMIT_POINTS = [
    'app/Providers/AppServiceProvider.php: $event → RecordCommerceMetrics' => ['none', 'số đếm quan sát'],
    'custom/plugin/AbandonedCart/AbandonedCartServiceProvider.php: CartAbandoned → CartReminder' => ['none', 'tin gửi khách'],
    'custom/plugin/BackInStock/BackInStockServiceProvider.php: AvailabilityChanged → closure' => ['none', 'tin báo có hàng, lệnh vani:back-in-stock:sweep báo bù'],
    'custom/plugin/BackInStock/BackInStockServiceProvider.php: CustomerAnonymized → closure' => ['none', 'đăng ký chờ hàng'],
    'custom/plugin/BackInStock/BackInStockServiceProvider.php: CustomerMerged → closure' => ['none', 'đăng ký chờ hàng'],
    'custom/plugin/BackInStock/BackInStockServiceProvider.php: OrderPlaced → closure' => ['none', 'thống kê khách mua sau khi được báo'],
    'custom/plugin/Cod/CodServiceProvider.php: OrderPlaced → AutoConfirmCodOrder' => ['visible', 'đơn ở lại hàng đợi "Cần xác nhận"', 'custom/plugin/Cod/Tests/Feature/CodAutoConfirmTest.php'],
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
    'modules/Catalog/Application/Search/ListingCacheVersion.php: afterCommit ×1' => ['none', 'cache, hết hạn tự làm mới'],
    'modules/Catalog/Application/Search/ProductListingProjector.php: afterCommit ×1' => ['none', 'bảng đọc cho danh sách, đặt hàng luôn kiểm giá và tồn gốc'],
    'modules/Catalog/CatalogServiceProvider.php: AvailabilityChanged → QueuePageCacheInvalidation' => ['none', 'cache, hết hạn tự làm mới'],
    'modules/Catalog/CatalogServiceProvider.php: PriceChanged → QueuePageCacheInvalidation' => ['none', 'cache, hết hạn tự làm mới'],
    'modules/Catalog/CatalogServiceProvider.php: ProductArchived → QueuePageCacheInvalidation' => ['none', 'cache, hết hạn tự làm mới'],
    'modules/Catalog/CatalogServiceProvider.php: ProductListingProjected → QueuePageCacheInvalidation' => ['none', 'cache, hết hạn tự làm mới'],
    'modules/Catalog/CatalogServiceProvider.php: ProductUpdated → QueuePageCacheInvalidation' => ['none', 'cache, hết hạn tự làm mới'],
    'modules/Catalog/CatalogServiceProvider.php: SettingChanged → DeclareSettingMedia' => ['none', 'khai ảnh dùng trong cài đặt'],
    'modules/Customer/CustomerServiceProvider.php: OrderAmountChanged → RefreshCustomerStats' => ['none', 'số thống kê, tính lại từ đơn ở lần sau'],
    'modules/Customer/CustomerServiceProvider.php: OrderCancelled → RefreshCustomerStats' => ['none', 'số thống kê, tính lại từ đơn ở lần sau'],
    'modules/Customer/CustomerServiceProvider.php: OrderLinesCancelled → RefreshCustomerStats' => ['none', 'số thống kê, tính lại từ đơn ở lần sau'],
    'modules/Customer/CustomerServiceProvider.php: OrderPlaced → RefreshCustomerStats' => ['none', 'số thống kê, tính lại từ đơn ở lần sau'],
    'modules/Customer/CustomerServiceProvider.php: OrderPlaced → RememberPreferredLocale' => ['none', 'ngôn ngữ ưu tiên của khách'],
    'modules/Fulfillment/Application/FulfillmentService.php: afterCommit ×1' => ['visible', 'vận đơn ở lại "Chờ đóng gói", nhân viên đẩy lại', 'modules/Fulfillment/Tests/Feature/FulfillmentFlowTest.php'],
    'modules/Fulfillment/Application/Listeners/ApplyOrderCancellation.php: afterCommit ×2' => ['swept', 'vani:fulfillment:verify-shipments', 'modules/Fulfillment/Tests/Feature/StaleShipmentsTest.php'],
    'modules/Fulfillment/Application/Listeners/RebuildShipmentsOnAmountChange.php: afterCommit ×1' => ['swept', 'vani:fulfillment:verify-shipments', 'modules/Fulfillment/Tests/Feature/StaleShipmentsTest.php'],
    'modules/Fulfillment/FulfillmentServiceProvider.php: OrderConfirmed → CreateShipmentsOnConfirm' => ['visible', 'đơn ở lại hàng đợi đóng gói, nhân viên tạo vận đơn', 'modules/Fulfillment/Tests/Feature/StaleShipmentsTest.php'],
    'modules/Fulfillment/FulfillmentServiceProvider.php: OrderLineVariantChanged → RebuildShipmentsOnLinesChanged' => ['swept', 'vani:fulfillment:verify-shipments', 'modules/Fulfillment/Tests/Feature/StaleShipmentsTest.php'],
    'modules/Fulfillment/FulfillmentServiceProvider.php: OrderStatusOverridden → SettleOrderOnStatusOverride' => ['swept', 'vani:orders:verify-holds', 'modules/Ordering/Tests/Feature/OrphanedHoldsTest.php'],
    'modules/Integration/IntegrationServiceProvider.php: $event → PublishDomainEvents' => ['swept', 'vani:integration:reconcile-orders', 'modules/Integration/Tests/Feature/DomainEventReconciliationTest.php'],
    'modules/Inventory/InventoryServiceProvider.php: AvailabilityChanged → SpreadAvailabilityToSets' => ['none', 'bảng đọc cho danh sách, đặt hàng luôn kiểm giá và tồn gốc'],
    'modules/Inventory/InventoryServiceProvider.php: AvailabilityChanged → SyncListingAvailability' => ['none', 'bảng đọc cho danh sách, đặt hàng luôn kiểm giá và tồn gốc'],
    'modules/Inventory/InventoryServiceProvider.php: AvailabilityChanged → SyncStockGridIndex' => ['none', 'bảng đọc cho danh sách, đặt hàng luôn kiểm giá và tồn gốc'],
    'modules/Inventory/InventoryServiceProvider.php: ProductListingProjected → SpreadAvailabilityToSets' => ['none', 'bảng đọc cho danh sách, đặt hàng luôn kiểm giá và tồn gốc'],
    'modules/Inventory/InventoryServiceProvider.php: ProductListingProjected → SyncListingAvailability' => ['none', 'bảng đọc cho danh sách, đặt hàng luôn kiểm giá và tồn gốc'],
    'modules/Inventory/InventoryServiceProvider.php: ProductListingProjected → SyncStockGridIndex' => ['none', 'bảng đọc cho danh sách, đặt hàng luôn kiểm giá và tồn gốc'],
    'modules/Notification/Application/NotificationService.php: afterCommit ×1' => ['none', 'tin gửi khách'],
    'modules/Notification/NotificationServiceProvider.php: CustomerAnonymized → ForgetAnonymizedMessages' => ['swept', 'vani:customers:replay', 'modules/Notification/Tests/Feature/ForgetCustomerMessagesTest.php'],
    'modules/Notification/NotificationServiceProvider.php: CustomerMerged → MoveMergedMessages' => ['swept', 'vani:customers:replay', 'modules/Notification/Tests/Feature/ForgetCustomerMessagesTest.php'],
    'modules/Notification/NotificationServiceProvider.php: RefundAwaitingPayout → AlertStaffOfPendingWork@refundAwaitingPayout' => ['none', 'tin báo nhân viên, khoản hoàn vẫn nằm ở "Việc cần làm"'],
    'modules/Notification/NotificationServiceProvider.php: ReturnRequested → AlertStaffOfPendingWork@returnRequested' => ['none', 'tin báo nhân viên, yêu cầu vẫn nằm ở "Việc cần làm"'],
    'modules/Notification/NotificationServiceProvider.php: StockRanLow → AlertStaffOfPendingWork@stockRanLow' => ['none', 'tin báo nhân viên, SKU vẫn nằm ở "Việc cần làm"'],
    'modules/Notification/NotificationServiceProvider.php: OrderAmountChanged → SendOrderNotifications@orderAmountChanged' => ['none', 'tin gửi khách'],
    'modules/Notification/NotificationServiceProvider.php: OrderLinesCancelled → SendOrderNotifications@orderLinesCancelled' => ['none', 'tin gửi khách'],
    'modules/Notification/NotificationServiceProvider.php: UndeliveredLinesSettled → SendOrderNotifications@undeliveredSettled' => ['none', 'tin gửi khách'],
    'modules/Notification/NotificationServiceProvider.php: OrderLineVariantChanged → SendOrderNotifications@orderLineVariantChanged' => ['none', 'tin gửi khách'],
    'modules/Notification/NotificationServiceProvider.php: OrderCancelled → SendOrderNotifications@orderCancelled' => ['none', 'tin gửi khách'],
    'modules/Notification/NotificationServiceProvider.php: OrderPlaced → AlertStaffOfNewOrder' => ['none', 'tin báo nhân viên, đơn vẫn nằm ở hàng đợi Cần xác nhận/Chờ thanh toán'],
    'modules/Notification/NotificationServiceProvider.php: OrderPlaced → SendOrderNotifications@orderPlaced' => ['none', 'tin gửi khách'],
    'modules/Notification/NotificationServiceProvider.php: PaymentInstructed → SendOrderNotifications@paymentInstructed' => ['none', 'tin gửi khách'],
    'modules/Notification/NotificationServiceProvider.php: PaymentCaptured → SendOrderNotifications@paymentCaptured' => ['none', 'tin gửi khách'],
    'modules/Notification/NotificationServiceProvider.php: RefundCompleted → SendOrderNotifications@refundCompleted' => ['none', 'tin gửi khách'],
    'modules/Notification/NotificationServiceProvider.php: ReturnRequested → SendOrderNotifications@returnRequested' => ['none', 'tin gửi khách'],
    'modules/Notification/NotificationServiceProvider.php: ReturnStatusChanged → SendOrderNotifications@returnStatusChanged' => ['none', 'tin gửi khách'],
    'modules/Notification/NotificationServiceProvider.php: ShipmentStatusChanged → SendOrderNotifications@shipmentStatusChanged' => ['none', 'tin gửi khách'],
    'modules/Payment/Application/PaymentSettlement.php: afterCommit ×1' => ['swept', 'vani:payment:authorizations', 'modules/Payment/Tests/Feature/AuthorizationDurabilityTest.php'],
    'modules/Payment/Application/RefundService.php: afterCommit ×1' => ['swept', 'vani:payment:refunds', 'modules/Payment/Tests/Feature/RefundDurabilityTest.php'],
    'modules/Payment/PaymentServiceProvider.php: CustomerAnonymized → ForgetAnonymizedRefundAccounts' => ['swept', 'vani:customers:replay', 'modules/Returns/Tests/Feature/RefundAccountTest.php'],
    'modules/Payment/PaymentServiceProvider.php: ShipmentStatusChanged → CaptureAuthorizedOnShipment' => ['swept', 'vani:payment:authorizations', 'modules/Payment/Tests/Feature/AuthorizationDurabilityTest.php'],
    'modules/Pricing/Application/SyncListPricesJob.php: afterCommit ×1' => ['none', 'bảng đọc cho danh sách, đặt hàng luôn kiểm giá và tồn gốc'],
    'modules/Pricing/PricingServiceProvider.php: PriceChanged → RefreshSetPrices' => ['swept', 'vani:pricing:sync-list-prices', 'modules/Pricing/Tests/Feature/SetPricesTest.php'],
    'modules/Pricing/PricingServiceProvider.php: PriceChanged → SyncListPrices' => ['none', 'bảng đọc cho danh sách, đặt hàng luôn kiểm giá và tồn gốc'],
    'modules/Pricing/PricingServiceProvider.php: ProductDuplicated → CopyDuplicatedPrices' => ['none', 'sản phẩm nháp chưa có giá thì chưa bán được'],
    'modules/Pricing/PricingServiceProvider.php: ProductListingProjected → SyncListPrices' => ['none', 'bảng đọc cho danh sách, đặt hàng luôn kiểm giá và tồn gốc'],
    'modules/Pricing/PricingServiceProvider.php: ProductListingProjected → SyncPriceVariantIndex' => ['none', 'bảng đọc cho danh sách, đặt hàng luôn kiểm giá và tồn gốc'],
    'modules/Pricing/PricingServiceProvider.php: ProductUpdated → RefreshSetPrices' => ['swept', 'vani:pricing:sync-list-prices', 'modules/Pricing/Tests/Feature/SetPricesTest.php'],
    'modules/Promotion/PromotionServiceProvider.php: CustomerMerged → MergeCustomerPromotions' => ['swept', 'vani:customers:replay', 'modules/Promotion/Tests/Feature/CustomerVouchersTest.php'],
    'modules/Returns/ReturnsServiceProvider.php: CustomerAnonymized → PurgeAnonymizedCustomerAttachments' => ['none', 'ảnh đổi trả của khách đã ẩn danh'],
    'modules/Shared/Application/DatabaseSettings.php: afterCommit ×1' => ['none', 'cache, hết hạn tự làm mới'],
    'modules/Shared/Application/MarketDirectory.php: afterCommit ×1' => ['none', 'cache, hết hạn tự làm mới'],
    'modules/Shared/Application/PageCache/BatchedPageCacheInvalidator.php: afterCommit ×2' => ['none', 'cache, hết hạn tự làm mới'],
    'modules/Storefront/StorefrontServiceProvider.php: PageCacheTagsInvalidated → closure' => ['none', 'cache, hết hạn tự làm mới'],
    'modules/Storefront/StorefrontServiceProvider.php: SettingChanged → InvalidatePageCacheOnSettingChange' => ['none', 'cache, hết hạn tự làm mới'],
    'modules/Storefront/StorefrontServiceProvider.php: afterCommit ×1' => ['none', 'cache, hết hạn tự làm mới'],
];

/**
 * Mọi chỗ trong Core, app và plugin chạy sau commit: callback/job (`file: afterCommit`, kèm số chỗ) và listener của domain
 * event phát sau commit (`file: Event → Handler`).
 *
 * @return list<string>
 */
function afterCommitPoints(): array
{
    $events = [];
    foreach (glob(base_path('modules/*/Events/*.php')) as $file) {
        $class = 'Modules\\'.basename(dirname($file, 2)).'\\Events\\'.basename($file, '.php');
        if (is_subclass_of($class, ShouldDispatchAfterCommit::class)) {
            $events[] = basename($file, '.php');
        }
    }

    $points = [];
    foreach (['modules', 'custom/plugin', 'app'] as $root) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($root), FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = str_replace(base_path().'/', '', $file->getPathname());
            if ($file->getExtension() !== 'php' || preg_match('#/(Tests|lang|node_modules|vendor)/#', $path) === 1) {
                continue;
            }
            $source = (string) file_get_contents($file->getPathname());
            $deferred = preg_match_all('/(?:DB::|->)afterCommit\(/', $source);
            if ($deferred > 0) {
                $points[] = "{$path}: afterCommit ×{$deferred}";
            }
            preg_match_all('/(?:Event::listen|->onEvent)\(\s*(\[[^\]]*\]|[\w\\\\]+::class|\$\w+)\s*,\s*(?:\[?(\w+)::class(?:,\s*(?:\'(\w+)\'|\$\w+))?|(fn|function)\b)/', $source, $matches, PREG_SET_ORDER);
            // Đăng ký mẫu trên không đọc được cũng là một điểm: không để lọt im lặng.
            $unread = preg_match_all('/(?:Event::listen|->onEvent)\((?!\))/', $source) - count($matches);
            if ($unread > 0) {
                $points[] = "{$path}: không đọc được {$unread} đăng ký listener";
            }
            foreach ($matches as $match) {
                $handler = ($match[4] ?? '') !== '' ? 'closure' : $match[2].(($match[3] ?? '') === '' ? '' : "@{$match[3]}");
                preg_match_all('/(\w+)::class|(\$\w+)/', $match[1], $names);
                foreach (array_map(fn (string $class, string $variable): string => $class ?: $variable, $names[1], $names[2]) as $event) {
                    if ($event[0] === '$' || in_array($event, $events, true)) {
                        $points[] = "{$path}: {$event} → {$handler}";
                    }
                }
            }
        }
    }
    sort($points);

    return $points;
}

it('mọi chỗ chạy sau commit đã được phân loại theo R40', function () {
    $points = afterCommitPoints();

    expect(count($points))->toBeGreaterThan(50, 'Gần như không thấy điểm nào — mẫu tìm kiếm đã lỗi thời?')
        ->and(array_values(array_diff($points, array_keys(AFTER_COMMIT_POINTS))))->toBe([], 'Chỗ chạy sau commit mới: phân loại vào AFTER_COMMIT_POINTS. Đụng tiền, hàng, điểm thì cần lệnh quét hoặc bản ghi (R40)')
        ->and(array_values(array_diff(array_keys(AFTER_COMMIT_POINTS), $points)))->toBe([], 'Điểm không còn trong code: gỡ khỏi AFTER_COMMIT_POINTS')
        ->and(array_values(array_diff_assoc($points, array_unique($points))))->toBe([], 'Hai listener trùng tên điểm: tách handler thành class riêng');
});

it('cơ chế bù khai trong danh sách có thật', function () {
    $signatures = '';
    foreach ([...glob(base_path('modules/*/Console/*.php')), ...glob(base_path('custom/plugin/*/Console/*.php'))] as $file) {
        $signatures .= file_get_contents($file);
    }
    $backlog = file_get_contents(base_path('docs/20-roadmap/reference-parity-refactor.md')).file_get_contents(base_path('docs/20-roadmap/modernization-roadmap.md'));

    $broken = [];
    foreach (AFTER_COMMIT_POINTS as $point => $entry) {
        [$kind, $detail, $test] = [...$entry, null];
        $source = $test !== null && is_file(base_path($test)) ? (string) file_get_contents(base_path($test)) : null;
        $valid = match ($kind) {
            'swept' => preg_match('/signature = \''.preg_quote($detail, '/').'[\s\']/', $signatures) === 1 && $source !== null && str_contains($source, $detail),
            'visible' => $source !== null,
            'gap' => preg_match('/^(\| |### )'.preg_quote($detail, '/').'\b/m', $backlog) === 1,
            'none' => $detail !== '',
            default => false,
        };
        if (! $valid) {
            $broken[] = "{$point}: {$kind} {$detail}";
        }
    }

    expect($broken)->toBe([]);
});
