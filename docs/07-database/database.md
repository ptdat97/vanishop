# Database

> Cột, kiểu, index, khoá ngoại thực tế của từng bảng: [schema.generated.md](schema.generated.md) (sinh bởi `php artisan vani:docs:schema`). Đổi migration thì sinh lại từ MySQL tạm vừa migrate, không dùng DB có dữ liệu cần giữ; kiểm bằng `--check` (CI chạy).

> Trạng thái: **Partially Implemented**. Migrations nằm trong 17 module Core và trong plugin sở hữu dữ liệu; không còn module/bảng tenant Brand hay Channel. Brand là thuộc tính Catalog (`products.brand_id`) và snapshot trên dòng đơn (`order_lines.brand_id`), không phải phạm vi dữ liệu ([ADR-028](../19-adr/ADR-028-single-store-brand-as-catalog.md)). Quyết định DB: [ADR-016](../19-adr/ADR-016-mysql.md); tình trạng capability: [status](../00-overview/status.md).

## 1. Quy ước

| Chủ đề | Quy ước |
|---|---|
| Engine | MySQL 8.4 LTS, InnoDB, `utf8mb4`, `utf8mb4_0900_ai_ci`, isolation `READ COMMITTED`. SQLite chỉ cho unit test không đụng tính năng đặc thù |
| Primary key | `BIGINT UNSIGNED AUTO_INCREMENT` (`id`). Thực thể lộ ra ngoài (order, customer, cart, payment, return) có thêm `public_id CHAR(26)` ULID, unique |
| Foreign key | **Trong cùng module**: bắt buộc FK. **Từ downstream sang upstream kernel** (ví dụ `order_lines.variant_id → variants`): cho phép FK với `ON DELETE RESTRICT`. **Core → Plugin**: cấm. **Plugin → Core**: FK `RESTRICT` |
| Tên | Bảng tiếng Anh, số nhiều, `snake_case`; bảng plugin `plg_<plugin>_*` |
| Tiền | `<x>_amount BIGINT` + `currency_code CHAR(3)` ([money](../02-architecture/money.md)). Cấm `DECIMAL/FLOAT/DOUBLE` |
| Tỷ lệ | Basis points `INT` (`tax_rate_bp = 1000` = 10%) |
| Thời gian | `DATETIME(6)` lưu **UTC** cho bảng sự kiện/ledger; `DATETIME` cho còn lại; không dùng `TIMESTAMP` |
| Enum | `VARCHAR` + PHP backed enum (không dùng ENUM của MySQL) |
| JSON | Cột `json` cho snapshot, payload, cấu hình, `meta`; cần lọc thì tạo generated column + index |
| Soft delete | Core **không** dùng soft delete: sản phẩm ngừng bán dùng trạng thái `archived`; chỉ xoá hẳn được sản phẩm (mọi trạng thái) khi chưa SKU nào phát sinh lịch sử — đơn hàng, đổi trả, giỏ, tồn/giữ hàng, bảng giá ngoài niêm yết (`VariantUsage`, [catalog-pricing §1](../03-domains/catalog-pricing.md#1-mô-hình-sản-phẩm)); plugin tự quy định cho dữ liệu mình sở hữu. **Không** xoá order, payment, ledger. Customer dùng **ẩn danh hoá** thay cho xoá |
| Optimistic lock | Cột `lock_version INT` trên aggregate được sửa qua Admin: `products`, `price_lists`, `promotions`, `orders`, `shipments`, `payments`, `locations` |
| Pessimistic lock | `SELECT … FOR UPDATE` cho `stock_levels`, `vouchers`, `number_sequences`, `carts` (khi checkout), `payments` (khi IPN/refund) |
| Phạm vi | Không có cột phạm vi brand/kênh: mọi dữ liệu thuộc một cửa hàng. `brand_id` chỉ xuất hiện như **thuộc tính catalog** (`products.brand_id`) và snapshot (`order_lines.brand_id`) |
| Append-only | `stock_movements`, `order_events`, `payment_transactions`, `audit_logs`, `price_history`, `customer_consent_events`, `shipment_events`, `return_events`, `plg_loyalty_ledger`. `integration_events` cũng không sửa, nhưng được dọn theo hạn lưu (`vani:integration:prune`) |

## 2. Danh mục bất biến

Nơi duy nhất liệt kê bất biến thương mại; tài liệu khác dẫn về mã `BB`, không chép lại. Thêm hoặc đổi bất biến thì sửa bảng này cùng commit với code và test. `tests/Architecture/InvariantCatalogTest.php` kiểm mã không trùng, module sở hữu, tên CHECK và file test có thật.

| Mã | Bất biến | Sở hữu | DB chặn | App chặn | Test |
|---|---|---|---|---|---|
| BB01 | SKU duy nhất | Catalog | `UNIQUE(variants.sku)` | Kiểm khi lưu ma trận biến thể | [VariantAdminTest](../../modules/Catalog/Tests/Feature/VariantAdminTest.php) |
| BB02 | Một dòng tồn cho mỗi (location, variant) | Inventory | `UNIQUE(stock_levels.location_id, variant_id)` | — | [ReservationConcurrencyTest](../../tests/Concurrency/ReservationConcurrencyTest.php) |
| BB03 | `reserved ≥ 0`, `safety_stock ≥ 0`; tồn vật lý không bị trừ xuống âm | Inventory | Cột unsigned cho `reserved`, `safety_stock` | `StockLevel` (tồn vật lý) | [StockLevelTest](../../modules/Inventory/Tests/Unit/StockLevelTest.php) · [OrderLifecycleInvariantsTest](../../tests/Feature/Invariants/OrderLifecycleInvariantsTest.php) |
| BB04 | Không giữ hàng vượt ATS | Inventory | — | Khoá dòng `stock_levels` + `StockLevel::reserve` | [ReservationConcurrencyTest](../../tests/Concurrency/ReservationConcurrencyTest.php) · [CheckoutConcurrencyTest](../../tests/Concurrency/CheckoutConcurrencyTest.php) |
| BB05 | `reserved` = Σ hàng giữ active; tồn = trạng thái sau của biến động cuối | Inventory | — | Cùng transaction; `vani:inventory:verify` hằng ngày phát hiện lệch | [OrderLifecycleInvariantsTest](../../tests/Feature/Invariants/OrderLifecycleInvariantsTest.php) · [StockVerifyTest](../../modules/Inventory/Tests/Feature/StockVerifyTest.php) |
| BB06 | Hàng giữ chỉ nhả hoặc xuất kho một lần | Inventory | — | Khoá dòng, chỉ xử lý hàng giữ còn `active` | [ReservationTest](../../modules/Inventory/Tests/Feature/ReservationTest.php) · [OrderLifecycleConcurrencyTest](../../tests/Concurrency/OrderLifecycleConcurrencyTest.php) |
| BB07 | Phiên đối soát tồn phản ánh đúng kết quả: `discrepancies` = số dòng, `repaired` = số dòng có `resolution` | Inventory | — | `InventoryReconciler` | [ReconciliationInvariantsTest](../../tests/Feature/Invariants/ReconciliationInvariantsTest.php) |
| BB08 | Số lượng dòng giỏ > 0; một dòng cho mỗi (giỏ, SKU, tuỳ chọn) | Cart | CHECK `cart_lines_quantity_positive`; UNIQUE (cart_id, variant_id, options_hash) | Khoá dòng `carts` | [CartServiceTest](../../modules/Cart/Tests/Feature/CartServiceTest.php) · [CartConcurrencyTest](../../tests/Concurrency/CartConcurrencyTest.php) |
| BB09 | Voucher, khuyến mãi không vượt lượt; chiến dịch không vượt ngân sách | Promotion | CHECK `vouchers_usage_within_limit`, `promotions_usage_within_limit`, `promotions_budget_within_limit` | `UPDATE … WHERE used_count < usage_limit` | [CheckoutConcurrencyTest](../../tests/Concurrency/CheckoutConcurrencyTest.php) · [PromotionEngineTest](../../modules/Promotion/Tests/Feature/PromotionEngineTest.php) |
| BB10 | Suất giá không bán vượt giới hạn | Pricing | CHECK `price_quotas_sold_within_limit` | `UPDATE … WHERE sold + n <= quota_limit` | [CheckoutConcurrencyTest](../../tests/Concurrency/CheckoutConcurrencyTest.php) · [PriceQuotaCheckoutTest](../../modules/Checkout/Tests/Feature/PriceQuotaCheckoutTest.php) |
| BB11 | Một yêu cầu đặt hàng (cùng khoá) hoặc một giỏ chỉ tạo một đơn | Checkout | `UNIQUE(idempotency_keys.scope, key)` | So `request_hash`; khoá giỏ | [StorefrontCheckoutApiTest](../../modules/Storefront/Tests/Feature/StorefrontCheckoutApiTest.php) · [CheckoutConcurrencyTest](../../tests/Concurrency/CheckoutConcurrencyTest.php) |
| BB12 | Đặt hàng lỗi giữa chừng thì không để lại đơn, thanh toán hay hàng giữ | Checkout | — | Một transaction ([consistency §1](../02-architecture/consistency.md#1-transaction-boundary)) | [StorefrontCheckoutApiTest](../../modules/Storefront/Tests/Feature/StorefrontCheckoutApiTest.php) |
| BB13 | Số đơn duy nhất | Ordering | `UNIQUE(orders.number)` | Sinh từ `number_sequences` (khoá dòng) | [CheckoutConcurrencyTest](../../tests/Concurrency/CheckoutConcurrencyTest.php) |
| BB14 | Trạng thái đơn chuyển hợp lệ | Ordering | — | `OrderStateMachine`, khoá dòng `orders` | [OrderStateMachineTest](../../modules/Ordering/Tests/Unit/OrderStateMachineTest.php) · [OrderLifecycleConcurrencyTest](../../tests/Concurrency/OrderLifecycleConcurrencyTest.php) |
| BB15 | Snapshot của đơn không đổi theo catalog; dòng đơn chỉ đổi qua lệnh của Ordering, có `order_events` ([order §2](../09-order/order.md#2-order-là-bản-ghi-nghiệp-vụ-bất-biến)) | Ordering | CHECK `order_lines_quantity_positive` (còn hiệu lực ≥ 0, cộng phần đã huỷ > 0) | `OrderCommands` khoá `orders` và dòng đơn | [OrderManagementTest](../../modules/Ordering/Tests/Feature/OrderManagementTest.php) · [LineVariantChangeTest](../../modules/Ordering/Tests/Feature/LineVariantChangeTest.php) · [PartialCancellationTest](../../modules/Ordering/Tests/Feature/PartialCancellationTest.php) |
| BB16 | Tiền đơn không âm; tổng, giảm giá, thuế khớp các dòng | Ordering | CHECK `orders_total_not_negative` | Totals pipeline | [OrderLifecycleInvariantsTest](../../tests/Feature/Invariants/OrderLifecycleInvariantsTest.php) |
| BB17 | Σ hoàn, kể cả phần chờ duyệt, ≤ số đã thu của khoản thanh toán | Payment | CHECK `payments_refund_within_amount`, `payments_refund_pending_within_amount` | `RefundRules`, khoá dòng `payments` | [PaymentDomainTest](../../modules/Payment/Tests/Unit/PaymentDomainTest.php) · [PaymentCallbackConcurrencyTest](../../tests/Concurrency/PaymentCallbackConcurrencyTest.php) · [OrderLifecycleInvariantsTest](../../tests/Feature/Invariants/OrderLifecycleInvariantsTest.php) |
| BB18 | IPN cùng trạng thái chỉ ghi nhận một lần | Payment | `UNIQUE(payment_transactions.gateway_code, gateway_transaction_id, type, status)` | Trạng thái mới của cùng giao dịch ghi riêng; sai số tiền không tiêu thụ khoá dedupe | [PaymentCallbackConcurrencyTest](../../tests/Concurrency/PaymentCallbackConcurrencyTest.php) |
| BB19 | Một đơn chỉ giữ lại một lượt thu | Payment | — | Khoá mọi `payments` của đơn theo id tăng dần; lượt về sau tự hoàn hoặc huỷ giữ tiền | [PaymentCallbackConcurrencyTest](../../tests/Concurrency/PaymentCallbackConcurrencyTest.php) · [CancelPaymentRaceConcurrencyTest](../../tests/Concurrency/CancelPaymentRaceConcurrencyTest.php) |
| BB20 | Σ số lượng vận đơn = số lượng còn hiệu lực của đơn; một đơn một bộ vận đơn | Fulfillment | CHECK `shipment_lines_quantity_positive` | `AllocationCheck`, khoá dòng `orders` | [FulfillmentDomainTest](../../modules/Fulfillment/Tests/Unit/FulfillmentDomainTest.php) · [OrderLifecycleConcurrencyTest](../../tests/Concurrency/OrderLifecycleConcurrencyTest.php) |
| BB21 | Σ số lượng trả của một dòng ≤ số đã giao | Returns | CHECK `return_lines_quantity_positive` | `ReturnLimits`, khoá dòng `orders` | [ReturnFlowTest](../../modules/Returns/Tests/Feature/ReturnFlowTest.php) · [ReturnConcurrencyTest](../../tests/Concurrency/ReturnConcurrencyTest.php) |
| BB22 | Message vào không xử lý trùng | Integration | `UNIQUE(integration_inbox.system, external_event_id)` | — | [InboxTest](../../modules/Integration/Tests/Feature/InboxTest.php) |
| BB23 | Sổ không bị sửa, xoá (danh sách bảng: dòng *Append-only* ở §1) | Module có sổ | (khuyến nghị) DB user của ứng dụng không có quyền `UPDATE/DELETE` trên bảng sổ | R17 | [MoneyLedgerTest](../../tests/Architecture/MoneyLedgerTest.php) |
| BB24 | Webhook hãng trùng không ghi nhận hai lần; một mã vận đơn chỉ thuộc một vận đơn của hãng | Fulfillment | `UNIQUE(shipment_events.shipment_id, event_id)`, `UNIQUE(shipments.carrier_code, tracking_number)` | Khoá dòng vận đơn | [FulfillmentFlowTest](../../modules/Fulfillment/Tests/Feature/FulfillmentFlowTest.php) · [OrderLifecycleConcurrencyTest](../../tests/Concurrency/OrderLifecycleConcurrencyTest.php) |
| BB25 | Một SĐT, một email chỉ thuộc tối đa một khách đang hoạt động | Customer | `UNIQUE(customers.phone_active)`, `UNIQUE(customers.email_normalized)` (cột sinh, NULL khi khách không còn hoạt động) | — | [CustomerAccountTest](../../modules/Customer/Tests/Feature/CustomerAccountTest.php) · [CheckoutConcurrencyTest](../../tests/Concurrency/CheckoutConcurrencyTest.php) |
| BB26 | Đồng ý nhận tin phải có nguồn và thời điểm; rút là có hiệu lực ngay | Customer | — | `ConsentService`, sổ `customer_consent_events` | [CustomerAccountTest](../../modules/Customer/Tests/Feature/CustomerAccountTest.php) · [MarketingConsentTest](../../modules/Storefront/Tests/Feature/MarketingConsentTest.php) |
| BB27 | Gộp hồ sơ không mất đơn: đơn chuyển sang khách đích | Customer | — | Transaction `AccountLifecycle::merge`; mất sự kiện thì `vani:customers:replay` phát lại | [CustomerAdminTest](../../modules/Customer/Tests/Feature/CustomerAdminTest.php) · [MissedProfileEventsTest](../../modules/Customer/Tests/Feature/MissedProfileEventsTest.php) |
| BB28 | Lệnh thu hoặc huỷ khoản giữ tiền không mất: mỗi khoản một lệnh mỗi loại, ghi trước khi gọi cổng | Payment | `UNIQUE(payment_authorization_commands.payment_id, action)` | Sổ lệnh `AuthorizationCommands`; còn chờ thì `vani:payment:authorizations` gửi lại cùng khoá idempotency | [AuthorizationDurabilityTest](../../modules/Payment/Tests/Feature/AuthorizationDurabilityTest.php) · [PaymentCallbackConcurrencyTest](../../tests/Concurrency/PaymentCallbackConcurrencyTest.php) |

CHECK chỉ có trên MySQL; SQLite (test nhanh) dựa vào lớp App.

Nguyên tắc: invariant **đơn bản ghi** (unique, not null, check) do DB enforce; invariant **đa bản ghi/quy trình** do App enforce trong transaction có khoá, và phải có test.

## 3. ERD tổng quan (Core)

```mermaid
erDiagram
    BRANDS |o--o{ PRODUCTS : brand_of
    PRODUCTS ||--o{ PRODUCT_OPTIONS : axes
    PRODUCTS ||--o{ VARIANTS : has
    VARIANTS ||--o{ VARIANT_OPTION_VALUES : combines
    PRICE_LISTS ||--o{ PRICES : contains
    VARIANTS ||--o{ PRICES : priced
    LOCATIONS ||--o{ STOCK_LEVELS : holds
    VARIANTS ||--o{ STOCK_LEVELS : stocked
    STOCK_LEVELS ||--o{ STOCK_MOVEMENTS : logs
    ORDERS ||--o{ STOCK_RESERVATIONS : reserves
    CUSTOMERS ||--o{ CUSTOMER_ADDRESSES : has
    CARTS ||--o{ CART_LINES : has
    ORDERS ||--o{ ORDER_LINES : has
    ORDERS ||--o{ ORDER_ADJUSTMENTS : has
    ORDERS ||--o{ ORDER_EVENTS : logs
    ORDERS ||--o{ PAYMENTS : paid_by
    PAYMENTS ||--o{ PAYMENT_TRANSACTIONS : has
    PAYMENTS ||--o{ REFUNDS : has
    ORDERS ||--o{ SHIPMENTS : fulfilled_by
    SHIPMENTS ||--o{ SHIPMENT_LINES : has
    ORDERS ||--o{ RETURN_REQUESTS : returned
    PROMOTIONS ||--o{ VOUCHERS : issues
    PROMOTIONS ||--o{ PROMOTION_USAGES : used
```

## 4. Bảng theo context

| Context | Bảng |
|---|---|
| Shared | `idempotency_keys`, `number_sequences`; hạ tầng ở `database/migrations`: `alert_states`, `backup_drills`, `cache_durable`. Địa giới hành chính không nằm trong DB Core (plugin `vani.provinces-vn`) |
| Shared (cửa hàng, gộp từ Tenancy — ADR-055) | `settings(key, value json, is_encrypted)` (một cấp; theme tokens là một setting) |
| Identity | `staff_users(phone UNIQUE NULL, chỉ lưu sau khi xác minh)`, `roles(phone_login)`, `role_permissions(role_id, permission)`: mã permission do module/plugin khai báo trong `PermissionRegistry` (không có bảng `permissions`), `'*'` = mọi quyền; `staff_role_assignments(staff_user_id, role_id)`, `staff_invite_tokens`, `staff_password_reset_tokens`, `audit_logs`, `audit_logs_archive` |
| Extension | `plugins(id VARCHAR PK = plugin id, version, status, installed_at, last_error)` (bật/tắt toàn cửa hàng), `plugin_seeders` |
| Catalog | `brands`, `brand_translations`, `products(brand_id NULL, meta json)`, `product_translations`, `option_types`, `option_values(filter_token)` (+ bản dịch), `product_options`, `product_option_values(product_option_id)`, `variants(option_key, meta json)`, read model `product_listing` + `product_facet_values` ([db-refactor §4.3](../20-roadmap/db-refactor.md#43-read-model-cho-listing-và-facet-owner-đã-duyệt)), `variant_option_values` (ADR-045 — biến thể theo loại tuỳ chọn dùng chung, 1–3 trục), `attributes`, `attribute_values`, `product_attribute_values`, `categories`, `category_product`, `collections(rules json)`, `collection_product` (danh mục, thuộc tính, bộ sưu tập có bảng `*_translations`), `slug_redirects`, `link_types`, `link_type_translations`, `product_link_groups`, `product_link_group_items`, `videos`, `product_video`, `media`, `media_folders`, `mediables` |
| Pricing | `price_lists`, `prices`, `price_history`, read model `price_variant_index`, suất giá `price_quotas`, `price_quota_usages`, `price_quota_customers` |
| Inventory | `locations`, `stock_levels`, `stock_reservations`, `stock_movements`, `inventory_reconciliations`, `inventory_reconciliation_lines`, `incoming_stock`, `stock_receipts`, `stock_receipt_lines`, `stock_counts`, `stock_count_lines`, read model `stock_grid_index` + `stock_grid_options`; chuyển kho thuộc plugin `vani.warehouse` (`plg_warehouse_*`) |
| Customer | `customers(customer_group_id, meta json)`, `customer_consents`, `customer_consent_events`, `customer_addresses`, `personal_access_tokens` (Sanctum, token phiên khách), `customer_password_reset_tokens`, `customer_email_verification_tokens`, `customer_groups`, `customer_tags`, `customer_identities`, `customer_notes` |
| Cart | `carts(meta json)`, `cart_lines` |
| Promotion | `promotions` (gồm `action_type`, `action_config`), `promotion_rules`, `vouchers`, `promotion_usages`, `promotion_customer_usages`, `campaigns`, `campaign_price_lists` |
| Ordering | `orders(source, meta json)`, `order_lines(brand_id, brand_name, meta json)`, `order_adjustments`, `order_fees`, `order_events` (gồm ghi chú nội bộ), `order_labels` |
| Payment | `payments`, `payment_transactions`, `refunds`, `refund_accounts` (một mỗi đơn, số và tên chủ tài khoản mã hoá), sổ đối soát `reconciliation_entries`, phiên `vani:payment:verify` `payment_reconciliations` |
| Fulfillment | `shipments`, `shipment_lines`, `shipment_events` |
| Returns | `return_requests`, `return_lines`, `return_events`, `return_reasons`, `return_attachments` |
| Notification | `notification_templates`, `notification_logs` (unique `idempotency_key`, index `created_at` cho tác vụ dọn nhật ký quá hạn theo lô) |
| Integration | `integration_clients`, `integration_client_keys`, `integration_webhook_subscriptions`, `integration_events` (event feed, append-only), `integration_outbox`, `integration_inbox`, `integration_mappings`, `external_references`, `integration_reconciliations` |

Bảng CMS do plugin `vani.cms` sở hữu: `plg_cms_pages`, `plg_cms_posts`, `plg_cms_categories`, `plg_cms_translations`; nội dung bán hàng (điểm nổi bật, banner) của `vani.store-contents`: `plg_store_contents_product_extras`, `plg_store_contents_banners`. Bảng của plugin khác: xem README của từng plugin; ví dụ trong loyalty spec `vanishop-plugins/Loyalty/SPEC.md`.

## 5. Index quan trọng

| Bảng | Index |
|---|---|
| `orders` | `(placed_at)`, `(source, placed_at)`, `(customer_id, placed_at)`, `(order_status, fulfillment_status)`, unique `number`, unique `public_id` |
| `stock_levels` | unique `(location_id, variant_id)`, `(variant_id)` |
| `stock_reservations` | `(status, expires_at)`, `(order_id)` |
| `integration_outbox` | `(status, next_attempt_at)`, `(aggregate_type, aggregate_id, created_at)` |
| `customers` | unique `phone_active` (generated), unique `email_normalized` |
| `variants` | unique `sku`, `(barcode)` |
| `prices` | unique `(price_list_id, variant_id, min_qty)` |

## 6. Migration

- Migration nằm trong `modules/<M>/Persistence/Database/migrations`, factory trong `modules/<M>/Persistence/Database/Factories` (chữ F hoa để khớp PSR-4 trên Linux), nạp qua ServiceProvider; plugin nằm trong `custom/{plugin,plugin-base}/<P>/Database/migrations`.
- Không sửa migration đã chạy trên production. Thay đổi phá vỡ theo **expand → migrate → contract** qua hai lần deploy.
- Bảng lớn: online schema change (`ALGORITHM=INSTANT/INPLACE`, hoặc `gh-ost`).
- Migration phải idempotent để chạy lại an toàn sau lỗi, vì MySQL không rollback được DDL.

## 7. Dữ liệu lớn

- `audit_logs` cũ hơn 24 tháng chuyển sang `audit_logs_archive` (`vani:audit:archive`); event/outbox/inbox đã xử lý dọn theo hạn (`vani:integration:prune`); `order_events` giữ nguyên. Cân nhắc `PARTITION BY RANGE` theo tháng khi vượt khoảng 50 triệu dòng (bảng partition không có FK).
- Read replica cho báo cáo (tuỳ chọn): [operations §4.1](../18-operations/operations.md#41-bảng-lớn-read-replica-và-partition-db-refactor-g3).
