# Vận hành production

> Trạng thái: **Implemented** cho những gì có trong mã nguồn hiện tại (Core 0.3.28). Kiến trúc mục tiêu (nhiều web node, CDN…) và chính sách RPO/RTO: [operations](operations.md). Giám sát: [observability](../16-observability/observability.md).
>
> Dự án chạy trên **máy chủ thường / VPS** (Nginx + PHP-FPM, supervisor, cron — [ADR-018](../19-adr/ADR-018-infrastructure-vietnam.md)), không dùng container hay Laravel Octane cho production. Staging và dev có thể chạy bằng Docker với cùng cấu hình một node (§13).
>
> Tài liệu này dành cho người cài đặt, deploy và trực vận hành website. Mỗi lệnh ở đây đều có trong mã nguồn; mục nào chưa làm được ghi rõ ở §12.

## 1. Thành phần cần chạy

| Thành phần | Bắt buộc | Ghi chú |
|---|---|---|
| Nginx + PHP-FPM **8.4.28+** | ✅ | Bản 8.4 cũ hơn có lỗ hổng đã công bố (`roave/security-advisories` chặn khi `composer update`; `composer.json` đặt `config.platform.php = 8.4.28`). Ext: `pdo_mysql`, `redis` (phpredis), `mbstring`, `intl`, `bcmath`, `zip`, `exif`, và `imagick` **hoặc** `gd` có WebP |
| MySQL 8.4 | ✅ | Managed tại VN nếu có ([ADR-018](../19-adr/ADR-018-infrastructure-vietnam.md)); `utf8mb4` |
| Queue worker | ✅ | Một web node (`VANI_WEB_NODES=1`, [ADR-052](../19-adr/ADR-052-sme-load-targets.md)): `php artisan queue:work` với queue `database`. Nhiều node: Horizon (`php artisan horizon`). Cả hai dưới supervisor — §6 |
| Redis | Nhiều web node | Cache, session, queue (Horizon), lock của scheduler (`onOneServer`) dùng chung giữa node. Một node không bắt buộc; có Redis thì nên dùng cho `PULSE_INGEST_DRIVER` |
| Scheduler | ✅ | Cron mỗi phút `php artisan schedule:run` — §6 |
| Object storage S3-compatible | Khuyến nghị | Ảnh catalog (`VANI_MEDIA_DISK=s3`) + bucket backup riêng |
| Node.js | Chỉ lúc build | `npm ci && npm run build` trên CI, không cần trên server |

### Bố trí Redis

| Dùng cho | `maxmemory-policy` | Vì sao |
|---|---|---|
| Queue (Horizon), session, khoá (`onOneServer`, `Cache::lock`) | **`noeviction`** | Chính sách xoá khi đầy bộ nhớ sẽ âm thầm xoá job (đơn không được xử lý tiếp) và phiên đăng nhập. `vani:security:check` báo **lỗi** nếu Redis của queue/session không phải `noeviction` hoặc không kết nối được |
| Cache (`CACHE_STORE=redis`, kết nối `cache`, `REDIS_CACHE_DB`) | `allkeys-lru` | Cache được phép bị xoá; đặt ở instance riêng (`REDIS_CACHE_HOST`) khi có thể. Cùng một instance thì giữ `noeviction` và đặt `maxmemory` đủ lớn — cache hết chỗ sẽ báo lỗi ghi thay vì xoá job |

Khoá của scheduler và `Cache::lock` đi theo store cache: cache trên Redis dùng chung thì khoá mới có hiệu lực giữa các server. CI chạy cả bộ test thêm một lượt với cache + session trên Redis.

**Redis lỗi thì chạy dự phòng** ([ADR-053](../19-adr/ADR-053-redis-with-fallback.md), từ 0.5.138):

- **Cache (`CACHE_STORE=redis`)**: tự chuyển sang store `CACHE_REDIS_FALLBACK` (mặc định `database`). Trang vẫn bán được, chỉ chậm hơn.
  - Mỗi node có một cầu dao: file `storage/framework/cache/redis-down-<kết nối>`.
  - Sau `CACHE_REDIS_RETRY_AFTER` giây (mặc định 30), node thử Redis lại. Redis trả lời thì node quay về Redis và xoá DB cache trên Redis, vì dữ liệu ở đó đã cũ.
  - Muốn xoá được, `REDIS_CACHE_DB` phải khác DB của queue/phiên. Nếu trùng, `vani:security:check` cảnh báo.
- **Phiên (`SESSION_DRIVER=redis`)**: cũng chuyển sang store dự phòng. Khách đăng nhập trong lúc Redis lỗi phải đăng nhập lại khi Redis hồi phục.
- **Queue (`QUEUE_CONNECTION=failover`)**: job vào Redis (Horizon). Redis lỗi lúc đẩy job thì job vào bảng `jobs`, và `vani:queue:fallback-work` (scheduler, mỗi phút) xử lý.
  - Lệnh này cũng xử lý job trên Redis khi Horizon không chạy.
  - Đây chỉ là lưới an toàn. `vani:production:check --runtime` vẫn yêu cầu Horizon.
- **Timeout**: `REDIS_TIMEOUT` (mặc định 1 giây) và `REDIS_READ_TIMEOUT` (mặc định 5 giây). Redis treo thì báo lỗi nhanh, không treo request 60 giây.

## 2. Biến môi trường production

Bắt đầu từ `.env.example`, đổi/thêm các giá trị sau. **Sau khi `config:cache`, `env()` ngoài thư mục `config/` trả null** — mọi cấu hình phải đi qua file config.

