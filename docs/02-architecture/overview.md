# Kiến trúc tổng thể

> Trạng thái: **Partially Implemented**: Foundation, Commerce Core, plugin và các bề mặt vận hành đã có code; xem [status](../00-overview/status.md) để biết capability và giới hạn hiện tại.

## 1. Phong cách kiến trúc

**Microkernel thương mại** trên **Laravel + Modular Monolith + DDD (pragmatic) + API-first**: microkernel (Extension, Identity, Shared) → Commerce Core → plugin hệ thống → plugin nghiệp vụ ([commerce-kernel](commerce-kernel.md), [ADR-029](../19-adr/ADR-029-commerce-microkernel.md)).

| Lựa chọn | Lý do | ADR |
|---|---|---|
| Modular Monolith | Một lần deploy, transaction cục bộ cho checkout/tồn kho, đội nhỏ–vừa | [ADR-001](../19-adr/ADR-001-modular-monolith.md) |
| DDD theo bounded context | Ranh giới rõ, ownership dữ liệu rõ, về sau có thể tách service | [ADR-002](../19-adr/ADR-002-ddd-boundaries.md) |
| Microkernel + plugin | Nghiệp vụ (kể cả mặc định COD/phí ship/VAT) nằm ngoài Core; Core ổn định | [ADR-003](../19-adr/ADR-003-plugin-architecture.md), [ADR-004](../19-adr/ADR-004-extension-points.md), [ADR-029](../19-adr/ADR-029-commerce-microkernel.md) |
| API-first | Storefront native, headless, mobile, đối tác dùng chung Application layer | [ADR-009](../19-adr/ADR-009-storefront-architecture.md), [ADR-010](../19-adr/ADR-010-api-versioning.md) |
| Tích hợp hướng sự kiện | Hệ thống ngoài không làm hỏng checkout | [ADR-005](../19-adr/ADR-005-event-driven-integration.md), [ADR-013](../19-adr/ADR-013-outbox-inbox.md) |

**Không** tách thành service chạy riêng ([ADR-033](../19-adr/ADR-033-out-of-scope.md), rule R19).

## 2. Sơ đồ ngữ cảnh (C4 level 1)

```mermaid
flowchart TB
    Customer([Khách hàng<br/>Web / Mobile / Headless])
    Staff([Nhân viên<br/>Quản trị / Ngành hàng / CSKH / Cửa hàng])
    subgraph VS[VaniShop]
      SF[Native Storefront<br/>Blade SSR]
      ADM[Admin<br/>Inertia + Vue 3]
      API[API<br/>storefront · admin · integration]
      CORE[Commerce Kernel<br/>modules/*]
      PLG[Business Plugins<br/>custom/plugin/*]
    end
    ERP[[ERP]]
    ODO[[ODO — tạm hoãn]]
    PAY[[Cổng thanh toán]]
    SHIP[[Hãng vận chuyển]]
    NOTI[[Email · Zalo]]
    Customer --> SF & API
    Staff --> ADM
    SF & ADM & API --> CORE
    PLG --> CORE
    PLG <--> PAY & SHIP & NOTI & ERP
    API <-.-> ERP & ODO
```

Hệ thống ngoài kết nối theo hai cách ([integration-platform](../11-integration/integration-platform.md)): **tự gọi Integration API** (ERP, ODO, POS), hoặc **qua connector plugin** (cổng thanh toán, hãng vận chuyển).

## 3. Sơ đồ container (C4 level 2)

```mermaid
flowchart LR
    CDN[CDN + WAF] --> WEB[Web nodes<br/>PHP-FPM]
    WEB --> DB[(MySQL 8.4)]
    WEB --> R[(Redis<br/>cache · session · lock · queue)]
    WEB --> OBJ[(Object storage)]
    WK[Queue workers<br/>Horizon] --> DB & R & S & OBJ
    WK --> EXT[[External APIs]]
    SCH[Scheduler] --> R
```

Sơ đồ thể hiện hạ tầng mục tiêu, không phải các mặc định đang chạy: ứng dụng hiện mặc định dùng database cho cache/queue và local/public disk cho file; Redis, Horizon, S3-compatible storage và CDN cần cấu hình theo môi trường. Tìm kiếm chạy bằng truy vấn SQL trên MySQL, không có máy chủ tìm kiếm riêng (Owner, 2026-11-12). Tất cả đặt tại trung tâm dữ liệu ở Việt Nam theo định hướng ([ADR-018](../19-adr/ADR-018-infrastructure-vietnam.md)). Chi tiết: [operations](../18-operations/operations.md).

## 4. Cấu trúc thư mục dự án

