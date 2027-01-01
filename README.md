# VaniShop

**A Modular Commerce Platform Built with Laravel**

**VaniShop là nền tảng để từng công ty sở hữu cửa hàng, khách hàng, sản phẩm và trải nghiệm riêng.** Mỗi bản cài đặt là một cửa hàng của một chủ sở hữu, có tên miền và cơ sở dữ liệu riêng. VaniShop được xây dựng trên Laravel, hướng đến các công ty bán lẻ và thời trang ([vision §2](docs/00-overview/vision.md#2-tầm-nhìn)).

Dự án sử dụng kiến trúc **Modular Monolith, Domain-Driven Design (DDD) và Commerce Microkernel**. Commerce Core cung cấp các nghiệp vụ thương mại nền tảng, trong khi những chính sách kinh doanh và tích hợp đặc thù được triển khai thông qua hệ thống plugin.

Mục tiêu là xây dựng một nền tảng commerce có khả năng mở rộng, dễ bảo trì và nâng cấp mà không phải liên tục chỉnh sửa mã nguồn Core: **Core nhỏ, extension point có chủ đích, plugin độc lập và hiệu năng được đo bằng test** ([vision §2, G10](docs/00-overview/vision.md#3-mục-tiêu-goals)).

---

## Tổng quan

- **Framework:** Laravel 13
- **Backend:** PHP 8.4+
- **Database:** MySQL 8.4+
- **Admin:** Inertia.js 3, Vue 3, TypeScript
- **UI:** Tailwind CSS 4, Reka UI
- **Storefront:** Blade SSR
- **Build tool:** Vite 8
- **Testing:** Pest 5, Larastan, Laravel Pint

## Định hướng

VaniShop hiện tập trung vào mô hình:

> **Một công ty — Một cửa hàng — Một website — Một catalog — Một giỏ hàng — Một hệ thống vận hành.**

Thương hiệu là nhãn hàng trong catalog, không phải chủ sở hữu. Một cửa hàng bán được một hoặc nhiều thương hiệu mà không cần dựng website riêng cho từng thương hiệu.

Khách hàng có thể:

- Duyệt sản phẩm theo danh mục hoặc thương hiệu.
- Tìm kiếm và lọc sản phẩm.
- Thêm sản phẩm từ nhiều thương hiệu vào cùng một giỏ hàng.
- Thanh toán trong một đơn hàng.
- Sử dụng một tài khoản khách hàng thống nhất.

VaniShop ưu tiên mô hình SME trước: giao diện quản trị đơn giản, tối ưu các thao tác vận hành hằng ngày và giữ sẵn các điểm mở rộng khi doanh nghiệp phát triển.

## Trạng thái hiện tại

Snapshot source ngày 2026-12-31: Core `0.5.248`, Extension API `1.110.0`, 17 module và 41 plugin (35 plugin ở repo `vanishop-plugins`). Extension API vẫn ở giai đoạn `dev`; API Admin v1 chưa triển khai, Integration API v1 mới có một phần endpoint. Plugin chạy cùng process PHP, không phải sandbox.

**Chưa sẵn sàng mở bán production.** Còn cần xác minh tích hợp được chọn trên sandbox/OA thật, load test staging, pentest/CSP, diễn tập khôi phục trên hạ tầng/bucket thực, điều kiện pháp lý và hosting. Tình trạng theo module/plugin, P0/P1/P2 và bằng chứng nằm trong [docs/00-overview/status.md](docs/00-overview/status.md); lịch sử API plugin ở [CHANGELOG-extension](docs/04-extension/CHANGELOG-extension.md).

## Tính năng

### 1. Catalog & Product Management

- Quản lý danh mục và thương hiệu.
- Mô hình sản phẩm: Product → 1–3 trục tuỳ chọn (màu, size…) → Variant/SKU; có sản phẩm đơn.
- Quản lý loại tuỳ chọn và thuộc tính dùng chung.
- Quản lý hình ảnh và thư viện media.
- Bộ sưu tập sản phẩm.
- Quản lý giá niêm yết, giá khuyến mãi và bảng giá thành viên.
- Bộ sưu tập thủ công hoặc tự động theo danh mục/thương hiệu.
- Quản lý trạng thái kinh doanh của sản phẩm.
- Tìm kiếm, lọc và sắp xếp sản phẩm.

### 2. Inventory Management

- Quản lý tồn kho.
- Reservation và inventory ledger.
- Available-to-sell (ATS).
- Điều chỉnh tồn kho.
- Kiểm kê và đối soát nội bộ.
- Chống overselling bằng transaction và locking.
- Hỗ trợ mở rộng quản lý nhiều kho thông qua plugin `vani.warehouse`.

### 3. Cart & Checkout

- Giỏ hàng khách vãng lai và khách đã đăng nhập.
- Gộp giỏ hàng sau khi đăng nhập.
- Quản lý số lượng và sản phẩm trong giỏ.
- Tính toán giá, khuyến mãi, VAT và phí giao hàng.
- Khuyến mãi có thể giảm phí giao hàng qua plugin `vani.promotion-rules`.
- Áp dụng voucher.
- Kiểm tra tồn kho trước khi đặt hàng.
- Hỗ trợ đặt hàng idempotent.

### 4. Order Management

- Quản lý đơn hàng tập trung.
- Theo dõi trạng thái đơn hàng.
- Xác nhận, xử lý và hủy đơn.
- Tra cứu đơn hàng cho khách hàng.
- Quản lý thanh toán và hoàn tiền.
- Quản lý vận đơn và giao hàng.
- Sửa đơn trước khi giao: phí giao, thêm hàng, đổi size/màu hoặc đổi mẫu.
- Hỗ trợ luồng đổi trả và hoàn tiền.

### 5. Payment & Fulfillment

Các capability thanh toán và giao nhận được thiết kế theo hướng plugin.

Một số plugin đã được triển khai:

| Plugin | Chức năng |
|---|---|
| `vani.cod` | Thanh toán khi nhận hàng |
| `vani.bank-transfer` | Chuyển khoản thủ công, kèm mã QR ở trang đơn |
| `vani.shipping-flat-rate` | Phí giao hàng cố định |
| `vani.shipping-international` | Phí giao ra nước ngoài theo nước và khối lượng |
| `vani.tax-vn-vat` | VAT Việt Nam |

Mức độ tích hợp thực tế phụ thuộc cấu hình và trạng thái triển khai của từng plugin. Không phải mọi luồng đều đã sẵn sàng cho production.

### 6. Customer Management

- Quản lý hồ sơ khách hàng thống nhất.
- Đăng nhập bằng email và mật khẩu.
- Quản lý địa chỉ giao hàng.
- Lịch sử mua hàng.
- Gộp hồ sơ khách hàng.
- Quản lý consent.
- Xuất và ẩn danh hóa dữ liệu khách hàng.

### 7. Promotion & Pricing

- Bảng giá cấp cửa hàng.
- Giá theo nhóm khách hàng.
- Giá khuyến mãi.
- Promotion engine.
- Voucher và điều kiện áp dụng khuyến mãi.
- Mở rộng luật khuyến mãi bằng plugin.

### 8. CMS & Storefront

- Storefront render bằng Blade SSR.
- Theme `vani-base`.
- Quản lý nội dung thông qua plugin CMS.
- Trang chủ cấu thành từ các block.
- Menu và nội dung storefront.
- Nhiều thị trường, tiền tệ và ngôn ngữ, thêm ở Admin ([ADR-061](docs/19-adr/ADR-061-cross-border-markets.md)).
- SEO metadata.
- Hỗ trợ mở rộng theme và storefront bằng extension points.

### 9. Integration Platform

VaniShop có module Integration phục vụ kết nối với hệ thống bên ngoài:

- Outbox / Inbox (ghi sau commit nghiệp vụ, đối soát bù hằng giờ).
- Event feed.
- Webhook ký HMAC.
- Retry, backoff và dead-letter.
- Replay message.
- Integration API v1.
- API key, scope và IP allowlist.
- Idempotency và xử lý message theo thứ tự.

Nền tảng đã có cơ chế tích hợp, nhưng chưa đồng nghĩa với việc đã có connector hoàn chỉnh cho mọi ERP hoặc hệ thống bên thứ ba.

### 10. Admin & Operations

- Admin xây dựng bằng Inertia.js và Vue 3.
- Phân quyền nhân viên theo role và permission.
- Audit log.
- Quản lý plugin.
- Cấu hình hệ thống.
- Quản lý sản phẩm, khách hàng, đơn hàng và tồn kho.
- Các component UI dùng chung.
- Drag & Drop engine dùng chung cho các giao diện quản trị có sắp xếp.

---

## Kiến trúc hệ thống

VaniShop sử dụng mô hình:

**Modular Monolith + Pragmatic DDD + Commerce Microkernel + Plugin-first.**

Không triển khai microservices ở giai đoạn hiện tại. Các module chạy trong cùng một ứng dụng Laravel nhưng có ranh giới nghiệp vụ, trách nhiệm và quyền sở hữu dữ liệu riêng.

### Kiến trúc bốn vòng

```text
┌───────────────────────────────────────────────┐
│             Business Plugins                  │
│                                               │
│ Payment · Shipping · Promotion · CMS          │
│ Reports · Loyalty · ERP Connectors            │
├───────────────────────────────────────────────┤
│             System Plugins                    │
│                                               │
│ COD · Bank Transfer · VAT · Flat Shipping     │
│ Vietnam Phone Policy · Localization           │
├───────────────────────────────────────────────┤
│              Commerce Core                    │
│                                               │
│ Catalog · Pricing · Inventory · Customer      │
│ Cart · Checkout · Ordering · Payment          │
│ Fulfillment · Returns · Promotion             │
│ Notification · Integration · Storefront       │
├───────────────────────────────────────────────┤
│                Microkernel                    │
│                                               │
│ Shared · Identity · Extension                 │
│                                               │
│ Plugin Lifecycle · Hook Registry · Event Bus  │
│ Settings · Permissions · Audit · Money        │
└───────────────────────────────────────────────┘
```

Sơ đồ thể hiện các loại capability, không phải danh sách plugin đã triển khai: ERP connector đang đóng băng theo roadmap Phase 9.

### Nguyên tắc kiến trúc

1. **Core-first invariants:** Các quy tắc đảm bảo tính nhất quán của thương mại được bảo vệ trong Core.
2. **Plugin-first capabilities:** Nghiệp vụ đặc thù được triển khai bằng plugin.
3. **Dependency direction:** Module và plugin chỉ phụ thuộc theo hướng được kiến trúc cho phép.
4. **No core patching:** Không chỉnh sửa Core chỉ để bổ sung một chính sách kinh doanh riêng. Plugin mới thiếu điểm mở rộng thì **đề xuất bổ sung extension point tổng quát vào Core** trước ([plugin-system §10a](docs/05-plugin/plugin-system.md#10a-thiếu-điểm-mở-rộng--đề-xuất-sửa-core)).
5. **Explicit contracts:** Các module giao tiếp thông qua contract, application service và extension point.
6. **Transactional consistency:** Những nghiệp vụ cần tính nhất quán cao như checkout, tồn kho và đặt đơn được xử lý trong transaction.
7. **API-oriented:** Storefront API và native storefront hướng tới sử dụng chung Application layer.

### Cấu trúc thư mục

```text
vanishop/
├── app/
│   └── Providers/
│
├── modules/
│   ├── Shared/
│   ├── Identity/
│   ├── Extension/
│   ├── Catalog/
│   ├── Pricing/
│   ├── Inventory/
│   ├── Customer/
│   ├── Cart/
│   ├── Checkout/
│   ├── Ordering/
│   ├── Payment/
│   ├── Fulfillment/
│   ├── Returns/
│   ├── Promotion/
│   ├── Notification/
│   ├── Integration/
│   └── Storefront/
│
├── custom/
│   ├── plugin-base/        # plugin hệ thống, đi cùng Core
│   │   ├── Cod/
│   │   ├── BankTransfer/
│   │   └── ...
│   │
│   ├── plugin/             # plugin tuỳ chọn, repo vanishop-plugins (có thể vắng mặt)
│   │
│   └── theme/
│       └── vani-base/
│
├── resources/
│   └── js/
│       └── admin/
│
├── routes/
├── database/
├── tests/
├── scripts/
├── docs/
│
├── composer.json
├── package.json
└── vite.config.js
```

Chi tiết cấu trúc module và plugin được mô tả trong thư mục `docs/`.

---

## Plugin System

Plugin là cơ chế mở rộng chính của VaniShop.

Một plugin có thể sở hữu capability, cấu hình, màn hình quản trị, route, migration, seeder và các thành phần storefront riêng.

Hệ thống hỗ trợ:

- Plugin manifest.
- Dependency resolution.
- Capability registration.
- Lifecycle management.
- Hook và extension points.
- Plugin enable / disable.
- Safe mode.
- CLI management.
- Compatibility checks.
- Plugin-specific migrations và seeders.
- Plugin bật/tắt cho toàn cửa hàng.

### Nguyên tắc phát triển plugin

- Không sửa mã nguồn Core để triển khai nghiệp vụ riêng.
- Không truy cập trực tiếp vào implementation nội bộ của module khác.
- Ưu tiên contract và extension point công khai.
- Plugin phải khai báo dependency và capability.
- Không được phá vỡ các bất biến thương mại của Core.

VaniShop hiện hướng tới plugin nội bộ được triển khai cùng codebase, chưa phải marketplace plugin bên thứ ba hoặc nền tảng cài plugin ZIP từ xa.

---

## Tech Stack

| Thành phần | Công nghệ |
|---|---|
| Backend | PHP 8.4+, Laravel 13 |
| Database | MySQL 8.4+ |
| ORM | Eloquent |
| Admin | Inertia.js 3 |
| Frontend | Vue 3 |
| Language | TypeScript 5.9 |
| CSS | Tailwind CSS 4 |
| UI Components | Reka UI |
| Build | Vite 8 |
| Animation | Motion |
| Drag & Drop | Vue Draggable / SortableJS |
| Image | Intervention Image |
| Gallery | PhotoSwipe |
| Slider | Swiper |
| Queue | Laravel Queue / Horizon |
| Monitoring | Laravel Pulse |
| Testing | Pest 5 |
| Static Analysis | Larastan |
| Code Style | Laravel Pint |

---

## Yêu cầu hệ thống

Để chạy môi trường phát triển:

- PHP 8.4 trở lên (production: 8.4.28+ — các bản trước có lỗ hổng bảo mật đã công bố).
- Composer.
- Node.js và npm.
- MySQL 8.4 trở lên.
- Các PHP extensions theo yêu cầu của Laravel 13 và những package đang sử dụng.

Các thành phần như Redis, Horizon, S3-compatible storage và CDN có thể được cấu hình bổ sung tùy môi trường triển khai.

## Cài đặt

**Cài cửa hàng để bán** ([hướng dẫn](docs/18-operations/production.md#40-ba-cách-cài-nhanh)): không cần sửa mã nguồn hay viết `.env`.

- **cPanel, hosting hoặc VPS có sẵn web server:** chạy `bash scripts/package.sh` để có file zip, tải lên và giải nén, trỏ tên miền vào thư mục `public`, mở trên trình duyệt và điền form ở `/install`.
- **VPS Ubuntu 24.04 trắng:** `sudo bash scripts/install.sh`, lo cả máy chủ.
- **Dòng lệnh:** `php artisan vani:setup`.

Các bước dưới đây dành cho máy phát triển.

### 1. Clone repository

```bash
git clone https://github.com/ptdat97/vanishop.git

cd vanishop
```

Repo này gồm Core và 6 plugin hệ thống, chạy được một mình. 35 plugin khác (báo cáo, khuyến mãi, nhiều kho…) nằm ở repo `vanishop-plugins` ([ADR-063](docs/19-adr/ADR-063-optional-plugins-separate.md)), gồm cả VAT, danh mục tỉnh/phường, số điện thoại và quy định pháp luật của Việt Nam: cửa hàng ở Việt Nam cần repo này ([ADR-064](docs/19-adr/ADR-064-market-plugins-optional.md)). Cần chúng thì clone vào `custom/plugin` trước khi cài dependencies:

```bash
git clone https://github.com/ptdat97/vanishop-plugins.git custom/plugin
```

Cách làm việc với hai repo: `custom/plugin/README.md` sau khi clone.

### 2. Cài đặt dependencies

```bash
composer install
```

```bash
npm install
```

### 3. Cấu hình môi trường

```bash
cp .env.example .env
```

Tạo database MySQL:

```sql
CREATE DATABASE vanishop
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;
```

Cập nhật thông tin database trong `.env`:

```env
APP_NAME=VaniShop
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=vanishop
DB_USERNAME=root
DB_PASSWORD=

VANI_LOCALE=vi
VANI_LOCALES=vi
VANI_CURRENCY=VND

QUEUE_CONNECTION=database
CACHE_STORE=database
```

### 4. Khởi tạo ứng dụng

```bash
php artisan key:generate

php artisan vani:install
```

### 5. Build frontend

```bash
npm run build
```

Dữ liệu demo (chỉ máy dev, tự từ chối ở production):

```bash
php artisan db:seed --class=DemoSeeder
```

Seeder dựng 45 ngày bán hàng đủ trạng thái đơn, vận đơn, đổi trả, rồi in danh sách "tính năng → trang" và tài khoản đăng nhập. Chạy lại chỉ bổ sung phần thiếu.

### 6. Chạy môi trường phát triển

```bash
composer run dev
```

Ứng dụng sẽ khởi chạy theo cấu hình development của Laravel. Lệnh này chạy `php artisan dev`, gồm web server, log, Vite và queue worker. Queue worker phụ thuộc `QUEUE_CONNECTION`:

| `QUEUE_CONNECTION` | Worker do `composer run dev` chạy |
| --- | --- |
| `database` (mặc định) | `queue:listen` đọc mọi queue (`notifications,fulfillment,default,catalog-sync,low,bulk`) |
| `redis` | `php artisan horizon` |

### Chọn `queue:work` hay Horizon

`queue:work` là worker Laravel trực tiếp: nó lấy và xử lý job từ connection được cấu hình (`database`, `redis` hoặc connection khác). Khi chạy nền trong production, cần process manager như Supervisor để tự khởi động lại worker và quản lý số tiến trình. `queue:listen` cũng chạy worker nhưng khởi động lại framework thường xuyên hơn; `composer run dev` dùng lệnh này với connection `database`.

Horizon là bộ quản lý worker dành riêng cho Redis queue. Horizon cấu hình supervisor, số worker, queue ưu tiên, retry và cung cấp dashboard/metrics; nó không phải connection queue thay thế `redis`, và không chạy với `QUEUE_CONNECTION=database`.

Theo [ADR-056](docs/19-adr/ADR-056-redis-without-fallback.md), VaniShop dùng `database` cùng worker `queue:work` trên một web node để giữ triển khai gọn; khi cần nhiều web node, dùng Redis cùng Horizon để các node chia sẻ queue và quản lý worker tập trung. Chạy production theo cấu hình tại [hướng dẫn vận hành, mục 6](docs/18-operations/production.md).

**Chạy Horizon trên máy dev** (giống production nhiều web node, [ADR-056](docs/19-adr/ADR-056-redis-without-fallback.md); không có dự phòng: Redis tắt thì app lỗi):

1. Cần Redis tại `REDIS_HOST:REDIS_PORT` và extension `phpredis`. Kiểm tra bằng `php artisan tinker --execute 'echo Redis::connection()->ping();'`.
2. Trong `.env`, đặt `QUEUE_CONNECTION=redis`. Nếu đang dùng `php artisan config:cache`, chạy lại `php artisan config:clear`.
3. Dừng các `queue:work` chạy tay (chúng chỉ đọc bảng `jobs`), rồi chạy `composer run dev`.
4. Kiểm tra bằng `php artisan horizon:status` và `php artisan horizon:supervisors`. Máy dev có ba supervisor, mỗi supervisor một worker: `supervisor-1` (`notifications,fulfillment,default`), `supervisor-background` (`catalog-sync,low`) và `supervisor-bulk` (`bulk`, timeout 620 giây). Số tiến trình production ở [production §6](docs/18-operations/production.md).
5. Dashboard ở `/{đường dẫn Admin}/system/horizon`, cần quyền `system.monitor`. Trang Admin → Hệ thống → Tác vụ vận hành đọc `QUEUE_CONNECTION`: khi lượt "Chạy ngay" chờ quá 2 phút, cảnh báo nhắc chạy `php artisan horizon`.

Worker Horizon giữ code đã nạp lúc khởi động. Sau khi sửa job, listener hoặc service mà job dùng, khởi động lại `composer run dev`. Muốn quay lại queue `database`, đặt `QUEUE_CONNECTION=database` rồi khởi động lại `composer run dev`.

> Lưu ý: `composer run setup` cũng cung cấp quy trình cài đặt tự động gồm Composer dependencies, `.env`, application key, VaniShop installer và frontend build. Có thể sử dụng quy trình này thay cho các bước cài đặt thủ công tương ứng.

---

## Kiểm thử & Code Quality

VaniShop sử dụng automated tests để bảo vệ nghiệp vụ và ranh giới kiến trúc.

Chạy toàn bộ test:

```bash
composer test
```

Chạy static analysis:

```bash
composer analyse
```

Kiểm tra type coverage:

```bash
composer types
```

Kiểm tra coding standards:

```bash
vendor/bin/pint --test
```

Build frontend:

```bash
npm run build
```

Kiểm thử Drag & Drop engine:

```bash
npm run test:dnd
```

Các nhóm kiểm thử tập trung vào:

- Unit tests.
- Feature tests.
- Commerce workflow tests.
- Inventory concurrency tests.
- Plugin contract tests.
- Architecture tests.
- Database compatibility tests.

---

## API

Storefront API hiện sử dụng version prefix:

```text
/api/storefront/v1
```

Một số nhóm endpoint:

```text
/api/storefront/v1/categories
/api/storefront/v1/brands
/api/storefront/v1/products
/api/storefront/v1/search/suggestions

/api/storefront/v1/carts
/api/storefront/v1/checkout

/api/storefront/v1/orders
/api/storefront/v1/auth
/api/storefront/v1/me
```

API được thiết kế phục vụ native storefront, JavaScript của theme và storefront headless (repo kiểm chứng hợp đồng: [ADR-054](docs/19-adr/ADR-054-headless-contract-client.md)).

**API-first:** mọi tính năng storefront có endpoint ở Storefront API v1 dùng chung use-case và validation với trang Blade ([ADR-044](docs/19-adr/ADR-044-storefront-api-first.md)); hợp đồng ở `docs/api/openapi` và `docs/api/schemas`.

---

## Tài liệu

Tài liệu kiến trúc và nghiệp vụ được quản lý trong `docs/`.

| Tài liệu | Nội dung |
|---|---|
| `docs/00-overview/vision.md` | Tầm nhìn và định hướng dự án |
| `docs/00-overview/status.md` | Trạng thái triển khai thực tế |
| `docs/02-architecture/overview.md` | Kiến trúc tổng thể |
| `docs/02-architecture/commerce-kernel.md` | Commerce Microkernel |
| `docs/05-plugin/` | Plugin System |
| `docs/06-api/` | API architecture |
| `docs/08-inventory/` | Inventory |
| `docs/11-integration/` | Integration Platform |
| `docs/14-storefront/` | Storefront |
| `docs/15-security/` | Security |
| `docs/18-operations/` | Deployment và vận hành |
| `docs/19-adr/` | Architecture Decision Records |
| `docs/20-roadmap/` | Roadmap |

Tham khảo trạng thái triển khai trước khi sử dụng một capability trong môi trường production.

---

## Phạm vi dự án

VaniShop hiện tập trung vào:

- Một cửa hàng, một chủ sở hữu, một người bán trên mỗi bản cài đặt.
- Khách hàng, sản phẩm và dữ liệu thuộc về công ty sở hữu cửa hàng, không dùng chung với bản cài đặt khác.
- Một hoặc nhiều thương hiệu trong cùng catalog.
- Một storefront và một checkout thống nhất.
- Vận hành thương mại điện tử theo mô hình SME.
- Mở rộng nghiệp vụ thông qua plugin.
- Tích hợp hệ thống bên ngoài thông qua API và connector.

VaniShop không định hướng multi-tenant (kể cả SaaS) hay multi-vendor; đây là phạm vi lâu dài, không phải tạm hoãn ([ADR-033](docs/19-adr/ADR-033-out-of-scope.md)). Dự án cũng không nhằm thay thế ERP, kế toán hay hệ thống điều phối kho chuyên biệt.

## Roadmap định hướng

- Hoàn thiện trải nghiệm Admin và Storefront.
- Mở rộng plugin thanh toán và vận chuyển.
- Hoàn thiện quy trình đổi trả, hoàn tiền và đối soát.
- Nâng cao khả năng tích hợp ERP và hệ thống bên ngoài.
- Tăng cường bảo mật, observability và production readiness.
- Hoàn thiện kiểm thử tải và quy trình triển khai production.

Chi tiết trạng thái từng hạng mục nằm trong `docs/00-overview/status.md` và `docs/20-roadmap/`.

---

## Development Principles

VaniShop được phát triển dựa trên các nguyên tắc:

1. Modular Monolith trước Microservices.
2. Domain boundaries rõ ràng.
3. Commerce Core giữ primitive và business invariants.
4. Plugin-first cho nghiệp vụ đặc thù.
5. Không fork hoặc patch Core tùy tiện.
6. API và native storefront sử dụng chung Application layer.
7. Transactional consistency cho các luồng thương mại quan trọng.
8. Automated tests là một phần của tính năng.
9. SME-first, mobile-first và Vietnam-first.
10. Tài liệu phải phản ánh trạng thái implementation thực tế.

## License

VaniShop là **phần mềm độc quyền** (proprietary), giữ mọi quyền — xem [LICENSE.md](LICENSE.md). Tóm tắt:

- Chỉ tổ chức/cá nhân được chủ sở hữu cho phép bằng văn bản mới được truy cập, cài đặt, chạy và sửa mã nguồn, trong phạm vi sử dụng nội bộ đã được duyệt.
- Không sao chép, công bố, phân phối, bán, cho thuê, cấp phép lại hay đưa mã nguồn (kể cả bản sửa đổi) lên kho công khai.
- Có quyền truy cập repository **không** có nghĩa là được cấp license.
- Thư viện bên thứ ba giữ license riêng của chúng (Laravel và phần lớn dependency là MIT); kiểm tra trong CI theo [clean-room-license](docs/01-principles/clean-room-license.md).

`composer.json` khai báo `"license": "proprietary"`; `package.json` đặt `"private": true`. Sử dụng ngoài phạm vi trên cần chủ sở hữu đồng ý bằng văn bản.

---

**VaniShop**  
*Commerce infrastructure designed for practical business operations.*
