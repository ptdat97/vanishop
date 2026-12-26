# Vòng đời request, middleware, tác vụ nền

> Trạng thái: **Partially Implemented**, mô tả code đang có. Kiểm chứng từ `bootstrap/app.php`, `bootstrap/providers.php`, `config/modules.php`, `modules/Shared/Support/ModuleServiceProvider.php`, `modules/Extension/ExtensionServiceProvider.php`, `PluginServiceProvider` và các module đang được nạp. Bản đồ thành phần: [system-map](system-map.md).

> **Một cửa hàng ([ADR-028](../19-adr/ADR-028-single-store-brand-as-catalog.md))**: từ slice 12 (2026-10-02) code không còn module Brand/Channel, brand workspace hay header `X-Vani-Channel`; brand là thực thể Catalog.

## 1. Khởi động (boot)

```text
bootstrap/providers.php
  AppServiceProvider
  ModuleServiceProvider ──► register() từng module theo config/modules.php
                             Shared … Identity → Extension ──► PluginLoader::load() (trong register)
                                                                 ├─ safe mode? → không nạp plugin nào
                                                                 └─ đọc bootstrap/cache/vanishop-plugins.php
                                                                    (plugin installed/enabled/disabled, thứ tự phụ thuộc)
                                                                    → register provider của từng plugin, lỗi → failed
                             … Catalog → … → Storefront
  boot(): module Core và plugin boot cùng vòng
    ├─ module: route, hook Core, listener, RateLimiter, schedule
    └─ plugin: contribute(), onFilter/onEvent…, adminRoutes/webhookRoutes, settings(), schedule()
```

| Điểm | Hành vi | Vì sao |
|---|---|---|
| Plugin nạp trong `register()` của Extension | Provider plugin có mặt trước vòng `boot()` | Plugin dùng được binding của mọi module, route plugin đăng ký cùng lúc với route Core |
| Danh sách plugin đọc từ file cache | Không truy vấn DB lúc boot | Cache được dựng lại mỗi khi install/enable/disable/failed |
| Plugin `installed`/`disabled` vẫn được `register()` | Route webhook/Admin cấu hình chạy được | Listener và implementation chỉ **có hiệu lực** khi plugin được bật toàn cửa hàng |
| Lỗi trong `register()`/`boot()` của plugin | Ghi log, plugin → `failed`, Core tiếp tục boot | [plugin-system §8](../05-plugin/plugin-system.md) |
| `VANI_PLUGINS_SAFE_MODE=true` | Không nạp plugin nào | Cứu hộ khi plugin làm hỏng hệ thống |

> Khác hệ tham chiếu ([reference-comparison](reference-comparison.md)): VaniShop **không** cần plugin boot "sau cùng để ghi đè" vì plugin không ghi đè gì. Plugin chỉ **đóng góp** implementation (tag) và **nghe** hook đã khai báo; thứ tự giữa listener do `priority` quyết định, không do thứ tự nạp provider.

## 2. Middleware

### 2.1 Toàn cục và ưu tiên

| Middleware | Vị trí | Tác dụng |
|---|---|---|
| `AssignCorrelationId` | Prepend toàn cục | Mỗi request có correlation id (header + log context), R22 |
| `ConfigureAdminSession` | Đầu nhóm `web` | Request vào đường dẫn Admin dùng cookie phiên riêng (ADR-020); phải chạy trước `StartSession` |
| `ResolveStaffContext`, `ResolveStorefrontContext` | Chèn **trước** `SubstituteBindings` trong danh sách ưu tiên | Đặt actor/locale vào `CurrentContext` trước route model binding; không thiết lập scope brand/channel |

### 2.2 Nhóm route theo bề mặt

| Bề mặt | Middleware | Rate limit | Stateful |
|---|---|---|---|
| Admin (`loadAdminRoutes`) | `web` → `vani.admin` (`AdminGate`: IP allowlist, noindex… + Inertia) → `auth:staff` → `vani.staff-context` | Đăng nhập Admin: giới hạn số lần sai (`StaffLoginRequest`) | Có (phiên Admin, CSRF) |
| Admin theo mục (`loadAdminSectionRoutes`) | như Admin; prefix `/{admin}/{section}` | — | Có |
| Admin của plugin (`adminRoutes`) | như Admin + `vani.plugin-active:{id}` (404 khi plugin không active); prefix `/{admin}/plugins/{slug}` | — | Có |
| Storefront API (`loadStorefrontApiRoutes`) | `api` → `vani.first-party-session` → `throttle:storefront-api` → `vani.storefront-context` (locale `X-Vani-Locale`, thị trường `X-Vani-Market`, nguồn đơn `X-Vani-Source`) → `vani.maintenance` | 240/phút/IP (máy chủ storefront có khoá tin cậy: 3.000/phút theo khoá); tạo giỏ 30, checkout 20, mã giảm giá 10, tra đơn 10, đăng nhập khách 20 | Không (Bearer token khi cần xác thực). Ngoại lệ: request cùng nguồn không có `Authorization` dùng phiên web, request ghi qua kiểm CSRF ([ADR-044](../19-adr/ADR-044-storefront-api-first.md) §4) |
| Integration API | `api` → `vani.integration-client` (HMAC, scope, IP) → `throttle:integration-api` | Theo client | Không |
| Callback thanh toán | `api` → `throttle:payment-callbacks`; `/api/payments/{gateway}/callback` | 600/phút/IP | Không |
| Webhook vận chuyển | `api` → `throttle:shipping-webhooks`; `/api/shipping/{carrier}/webhook` | 600/phút/IP | Không |
| Webhook của plugin (`webhookRoutes`) | `api`; `/api/integrations/{slug}/…` | Plugin tự đặt | Không |
| Storefront native | `web` → `vani.storefront-context:<locale>` → customer session → theme → maintenance; page cache chỉ trên route công khai được chọn | Theo route | Có (phiên khách) |