```
vanishop/
├── app/                    # Khung ứng dụng: Providers, middleware chung, Console
│   └── Providers/ModuleServiceProvider.php
├── modules/                # Commerce Kernel — namespace Modules\<Context>\
│   ├── Shared/  Identity/  Extension/
│   ├── Catalog/ Pricing/  Inventory/ Customer/ Cart/ Checkout/
│   ├── Ordering/ Payment/ Fulfillment/ Returns/ Promotion/
│   └── Notification/ Integration/ Storefront/
├── custom/
│   ├── plugin/             # Plugins — namespace Plugin\<Name>\ (includes vani.cms, vani.reports)
│   └── theme/              # Theme storefront của cửa hàng (một theme hoạt động)
├── resources/js/           # Entry Admin Inertia, component Vue dùng chung
├── routes/                 # Chỉ route khung; route nghiệp vụ nằm trong module/plugin
├── tests/                  # Test xuyên module (E2E, architecture)
└── docs/
```

Autoload (`composer.json`):

```json
"psr-4": {
    "App\\": "app/",
    "Modules\\": "modules/",
    "Plugin\\": ["custom/plugin-base/", "custom/plugin/"],
    "Database\\Factories\\": "database/factories/",
    "Database\\Seeders\\": "database/seeders/"
}
```

Cấu trúc bên trong module: [bounded-contexts §4](bounded-contexts.md). Cấu trúc plugin: [plugin-system](../05-plugin/plugin-system.md). Bản đồ kiểm chứng từ code (bề mặt, thứ tự nạp module, số liệu): [system-map](system-map.md); middleware, boot, lịch chạy: [request-lifecycle](request-lifecycle.md).

## 5. Tech stack

| Tầng | Lựa chọn | Trạng thái |
|---|---|---|
| Ngôn ngữ / Framework | PHP 8.4, Laravel 13 | Implemented |
| Hook | `tormjens/eventy`, bọc bởi facade `Modules\Extension\Facades\Hook` | Implemented |
| CSDL | MySQL 8.4 LTS, InnoDB, `utf8mb4` ([ADR-016](../19-adr/ADR-016-mysql.md)) | Implemented (dev: MySQL 9.7; CI: 8.4) |
| Cache / Queue / Lock | Database mặc định; Horizon có trong dependencies và dùng Redis khi được cấu hình | Partially Implemented |
| Tìm kiếm | Truy vấn SQL trong Core (`ProductSearch`); không có provider thay thế (0.5.63: gỡ extension point `SearchProvider` — dự án chỉ tìm bằng SQL) | Implemented |
| File | Local/public disk mặc định; có cấu hình S3-compatible cho production, CDN tuỳ deployment | Partially Implemented |
| Admin | Inertia v3 + Vue 3 + TypeScript 5.9 + Tailwind 4 ([ADR-017](../19-adr/ADR-017-admin-ui-inertia.md)) | Implemented; độ phủ capability xem [status](../00-overview/status.md) |
| Storefront | Blade SSR + JavaScript thuần + Tailwind 4, theme `custom/theme/vani-base` | Partially Implemented |
| API auth | Customer Bearer token/session (storefront), web session + `staff` guard (Admin), API key + HMAC (integration) | Partially Implemented |
| Test | Pest 5: unit, feature, arch, trình duyệt (`tests/Browser`, nhóm `browser`) | Implemented |
| Chất lượng | Pint, Larastan level 6; CI chặn khi lỗi | Implemented |

## 6. Luồng request tiêu biểu

```mermaid
sequenceDiagram
    participant C as Client
    participant MW as Middleware
    participant H as Controller
    participant A as Application (service)
    participant D as Domain
    participant P as Persistence
    participant O as Outbox
    C->>MW: HTTP request
    MW->>MW: correlation id, CurrentContext (actor, locale), auth
    MW->>H: request
    H->>A: dữ liệu đã validate
    A->>P: load aggregate (khoá nếu cần)
    A->>D: thực thi quy tắc nghiệp vụ
    A->>P: lưu (trong transaction)
    A-->>O: sau commit: domain event → listener ghi outbox (transaction riêng)
    A-->>H: DTO
    H-->>C: JSON / Inertia / View
```