| Biến | Giá trị production | Vì sao |
|---|---|---|
| `APP_ENV` / `APP_DEBUG` | `production` / `false` | Debug bật = lộ stack trace, biến môi trường |
| `APP_KEY` | `php artisan key:generate --show` một lần, lưu trong kho bí mật | Đổi key = mất session, dữ liệu mã hoá (secret plugin trong Cấu hình) không giải mã được |
| `APP_URL` | `https://ten-mien` | URL ảnh, email, sitemap, callback cổng thanh toán. Ngoài `local`, **mọi** URL tuyệt đối sinh theo giá trị này, không theo header `Host` ([security §5.2](../15-security/security.md)) — đặt đúng domain công khai |
| `LOG_LEVEL` | `info` (hoặc `warning`) | |
| `LOG_STACK` | `json` | Mỗi dòng log một JSON có `extra.correlation_id` — đẩy vào hệ thu log, lọc theo một luồng đặt hàng |
| `DB_*` | User riêng, chỉ quyền trên DB của app | MySQL cùng máy với web: đặt `DB_SOCKET` (unix socket) thay `127.0.0.1`. Mỗi request mở một kết nối TCP mới; ở vài trăm request/giây, cổng đã đóng nằm ở TIME_WAIT làm hết cổng tạm (`Can't assign requested address`) — gặp khi đo local 2026-12-03. MySQL ở máy khác: nới `net.ipv4.ip_local_port_range`, bật `net.ipv4.tcp_tw_reuse` Truy vấn ghép tham số ở client (`PDO::ATTR_EMULATE_PREPARES`, `config/database.php`): một vòng mạng mỗi truy vấn — DB ở máy khác càng lợi |
| `VANI_WEB_NODES` | `1` (mặc định) hoặc số node | [ADR-052](../19-adr/ADR-052-sme-load-targets.md). `vani:security:check` và `vani:production:check` kiểm queue/cache/session theo số này |
| `CACHE_STORE` / `SESSION_DRIVER` / `QUEUE_CONNECTION` | Một node: `database` / `database` / `database` (`file` cũng được cho cache/session). Nhiều node: `redis` / `redis` (hoặc `database`) / `failover` | Một node: `sync` (job chạy trong request) và `array` (không giữ gì giữa request) bị cảnh báo. Nhiều node cần store dùng chung; `failover` = Redis (Horizon), Redis lỗi thì vào `database` ([ADR-053](../19-adr/ADR-053-redis-with-fallback.md)) |
| `PULSE_INGEST_DRIVER` | `redis` | Mặc định `storage` ghi Pulse thẳng vào MySQL ở **mỗi request** (cả lượt trúng cache trang): các request chờ khoá dòng `pulse_aggregates` của nhau — thử tải trang chủ trúng cache 97 req/s so với ~650 req/s khi ingest qua Redis (0.5.124). Scheduler chạy `vani:pulse:digest` mỗi phút để đưa số liệu vào DB, không cần thêm tiến trình `pulse:work`; dashboard Pulse chậm tối đa ~1 phút. `vani:production:check` cảnh báo khi chưa đặt |
| `SESSION_SECURE_COOKIE` | `true` | Cookie chỉ gửi qua HTTPS |
| `VANI_TRUSTED_PROXIES` | IP/CIDR của load balancer/CDN, hoặc `*` nếu app chỉ nhận traffic qua LB | Thiếu → IP khách là IP của LB (allowlist Admin, giới hạn OTP sai) và app không biết request là HTTPS |
| Đường dẫn Admin (không còn ở `.env`) | Chuỗi khó đoán, vd. `quan-tri-8f3k`: super admin đổi ở Admin → Đường dẫn Admin hoặc `php artisan vani:admin-path quan-tri-8f3k` | [ADR-020](../19-adr/ADR-020-admin-path-no-2fa.md) |
| `VANI_ADMIN_IP_ALLOWLIST` | IP văn phòng/VPN, phân tách dấu phẩy | Trống = mọi IP vào được trang đăng nhập Admin |
| `VANI_HEALTH_TOKEN` | Chuỗi ngẫu nhiên | `GET /health` chỉ trả chi tiết khi header `X-Health-Token` khớp |
| `VANI_MEDIA_DISK` + `AWS_*`, `AWS_ENDPOINT` | `s3` + endpoint nhà cung cấp VN | Web node stateless |
| `VANI_BACKUP_DISKS` / `VANI_BACKUP_S3_BUCKET` | `s3_backup` / bucket riêng, khác vùng | Backup không nằm cùng máy với DB |
| `BACKUP_ARCHIVE_PASSWORD` | Chuỗi mạnh | File backup chứa dữ liệu khách |
| `MAIL_*` | SMTP/dịch vụ email thật — hoặc để chủ shop tự đặt SMTP ở Admin → Cài đặt → Email gửi đi (ưu tiên hơn `.env`, có nút gửi thử) | Email đơn hàng, cảnh báo backup, cảnh báo vận hành |
| `VANI_ALERT_EMAILS` | Email người trực, phân tách dấu phẩy | Nhận cảnh báo tự động (`vani:alerts:check`); trống = chỉ ghi log và hiện trên Tổng quan Admin |
| Khóa máy chủ storefront (Admin → Cài đặt → Giao diện) | Khóa ngẫu nhiên 64 ký tự hex | Dùng cho lượt đọc công khai từ máy chủ Next.js. Chỉ toàn quyền cài đặt thêm hoặc thu hồi. VaniShop lưu hash và thời điểm dùng gần nhất. |
| URL storefront ngoài (Admin → Cài đặt → Giao diện) | Origin công khai dùng HTTPS nếu có storefront ngoài | Khi chọn Headless, dùng cho link trong API, email và chuyển hướng sau thanh toán |
| Chế độ storefront (Admin → Cài đặt → Giao diện) | Blade (mặc định) hoặc Storefront ngoài (Headless) | Headless cần URL storefront ngoài. Các trang Blade trả 404. Admin, API và callback vẫn hoạt động |
| `VANI_LOAD_TEST_IPS` | **Để trống** | Chỉ đặt trên staging khi load test (IP máy k6 bỏ qua rate limit); `vani:security:check` báo lỗi nếu còn ở production |
| VNPay (Admin → Plugin → `vani.vnpay`) | Tắt sandbox khi đã có hợp đồng; nhập TMN Code và Hash Secret thật | Secret Admin được mã hoá bằng `APP_KEY` |
| `VANI_PLUGINS_SAFE_MODE` | `false` | Chỉ bật khi xử lý sự cố — §10 |
| Múi giờ cửa hàng (Admin → Cài đặt → Cửa hàng) | Để trống (`Asia/Ho_Chi_Minh`) | Có hiệu lực ngay (kể cả queue worker): giờ hiển thị/nhập trong Admin, email, số đơn theo tháng, kỳ báo cáo, giờ chạy lịch hằng đêm. Dữ liệu đã lưu (UTC) không đổi |
| `APP_SCHEDULE_TIMEZONE` | Không đặt (theo múi giờ cửa hàng) | Lịch hằng đêm (backup 02:00, đối soát 03:30/04:00); đặt thì cố định, không theo Admin |

Không đặt `VANI_OTP_LOG_SENDER=true` ở production (ghi OTP ra log).

**Storefront ngoài.** Đặt danh sách origin HTTPS trong `VANI_STOREFRONT_ALLOWED_ORIGINS` trước khi bật Headless. Origin HTTPS đã cấu hình bằng `VANI_STOREFRONT_URL` cũng được duyệt cho luồng nâng cấp. Admin lưu giá trị ưu tiên cho mode/URL, nhưng Laravel chỉ sinh link ra origin đã duyệt trên production. Toàn quyền `settings.manage` có thể đổi mode, origin và quản lý khóa.

- **Xoay khóa.** Trong Admin, bấm **Tạo khóa**, sao chép rồi bấm **Lưu**. Có thể nhập khóa tạo bằng `openssl rand -hex 32`. Cấp cùng giá trị qua secret manager thành `VANISHOP_STOREFRONT_KEY`, deploy Next.js và xác nhận thời điểm dùng gần nhất. Thu hồi khóa cũ trong Admin. Có thể dùng tối đa tám khóa đồng thời. Việc thu hồi khóa cuối giữ danh sách rỗng, kể cả khi môi trường còn cấu hình cũ.
- **Nâng cấp.** Migration băm khóa trước đây lưu ở Admin. Next.js có thể tiếp tục gửi cùng giá trị trong lúc nâng cấp. Bỏ `VANI_STOREFRONT_KEYS` khi đã đưa các khóa cần giữ vào Admin. Nếu quay về phiên bản trước hỗ trợ hash, cấp lại khóa trong Admin bằng bí mật phía Next.js. Khóa từng xuất hiện trong chat hoặc log cần được thay mới.
- **Phạm vi tin cậy.** Hạn mức khóa chỉ áp dụng cho route GET/HEAD công khai của Core. Muốn dùng cho route đọc công khai khác, khai báo từng tên route trong `VANI_STOREFRONT_TRUSTED_READ_ROUTES`. Dùng IP/CIDR cụ thể cho `VANI_TRUSTED_PROXIES` và giới hạn đường vào origin. Nếu tin định danh lượt xem do BFF gửi, khai báo thêm proxy dành riêng cho BFF trong `VANI_STOREFRONT_VIEWER_PROXIES`. Ingress của Next.js phải ghi đè header IP riêng trước khi bật `VANISHOP_TRUSTED_CLIENT_IP_HEADER`.
- **Giám sát.** Kiểm tra `vani.storefront.server_key` trong Pulse theo nhóm `matched`, `invalid`, `missing`. Các nhóm chỉ thống kê luồng đọc đủ điều kiện. Dùng HTTPS giữa Next.js và VaniShop. Che `X-Vani-Storefront-Key` trong reverse proxy, APM và log request; đối chiếu bằng ID và thời điểm dùng trong Admin.