Callback và webhook chạy trong nhóm `api`, không có phiên và CSRF, nên callback/webhook không cần "loại trừ CSRF"; bù lại **bắt buộc xác minh chữ ký** ở plugin ([payment-gateway](../05-plugin/contracts/payment-gateway.md), [shipping-carrier](../05-plugin/contracts/shipping-carrier.md)).

### 2.3 Lỗi

| Request | Renderer | Định dạng |
|---|---|---|
| `api/*` hoặc `Accept: application/json` | `ApiErrorRenderer` | Lỗi chuẩn có mã (`BusinessRuleViolation` → mã nghiệp vụ) ([api](../06-api/api.md)) |
| Admin (web) | `WebBusinessRuleRenderer` | Lỗi nghiệp vụ hiển thị như lỗi form |

## 3. Luồng một request ghi (ví dụ đặt hàng qua Storefront API)

```text
POST /api/storefront/v1/checkout/{cart}/orders   (Idempotency-Key, expected_total)
  → correlation id → throttle → ngữ cảnh storefront (locale, nguồn đơn) → token giỏ
  → Controller: Form Request → Checkout::placeOrder()
      DB transaction
        ├─ khoá giỏ, tính totals (TotalsCalculator theo priority, guard cuối)
        ├─ hook validate: vani.checkout.before_validate / after_validate   (không I/O mạng)
        ├─ reserve tồn (khoá dòng tồn, R14)
        ├─ hook filter: vani.order.before_create (meta của plugin)
        ├─ OrderWriter (snapshot) · ghi lượt khuyến mãi
        └─ event OrderPlacing (trong transaction, chỉ ghi DB của plugin; lỗi → rollback)
      commit
  → sau commit: OrderPlaced → listener Core, plugin onEvent(),
                bridge tích hợp → event feed + outbox (transaction riêng; khe hở được bù bằng
                vani:integration:reconcile-orders)
  → khởi tạo thanh toán (PaymentGateway::initiate, sau commit) → trả payment.action
```

Chi tiết nghiệp vụ: [cart-checkout](../03-domains/cart-checkout.md), [consistency](consistency.md).

## 4. Tác vụ định kỳ và hàng đợi

Core đăng ký lịch trong provider của module (`withoutOverlapping()->onOneServer()`); plugin dùng `PluginServiceProvider::schedule()`, tác vụ chỉ chạy khi plugin được bật ở phạm vi toàn cửa hàng (ADR-028).

| Lệnh | Tần suất | Module |
|---|---|---|
| `vani:inventory:release-expired` | mỗi phút | Inventory |
| `vani:payment:expire`, `vani:payment:reconcile` | mỗi phút | Payment |
| `vani:integration:dispatch`, `vani:integration:process-inbox` | mỗi phút | Integration |
| `vani:integration:reconcile-orders` | mỗi giờ | Integration |
| `vani:inventory:notice-low-stock` | mỗi giờ | Inventory |
| `vani:orders:complete-delivered` | mỗi giờ | Fulfillment |
| `model:prune` | 03:30 hằng ngày | Shared (dọn mọi model đã khai `prunableModels()`: giỏ, nhật ký gửi tin, lịch sử tác vụ vận hành, Idempotency-Key, mã OTP, plugin) |
| `vani:cart:detect-abandoned` | 5 phút | Cart |

Bảng chỉ nêu lệnh chính (giờ Việt Nam; code đăng ký theo UTC). Đầy đủ: `php artisan schedule:list`, [operations §4](../18-operations/operations.md#4-scheduler).

Hàng đợi: `notifications` (gửi tin), `fulfillment` (đặt vận đơn), `catalog-sync` (đồng bộ giá niêm yết thấp nhất sang Catalog để lọc/sắp xếp theo giá), `low` (việc nền ưu tiên thấp, chạy sau cùng — vd. luật của `vani.workflow`), `bulk` (việc dài quá 80 giây: nhập file, tồn hàng loạt, tác vụ vận hành; worker riêng, giữ bằng `ModuleConventionsTest`); còn lại `default`. Driver mặc định là `database`; Redis + Horizon đã cấu hình sẵn cho nhiều web node, không có dự phòng: Redis lỗi thì gián đoạn ([ADR-056](../19-adr/ADR-056-redis-without-fallback.md), [operations](../18-operations/operations.md)). Mọi job/listener phải idempotent (R18).

> Tồn kho **không phụ thuộc** tác vụ nền để đúng: reservation hết hạn chỉ làm ATS thấp hơn thực tế cho tới khi `release-expired` chạy, không bao giờ gây oversell. Đây là điểm VaniShop giữ khác hệ tham chiếu ([reference-comparison §3](reference-comparison.md)).