Khe hở giữa commit nghiệp vụ và outbox, cơ chế bù: [consistency §2](consistency.md#2-domain-event).

## 7. Thuộc tính chất lượng (NFR)

| Thuộc tính | Mục tiêu |
|---|---|
| Khả dụng | 99,9%/tháng cho storefront và checkout (giai đoạn SME một node: 99,5% — [ADR-052](../19-adr/ADR-052-sme-load-targets.md)) |
| Hiệu năng | Storefront TTFB P95 < 300 ms (cache nóng); API P95 < 200 ms (không tính cổng ngoài) |
| Tải | 500 đơn/phút giờ cao điểm; 5.000 req/s qua CDN — mục tiêu khi mở rộng; giai đoạn mở bán SME đo theo [ADR-052](../19-adr/ADR-052-sme-load-targets.md) |
| Nhất quán tồn | 0 oversell do race condition ([inventory](../08-inventory/inventory.md)) |
| Mở rộng | Thêm brand = dữ liệu catalog, không cần deploy; thêm capability bằng plugin, không sửa Core |
| Quan sát | Mọi flow truy vết được bằng correlation id ([observability](../16-observability/observability.md)) |
| Bảo mật | OWASP ASVS L2; PCI-DSS SAQ-A ([security](../15-security/security.md)) |

### Đo NFR lần 1 (2026-10-09)

Đo trên máy dev (`php artisan serve`, PHP 8.4, MySQL local, dữ liệu `DemoSeeder`: 4 sản phẩm / 18 variant / 30 giá), ApacheBench, header `X-Vani-Channel: web-lumiere` (lần đo trước slice 12; từ slice 12 không cần header kênh). Chạy lại bằng:

```bash
php artisan migrate:fresh --force && php artisan vani:install --no-migrate && php artisan db:seed --class=DemoSeeder   # DemoSeeder từ 2026-12-19: 22 mẫu và 5 set, khoảng 70 đơn
php artisan serve --port=8899 &
./scripts/bench/storefront-nfr.sh          # exit 0 = đạt, exit 1 = không đạt
```

| Endpoint | P50 | **P95** | Throughput | Kết quả |
|---|---|---|---|---|
| `GET /api/storefront/v1/categories` | 49 ms | **53 ms** | ~100 req/s | ✅ < 200 ms |
| `GET /api/storefront/v1/products` | 91 ms | **120 ms** | ~52 req/s | ✅ < 200 ms |
| `GET /api/storefront/v1/products/{slug}` (PDP) | 107 ms | **147 ms** | ~45 req/s | ✅ < 200 ms |

(Mỗi endpoint 60 request, c=5. Số liệu thay đổi theo tải máy; script là nguồn chuẩn.)

Cách đọc số liệu:
- `php artisan serve` là **single-process**; throughput ~50 req/s là giới hạn của công cụ đo, **không phải** năng lực hệ thống. Mục tiêu 5.000 req/s phải đo lại trên staging khi có PHP-FPM + OPcache + CDN.
- Storefront API giới hạn **240 req/phút/IP**; vượt ngưỡng trả `429` — rate limit cố ý, không phải lỗi. Vì vậy script mặc định 60 request/endpoint và **từ chối báo PASS khi có response không phải 2xx** (nếu không sẽ đo nhầm latency của lỗi). Cần tính lại tải khi đã đặt CDN.
- Dữ liệu demo rất nhỏ; catalog thật (hàng chục nghìn SKU) cần đo lại vì listing có phân trang và facet.

→ Mục "Load test đạt NFR" của [go-live gate](../20-roadmap/roadmap.md) **chưa đóng**: hiện mới xác nhận latency, chưa xác nhận tải.

### Đo NFR lần 2 (2026-10-08) và kịch bản load test

Đo latency trên dev qua Herd (nginx + PHP-FPM, `APP_DEBUG=true`, MySQL local, 29 sản phẩm / 94 variant), **không có CDN** — mỗi request đều render ở origin, nên đây là trường hợp xấu hơn "cache nóng". `./scripts/load/smoke-pages.sh` (ab, c=10; trang 200 request, API 60 request):

| Endpoint | P50 | **P95** | Throughput | Kết quả |
|---|---|---|---|---|
| `GET /` | 61 ms | **91 ms** | ~143 req/s | ✅ < 300 ms |
| `GET /danh-muc/{slug}` | 49 ms | **61 ms** | ~192 req/s | ✅ < 300 ms |
| `GET /san-pham/{slug}` | 40 ms | **43 ms** | ~240 req/s | ✅ < 300 ms |
| `GET /api/storefront/v1/products` | 54 ms | **58 ms** | ~170 req/s | ✅ < 200 ms |
| `GET /api/storefront/v1/products/{slug}` | 40 ms | **43 ms** | ~232 req/s | ✅ < 200 ms |

Load test tải (500 đơn/phút, 5.000 req/s qua CDN) chạy trên **staging** bằng k6: `scripts/load/storefront.js` — 3 kịch bản song song: `browse` (trang HTML + `/_vani/phien`), `api` (listing/PDP), `checkout` (tạo giỏ → thêm hàng → báo giá → đặt đơn COD). Ngưỡng: P95 trang < 300 ms, API < 200 ms, checkout < 1 s, lỗi < 1%.

```bash
# staging: VANI_LOAD_TEST_IPS=<IP máy k6>  (bỏ qua rate limit storefront; bị bỏ qua ở production, vani:security:check báo lỗi)
k6 run -e BASE=https://staging.shop.vn -e ORDERS_PER_MIN=500 -e PAGE_RPS=200 -e API_RPS=50 -e DURATION=10m scripts/load/storefront.js
```

- 5.000 req/s là tải **qua CDN** — đo bằng k6 trỏ vào domain có CDN (tỷ lệ HIT là điều cần xem); `PAGE_RPS` trỏ thẳng origin để đo năng lực origin khi CDN MISS.
- Đơn COD giữ hàng thật: seed tồn đủ lớn; sau khi chạy kiểm tra **0 oversell** (tồn không âm, `stock_levels.reserved` ≤ `on_hand`, đối soát tồn kho), rồi huỷ/dọn đơn load test.
- Chưa chạy: cần môi trường staging (ADR-018) và cài k6 trên máy phát tải.