**Nâng cấp cấu hình plugin:** các biến môi trường cấu hình plugin cũ không còn được đọc. Sau khi deploy bản này, nhập lại giá trị đang dùng trong Admin → Plugins trước khi bật/tiếp tục dùng plugin tương ứng. Giữ nguyên `APP_KEY` để giải mã các secret đã lưu.

### Cache và SEO của storefront headless

- Đặt `VANI_STOREFRONT_REVALIDATE_URL=https://<storefront>/api/internal/revalidate` và bí mật ngẫu nhiên riêng cho `VANI_STOREFRONT_REVALIDATE_SECRET`. Trên Next.js đặt cùng giá trị cho `VANISHOP_REVALIDATE_SECRET`. Dùng queue worker đang chạy, scheduler và HTTPS ở production.
- Webhook dùng HMAC SHA-256 trên `timestamp.body`, với timestamp Unix giây. Next.js chỉ nhận chữ ký trong cửa sổ 5 phút. Job thử lại khi gửi lỗi; theo dõi queue thất bại. Cache theo TTL vẫn hoạt động khi chưa cấu hình webhook. Next.js nhiều instance cần chia sẻ cache hoặc đồng bộ tag giữa các instance.
- Khi nghiệm thu, đọc một trang sản phẩm trên Next để làm ấm cache, cập nhật mô tả thử nghiệm ở Admin, chờ queue xử lý rồi tải lại trang. Kiểm tra cả thay đổi menu hoặc trang chủ, và xác nhận `/robots.txt`, `/sitemap.xml` dùng origin production. Next hiện công bố sitemap của ngôn ngữ mặc định.
- Nếu Next vẫn trả nội dung cũ, kiểm tra Storefront API trước. Trên staging, chạy `php artisan vani:page-cache:invalidate` để xử lý lô đang chờ và `php artisan queue:failed` để xem lỗi gửi webhook. HTTP `204` xác nhận Next đã nhận và áp dụng tag trên máy chủ. Tải lại trang để kiểm tra bản mới vì webhook chạy ngoài phiên trình duyệt.

### Thông số thị trường và vận hành (0.3.41)

Core không ghi cứng các giá trị dưới đây — tất cả nằm trong `config/vanishop.php` (đổi bằng biến môi trường nếu có, không thì sửa file rồi `php artisan optimize`):

| Nhóm | Khoá | Mặc định |
|---|---|---|
| Thị trường | `locale.default` (`VANI_LOCALE`), `locale.supported` (`VANI_LOCALES`, phân tách dấu phẩy), `locale.labels` | `vi`; chỉ `vi` (Owner 2026-11-05 — thêm `en` khi bán tiếng Anh; test chạy `vi,en`) |
| | `locale.phone_policy` (`VANI_PHONE_POLICY`) | `vn` (plugin `vani.phone-vn`; tắt → chỉ nhận `+…`) |
| | `locale.timezone` (Admin → Cài đặt → Cửa hàng đặt thì thay), `locale.formats.*` | `Asia/Ho_Chi_Minh`; `d/m/Y`, `d/m/Y H:i`… |
| | `locale.money.*` (dấu phân cách, ký hiệu), `currency` (`VANI_CURRENCY`) | `1.250.000 ₫`; `VND` |
| | `tax.calculator` | `vn_vat_inclusive` |
| Rate limit (request/phút/IP) | `rate_limits.storefront_api` (`VANI_RATE_STOREFRONT_API`), `storefront_trusted` (`VANI_RATE_STOREFRONT_TRUSTED`, theo khoá storefront — không theo IP), `cart_create`, `checkout`, `order_track`, `customer_auth`, `payment_callbacks`, `shipping_webhooks`, `integration_anonymous` | 240, 3000, 30, 20, 10, 20, 600, 600, 60 |
| Bảo mật | `admin.login_max_attempts` (`VANI_ADMIN_LOGIN_MAX_ATTEMPTS`), `customer.otp.ttl`/`max_attempts` (`VANI_OTP_TTL`, `VANI_OTP_MAX_ATTEMPTS`), `integration.signature_tolerance` | 5; 300 giây/5 lần; 300 giây |
| Plugin | `plugins.breaker.threshold`/`cooldown` (`VANI_PLUGIN_BREAKER_*`) | 5 lỗi/phút → bỏ qua 300 giây |
| Ảnh, thanh toán | `media.max_upload_kb` (`VANI_MEDIA_MAX_UPLOAD_KB`), `media.max_video_kb` (`VANI_MEDIA_MAX_VIDEO_KB`, video MP4/WebM), `media.max_files_per_upload`, `payment.reconcile_after_minutes` | 10240 KB, 102400 KB, 20 tệp; 5 phút |

**Cấu hình nghiệp vụ Core chủ shop tự đổi ở Admin → Cài đặt** (chỉ ở Admin; từ 0.5.240 không còn biến môi trường. Để trống = mặc định):

| Nhóm trong Admin | Mục | Mặc định |
|---|---|---|
| Bán hàng & thuế | Số lượng tối đa mỗi sản phẩm trong giỏ, số sản phẩm khác nhau tối đa, giỏ bị bỏ quên sau, giữ giỏ không hoạt động | 20; 50; 60 phút; 30 ngày |
| | Mức giảm tối đa %, thu tiền online đã giữ | 50% (NĐ 81/2018); khi vận đơn rời kho |
| | Cách chọn giá bán, cách tính thuế | `price_list_priority`; `vn_vat_inclusive` |
| Kho & giao hàng | Tự tạo vận đơn, đẩy vận đơn lên hãng, hãng mặc định, khối lượng mặc định mỗi sản phẩm — SKU chưa nhập khối lượng dùng giá trị này khi tính phí giao và làm file gửi hãng | bật; khi bấm; `manual`; 300 g |
| | Ngưỡng sắp hết hàng, cách tính tồn bán được, cách chọn kho xuất | 3; `standard`; `reserved_locations` |
| Đơn hàng & đổi trả | Tiền tố mã đơn, số ngày đổi trả, cho bấm "Đã nhận hàng" sau, giữ ảnh đổi trả, cảnh báo đơn tồn đọng sau, chính sách đổi trả | `VN`; 7; 5 ngày; 90 ngày; 24 giờ; `days_window` |
| Plugin → Phí giao cố định | Phí giao | 30.000 ₫ |
| Email gửi đi | SMTP, người gửi (`MAIL_*`) | theo `.env` |

Giới hạn cấu trúc (độ sâu danh mục, độ dài SKU, số khối trang chủ…) vẫn là hằng trong code — đổi chúng là đổi thiết kế, không phải vận hành.

## 3. Bố cục thư mục trên server

Deploy theo thư mục release + symlink (Deployer/Envoyer/script tương đương) để không downtime:

