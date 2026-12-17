# Database

> Cột, kiểu, index, khoá ngoại thực tế của từng bảng: [schema.generated.md](schema.generated.md) (sinh bởi `php artisan vani:docs:schema`). Đổi migration thì sinh lại từ MySQL tạm vừa migrate, không dùng DB có dữ liệu cần giữ; kiểm bằng `--check` (CI chạy).

> Trạng thái: **Partially Implemented**. Migrations nằm trong 18 module Core và trong plugin sở hữu dữ liệu; không còn module/bảng tenant Brand hay Channel. Brand là thuộc tính Catalog (`products.brand_id`) và snapshot trên dòng đơn (`order_lines.brand_id`), không phải phạm vi dữ liệu ([ADR-028](../19-adr/ADR-028-single-store-brand-as-catalog.md)). Quyết định DB: [ADR-016](../19-adr/ADR-016-mysql.md); tình trạng capability: [status](../00-overview/status.md).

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
| Append-only | `stock_movements`, `order_events`, `payment_transactions`, `audit_logs`, `price_history`, `customer_consent_events`, `shipment_events`, `return_events`, `integration_events` |

## 2. Invariant: DB enforce hay App enforce

| Invariant | DB | App |
|---|---|---|
| SKU duy nhất | `UNIQUE(variants.sku)` | |
| Một dòng tồn / (location, variant) | `UNIQUE(stock_levels.location_id, variant_id)` | |
| `reserved ≥ 0`, `safety_stock ≥ 0` | `CHECK` | |
| Không reserve vượt available | | Khoá dòng + domain `StockLevel::reserve` |
| Số đơn duy nhất | `UNIQUE(orders.number)` | Sinh từ `number_sequences` |
| Trạng thái đơn chuyển hợp lệ | | `OrderStateMachine` (+ `lock_version`) |
| Order line bất biến | | Không có API sửa; review |
| Σ shipment qty ≤ order qty | | Khoá `order_lines` khi tạo shipment |
| Σ refund ≤ số đã thu | | Khoá `payments` khi tạo refund |
| IPN cùng trạng thái không xử lý hai lần | `UNIQUE(payment_transactions.gateway_code, gateway_transaction_id, type, status)` | Trạng thái mới của cùng giao dịch được ghi riêng; sai số tiền không tiêu thụ khóa dedupe |
| Idempotency request | `UNIQUE(idempotency_keys.scope, key)` | So `request_hash` |
| Inbox không trùng | `UNIQUE(integration_inbox.system, external_event_id)` | |
| Voucher không vượt lượt | `CHECK(used_count >= 0)` | `UPDATE … WHERE used_count < usage_limit` |
| Số lượng dòng giỏ/đơn > 0 | `CHECK(quantity > 0)` | |
| Tiền đơn không âm | `CHECK(total_amount >= 0)` | Guard totals pipeline |
| Tổng thuế/giảm giá khớp các dòng | | Domain totals + test |
| Ledger không sửa | (khuyến nghị) DB user ứng dụng không có quyền `UPDATE/DELETE` trên bảng ledger | Không có API |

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
| Shared (cửa hàng, gộp từ Tenancy — ADR-055) | `legal_entities` (một bản ghi: pháp nhân vận hành), `settings(key, value json, is_encrypted)` (một cấp; theme tokens là một setting) |
| Identity | `staff_users`, `roles`, `role_permissions(role_id, permission)`: mã permission do module/plugin khai báo trong `PermissionRegistry` (không có bảng `permissions`), `'*'` = mọi quyền; `staff_role_assignments(staff_user_id, role_id)`, `staff_invite_tokens`, `staff_password_reset_tokens`, `audit_logs`, `audit_logs_archive` |
| Extension | `plugins(id VARCHAR PK = plugin id, version, status, installed_at, last_error)` (bật/tắt toàn cửa hàng), `plugin_seeders` |
| Catalog | `brands`, `products(brand_id NULL, meta json)`, `product_translations`, `option_types`, `option_values(filter_token)` (+ bản dịch), `product_options`, `product_option_values(product_option_id)`, `variants(option_key, meta json)`, read model `product_listing` + `product_facet_values` ([db-refactor §4.3](../20-roadmap/db-refactor.md#43-read-model-cho-listing-và-facet-owner-đã-duyệt)), `variant_option_values` (ADR-045 — biến thể theo loại tuỳ chọn dùng chung, 1–3 trục), `attributes`, `attribute_values`, `product_attribute_values`, `categories`, `category_product`, `collections(rules json)`, `collection_product` (danh mục, thuộc tính, bộ sưu tập có bảng `*_translations`), `slug_redirects`, `link_types`, `link_type_translations`, `product_link_groups`, `product_link_group_items`, `videos`, `product_video`, `media`, `media_folders`, `mediables` |
| Pricing | `price_lists`, `prices`, `price_history`, read model `price_variant_index`, suất giá `price_quotas`, `price_quota_usages`, `price_quota_customers` |
| Inventory | `locations`, `stock_levels`, `stock_reservations`, `stock_movements`, `inventory_reconciliations`, `inventory_reconciliation_lines`, `incoming_stock`, `stock_receipts`, `stock_receipt_lines`, `stock_counts`, `stock_count_lines`, read model `stock_grid_index` + `stock_grid_options`; chuyển kho thuộc plugin `vani.warehouse` (`plg_warehouse_*`) |
| Customer | `customers(customer_group_id, meta json)`, `customer_consents`, `customer_consent_events`, `customer_addresses`, `customer_otps`, `personal_access_tokens` (Sanctum, token phiên khách), `customer_password_reset_tokens`, `customer_email_verification_tokens`, `customer_groups`, `customer_tags`, `customer_identities`, `customer_notes` |
| Cart | `carts(meta json)`, `cart_lines` |
| Promotion | `promotions` (gồm `action_type`, `action_config`), `promotion_rules`, `vouchers`, `promotion_usages`, `promotion_customer_usages`, `campaigns`, `campaign_price_lists` |
| Ordering | `orders(source, meta json)`, `order_lines(brand_id, brand_name, meta json)`, `order_adjustments`, `order_fees`, `order_events` (gồm ghi chú nội bộ), `order_labels` |
| Payment | `payments`, `payment_transactions`, `refunds`, sổ đối soát `reconciliation_entries`, phiên `vani:payment:verify` `payment_reconciliations` + `payment_reconciliation_lines` |
| Fulfillment | `shipments`, `shipment_lines`, `shipment_events` |
| Returns | `return_requests`, `return_lines`, `return_events`, `return_reasons`, `return_attachments` |
| Notification | `notification_templates`, `notification_logs` (unique `idempotency_key`, index `created_at` cho tác vụ dọn nhật ký quá hạn theo lô) |
| Integration | `integration_clients`, `integration_client_keys`, `integration_webhook_subscriptions`, `integration_events` (event feed, append-only), `integration_outbox`, `integration_inbox`, `integration_mappings`, `external_references`, `integration_reconciliations` |

Bảng CMS do plugin `vani.cms` sở hữu: `plg_cms_pages`, `plg_cms_posts`, `plg_cms_categories`; nội dung bán hàng (điểm nổi bật, banner) của `vani.store-contents`: `plg_store_contents_product_extras`, `plg_store_contents_banners`. Bảng của plugin khác: xem README của từng plugin; ví dụ trong [loyalty spec](../05-plugin/specs/loyalty.md).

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

- Migration nằm trong `modules/<M>/Persistence/Database/migrations`, factory trong `modules/<M>/Persistence/Database/Factories` (chữ F hoa để khớp PSR-4 trên Linux), nạp qua ServiceProvider; plugin nằm trong `custom/plugin/<P>/Database/migrations`.
- Không sửa migration đã chạy trên production. Thay đổi phá vỡ theo **expand → migrate → contract** qua hai lần deploy.
- Bảng lớn: online schema change (`ALGORITHM=INSTANT/INPLACE`, hoặc `gh-ost`).
- Migration phải idempotent để chạy lại an toàn sau lỗi, vì MySQL không rollback được DDL.

## 7. Dữ liệu lớn

- `audit_logs` cũ hơn 24 tháng chuyển sang `audit_logs_archive` (`vani:audit:archive`); event/outbox/inbox đã xử lý dọn theo hạn (`vani:integration:prune`); `order_events` giữ nguyên. Cân nhắc `PARTITION BY RANGE` theo tháng khi vượt khoảng 50 triệu dòng (bảng partition không có FK).
- Read replica cho báo cáo (tuỳ chọn): [operations §4.1](../18-operations/operations.md#41-bảng-lớn-read-replica-và-partition-db-refactor-g3).