```text
/var/www/vanishop/
├── current -> releases/20261008-1030      # Nginx trỏ vào current/public
├── releases/20261008-1030/                # mã nguồn + vendor + public/build của bản này
└── shared/
    ├── .env                               # symlink vào mỗi release
    ├── storage/                           # symlink: release/storage → shared/storage
    └── public-cache/                      # symlink: release/public/cache → shared/public-cache
```

- `storage/` dùng chung giữa các release: log, file tạm, ảnh khi `VANI_MEDIA_DISK=public`, backup local.
- `public/cache` (ảnh thu nhỏ) nên dùng chung; nếu để riêng từng release thì mỗi lần deploy cache trống và ảnh được resize lại dần (chạy `vani:media:cache --warm` để tạo trước).
- `bootstrap/cache/` **không** dùng chung: mỗi release tự sinh bằng `php artisan optimize` (§5).

## 4. Cài đặt lần đầu

```bash
composer install --no-dev --optimize-autoloader
php artisan key:generate                # chỉ lần đầu, rồi cất APP_KEY vào kho bí mật
php artisan vani:install                # migrate + cài/bật plugin hệ thống (COD, chuyển khoản, phí giao, thuế, tỉnh thành) + VANI_INSTALL_PLUGINS
php artisan vani:staff:create-owner     # tài khoản Owner đầu tiên
php artisan storage:link                # chỉ khi VANI_MEDIA_DISK=public
php artisan optimize                    # config/route/view/event cache + cache trạng thái plugin
php artisan vani:plugin:doctor          # phải sạch lỗi (mã thoát 0)
```

Plugin cửa hàng chọn sẵn lúc dựng hệ thống đặt ở `VANI_INSTALL_PLUGINS` (id phân tách dấu phẩy; danh sách mở bán SME ở [go-live-sme §2](../20-roadmap/go-live-sme.md#2-ma-trận-plugin-lúc-mở-bán), có sẵn trong `.env.example`); plugin đã có bản ghi (kể cả đang tắt) giữ nguyên khi chạy lại. Bật thêm về sau bằng `vani:plugin:install <id>` rồi `vani:plugin:enable <id>`, cấu hình ở Admin → Cài đặt.

**Không chạy ở production:** `migrate:fresh`, `migrate:refresh`, `db:seed` (kể cả `DemoSeeder` — tự từ chối khi `APP_ENV=production`).

## 5. Quy trình mỗi lần deploy

Thứ tự quan trọng. CI đã chạy test, pint, phpstan và build asset ([testing §8](../17-testing/testing.md)).

```bash
# Trong thư mục release mới (chưa trỏ current vào)
composer install --no-dev --optimize-autoloader --no-interaction
# public/build lấy từ artifact CI (npm ci && npm run build)
ln -sfn ../../shared/.env .env
rm -rf storage && ln -s ../../shared/storage storage
rm -rf public/cache && ln -s ../../../shared/public-cache public/cache

php artisan vani:install                # migrate (Core: chỉ expand/contract, §8) + cài plugin hệ thống mới ra ở bản này; plugin đã tắt có chủ đích giữ nguyên
php artisan vani:plugin:doctor          # báo plugin cần nâng version / lỗi tương thích
php artisan vani:plugin:upgrade <id>    # cho từng plugin doctor báo cần nâng (chạy migration của plugin)
php artisan optimize                    # BẮT BUỘC — gồm vani:plugin:cache (xem lưu ý 1)
php artisan vani:production:check       # mã thoát 1 → dừng deploy và xem kiểm tra bị lỗi

ln -sfn releases/<mới> current          # chuyển traffic
sudo systemctl reload php8.4-fpm        # xoá OPcache của bản cũ
php artisan horizon:terminate           # nhiều node (Horizon); một node: php artisan queue:restart
# Sau khi worker khởi động lại, kiểm tra từ release đang phục vụ (queue_worker: Horizon chạy, hoặc job queue database không chờ quá VANI_ALERT_QUEUE_WAIT):
php artisan vani:production:check --runtime
curl -fsS -H "X-Health-Token: $TOKEN" https://ten-mien/health
```

### Lưu ý khi deploy

> **Bản 0.3.42 thêm plugin hệ thống `vani.phone-vn`** (luật SĐT Việt Nam). Deploy phải chạy `vani:install` (đã có ở bước trên): thiếu plugin này Core chỉ nhận số dạng `+84…` → khách nhập `0912…` bị từ chối ở checkout/OTP. `vani:plugin:doctor` báo `bundled_not_installed` khi còn thiếu.

1. **Plugin chỉ được nạp từ `bootstrap/cache/vanishop-plugins.php`.** File này ghi khi install/enable/disable, nên một release mới (thư mục release mới) chưa có nó → **không plugin nào được nạp**: mất COD, cổng thanh toán, phí giao, thuế… mà không báo lỗi lúc boot. `php artisan optimize` đã gồm `vani:plugin:cache` (dựng lại từ DB, và publish tài nguyên tĩnh của plugin sang `public/plugins/` — thư mục này không nằm trong git, mỗi release tự sinh); có thể chạy riêng `php artisan vani:plugin:cache`. `optimize:clear` **không** xoá file này. Không xoá thủ công `bootstrap/cache/vanishop-plugins.php` trên server đang chạy. Từ 0.5.137 `optimize` dựng file này **trước** khi cache config/route: bản cũ hơn dựng route cache thiếu route plugin ở release mới (trang chủ lỗi 500 vì thiếu route `vani.cms`, config plugin không gộp) cho tới lần `optimize` thứ hai.
2. **Đổi `.env` phải chạy lại `php artisan optimize`** (config đã cache); sau đó reload PHP-FPM và `horizon:terminate` (một node: `queue:restart`).
3. **Queue worker giữ mã cũ trong bộ nhớ**: luôn `php artisan horizon:terminate` (một node: `php artisan queue:restart`) sau khi chuyển `current`, nếu không job sẽ chạy code cũ với schema mới.
4. **Migration chạy TRƯỚC khi chuyển traffic** nên bản cũ phải chạy được với schema mới: thêm cột nullable/bảng mới trước, xoá cột ở release sau (expand/contract). Không đổi tên cột trong một bước.
5. **Plugin có migration riêng**: `migrate` không chạy migration plugin. Nâng code plugin xong phải `vani:plugin:upgrade <id>`; `vani:plugin:doctor` liệt kê plugin cần nâng và trả mã thoát 1 khi có lỗi — dùng làm cổng chặn deploy.
6. **Scheduler chỉ chạy trên một server** (`onOneServer`, cần cache dùng chung `CACHE_STORE=redis` hoặc `database`). Cron có thể đặt trên mọi node nhưng cache phải chung, không thì lệnh chạy trùng. Deploy không cần khởi động lại cron (§6).
7. **Nginx phải chuyển request `/cache/` chưa có file về Laravel** (§7). Cấu hình kiểu `location ~* \.(jpg|png|webp)$ { try_files $uri =404; }` áp lên `/cache/` làm ảnh thu nhỏ không bao giờ được tạo (storefront mất ảnh). Sau khi bật/tắt `vani.media-webp` hoặc đổi chất lượng: `php artisan vani:media:cache --clear`.
8. **Callback/webhook phải vào được từ Internet**, không bị allowlist Admin hay WAF chặn: `/api/payments/{gateway}/callback` (IPN cổng thanh toán, GET+POST), `/api/shipping/{carrier}/webhook`, `/api/integration/v1/*` (ERP/POS, xác thực HMAC). URL đăng ký với VNPay/GHN phải là `https://` theo `APP_URL`.
9. **Đổi đường dẫn Admin** làm mất đường dẫn cũ (kể cả Horizon/Pulse dưới `/{admin}/system/...`) và đăng xuất mọi nhân viên; báo nhân viên trước. Route đã cache (`route:cache`) được dựng lại tự động; nhiều máy chủ dùng chung cache thì máy khác nhận giá trị mới ở request kế tiếp nhưng route cache của từng máy phải dựng lại (`php artisan route:cache`). Quên đường dẫn: `php artisan vani:admin-path`.
10. **Cài/gỡ plugin trên production** (0.5.121), ở Admin hay bằng `vani:plugin:*`: Core tự dựng lại route cache (route của plugin chỉ đăng ký khi chưa có cache — thiếu bước này trang theme gọi `route()` của plugin lỗi 500) và gửi `queue:restart` để Horizon nạp tập plugin mới. Bật/tắt plugin đã cài không cần các bước này. Opcache `validate_timestamps=0` vẫn dùng được, **không cần reload PHP-FPM** sau lệnh: file cache plugin/route ghi lại (kể cả `php artisan route:cache` chạy tay) để dấu ở `bootstrap/cache/opcache-stamp.json`, request web kế tiếp của từng máy/pool PHP-FPM tự bỏ bản biên dịch cũ. Deploy mã mới vẫn reload PHP-FPM như §5. Nhiều máy chủ: chạy `php artisan optimize` trên từng máy.
11. **Không đổi `APP_KEY`** trên hệ thống đang chạy: secret plugin lưu mã hoá trong Cấu hình sẽ không đọc được.
11. **Upload ảnh tối đa 10 MB/ảnh**: đặt `client_max_body_size` (Nginx) và `upload_max_filesize`/`post_max_size` (PHP) ≥ 12M nếu upload nhiều ảnh một lần thì lớn hơn. **Video** (Thư viện ảnh, 0.3.91) giới hạn riêng `VANI_MEDIA_MAX_VIDEO_KB` (mặc định 100 MB): Nginx/PHP phải ≥ giới hạn này, nếu không request bị chặn trước khi tới ứng dụng.
12. **Đóng băng deploy** 48 giờ trước và trong các đợt sale lớn ([operations §9](operations.md)).

## 6. Tiến trình nền

**Queue worker một web node** (`QUEUE_CONNECTION=database`, supervisor):

```ini
[program:vanishop-queue]
command=php /var/www/vanishop/current/artisan queue:work database --queue=notifications,fulfillment,default,catalog-sync,low --sleep=3 --tries=3 --timeout=80 --max-time=3600
user=www-data
numprocs=2
process_name=%(program_name)s_%(process_num)02d
autostart=true
autorestart=true
stopwaitsecs=680
stdout_logfile=/var/www/vanishop/shared/storage/logs/queue.log

[program:vanishop-queue-bulk]
command=php /var/www/vanishop/current/artisan queue:work database --queue=bulk --sleep=3 --tries=3 --timeout=620 --max-time=3600
user=www-data
autostart=true
autorestart=true
stopwaitsecs=680
stdout_logfile=/var/www/vanishop/shared/storage/logs/queue-bulk.log
```

Queue `bulk` xử lý nhập sản phẩm, cập nhật tồn kho hàng loạt và phát mã giảm giá theo nhóm. Job dài nhất có timeout 600 giây. Redis và database giữ chỗ tối thiểu 660 giây (`REDIS_QUEUE_RETRY_AFTER`, `DB_QUEUE_RETRY_AFTER`) để worker khác chỉ lấy lại job sau khi đã qua timeout. Nếu worker chết khi đang giữ job, job có thể chờ hết khoảng giữ chỗ mới được nhận lại.

Khi nâng cấp, thêm worker `bulk` và nạp lại cấu hình Supervisor cùng đợt triển khai. Worker giao dịch tiếp tục đọc queue `default` để xử lý các job tồn trước khi nâng cấp. Sau deploy chạy `php artisan queue:restart` để các worker database nạp mã mới sau khi xong job hiện tại. Cảnh báo `queue.wait` báo khi job chờ quá `VANI_ALERT_QUEUE_WAIT` (mặc định 120 giây).

**Horizon — nhiều web node** (supervisor):

```ini
[program:vanishop-horizon]
command=php /var/www/vanishop/current/artisan horizon
user=www-data
autostart=true
autorestart=true
stopwaitsecs=680
stdout_logfile=/var/www/vanishop/shared/storage/logs/horizon.log
```

Horizon cấp worker riêng cho ba nhóm. Production mặc định giữ 6 tiến trình cho `notifications,fulfillment,default` và cho phép `catalog-sync,low` và `bulk` tăng từ 1 lên tối đa 2 tiến trình mỗi nhóm. Số tiến trình từng nhóm chỉnh qua `HORIZON_PRIMARY_PROCESSES`, `HORIZON_BACKGROUND_PROCESSES` và `HORIZON_BULK_PROCESSES`. Các môi trường khác chạy một tiến trình mỗi nhóm. Dashboard nằm tại `/{đường dẫn Admin}/system/horizon` và yêu cầu quyền `system.monitor`.

Khi dùng `QUEUE_CONNECTION=failover`, chạy các worker database cùng Horizon để xử lý ngay job chuyển sang bảng `jobs`. Scheduler chạy `horizon:snapshot` mỗi 5 phút và `vani:queue:fallback-work` mỗi phút. Worker dự phòng dùng ngân sách 50 giây giữa các job và hoàn thành job hiện tại trước khi thoát.

- `vani:queue:fallback-work` xử lý job đã rơi sang bảng `jobs` (Redis lỗi lúc đẩy).
- Khi Horizon dừng, worker dự phòng lấy cả job Redis hẹn giờ đã đến hạn và job có lượt giữ chỗ đã hết hạn. `horizon:pause` vẫn giữ queue Redis ở chế độ tạm dừng.
- Lần nào lệnh phải xử lý thay đều ghi log cảnh báo.

Queue `database` (một node) không đăng ký lệnh nào của Horizon.

**Scheduler** (cron của hệ điều hành, mỗi phút chạy `schedule:run`)

Cài bằng `sudo crontab -u www-data -e` — **đúng user chạy PHP-FPM**, không dùng root (file log, cache, ảnh tạo ra sẽ sai quyền):

```cron
* * * * * cd /var/www/vanishop/current && php artisan schedule:run >> /var/www/vanishop/shared/storage/logs/scheduler.log 2>&1
```

- Trỏ vào symlink `current`: mỗi phút cron chạy mã của release đang phục vụ, **deploy không cần khởi động lại cron** (khác Horizon: phải `horizon:terminate`).
- Ghi log ra file (không `>> /dev/null`): lệnh lỗi lặp lại mới có chỗ xem. Log chỉ có đầu ra của `schedule:run`; lỗi trong lệnh vẫn vào log ứng dụng.
- `schedule:run` chạy lần lượt các lệnh đến hạn; lệnh chậm (backup 02:00) không làm mất lượt của phút sau — cron mở tiến trình mới mỗi phút, `withoutOverlapping()` chặn chạy trùng cùng lệnh.
- **Nhiều web node**: đặt cron trên mọi node cũng được (`onOneServer` chỉ cho một node chạy) với điều kiện cache dùng chung (`CACHE_STORE=redis` hoặc `database`); store `file` thì mỗi node chạy riêng → hết hạn thanh toán, gửi outbox, xoá cache trang… chạy trùng (`vani:production:check` cảnh báo). Đơn giản nhất: chỉ đặt cron trên một node.
- Giờ của lệnh hằng ngày theo `APP_SCHEDULE_TIMEZONE`; không đặt thì theo múi giờ cửa hàng (Admin → Cài đặt → Cửa hàng, chưa đặt thì `Asia/Ho_Chi_Minh`), đọc lại mỗi lần `schedule:run`. `php artisan schedule:list` in biểu thức cron theo **UTC** (vd. `0 19 * * *` = 02:00 giờ VN).

Lịch của Core (giờ VN; plugin đang bật có thêm lệnh riêng — xem đầy đủ bằng `php artisan schedule:list`):

| Tần suất | Lệnh |
|---|---|
| Mỗi phút | `vani:inventory:release-expired` (trả hàng giữ quá hạn), `vani:payment:expire`, `vani:payment:reconcile`, `vani:integration:dispatch`, `vani:integration:process-inbox`, `vani:page-cache:invalidate` (lô xoá cache trang, ADR-051), `vani:pricing:sync-sale-prices` (qua mốc lịch bảng giá thì tính lại giá bán cho bộ sưu tập theo khoảng giá), `vani:product-views:flush` (plugin `vani.product-views`, khi bật), `vani:metrics:snapshot` (kèm nhịp tim scheduler cho `/health`), `vani:alerts:check` (cảnh báo tự động), `vani:pulse:digest` (khi `PULSE_INGEST_DRIVER=redis`; thêm `--trim` lúc phút 50 mỗi giờ để dọn số liệu quá 7 ngày) |
| 5 phút | `vani:cart:detect-abandoned`, `vani:payment:refunds`, `vani:plugin:finish-draining`, `horizon:snapshot` |
| 15 phút | `vani:plugin:health` |
| Hằng giờ | `vani:integration:reconcile-orders`, `vani:orders:complete-delivered`, `vani:idempotency:prune`, `vani:cache:prune-durable` (dọn dòng hết hạn của bảng `cache_durable` và `cache`) |
| Hằng ngày | 01:30 `backup:clean` · 02:00 `backup:run` · 03:10 `vani:pricing:sync-list-prices` · 03:20 `vani:catalog:refresh-collections` · 03:30 `vani:inventory:verify`, `vani:cart:prune` · 03:45 `vani:returns:purge-attachments` · 04:00 `vani:payment:verify` · 04:10 `vani:integration:prune` · 04:20 `vani:notification:prune` · 04:25 `auth:clear-resets staff` và `auth:clear-resets staff_invites` (dọn token Admin hết hạn) · 04:30 `vani:audit:archive` · 04:40 `vani:product-views:flush --compact` (plugin `vani.product-views`) · 09:00 `backup:monitor` |

Kiểm tra sau khi cài:

| Kiểm tra | Cách |
|---|---|
| Lịch đã nạp đủ | `php artisan schedule:list` |
| Cron đang chạy thật | `/health` (header `X-Health-Token`) → `scheduler: ok`; quá 5 phút không có nhịp → `degraded`. Hoặc `tail storage/logs/scheduler.log` |
| Toàn bộ release | `php artisan vani:production:check --runtime` |

Sự cố thường gặp:

- **Một lệnh không chạy nữa** (các lệnh khác vẫn chạy): tiến trình bị kill giữa chừng (hết RAM, reboot) để lại khoá `withoutOverlapping` trong cache — mặc định giữ tới **24 giờ**, lệnh đó bị bỏ qua suốt thời gian ấy. Xử lý: `php artisan schedule:clear-cache`.
- **Không lệnh nào chạy**: sai user/đường dẫn trong crontab, `php` không nằm trong `PATH` của cron (ghi đường dẫn đầy đủ, vd. `/usr/bin/php8.4`), hoặc cache dùng chung không kết nối được (khoá `onOneServer` lỗi). Xem `scheduler.log`.
- **Thiếu cron hoàn toàn**: hàng giữ quá hạn không được trả, thanh toán treo không hết hạn, outbox không gửi, cảnh báo vận hành không chạy, cache trang của thay đổi hàng loạt chỉ làm mới khi có lượt xem trúng cache và lô cuối đã quá 2 phút. Thao tác Admin nhỏ (sửa giá, Builder) vẫn thấy ngay vì không qua lô (ADR-051 sửa đổi §4).

Máy dev: chạy `php artisan schedule:work` ở một terminal riêng thay cho cron.

## 7. Nginx mẫu

```nginx
server {
    listen 443 ssl http2;
    server_name ten-mien;
    root /var/www/vanishop/current/public;
    index index.php;
    client_max_body_size 50M;

    # Asset Vite có hash trong tên file
    location /build/ { expires 1y; add_header Cache-Control "public, immutable"; try_files $uri =404; }

    # Ảnh thu nhỏ: có file → trả tĩnh; chưa có → Laravel tạo (KHÔNG dùng =404 ở đây)
    location /cache/ { expires 1y; add_header Cache-Control "public, immutable"; try_files $uri /index.php?$query_string; }

    location / { try_files $uri $uri/ /index.php?$query_string; }

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }

    location ~ /\.(?!well-known) { deny all; }
}
```

`$realpath_root` (không phải `$document_root`) để PHP-FPM theo đúng release mới sau khi đổi symlink.

### Cache trang công khai (0.5.101, [ADR-051](../19-adr/ADR-051-tagged-page-cache.md)) và CDN (tuỳ chọn nâng cao)

Mặc định `VANI_PAGE_CACHE=app`: trang công khai chạy không phiên, HTML cache trong ứng dụng (không cần CDN), phần riêng của khách tải bằng JS qua `/_vani/phien`. Cần **cron `schedule:run` mỗi phút** để thay đổi hiện sau ~1 phút (thiếu cron thì request tự chạy lô xoá, health check `scheduler` báo `degraded`). Nhiều server: cache trang cần store dùng chung (`CACHE_STORE=redis` hoặc `database`) — `vani:production:check` cảnh báo khi dùng `file`. `VANI_PAGE_CACHE=off`: mọi trang chạy có phiên, render sẵn theo khách, không cache. Khi đặt CDN trước app: `VANI_PAGE_CACHE=cdn`, cấu hình CDN theo các mục dưới, rồi `php artisan config:cache`. Hiển thị cho khách như nhau ở ba chế độ.


- Khi bật: trang chủ, danh mục, thương hiệu, tìm kiếm, sản phẩm, CMS trả `Cache-Control: public, max-age=0, s-maxage=300, stale-while-revalidate=600` và không `Set-Cookie`. Cấu hình CDN **tôn trọng header gốc** (không ép cache mọi thứ), khoá cache theo URL đầy đủ (gồm query cho tìm kiếm/lọc), không cache response có `Set-Cookie` hoặc `private`.
- **Không** cache: `/_vani/*`, `/gio-hang`, `/thanh-toan`, `/don-hang/*`, `/tai-khoan/*`, `/api/*`, đường dẫn Admin. Các route này đã trả `private`/`no-store`, nhưng nên có rule loại trừ ở CDN cho chắc.
- TTL đổi bằng `VANI_PAGE_CACHE_TTL` (giây); gỡ CDN thì về `VANI_PAGE_CACHE=app` trước. Header tag (`Cache-Tag`, đổi bằng `VANI_PAGE_CACHE_TAG_HEADER`) dùng cho plugin xoá CDN theo tag (chưa có, L4). Giá/tồn mới hiện trên CDN sau tối đa TTL — khi đổi giá đồng loạt (sale lớn), purge ở CDN hoặc hạ TTL trước đó.

## 8. Rollback

- Giữ 5 release gần nhất. Rollback = trỏ `current` về release trước, `php artisan optimize` trong release đó, reload PHP-FPM, `horizon:terminate`.
- Không rollback DB: migration theo expand/contract nên mã cũ chạy được với schema mới. Chỉ khôi phục DB (§9) khi dữ liệu hỏng.
- Plugin vừa bật gây lỗi: `vani:plugin:disable <id>`. Còn giao dịch dở (thanh toán chờ, vận đơn đang giao) thì lệnh từ chối: dùng `--drain` (ngừng nhận giao dịch mới, tự tắt khi xong) hoặc `--force --yes` (tắt ngay, có audit).

## 9. Sao lưu & khôi phục

- `backup:run` (02:00) sao lưu **DB + `storage/app`** (mã nguồn không backup — triển khai lại từ git). Ảnh trên S3 dùng versioning của nhà cung cấp. Giữ: mọi bản 7 ngày, hằng ngày 16 ngày, hằng tuần 8 tuần, hằng tháng 4 tháng.
- `backup:monitor` (09:00) gửi email cảnh báo nếu backup cũ/thiếu (`MAIL_*` phải đúng).
- Khôi phục: tải file zip từ bucket backup → giải nén (mật khẩu `BACKUP_ARCHIVE_PASSWORD`) → import dump SQL vào DB mới → chép `storage/app` → `php artisan optimize` → `vani:plugin:doctor`.
- Diễn tập khôi phục mỗi quý và sau mỗi lần đổi cấu hình backup bằng `php artisan vani:backup:drill --fresh`. Lệnh nạp đúng bản vừa tạo vào DB tạm, đối chiếu, xoá DB tạm và ghi `backup_drills`. Tài khoản DB cần quyền `CREATE`/`DROP` database (hoặc chạy lệnh trên staging trỏ tới cùng bucket backup). Cần `mysql`/`mysqldump` cùng phiên bản server trên PATH (hoặc `DB_DUMP_BINARY_PATH`). Mục tiêu RPO/RTO ở [operations §8](operations.md).
- `--fresh --with-files` chạy backup đầy đủ (DB + `storage/app`) rồi diễn tập cả phần file: giải nén toàn bộ file (kiểm CRC — file hỏng/sai mật khẩu → không đạt) và đối chiếu số file với `storage/app` hiện tại. Bản chỉ có DB → cảnh báo "phần file chưa được diễn tập". Diễn tập quý nên dùng `--with-files`.
- Lệnh không thay được diễn tập trên staging: chép `storage/app`, `optimize`, `vani:plugin:doctor` và đặt thử một đơn vẫn làm tay (checklist §10).

## 10. Kiểm tra sau deploy & khi có sự cố

Chạy `vani:production:check` trên candidate trước khi chuyển traffic. Lệnh kiểm tra cấu hình bảo mật, kết nối DB/cache, migration, plugin và file trong manifest Vite. Thêm `--runtime` trên release đang phục vụ để kiểm tra scheduler, outbox và Horizon. Lỗi trả mã thoát 1. Outbox đang tồn đọng hoặc có lỗi trả cảnh báo để đối chiếu. Dùng `--json` để lưu kết quả vào hồ sơ phát hành. Kết quả này dùng cùng bằng chứng sandbox, thử tải staging và diễn tập khôi phục ở [go-live gate](../20-roadmap/roadmap.md#5-go-live-gate).

| Kiểm tra | Cách |
|---|---|
| Tổng quát | `curl -H "X-Health-Token: …" /health` → `database`, `cache`, `required_extensions`, `integration_outbox`, `scheduler`. `fail` → HTTP 503; `degraded` → 200 nhưng cần xem. LB dùng `/up` (chỉ kiểm tra app boot) cho liveness, `/health` cho readiness |
| Plugin | `php artisan vani:plugin:doctor`, `vani:plugin:list`; Admin → Plugin hiển thị lỗi nạp |
| Queue | Horizon dashboard: job lỗi, thời gian chờ |
| Hiệu năng | Pulse `/{admin}/system/pulse`, thẻ "Thương mại" |
| Ảnh | Mở một PDP; URL ảnh `/cache/media/...` trả 200 |
| Mua hàng | Đặt một đơn COD với sản phẩm thử, huỷ sau khi kiểm tra |

Sự cố thường gặp:

| Triệu chứng | Nguyên nhân hay gặp | Xử lý |
|---|---|---|
| Checkout mất phương thức thanh toán/giao hàng; `/health` báo `required_extensions` | Release mới thiếu cache plugin | `php artisan vani:plugin:cache` (hoặc `optimize`) |
| `/health` scheduler `degraded` | Cron không chạy / chạy sai thư mục | Kiểm tra crontab, `php artisan schedule:list` |
| Đơn VNPay treo "chờ thanh toán" | IPN bị chặn (WAF, allowlist), sai `APP_URL` | Mở `/api/payments/vnpay/callback`; `vani:payment:reconcile` tự hỏi cổng mỗi phút |
| Ảnh storefront 404 | Nginx chặn fallback `/cache/`; thư mục `public/cache` không ghi được | Sửa location §7; quyền ghi cho user PHP-FPM |
| Một plugin làm sập site | Lỗi trong plugin | Tạm đặt `VANI_PLUGINS_SAFE_MODE=true` + `optimize` (không nạp plugin nào — site chạy Core, **không có thanh toán/giao hàng**), xác định plugin, `vani:plugin:disable <id>`, tắt safe mode |
| `integration_outbox` degraded | Đối tác/ERP lỗi, message dead | Admin → Tích hợp; `vani:integration:replay` sau khi đối tác ổn |
| `/health` cache `degraded` "Redis lỗi, đang dùng store dự phòng"; cảnh báo `redis.fallback` | Redis chết, đầy bộ nhớ hoặc mất mạng ([ADR-053](../19-adr/ADR-053-redis-with-fallback.md)) | Trang vẫn chạy trên store dự phòng. Sửa Redis: `redis-cli ping`, `INFO memory`, `maxmemory`. Hồi phục thì sau ≤ `CACHE_REDIS_RETRY_AFTER` giây mỗi node tự quay lại và xoá cache cũ trên Redis. Job đã rơi vào bảng `jobs` được `vani:queue:fallback-work` xử lý |
| IP khách trong log/allowlist toàn là IP LB | Thiếu `VANI_TRUSTED_PROXIES` | Đặt biến, `optimize` |

## 11. Bảo mật tối thiểu

- Chỉ mở 80/443 ra Internet; MySQL/Redis trong mạng riêng.
- HTTPS bắt buộc (HSTS ở CDN/Nginx), `SESSION_SECURE_COOKIE=true`.
- Admin: đường dẫn riêng + allowlist IP + tài khoản nhân viên theo vai trò; mật khẩu bị lộ bị chặn (`VANI_ADMIN_CHECK_BREACHED_PASSWORDS`, mặc định bật ở production).
- Bí mật (`APP_KEY`, secret cổng thanh toán, key S3, mật khẩu backup) không commit, không gửi qua chat; secret plugin nhập ở Admin → Cài đặt được lưu mã hoá.
- Không copy DB production xuống môi trường khác khi chưa ẩn danh hoá.

## 12. Chưa có (cần biết khi vận hành)

- **Cảnh báo tự động** đã có (0.3.30, [observability §7.1](../16-observability/observability.md)): email tới `VANI_ALERT_EMAILS`, thêm Telegram/Slack/Zalo bằng plugin `AlertChannel`. Vẫn cần dịch vụ giám sát ngoài gọi `/health` mỗi 1–5 phút, vì khi scheduler/server chết thì không còn gì tự gửi cảnh báo. Chưa có gọi điện on-call.
- Tracing, Prometheus/Grafana chưa có ([observability](../16-observability/observability.md)).
- PHP-FPM: đặt `pm.max_children` theo RAM (≈ RAM dành cho PHP ÷ bộ nhớ một tiến trình, thường 60–100 MB) và tăng `listen.backlog`. Số tiến trình quá ít thì quá tải sẽ thành lỗi `Connection refused` ở Nginx thay vì chậm dần — đo local 2026-12-03 với 5 tiến trình chịu được 500 đơn/phút nhưng không chịu được gấp đôi.
- Một web node là cấu hình đã kiểm chứng và là cấu hình mở bán SME ([ADR-052](../19-adr/ADR-052-sme-load-targets.md)); nhiều node cần Redis dùng chung (`VANI_WEB_NODES` > 1), media trên S3 và cân nhắc CDN trước `/cache/`.

## 13. Staging và dev bằng Docker

Chỉ dùng cho **staging và dev** (Owner chốt 2026-12-03). Supervisor trong container `app` chạy Nginx, PHP-FPM, hai worker database cho queue thường, một worker database cho `bulk` và `schedule:work`. MySQL 8.4 nối qua unix socket (§2). Mailpit nhận email staging. Profile `load` chạy k6 để đo tải. File triển khai gồm `compose.yaml` (staging), `compose.dev.yaml` (dev) và `docker/`.

**Dựng staging** (máy Linux có Docker; đã kiểm 2026-12-03 trên Docker 29):

```bash
cp .env.example .env    # APP_ENV=staging, APP_DEBUG=false, APP_KEY (php artisan key:generate --show), APP_URL,
                        # DB_DATABASE/DB_USERNAME (không dùng root)/DB_PASSWORD, DB_ROOT_PASSWORD
docker compose up -d --build
docker compose exec -u www-data app php artisan vani:install          # migrate + plugin hệ thống + VANI_INSTALL_PLUGINS
docker compose exec -u www-data app php artisan vani:staff:create-owner <email> <tên>
docker compose restart app                                            # dựng lại cache (optimize) với DB đã có
docker compose exec -u www-data app php artisan vani:production:check --runtime
```

- Cổng: web `APP_PORT` (mặc định 8080), Mailpit `MAILPIT_PORT` (8025). Tên miền + HTTPS: đặt reverse proxy (Caddy, Nginx) trước cổng web và `VANI_TRUSTED_PROXIES`.
- `vani:security:check` trên staging báo lỗi `APP_ENV`/`APP_URL`/`VANI_LOAD_TEST_IPS` là đúng (staging không phải production); các kiểm tra còn lại phải sạch.
- Email: compose ép `MAIL_MAILER=smtp` tới Mailpit. Không đặt SMTP thật ở Admin → Cài đặt → Email gửi đi trên staging — cấu hình Admin thắng `.env`.
- Dữ liệu nằm ở volume `mysql` và `storage` (ảnh, backup `storage/app`). `docker compose down -v` xoá hết.
- Lần khởi động đầu (DB chưa migrate) entrypoint báo `optimize` lỗi — bình thường; `restart app` sau `vani:install`.

**Deploy bản mới lên staging:** `git pull && docker compose up -d --build app`, rồi chạy trong container các bước DB của §5 (`migrate --force`, `vani:install`, `vani:plugin:doctor`, `vani:plugin:upgrade <id>`). Container mới tự chạy `php artisan optimize` khi khởi động; queue worker và scheduler khởi động lại cùng container. Dừng/chạy từng tiến trình: `docker compose exec app supervisorctl -c /etc/supervisor/vanishop.conf status|stop|start <program>`.

**Backup và diễn tập khôi phục:** image có client `mysql`/`mysqldump` 8.4 chép từ image `mysql:8.4` (cùng phiên bản server). Client MariaDB của Debian dump cả giá trị cột sinh tự động (`customers.phone_active`) nên nạp lại thất bại. Script `docker/mysql-init` cấp cho user ứng dụng quyền trên các DB tạm `<DB>_drill_*` (chỉ chạy khi volume MySQL còn trống):

```bash
docker compose exec -u www-data app php artisan backup:run --only-db
docker compose exec -u www-data app php artisan vani:backup:drill
```

**Load test** ([ADR-052 Decision 5](../19-adr/ADR-052-sme-load-targets.md#decision)): đặt `VANI_LOAD_TEST_IPS` bằng IP của container k6 (`DOCKER_K6_IP`, mặc định `172.30.0.50`), `docker compose restart app`, rồi

```bash
docker compose run --rm k6 run -e BASE=http://app -e ORDERS_PER_MIN=500 -e PAGE_RPS=200 -e API_RPS=50 -e DURATION=10m /scripts/storefront.js
docker compose exec -u www-data app php artisan vani:inventory:verify
```

k6 chạy cùng máy thì tranh CPU với app: số nghiệm thu nên lấy khi chạy k6 từ máy khác (`BASE` là URL công khai của staging, IP máy đó trong `VANI_LOAD_TEST_IPS`). Đặt `PHP_FPM_MAX_CHILDREN` theo RAM của máy staging (mặc định 20, §12).

**Dev bằng Docker** (thay Herd khi cần): mã nguồn bind-mount từ máy, `vendor` và asset lấy từ máy (`composer install`, `npm run build` hoặc `npm run dev`), DB riêng trong container (không đụng DB của Herd), cache plugin/route riêng (volume `bootstrap-cache`, không ghi đè `bootstrap/cache` của Herd), opcache đọc lại code mỗi request.

```bash
docker compose -f compose.yaml -f compose.dev.yaml up -d --build
docker compose -f compose.yaml -f compose.dev.yaml exec -u www-data app php artisan vani:install
```

**Redis + Horizon trên staging** (diễn tập cấu hình nhiều node và dự phòng Redis — [ADR-053](../19-adr/ADR-053-redis-with-fallback.md)):

1. Trong `.env`, đặt `REDIS_HOST=redis`, `CACHE_STORE=redis`, `QUEUE_CONNECTION=failover`, `HORIZON_AUTOSTART=true`.
2. Chạy `COMPOSE_PROFILES=redis docker compose up -d`.

Container chạy thêm Horizon. Worker `queue:work database` vẫn chạy để xử lý job rơi sang bảng `jobs`. Thử sự cố như sau:

- `docker compose stop redis`: trang và đặt đơn vẫn chạy, `/health` báo cache `degraded`, cảnh báo `redis.fallback` mở.
- `docker compose start redis`: sau ≤ 30 giây, các node quay lại Redis.
- `supervisorctl stop horizon`: `vani:queue:fallback-work` xử lý job trên Redis mỗi phút.

`public/storage` do Herd tạo là link tuyệt đối tới thư mục trên máy — container không đi theo được (ảnh không hiện trong Docker dev). Chạy một lần `php artisan storage:link --relative --force` trên máy: link tương đối dùng được cả Herd lẫn Docker. Chạy staging và dev cùng lúc trên một máy: đổi `APP_PORT`, `MAILPIT_PORT`, `DOCKER_SUBNET`, `DOCKER_K6_IP` và tên project (`-p`).

