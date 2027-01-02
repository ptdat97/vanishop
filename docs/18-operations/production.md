# Vận hành production

> Trạng thái: **Implemented** cho những gì có trong mã nguồn hiện tại. Kiến trúc mục tiêu (nhiều web node, CDN…) và chính sách RPO/RTO: [operations](operations.md). Giám sát: [observability](../16-observability/observability.md).
>
> Dự án chạy trên **máy chủ thường / VPS** (Nginx + PHP-FPM, supervisor, cron — [ADR-018](../19-adr/ADR-018-infrastructure-vietnam.md)), không dùng container hay Laravel Octane cho production. Staging và dev có thể chạy bằng Docker với cùng cấu hình một node (§13).
>
> Tài liệu này dành cho người cài đặt, deploy và trực vận hành website. Cài từ VPS trắng đến mở bán: §4. Tra cứu mọi lệnh `vani:*`: §14. Mỗi lệnh ở đây đều có trong mã nguồn; mục nào chưa làm được ghi rõ ở §12.

## 1. Thành phần cần chạy

| Thành phần | Bắt buộc | Ghi chú |
|---|---|---|
| Nginx + PHP-FPM **8.4.28+** | ✅ | Bản 8.4 cũ hơn có lỗ hổng đã công bố (`roave/security-advisories` chặn khi `composer update`; `composer.json` đặt `config.platform.php = 8.4.28`). Ext: `pdo_mysql`, `redis` (phpredis), `mbstring`, `intl`, `bcmath`, `zip`, `exif`, và `imagick` **hoặc** `gd` có WebP |
| MySQL 8.4 | ✅ | Managed tại VN nếu có ([ADR-018](../19-adr/ADR-018-infrastructure-vietnam.md)); `utf8mb4` |
| Queue worker | ✅ | Một web node (`VANI_WEB_NODES=1`, [ADR-052](../19-adr/ADR-052-sme-load-targets.md)): `php artisan queue:work` với queue `database`. Nhiều node: Horizon (`php artisan horizon`). Cả hai dưới supervisor — §6 |
| Redis | Nhiều web node | Cache, session, queue (Horizon), lock của scheduler (`onOneServer`) dùng chung giữa node. Một node không bắt buộc; có Redis thì nên dùng cho `PULSE_INGEST_DRIVER` |
| Scheduler | ✅ | Cron mỗi phút `php artisan schedule:run` — §6 |
| Object storage S3-compatible | ✅ cho backup | Bucket backup riêng, ngoài VPS (`vani:production:check` chặn khi thiếu, §9). Ảnh catalog trên S3 (`VANI_MEDIA_DISK=s3`) khuyến nghị; bắt buộc khi nhiều web node |
| Node.js | Chỉ lúc build | `npm ci && npm run build` trên CI, không cần trên server |

### Bố trí Redis

| Dùng cho | `maxmemory-policy` | Vì sao |
|---|---|---|
| Queue (Horizon), session, khoá (`onOneServer`, `Cache::lock`) | **`noeviction`** | Chính sách xoá khi đầy bộ nhớ sẽ âm thầm xoá job (đơn không được xử lý tiếp) và phiên đăng nhập. `vani:security:check` báo **lỗi** nếu Redis của queue/session không phải `noeviction` hoặc không kết nối được |
| Cache (`CACHE_STORE=redis`, kết nối `cache`, `REDIS_CACHE_DB`) | `allkeys-lru` | Cache được phép bị xoá; đặt ở instance riêng (`REDIS_CACHE_HOST`) khi có thể. Cùng một instance thì giữ `noeviction` và đặt `maxmemory` đủ lớn — cache hết chỗ sẽ báo lỗi ghi thay vì xoá job |

Khoá của scheduler và `Cache::lock` đi theo store cache: cache trên Redis dùng chung thì khoá mới có hiệu lực giữa các server. CI chạy cả bộ test thêm một lượt với cache + session trên Redis.

**Redis lỗi thì cửa hàng gián đoạn** ([ADR-056](../19-adr/ADR-056-redis-without-fallback.md)): không có dự phòng.

- Cache, phiên (`SESSION_DRIVER=redis`) và queue (`QUEUE_CONNECTION=redis`) cần Redis. Redis không trả lời thì request trả lỗi 500, `/health` báo `cache: fail` (HTTP 503), scheduler bỏ lượt chạy, job đẩy lúc đó không vào được queue.
- Redis chạy lại thì mọi thứ chạy tiếp, không cần dọn dữ liệu.
- Horizon dừng thì job nằm trên Redis tới khi Horizon chạy lại. `vani:production:check --runtime` báo lỗi khi Horizon không chạy.
- **Timeout**: `REDIS_TIMEOUT` (mặc định 1 giây) và `REDIS_READ_TIMEOUT` (mặc định 5 giây). Redis treo thì báo lỗi nhanh, không treo request 60 giây.
- Khi chịu tải đỉnh với PHP-FPM và PhpRedis, dùng `REDIS_PERSISTENT=true` để tái sử dụng socket. Dựng lại config cache và reload PHP-FPM. Đo `total_connections_received`, `connected_clients` và lỗi kết nối khi chạy tải. Compose staging bật giá trị này mặc định và vẫn nhận cấu hình ghi đè.
- `REDIS_CACHE_DB` nên khác DB của queue/phiên: nút "Xoá cache" ở Admin chạy FLUSHDB trên DB cache và bị chặn khi trùng. `vani:security:check` cảnh báo khi trùng.

## 2. Biến môi trường production

Bắt đầu từ `.env.example`, đổi/thêm các giá trị sau. **Sau khi `config:cache`, `env()` ngoài thư mục `config/` trả null** — mọi cấu hình phải đi qua file config.

| Biến | Giá trị production | Vì sao |
|---|---|---|
| `APP_ENV` / `APP_DEBUG` | `production` / `false` | Debug bật = lộ stack trace, biến môi trường |
| `APP_KEY` | `php artisan key:generate --show` một lần, lưu trong kho bí mật | Đổi key = mất session, dữ liệu mã hoá (secret plugin trong Cấu hình) không giải mã được |
| `APP_URL` | `https://ten-mien` | URL ảnh, email, sitemap, callback cổng thanh toán. Ngoài `local`, **mọi** URL tuyệt đối sinh theo giá trị này, không theo header `Host` ([security §5.2](../15-security/security.md)) — đặt đúng domain công khai |
| `LOG_LEVEL` | `info` (hoặc `warning`) | |
| `LOG_STACK` | `json` | Mỗi dòng log một JSON có `extra.correlation_id` — đẩy vào hệ thu log, lọc theo một luồng đặt hàng |
| `DB_*` | User riêng, chỉ quyền trên DB của app | MySQL cùng máy với web: đặt `DB_SOCKET` (unix socket) thay `127.0.0.1`. Mỗi request mở một kết nối TCP mới; ở vài trăm request/giây, cổng đã đóng nằm ở TIME_WAIT làm hết cổng tạm (`Can't assign requested address`) — gặp khi đo local 2026-12-03. MySQL ở máy khác: nới `net.ipv4.ip_local_port_range`, bật `net.ipv4.tcp_tw_reuse`. Truy vấn ghép tham số ở client (`PDO::ATTR_EMULATE_PREPARES`, `config/database.php`): một vòng mạng mỗi truy vấn — DB ở máy khác càng lợi |
| `VANI_WEB_NODES` | `1` (mặc định) hoặc số node | [ADR-052](../19-adr/ADR-052-sme-load-targets.md). `vani:security:check` và `vani:production:check` kiểm queue/cache/session theo số này |
| `CACHE_STORE` / `SESSION_DRIVER` / `QUEUE_CONNECTION` | Một node: `database` / `database` / `database` (`file` cũng được cho cache/session). Nhiều node: `redis` / `redis` (hoặc `database`) / `redis` | Một node: `sync` (job chạy trong request) và `array` (không giữ gì giữa request) bị cảnh báo. Nhiều node cần store dùng chung; queue `redis` chạy bằng Horizon, Redis lỗi thì gián đoạn ([ADR-056](../19-adr/ADR-056-redis-without-fallback.md)) |
| `PULSE_INGEST_DRIVER` | `redis` | Mặc định `storage` ghi Pulse thẳng vào MySQL ở **mỗi request** (cả lượt trúng cache trang): các request chờ khoá dòng `pulse_aggregates` của nhau — thử tải trang chủ trúng cache 97 req/s so với ~650 req/s khi ingest qua Redis (0.5.124). Scheduler chạy `vani:pulse:digest` mỗi phút để đưa số liệu vào DB, không cần thêm tiến trình `pulse:work`; dashboard Pulse chậm tối đa ~1 phút. `vani:production:check` cảnh báo khi chưa đặt |
| `SESSION_SECURE_COOKIE` | `true` | Cookie chỉ gửi qua HTTPS |
| `VANI_TRUSTED_PROXIES` | IP/CIDR của load balancer/CDN, hoặc `*` nếu app chỉ nhận traffic qua LB | Thiếu → IP khách là IP của LB (allowlist Admin, giới hạn OTP sai) và app không biết request là HTTPS |
| Đường dẫn Admin (không còn ở `.env`) | Chuỗi khó đoán, vd. `quan-tri-8f3k`: super admin đổi ở Admin → Đường dẫn Admin hoặc `php artisan vani:admin-path quan-tri-8f3k` | [ADR-020](../19-adr/ADR-020-admin-path-no-2fa.md) |
| `VANI_ADMIN_IP_ALLOWLIST` | IP văn phòng/VPN, phân tách dấu phẩy | Trống = mọi IP vào được trang đăng nhập Admin |
| `VANI_HEALTH_TOKEN` | Chuỗi ngẫu nhiên | `GET /health` chỉ trả chi tiết khi header `X-Health-Token` khớp |
| `VANI_MEDIA_DISK` + `AWS_*`, `AWS_ENDPOINT` | `s3` + endpoint nhà cung cấp VN | Web node stateless |
| `VANI_BACKUP_DISKS` / `VANI_BACKUP_S3_BUCKET` | `s3_backup` / bucket riêng, khác vùng | Backup không nằm cùng máy với DB |
| `VANI_BACKUP_S3_ENDPOINT` / `_REGION` / `_KEY` / `_SECRET` / `_PATH_STYLE` | Khi kho backup khác vùng hoặc khác nhà cung cấp với kho ảnh | Không đặt thì dùng `AWS_*` |
| `DB_DUMP_GTID_PURGED` | `OFF` khi MySQL bật GTID | Mặc định `AUTO`: `backup:run` lỗi vì tài khoản ứng dụng không có quyền `RELOAD` |
| `BACKUP_ARCHIVE_PASSWORD` | Chuỗi mạnh | File backup chứa dữ liệu khách |
| `MAIL_*` | SMTP/dịch vụ email thật — hoặc để chủ shop tự đặt SMTP ở Admin → Cài đặt → Email gửi đi (ưu tiên hơn `.env`, có nút gửi thử) | Email đơn hàng, cảnh báo backup, cảnh báo vận hành |
| `VANI_LIVE_DELIVERY` | Không đặt | Mặc định chỉ `APP_ENV=production` gửi tin thật ([notification §2](../03-domains/notification.md#2-luồng-gửi)). Bản sao của production (diễn tập khôi phục) đặt `false`. `vani:security:check` báo lỗi khi production đang tắt |
| `VANI_ALERT_EMAILS` | Email người trực, phân tách dấu phẩy | Nhận cảnh báo tự động (`vani:alerts:check`) và email kết quả sao lưu, dọn, kiểm bản sao lưu; trống = chỉ ghi log và hiện trên Tổng quan Admin |
| Khóa máy chủ storefront (Admin → Cài đặt → Giao diện) | Khóa ngẫu nhiên 64 ký tự hex | Dùng cho lượt đọc công khai từ máy chủ Next.js. Chỉ toàn quyền cài đặt thêm hoặc thu hồi. VaniShop lưu hash và thời điểm dùng gần nhất. |
| URL storefront ngoài (Admin → Cài đặt → Giao diện) | Origin công khai dùng HTTPS nếu có storefront ngoài | Khi chọn Headless, dùng cho link trong API, email và chuyển hướng sau thanh toán |
| Chế độ storefront (Admin → Cài đặt → Giao diện) | Blade (mặc định) hoặc Storefront ngoài (Headless) | Headless cần URL storefront ngoài. Các trang Blade trả 404. Admin, API và callback vẫn hoạt động |
| `VANI_LOAD_TEST_IPS` | **Để trống** | Chỉ đặt trên staging khi load test (IP máy k6 bỏ qua rate limit); `vani:security:check` báo lỗi nếu còn ở production |
| `VANI_PLUGINS_SAFE_MODE` | `false` | Chỉ bật khi xử lý sự cố — §10 |
| Múi giờ cửa hàng (Admin → Cài đặt → Cửa hàng) | Để trống (`Asia/Ho_Chi_Minh`) | Có hiệu lực ngay (kể cả queue worker): giờ hiển thị/nhập trong Admin, email, số đơn theo tháng, kỳ báo cáo, giờ chạy lịch hằng đêm. Dữ liệu đã lưu (UTC) không đổi |
| `APP_SCHEDULE_TIMEZONE` | Không đặt (theo múi giờ cửa hàng) | Lịch hằng đêm (backup 02:00, đối soát 03:30/04:00); đặt thì cố định, không theo Admin |

Không đặt `VANI_OTP_LOG_SENDER=true` ở production (ghi OTP ra log).

**Storefront ngoài.** Đặt danh sách origin HTTPS trong `VANI_STOREFRONT_ALLOWED_ORIGINS` trước khi bật Headless. Origin HTTPS đã cấu hình bằng `VANI_STOREFRONT_URL` cũng được duyệt cho luồng nâng cấp. Admin lưu giá trị ưu tiên cho mode/URL, nhưng Laravel chỉ sinh link ra origin đã duyệt trên production. Toàn quyền `settings.manage` có thể đổi mode, origin và quản lý khóa.

- **Xoay khóa.** Trong Admin, bấm **Tạo khóa**, sao chép rồi bấm **Lưu**. Có thể nhập khóa tạo bằng `openssl rand -hex 32`. Cấp cùng giá trị qua secret manager thành `VANISHOP_STOREFRONT_KEY`, deploy Next.js và xác nhận thời điểm dùng gần nhất. Thu hồi khóa cũ trong Admin. Có thể dùng tối đa tám khóa đồng thời. Việc thu hồi khóa cuối giữ danh sách rỗng, kể cả khi môi trường còn cấu hình cũ.
- **Một nơi giữ khóa.** Bỏ `VANI_STOREFRONT_KEYS` khi đã đưa các khóa cần giữ vào Admin. Khóa từng xuất hiện trong chat hoặc log cần được thay mới.
- **Phạm vi tin cậy.** Hạn mức khóa chỉ áp dụng cho route GET/HEAD công khai của Core. Muốn dùng cho route đọc công khai khác, khai báo từng tên route trong `VANI_STOREFRONT_TRUSTED_READ_ROUTES`. Dùng IP/CIDR cụ thể cho `VANI_TRUSTED_PROXIES` và giới hạn đường vào origin. Nếu tin định danh lượt xem do BFF gửi, khai báo thêm proxy dành riêng cho BFF trong `VANI_STOREFRONT_VIEWER_PROXIES`. Ingress của Next.js phải ghi đè header IP riêng trước khi bật `VANISHOP_TRUSTED_CLIENT_IP_HEADER`.
- **Giám sát.** Kiểm tra `vani.storefront.server_key` trong Pulse theo nhóm `matched`, `invalid`, `missing`. Các nhóm chỉ thống kê luồng đọc đủ điều kiện. Dùng HTTPS giữa Next.js và VaniShop. Che `X-Vani-Storefront-Key` trong reverse proxy, APM và log request; đối chiếu bằng ID và thời điểm dùng trong Admin.

### Cache và SEO của storefront headless

- Đặt `VANI_STOREFRONT_REVALIDATE_URL=https://<storefront>/api/internal/revalidate` và bí mật ngẫu nhiên riêng cho `VANI_STOREFRONT_REVALIDATE_SECRET`. Trên Next.js đặt cùng giá trị cho `VANISHOP_REVALIDATE_SECRET`. Dùng queue worker đang chạy, scheduler và HTTPS ở production.
- Thân webhook là `{"resources": ["products", "menus"]}`: đoạn đầu đường dẫn sau `/api/storefront/v1/` của dữ liệu đã đổi; `["*"]` là tất cả. Client gắn nhãn cache theo đúng đoạn đó. Core và Next.js phải cùng bản vì bản trước gửi `tags`.
- Webhook dùng HMAC SHA-256 trên `timestamp.body`, với timestamp Unix giây. Next.js chỉ nhận chữ ký trong cửa sổ 5 phút. Job thử lại khi gửi lỗi; theo dõi queue thất bại. Cache theo TTL vẫn hoạt động khi chưa cấu hình webhook. Next.js nhiều instance cần chia sẻ cache hoặc đồng bộ tag giữa các instance.
- Khi nghiệm thu, đọc một trang sản phẩm trên Next để làm ấm cache, cập nhật mô tả thử nghiệm ở Admin, chờ queue xử lý rồi tải lại trang. Kiểm tra cả thay đổi menu hoặc trang chủ, và xác nhận `/robots.txt`, `/sitemap.xml` dùng origin production. Next hiện công bố sitemap của ngôn ngữ mặc định.
- Nếu Next vẫn trả nội dung cũ, kiểm tra Storefront API trước. Trên staging, chạy `php artisan vani:page-cache:invalidate` để xử lý lô đang chờ và `php artisan queue:failed` để xem lỗi gửi webhook. HTTP `204` xác nhận Next đã nhận và áp dụng tag trên máy chủ. Tải lại trang để kiểm tra bản mới vì webhook chạy ngoài phiên trình duyệt.

### Thông số thị trường và vận hành (0.3.41)

Core không ghi cứng các giá trị dưới đây — tất cả nằm trong `config/vanishop.php` (đổi bằng biến môi trường nếu có, không thì sửa file rồi `php artisan optimize`):

| Nhóm | Khoá | Mặc định |
|---|---|---|
| Thị trường | `locale.default` (`VANI_LOCALE`), `locale.supported` (`VANI_LOCALES`, phân tách dấu phẩy; Admin → Cài đặt → Cửa hàng bật/tắt thì thay), `locale.labels` | `vi`; chỉ `vi` (bật `en` khi bán tiếng Anh; test chạy `vi,en`) |
| | `locale.phone_policy` (`VANI_PHONE_POLICY`) | `vn` (plugin `vani.phone-vn`; tắt → vẫn nhận `0912…`, không kiểm đầu số, `vani:plugin:doctor` báo `phone_policy_inactive`) |
| | `locale.country`, `locale.calling_code` | `VN`; `84` (đổi cùng nhau) |
| | `locale.timezone` (Admin → Cài đặt → Cửa hàng đặt thì thay), `locale.formats.*` | `Asia/Ho_Chi_Minh`; `d/m/Y`, `d/m/Y H:i`… |
| | `locale.money.*` (dấu phân cách, ký hiệu), `currency` (`VANI_CURRENCY`) | `1.250.000 ₫`; `VND` |
| | `tax.calculator` | `vn_vat_inclusive` |
| Rate limit (request/phút/IP) | `rate_limits.storefront_api` (`VANI_RATE_STOREFRONT_API`), `storefront_trusted` (`VANI_RATE_STOREFRONT_TRUSTED`, theo khoá storefront — không theo IP), `cart_create`, `checkout`, `voucher`, `order_track`, `customer_auth`, `payment_callbacks`, `shipping_webhooks`, `integration_anonymous` | 240, 3000, 30, 20, 10, 10, 20, 600, 600, 60 |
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
| Đơn hàng & đổi trả | Tiền tố mã đơn, số ngày đổi trả, cho bấm "Đã nhận hàng" sau, giữ ảnh đổi trả, cảnh báo đơn tồn đọng sau, chính sách đổi trả, email nhận báo đơn mới | `VN`; 7; 5 ngày; 90 ngày; 24 giờ; `days_window`; trống (không báo) |
| Plugin → Phí giao cố định | Phí giao | 30.000 ₫ |
| Email gửi đi | SMTP, người gửi (`MAIL_*`) | theo `.env` |

Giới hạn cấu trúc (độ sâu danh mục, độ dài SKU, số khối trang chủ…) vẫn là hằng trong code — đổi chúng là đổi thiết kế, không phải vận hành.

## 3. Bố cục thư mục trên server

Deploy theo thư mục release + symlink (Deployer/Envoyer/script tương đương) để không downtime:

```text
/var/www/vanishop/
├── current -> releases/20261008-1030      # Nginx trỏ vào current/public
├── releases/20261008-1030/                # mã nguồn Core + vendor + public/build của bản này
│   └── custom/plugin/                     # repo vanishop-plugins, đúng commit của bản này (ADR-063)
└── shared/
    ├── .env                               # symlink vào mỗi release
    ├── storage/                           # symlink: release/storage → shared/storage
    └── public-cache/                      # symlink: release/public/cache → shared/public-cache
```

- `storage/` dùng chung giữa các release: log, file tạm, ảnh khi `VANI_MEDIA_DISK=public`, backup local.
- `public/cache` (ảnh thu nhỏ) nên dùng chung; nếu để riêng từng release thì mỗi lần deploy cache trống và ảnh được resize lại dần (chạy `vani:media:cache --warm` để tạo trước).
- `bootstrap/cache/` **không** dùng chung: mỗi release tự sinh bằng `php artisan optimize` (§5). `www-data` cần quyền ghi (§4.6).

## 4. Cài đặt lần đầu: từ VPS trắng đến mở bán

Cấu hình mẫu là **một VPS** chạy web, worker, cron, MySQL và Redis tuỳ chọn (`VANI_WEB_NODES=1`, [ADR-052](../19-adr/ADR-052-sme-load-targets.md)). Các bước viết cho **Ubuntu 24.04 LTS**; distro khác thì đổi lệnh cài gói cho phù hợp. Production và staging dùng MySQL managed ([ADR-060](../19-adr/ADR-060-launch-gates.md)): thay §4.4 bằng [§4.4a](#44a-mysql-managed-viettel-cloud). Trình tự từ lúc thuê máy tới lúc mở bán mềm, kèm bài đo và bảng nghiệm thu: [gate-a-runbook](gate-a-runbook.md).

Gợi ý cấu hình máy: tối thiểu 2 vCPU, 4 GB RAM, 60 GB SSD khi MySQL cùng máy. Đặt `pm.max_children` theo RAM (§12). Chọn nhà cung cấp tại Việt Nam ([ADR-018](../19-adr/ADR-018-infrastructure-vietnam.md)).

Thứ tự thực hiện:

| Bước | Việc | Mục |
|---|---|---|
| 1 | Hệ điều hành, user deploy, SSH, tường lửa, swap | §4.1 |
| 2 | PHP 8.4 + extension, Composer | §4.2 |
| 3 | Nginx + HTTPS | §4.3 |
| 4 | MySQL 8.4: managed, hoặc tự cài | §4.4a, §4.4 |
| 5 | Redis (tuỳ chọn khi một node) | §4.5 |
| 6 | Thư mục release, mã nguồn, `.env` | §4.6 |
| 7 | Cài ứng dụng (`vani:install`, Owner, `optimize`) | §4.7 |
| 8 | Queue worker (supervisor) + cron | §4.8 |
| 9 | Kiểm tra, giám sát, backup | §4.9 |
| 10 | Cấu hình cửa hàng trong Admin, đặt đơn thử | §4.10 |

### 4.0 Ba cách cài nhanh

Cả ba hỏi cùng một bộ thông tin (tên shop, địa chỉ, database, chủ shop), tự sinh `.env`, tạo bảng, cài plugin, tạo tài khoản chủ shop và đổi đường dẫn Admin. Không sửa file nào bằng tay. Các bước chi tiết từ §4.1 dành cho người muốn tự làm từng phần.

| Máy của bạn | Dùng | Trình cài lo cả máy chủ |
|---|---|---|
| cPanel, hosting, hoặc VPS đã có web server | Trang `/install` trên trình duyệt | Không |
| VPS Ubuntu 24.04 trắng | `sudo bash scripts/install.sh` | Có: PHP, Nginx, MySQL, HTTPS, worker, cron |
| Máy đã có PHP và MySQL, quen dòng lệnh | `php artisan vani:setup` | Không |

**Trang `/install`:**

1. Tạo một database **MySQL 8** trống và một tài khoản có toàn quyền trên đó. MariaDB không dùng được (chỉ mục tìm kiếm cần bộ tách từ `ngram`); nhiều gói cPanel chạy MariaDB, hãy hỏi nhà cung cấp trước khi mua.
2. Chọn PHP 8.4 có đủ extension (§4.2) và bật SSL cho tên miền.
3. Trên máy của bạn, chạy `bash scripts/package.sh` để có file zip kèm sẵn thư viện và giao diện đã build. Tải lên thư mục home của hosting (không để trong `public_html`) rồi giải nén, được thư mục `vanishop`. Cửa hàng ở Việt Nam clone `custom/plugin` (§4.7) **trước** khi đóng gói.
4. Trỏ document root của tên miền vào `vanishop/public`, không trỏ vào thư mục mã nguồn. Hosting không cho đổi document root của tên miền chính thì nhờ nhà cung cấp.
5. Mở tên miền, điền form, bấm **Cài đặt**. Bị ngắt giữa chừng thì mở lại và nhập đúng thông tin database cũ để cài tiếp.
6. Thêm ba lệnh cron trang cuối in ra, cất file `.env`, điền tài khoản gửi email ở Admin → Cài đặt → Email gửi đi.

Bản vừa tải lên mà chưa cài thì **ai mở tên miền trước cũng cài được**, nên cài ngay sau khi tải lên. Cài xong, trang tự đóng (404) và ghi dấu `storage/app/vanishop-installed`; giữ file này để trang không mở lại khi mất `.env`. Cron và sao lưu cần PHP dòng lệnh cho phép `proc_open`; trang cài đặt tự hỏi PHP dòng lệnh và báo nếu sai phiên bản, thiếu extension hoặc bị chặn. Hosting chặn hàm `pcntl` thì worker và lịch vẫn chạy (`bootstrap/signals.php`) nhưng không tự ngắt được việc bị treo. Ba lệnh cron ghi kết quả lượt gần nhất vào `storage/logs/cron-schedule.log`, `cron-queue.log`, `cron-queue-bulk.log`.

**`scripts/package.sh`:** đóng gói commit hiện tại, nên `.env`, ảnh và file chưa commit không lọt vào gói. Cần git, PHP 8.4, Composer, npm, zip trên máy đóng gói. Cờ: `--output`, `--no-plugins`. Gói dành cho lần cài mới; cập nhật cửa hàng đang chạy cũng dùng gói này nhưng theo [§5.3](#53-cập-nhật-trên-cpanel), không giải nén đè và cần dòng lệnh.

**`scripts/install.sh`:** lấy mã nguồn về VPS rồi chạy script từ thư mục đó bằng root; script hỏi những gì còn thiếu. Chạy không cần hỏi: xem các cờ ở đầu file. Bị ngắt thì chạy lại để cài tiếp. Cập nhật bản mới về sau theo [§5.2](#52-cập-nhật-trên-vps).

**`vani:setup`:** hỏi từng mục, hoặc nhận qua tham số (§14.1).

### 4.1 Hệ điều hành

Đăng nhập bằng root lần đầu:

```bash
apt update && apt -y upgrade
timedatectl set-timezone Asia/Ho_Chi_Minh        # giờ log hệ thống; ứng dụng lưu UTC, giờ hiển thị theo Admin
apt -y install unattended-upgrades ufw fail2ban git unzip curl acl
dpkg-reconfigure -plow unattended-upgrades       # tự cài bản vá bảo mật

adduser deploy                                   # user deploy mã nguồn, không chạy PHP-FPM
usermod -aG www-data deploy
mkdir -p /home/deploy/.ssh && cp ~/.ssh/authorized_keys /home/deploy/.ssh/
chown -R deploy:deploy /home/deploy/.ssh && chmod 700 /home/deploy/.ssh
```

Tắt đăng nhập SSH bằng mật khẩu và root trong `/etc/ssh/sshd_config` (`PasswordAuthentication no`, `PermitRootLogin no`), rồi chạy `systemctl reload ssh`. Kiểm tra đăng nhập được bằng `deploy` trước khi đóng phiên root.

```bash
ufw allow OpenSSH && ufw allow 80,443/tcp
ufw enable                                       # chỉ mở 22/80/443; MySQL, Redis không mở ra Internet (§11)

fallocate -l 2G /swapfile && chmod 600 /swapfile && mkswap /swapfile && swapon /swapfile
echo '/swapfile none swap sw 0 0' >> /etc/fstab  # tránh OOM kill worker giữa job (§6 "Một lệnh không chạy nữa")
```

### 4.2 PHP 8.4 và Composer

Ubuntu 24.04 chưa có PHP 8.4 trong kho chính, nên cài từ PPA `ondrej/php`. Bản vá phải là **8.4.28 trở lên** (§1).

```bash
add-apt-repository -y ppa:ondrej/php && apt update
apt -y install php8.4-fpm php8.4-cli php8.4-mysql php8.4-redis php8.4-mbstring php8.4-intl \
  php8.4-bcmath php8.4-zip php8.4-xml php8.4-curl php8.4-gd php8.4-imagick php8.4-opcache
php -v                                            # phải ≥ 8.4.28

curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer
```

Tạo `/etc/php/8.4/fpm/conf.d/99-vanishop.ini`. Cấu hình CLI (cron, worker) không cần OPcache:

```ini
expose_php = Off
memory_limit = 512M
upload_max_filesize = 110M      ; ≥ VANI_MEDIA_MAX_VIDEO_KB (mặc định 100 MB) — §5 lưu ý 12
post_max_size = 120M
max_execution_time = 60
date.timezone = UTC

opcache.enable = 1
opcache.memory_consumption = 256
opcache.interned_strings_buffer = 32
opcache.max_accelerated_files = 50000
opcache.validate_timestamps = 0  ; deploy phải reload PHP-FPM (§5)
realpath_cache_size = 4096K
realpath_cache_ttl = 600
```

Trong pool `/etc/php/8.4/fpm/pool.d/www.conf`, giữ `user = www-data` và `listen = /run/php/php8.4-fpm.sock`, rồi đặt:

```ini
listen.backlog = 1024
pm = dynamic
pm.max_children = 20            ; ≈ RAM dành cho PHP ÷ 60–100 MB (§12)
pm.start_servers = 4
pm.min_spare_servers = 2
pm.max_spare_servers = 8
pm.max_requests = 1000
```

Trong `/etc/php/8.4/fpm/php-fpm.conf`, mục `[global]`, đặt `process_control_timeout = 30s`. Mặc định là `0`: mỗi lần `systemctl reload` khi deploy cắt ngang request đang chạy và khách nhận lỗi 502.

Chạy `systemctl restart php8.4-fpm`. Cấu hình mẫu tương ứng nằm ở `docker/php.ini` và `docker/php-fpm.conf`.

### 4.3 Nginx và HTTPS

```bash
apt -y install nginx certbot python3-certbot-nginx
rm /etc/nginx/sites-enabled/default
```

Tạo `/etc/nginx/sites-available/vanishop` theo mẫu §7, đổi `server_name` và tạm thời dùng `listen 80;`. Sau đó:

```bash
ln -s /etc/nginx/sites-available/vanishop /etc/nginx/sites-enabled/
nginx -t && systemctl reload nginx
certbot --nginx -d ten-mien -d www.ten-mien      # thêm khối 443 + chuyển hướng 80 → 443, tự gia hạn bằng systemd timer
```

Kiểm tra lại sau certbot: `client_max_body_size` ≥ `post_max_size`, và `location /cache/` vẫn dùng `try_files $uri /index.php?$query_string` (§5 lưu ý 7). Thêm HSTS `add_header Strict-Transport-Security "max-age=31536000" always;` sau khi HTTPS đã chạy ổn.

### 4.4 MySQL 8.4

Ubuntu 24.04 chỉ có MySQL 8.0, nên cài 8.4 LTS từ kho APT chính thức của MySQL: tải gói `mysql-apt-config` ở dev.mysql.com/downloads/repo/apt, chọn `mysql-8.4-lts`.

```bash
dpkg -i mysql-apt-config_*.deb && apt update
apt -y install mysql-server mysql-client          # client cùng phiên bản server, cần cho backup và vani:backup:drill (§9)
mysql_secure_installation
```

Tạo DB và user riêng. Dùng `utf8mb4`, không dùng root:

```sql
CREATE DATABASE vanishop CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'vanishop'@'localhost' IDENTIFIED BY '<mật khẩu mạnh>';
GRANT ALL PRIVILEGES ON vanishop.* TO 'vanishop'@'localhost';
-- Cho vani:backup:drill tạo/xoá DB tạm vanishop_drill_* (§9), không cấp CREATE/DROP toàn cục:
GRANT ALL PRIVILEGES ON `vanishop\_drill\_%`.* TO 'vanishop'@'localhost';
FLUSH PRIVILEGES;
```

Trong `/etc/mysql/mysql.conf.d/mysqld.cnf`, giữ `bind-address = 127.0.0.1`. Đặt `innodb_buffer_pool_size` khoảng 40–50% RAM khi MySQL dùng chung máy với PHP, rồi chạy `systemctl restart mysql`. Bật binlog row-based nếu cần PITR ([operations §8](operations.md)). Trong `.env`, dùng `DB_SOCKET=/var/run/mysqld/mysqld.sock` thay cho `127.0.0.1` (§2, cột `DB_*`).

### 4.4a MySQL managed (Viettel Cloud)

Máy chủ ứng dụng và DB ở **Viettel Cloud** ([ADR-018](../19-adr/ADR-018-infrastructure-vietnam.md#nhà-cung-cấp-đã-chọn)). Staging chạy bằng Docker ([§13](#13-staging-và-dev-bằng-docker), Owner 2026-12-22), nên PITR, mạng riêng và độ trễ tới DB chỉ kiểm được trên chính hạ tầng Viettel: nghiệm thu ở cuối mục này làm **sau khi dựng production và trước khi nhận đơn thật**.

**Tạo ở trang quản trị của nhà cung cấp**

1. Mạng riêng (VPC) và một subnet. Cloud Server Ubuntu 24.04 và instance MySQL cùng mạng, cùng trung tâm dữ liệu.
2. Cloud Server: khởi điểm 4 vCPU, 8 GB RAM, SSH bằng khoá. Mở 80 và 443; cổng 22 chỉ cho IP quản trị.
3. MySQL: bản **8.4**, khởi điểm 4 vCPU, 8 GB RAM, chỉ có địa chỉ mạng riêng. Bật sao lưu tự động và PITR. Tường lửa chỉ nhận cổng DB từ Cloud Server.
4. Object Storage: một bucket ảnh; một bucket backup **khác vùng** hoặc khác nhà cung cấp, chặn đọc công khai, bật versioning. Mỗi bucket một khoá truy cập riêng.

**Tạo DB và tài khoản ứng dụng** từ Cloud Server, đăng nhập bằng tài khoản quản trị của instance:

```sql
CREATE DATABASE vanishop CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'vanishop'@'<ip-riêng-của-cloud-server>' IDENTIFIED BY '<mật khẩu mạnh>';
GRANT ALL PRIVILEGES ON vanishop.* TO 'vanishop'@'<ip-riêng-của-cloud-server>';
GRANT ALL PRIVILEGES ON `vanishop\_drill\_%`.* TO 'vanishop'@'<ip-riêng-của-cloud-server>';
```

**Kiểm instance trước khi cài ứng dụng.** Khác cột "Cần" thì dừng và hỏi nhà cung cấp:

```sql
SELECT VERSION(), @@gtid_mode, @@log_bin, @@binlog_format, @@innodb_flush_log_at_trx_commit, @@sync_binlog, @@max_connections;
```

| Giá trị | Cần | Vì sao |
|---|---|---|
| `VERSION()` | `8.4.x` | CI kiểm trên 8.4 |
| `log_bin` / `binlog_format` | `1` / `ROW` | Điều kiện của PITR |
| `innodb_flush_log_at_trx_commit` / `sync_binlog` | `1` / `1` | Đơn đã báo thành công không mất khi máy DB mất điện |
| `gtid_mode` | `ON` hoặc `OFF` | `ON` thì phải đặt `DB_DUMP_GTID_PURGED=OFF`, không thì `backup:run` lỗi thiếu quyền `RELOAD` |
| `max_connections` | Lớn hơn `pm.max_children` + số worker + 20 | Không cạn kết nối khi đông khách |

Cài `mysql-client` 8.4 trên Cloud Server từ kho APT ở §4.4 (không cài `mysql-server`). Trong `.env`, bỏ `DB_SOCKET` và đặt:

```dotenv
DB_HOST=<địa chỉ riêng của instance>
DB_PORT=<cổng>
DB_DUMP_GTID_PURGED=OFF               # chỉ khi gtid_mode = ON
MYSQL_ATTR_SSL_CA=/etc/ssl/<ca>.pem   # khi nhà cung cấp cấp chứng chỉ
VANI_BACKUP_DISKS=s3_backup
VANI_BACKUP_S3_BUCKET=<bucket backup>
VANI_BACKUP_S3_ENDPOINT=https://...   # khi khác endpoint của bucket ảnh; kèm _REGION, _KEY, _SECRET, _PATH_STYLE
```

Sau đó làm tiếp từ §4.5. **Nghiệm thu trước khi nhận đơn thật:**

1. `vani:production:check --runtime` và `vani:security:check` không có lỗi.
2. `backup:run` rồi `vani:backup:drill --fresh --with-files` đạt. Khi thiếu quyền `PROCESS`, `mysqldump` in lỗi "dump tablespaces" nhưng bản dump vẫn đủ.
3. PITR ra **instance mới**, đo RPO và RTO: [gate-a-runbook §5](gate-a-runbook.md#5-bước-3-đo-khôi-phục).
4. Đo tải mức mở bán mềm trên DB nháp: [gate-a-runbook §4](gate-a-runbook.md#4-bước-2-đo-tải). Xong thì để trống `VANI_LOAD_TEST_IPS`.

### 4.5 Redis (tuỳ chọn)

Một node chạy được không cần Redis (cache, session, queue đều `database`). Redis chỉ nên cài để làm `PULSE_INGEST_DRIVER=redis` (§2). Nhiều node thì Redis là bắt buộc.

```bash
apt -y install redis-server
```

Trong `/etc/redis/redis.conf` đặt `bind 127.0.0.1 -::1`, `requirepass <mật khẩu>`, `maxmemory 512mb` và `maxmemory-policy noeviction` vì instance này giữ queue/session (§1 "Bố trí Redis"). Chạy `systemctl restart redis-server`, sau đó đặt `REDIS_PASSWORD` trong `.env`. `vani:security:check` báo lỗi nếu policy sai.

#### Chuyển từ queue `database` sang Redis + Horizon

Làm khi có từ hai web node, hoặc khi đo tải cho thấy MySQL nghẽn vì queue, cache. Một node chưa cần: Redis dừng thì cửa hàng lỗi 500 ([ADR-056](../19-adr/ADR-056-redis-without-fallback.md)). Chọn lúc vắng khách. Worker cũ luôn đọc queue `database` (lệnh ghi rõ `queue:work database`), nên cho chạy song song với Horizon tới khi hết việc cũ.

1. Cài và cấu hình Redis như trên. Admin → Tác vụ vận hành → **Việc nền bị lỗi**: xử lý hết danh sách, vì việc cũ bấm *Chạy lại* vẫn về queue `database`.
2. Sửa `.env`:

   ```dotenv
   REDIS_PASSWORD=...
   QUEUE_CONNECTION=redis
   CACHE_STORE=redis                # cache ở DB 1, queue ở DB 0 (REDIS_CACHE_DB khác REDIS_DB)
   HORIZON_PRIMARY_PROCESSES=2      # VPS 4 GB; mặc định 6, mỗi tiến trình khoảng 85 MB
   PULSE_ENABLED=true
   PULSE_INGEST_DRIVER=redis
   ```

   `SESSION_DRIVER` để `database` cũng được; đổi sang `redis` thì nhân viên và khách phải đăng nhập lại.
3. Tạo `/etc/supervisor/conf.d/vanishop-horizon.conf` với chương trình `vanishop-horizon` ở [§6](#6-tiến-trình-nền). Để riêng file vì `scripts/install.sh` ghi lại `vanishop.conf` khi chạy lại.
4. Nạp cấu hình mới:

   ```bash
   cd /var/www/vanishop/current
   php artisan optimize && php artisan vani:security:check
   sudo systemctl reload php8.4-fpm
   sudo supervisorctl reread && sudo supervisorctl update          # mở Horizon
   sudo supervisorctl restart vanishop-queue:* vanishop-queue-bulk:*   # worker cũ nạp cấu hình mới, làm nốt việc trong database
   ```

   Dùng `supervisorctl restart`, không dùng `queue:restart`: lệnh đó báo qua cache, mà worker cũ còn đọc cache cũ.
5. Chờ queue `database` về 0 ở mọi hàng, kể cả việc hẹn giờ:

   ```bash
   php artisan queue:monitor database:notifications,database:fulfillment,database:default,database:catalog-sync,database:low,database:bulk
   ```

6. Tắt worker cũ: `sudo supervisorctl stop vanishop-queue:* vanishop-queue-bulk:*`, rồi đặt `autostart=false` cho hai chương trình đó trong `vanishop.conf` để chúng không mở lại khi khởi động máy.
7. Kiểm tra: `php artisan vani:production:check --runtime` (mục `queue_worker` đạt), đặt một đơn thử và xem email. Từ nay deploy dùng `horizon:terminate` thay `queue:restart`.

Quay lại `database`: làm ngược, trả ba biến về `database`, chờ Horizon xử lý hết việc rồi mới tắt. Chạy lại `vani:setup --force` giữ nguyên các lựa chọn này.

### 4.6 Thư mục release, mã nguồn và `.env`

Bố cục theo §3. Tạo một lần với user root:

```bash
mkdir -p /var/www/vanishop/{releases,shared/storage,shared/public-cache}
chown -R deploy:www-data /var/www/vanishop
chmod -R 2775 /var/www/vanishop/shared
setfacl -R -m u:www-data:rwX -m d:u:www-data:rwX /var/www/vanishop/shared   # PHP-FPM, worker, cron đều ghi được
```

Tạo release đầu tiên với user `deploy`. Asset Vite build ở CI hoặc máy dev (`npm ci && npm run build`) từ **đúng cặp Core và plugin** của release, rồi chép `public/build` lên. Build khi thiếu `custom/plugin` thì trang Admin của plugin không mở được. Máy chủ không cần Node.js (§1).

```bash
REL=/var/www/vanishop/releases/$(date +%Y%m%d-%H%M)
# Bản phát hành là một commit của vanishop-plugins; CORE_REF trong đó chọn commit Core (§5 lưu ý 0)
git clone <repo-plugin> $REL.plugin
git -C $REL.plugin checkout --detach <SHA-hoặc-tag-của-plugin>
git clone <repo-core> $REL
git -C $REL checkout --detach "$(cat $REL.plugin/CORE_REF)"
mv $REL.plugin $REL/custom/plugin
cd $REL
scripts/ci/deploy-gate.sh || exit 1
composer install --no-dev --optimize-autoloader --no-interaction
rsync -a <máy-build>:public/build/ public/build/      # hoặc giải nén artifact CI

cp .env.example ../../shared/.env                     # chỉ lần đầu
ln -sfn ../../shared/.env .env
rm -rf storage && ln -s ../../shared/storage storage
rm -rf public/cache && ln -s ../../../shared/public-cache public/cache
mkdir -p storage/{app/public,framework/{cache,sessions,views},logs}
mkdir -p public/plugins && setfacl -R -m u:www-data:rwX,u:deploy:rwX,d:u:www-data:rwX,d:u:deploy:rwX bootstrap/cache public/plugins
```

Lệnh `setfacl` phải chạy cho **mỗi release**: mã nguồn thuộc user `deploy`, còn PHP-FPM, worker và cron (`www-data`) ghi lại `bootstrap/cache` và `public/plugins` khi cài, bật, tắt plugin hoặc đổi đường dẫn Admin. Thiếu quyền này thì các thao tác đó trong Admin bị từ chối.

Sửa `/var/www/vanishop/shared/.env` theo bảng §2. Tối thiểu cần các biến sau cho một node:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://ten-mien
LOG_STACK=json
LOG_LEVEL=info
DB_SOCKET=/var/run/mysqld/mysqld.sock
DB_DATABASE=vanishop
DB_USERNAME=vanishop
DB_PASSWORD=...
VANI_WEB_NODES=1
CACHE_STORE=database
SESSION_DRIVER=database
QUEUE_CONNECTION=database
SESSION_SECURE_COOKIE=true
VANI_HEALTH_TOKEN=...                 # openssl rand -hex 32
VANI_ALERT_EMAILS=truc@ten-mien
VANI_BACKUP_DISKS=s3_backup           # + VANI_BACKUP_S3_BUCKET, AWS_* (bucket khác vùng)
BACKUP_ARCHIVE_PASSWORD=...
MAIL_MAILER=smtp                      # + MAIL_* (hoặc đặt ở Admin → Cài đặt → Email gửi đi)
PULSE_INGEST_DRIVER=redis             # khi đã cài Redis (§4.5)
VANI_INSTALL_PLUGINS=...              # danh sách plugin mở bán, xem dưới
```

Phân quyền file `.env`: `chown deploy:www-data shared/.env && chmod 640 shared/.env`.

### 4.7 Cài ứng dụng

Chạy trong thư mục release, bằng user `deploy`. Cron và worker chạy bằng `www-data` (§4.8).

```bash
php artisan key:generate                # chỉ lần đầu, rồi cất APP_KEY vào kho bí mật — đổi key là mất secret plugin (§5 lưu ý 11)
php artisan vani:install                # migrate + cài/bật plugin hệ thống (COD, chuyển khoản, phí giao, trang nội dung, trình soạn thảo, khối trang chủ) + VANI_INSTALL_PLUGINS + tạo "Kho chính"
php artisan vani:staff:create-owner owner@ten-mien "Tên chủ shop"   # hỏi mật khẩu; tài khoản Owner đầu tiên
php artisan storage:link                # chỉ khi VANI_MEDIA_DISK=public
php artisan vani:admin-path quan-tri-xxxx   # đổi đường dẫn Admin khỏi "admin" (ADR-020)
php artisan optimize                    # config/route/view/event cache + vani:plugin:cache
php artisan vani:plugin:doctor          # phải sạch lỗi (mã thoát 0)
php artisan vani:security:check         # phải sạch lỗi
php artisan vani:production:check       # mã thoát 0 mới chuyển traffic

ln -sfn $REL /var/www/vanishop/current
sudo systemctl reload php8.4-fpm
```

Cửa hàng ở Việt Nam bắt buộc có `custom/plugin`: VAT, danh mục tỉnh/phường, luật số điện thoại và quy định pháp luật Việt Nam nằm ở đó ([ADR-064](../19-adr/ADR-064-market-plugins-optional.md)). **Phải ghi** `vani.tax-vn-vat`, `vani.provinces-vn`, `vani.phone-vn`, `vani.compliance-vn` vào `VANI_INSTALL_PLUGINS`; thiếu `vani.tax-vn-vat` thì đơn không có VAT và `vani:plugin:doctor` cảnh báo `tax_calculator_inactive`.

`VANI_INSTALL_PLUGINS` chứa các plugin cửa hàng chọn sẵn khi dựng hệ thống. Ghi id plugin, phân tách bằng dấu phẩy. Danh sách mở bán SME có ở [go-live-sme §2](../20-roadmap/go-live-sme.md#2-ma-trận-plugin-lúc-mở-bán) và trong `.env.example`. Khi chạy lại, plugin đã có bản ghi được giữ nguyên, kể cả plugin đang tắt. Muốn bật thêm plugin về sau, chạy `vani:plugin:install <id>` rồi `vani:plugin:enable <id>`, sau đó cấu hình ở Admin → Cài đặt.

**Không chạy ở production:** `migrate:fresh`, `migrate:refresh`, `db:seed`. `DemoSeeder` cũng tự từ chối khi `APP_ENV=production`.

### 4.8 Queue worker và cron

```bash
apt -y install supervisor
```

Chép hai chương trình `vanishop-queue` và `vanishop-queue-bulk` ở §6 vào `/etc/supervisor/conf.d/vanishop.conf`. Nhiều node thì dùng `vanishop-horizon`. Sau đó:

```bash
supervisorctl reread && supervisorctl update && supervisorctl status
sudo crontab -u www-data -e             # thêm đúng một dòng cron ở §6 (user www-data, không dùng root)
```

User `deploy` cần chạy được `systemctl reload php8.4-fpm` và `supervisorctl restart vanishop-*` khi deploy. Cấp quyền hẹp trong `/etc/sudoers.d/deploy`, không cấp sudo toàn quyền.

### 4.9 Kiểm tra, giám sát và backup

```bash
php artisan schedule:list                               # đủ lịch (§6), giờ in theo UTC
php artisan vani:production:check --runtime             # sau khi worker và cron đã chạy ít nhất 1–2 phút
curl -fsS -H "X-Health-Token: $TOKEN" https://ten-mien/health
php artisan backup:run && php artisan vani:backup:drill --fresh --with-files   # backup đầu tiên + diễn tập khôi phục (§9)
php artisan vani:alerts:check --dry-run                 # xem cảnh báo nào sẽ gửi
```

- Đăng ký một dịch vụ giám sát ngoài gọi `/health` mỗi 1–5 phút (§12), kiểm cả nội dung `"status":"ok"`: cron chết thì `/health` vẫn trả HTTP 200 ([gate-a-runbook §6](gate-a-runbook.md#6-bước-5a-thử-cảnh-báo)). Khi máy chủ chết, không còn gì trong máy tự gửi cảnh báo.
- Logrotate cho `/var/www/vanishop/shared/storage/logs/*.log`: `daily`, `rotate 14`, `compress`, `copytruncate`.

### 4.10 Cấu hình cửa hàng và đặt đơn thử

Đăng nhập Admin tại `https://ten-mien/<đường dẫn Admin>` bằng tài khoản Owner rồi làm lần lượt:

1. Admin → Cài đặt → Cửa hàng: tên shop, thông tin pháp lý, múi giờ.
2. Admin → Cài đặt → Email gửi đi: SMTP, rồi bấm gửi thử. Đặt email nhận báo **đơn mới**, **yêu cầu đổi/trả**, **khoản hoàn chờ chuyển** ở Đơn hàng & đổi trả và **hàng sắp hết** ở Tồn kho.
3. Thanh toán và giao hàng ở Admin → Plugin: bật cổng, phí giao. Chuyển khoản: chọn ngân hàng, nhập tài khoản, đặt một đơn thử rồi **quét mã QR bằng ứng dụng ngân hàng thật**, kiểm đúng tên chủ tài khoản, số tiền, mã đơn trước khi mở bán.
4. Mời nhân viên theo vai trò ([hướng dẫn nhân viên](../../modules/Extension/resources/guides/vi/1-staff.md), xem trong Admin → **Hướng dẫn**).
5. Nhập dữ liệu thật: danh mục, sản phẩm, tồn kho.
6. Chạy `php artisan vani:media:cache --warm` để tạo trước ảnh thu nhỏ.
7. Đặt một đơn COD với sản phẩm thử, kiểm tra email và trạng thái đơn, rồi huỷ đơn (checklist §10).

Các lần cập nhật sau dùng quy trình deploy §5.

## 5. Quy trình mỗi lần deploy

Mục này dành cho **cập nhật** cửa hàng đang chạy. Cài lần đầu: [§4.0](#40-ba-cách-cài-nhanh).

| Máy chủ | Làm theo | Gián đoạn |
|---|---|---|
| VPS có bố cục `current` → `releases/` (cài bằng `scripts/install.sh` hoặc §4) | [§5.1](#51-chuẩn-bị-gói-trên-máy-của-bạn) rồi [§5.2](#52-cập-nhật-trên-vps) | Không, nếu migration tương thích |
| cPanel, hosting | [§5.1](#51-chuẩn-bị-gói-trên-máy-của-bạn) rồi [§5.3](#53-cập-nhật-trên-cpanel) | Vài phút ở chế độ bảo trì |
| VPS lấy mã nguồn bằng git ngay trên máy chủ | [§5.4](#54-vps-dựng-bản-mới-từ-git-trên-máy-chủ) | Không, nếu migration tương thích |

Trước khi làm, với cả ba cách:

- Đọc các thay đổi mới trong [CHANGELOG](../04-extension/CHANGELOG-extension.md) và các [lưu ý](#lưu-ý-khi-deploy). Bản mới đổi định dạng dữ liệu mà bản cũ không đọc được thì theo [deploy bảo trì](#nâng-qua-migration-đổi-định-dạng-bộ-sưu-tập).
- Có bản sao lưu database mới, đã tải được về nơi khác. Migration không tự lùi khi quay về mã cũ.
- Không chạy tay `php artisan queue:work` để thay worker. Trên VPS, supervisor giữ worker chạy; trên cPanel, cron mở worker mỗi phút ([§6](#6-tiến-trình-nền)).

### 5.1 Chuẩn bị gói trên máy của bạn

Gói zip có sẵn thư viện PHP và giao diện đã build, nên máy chủ không cần Composer, Node hay git. Cùng một gói dùng cho cả VPS và cPanel. Máy đóng gói cần git, PHP 8.4, Composer, npm, zip.

```bash
git checkout --detach "$(cat custom/plugin/CORE_REF)"   # cặp Core + plugin đã qua CI cùng nhau
scripts/ci/deploy-gate.sh && bash scripts/package.sh     # in ra đường dẫn vanishop-<ngày>-<commit>.zip
```

Cổng deploy không đạt thì không đóng gói (lưu ý 0). Đóng gói xong chạy `git checkout main` để trở lại nhánh làm việc. Cửa hàng không dùng plugin tuỳ chọn: bỏ dòng đầu, thêm `--core-only` cho `deploy-gate.sh` và `--no-plugins` cho `package.sh`. Cửa hàng đang bật plugin tuỳ chọn mà gói thiếu chúng thì `vani:install` dừng trước khi đổi database.

### 5.2 Cập nhật trên VPS

**1. Tải gói lên**, từ máy của bạn:

```bash
scp vanishop-<ngày>-<commit>.zip <tài-khoản>@<ip-máy-chủ>:/tmp/
```

**2. Dựng bản mới cạnh bản đang chạy.** SSH vào máy chủ, chuyển sang user `deploy` (`sudo -u deploy -H bash`). Khách vẫn dùng bản cũ trong suốt bước này.

```bash
BASE=/var/www/vanishop
REL=$BASE/releases/$(date +%Y%m%d-%H%M%S)
mkdir -p $REL.tmp && unzip -q /tmp/vanishop-<ngày>-<commit>.zip -d $REL.tmp && mv $REL.tmp/vanishop $REL && rmdir $REL.tmp
cd $REL

ln -sfn ../../shared/.env .env
rm -rf storage && ln -s ../../shared/storage storage
rm -rf public/cache && ln -s ../../../shared/public-cache public/cache
ln -sfn ../storage/app/public public/storage       # ảnh tải lên khi VANI_MEDIA_DISK=public; thiếu thì ảnh 404
mkdir -p public/plugins
setfacl -R -m u:www-data:rwX,u:deploy:rwX,d:u:www-data:rwX,d:u:deploy:rwX bootstrap/cache public/plugins
```

`rm -rf storage` chỉ xoá thư mục trống đi kèm gói. Chỉ chạy trong thư mục bản mới, không chạy trong `current` hay `shared`.

**3. Cập nhật database và kiểm tra**, vẫn trong thư mục bản mới:

```bash
php artisan backup:run --only-db        # sao lưu ngay trước khi đổi database
php artisan migrate:status | grep Pending   # xem trước migration Core sắp chạy; không in gì là không có
php artisan vani:install
php artisan vani:plugin:doctor          # báo upgrade_pending hoặc migrations_pending thì chạy dòng dưới cho từng plugin
php artisan vani:plugin:upgrade <id>
php artisan optimize                    # bắt buộc (lưu ý 1)
php artisan vani:production:check
```

Lệnh nào báo lỗi thì **dừng ở đây**: `current` chưa đổi, khách vẫn dùng bản cũ. Riêng lỗi `backup_destination` có từ trước do chưa đặt nơi sao lưu ngoài máy chủ: xử lý theo [§9](#9-sao-lưu--khôi-phục), bản mới không gây ra lỗi này.

**4. Chuyển khách sang bản mới.** Hai dòng `sudo` chạy bằng tài khoản có quyền sudo, hoặc bằng `deploy` nếu đã cấp quyền hẹp (§4.8).

```bash
ln -sfn releases/$(basename $REL) $BASE/current     # user deploy
sudo systemctl reload php8.4-fpm                    # bỏ mã cũ trong OPcache
php artisan queue:restart                           # worker làm nốt việc dở rồi nạp mã mới; dùng Horizon: horizon:terminate
php artisan vani:page-cache:invalidate --all        # lưu ý 14
```

**5. Kiểm tra** sau khoảng một phút:

```bash
php artisan vani:production:check --runtime
sudo supervisorctl status                           # mọi dòng vanishop phải RUNNING
```

Mở trang chủ, một sản phẩm có ảnh, trang thanh toán và Admin. Cron không cần khởi động lại vì trỏ vào `current`. Xong thì xoá file zip trong `/tmp`, giữ 5 bản gần nhất trong `releases/`.

**Bản mới lỗi:** làm theo [§8](#8-rollback).

### 5.3 Cập nhật trên cPanel

Cần **cPanel → Terminal** hoặc SSH; hosting không có cả hai thì hỏi nhà cung cấp, vì cập nhật phải chạy lệnh. **Không giải nén gói mới đè lên `vanishop` đang chạy**: file đã bỏ ở bản mới vẫn còn lại và có thể gây lỗi.

Các lệnh dưới đây giả định mã nguồn ở `~/vanishop` như trang cài đặt hướng dẫn. Dùng đúng chương trình PHP trong các dòng cron đã thêm lúc cài; lệnh `php` của Terminal có thể là phiên bản khác:

```bash
crontab -l | grep artisan                           # xem đường dẫn PHP, vd. /opt/cpanel/ea-php84/root/usr/bin/php
PHP=/opt/cpanel/ea-php84/root/usr/bin/php
$PHP -v                                             # phải là 8.4
```

**1. Tải gói lên và giải nén sang thư mục riêng.** Tải zip vào thư mục home bằng File Manager, rồi:

```bash
cd ~
mkdir vanishop-moi && unzip -q vanishop-<ngày>-<commit>.zip -d vanishop-moi
ls vanishop-moi/vanishop/custom/plugin              # cửa hàng dùng plugin tuỳ chọn thì phải có
```

**2. Sao lưu database:** cPanel → Backup → tải bản MySQL về máy.

**3. Bật bảo trì và chờ việc nền xong:**

```bash
(cd vanishop && $PHP artisan down --retry=60)
ps -u "$USER" -o etime,args | grep '[a]rtisan'      # chạy lại tới khi không còn dòng nào quá 1 phút (cột đầu là phút:giây)
```

Khi đang bảo trì, cron vẫn mở worker mỗi phút; các worker này không nhận việc và tự thoát trong một phút, nên luôn thấy vài dòng mới là bình thường. Dòng chạy lâu hơn là việc đang làm dở, ví dụ nhập file, có thể mất tới 10 phút.

**4. Đổi thư mục.** Chép nguyên khối; `&&` giúp dừng ngay khi có lỗi. `.env` phải có ở bản mới trước khi đổi, nếu không trang `/install` sẽ mở ra cho người lạ.

```bash
N=vanishop-moi/vanishop
cp -p vanishop/.env $N/.env &&
  ln -s ../storage/app/public $N/public/storage &&
  { [ ! -d vanishop/public/cache ] || { rm -rf $N/public/cache && mv vanishop/public/cache $N/public/cache; }; } &&
  rm -rf $N/storage && mv vanishop/storage $N/storage &&
  mv vanishop vanishop-cu && mv $N vanishop && rmdir vanishop-moi
```

Ảnh, log, phiên bảo trì nằm trong `storage` nên đi theo sang bản mới. Tên thư mục giữ nguyên `vanishop`, nên Document Root và cron không phải sửa.

**5. Cập nhật database và mở lại cửa hàng:**

```bash
cd ~/vanishop
$PHP artisan vani:install
$PHP artisan vani:plugin:doctor                     # báo upgrade_pending hoặc migrations_pending thì chạy dòng dưới cho từng plugin
$PHP artisan vani:plugin:upgrade <id>
$PHP artisan optimize                               # bắt buộc (lưu ý 1)
$PHP artisan vani:production:check
$PHP artisan up
$PHP artisan vani:page-cache:invalidate --all
```

`vani:install` hoặc `optimize` báo lỗi thì chưa chạy `up`: sửa, hoặc quay lui như dưới đây. `vani:production:check` báo lỗi `backup_destination` khi chưa đặt nơi sao lưu ngoài máy chủ; lỗi này không chặn cập nhật nhưng cần xử lý theo [§9](#9-sao-lưu--khôi-phục).

**6. Kiểm tra** trang chủ, một sản phẩm có ảnh, trang thanh toán và Admin. Sau vài phút mở **Hệ thống → Tác vụ vận hành**: không có nhiều tác vụ *Trễ lịch* là cron đã chạy bản mới. Trang vẫn hiện bản cũ thì vào MultiPHP Manager chọn lại PHP 8.4 để PHP nạp lại mã. Ổn định vài ngày thì xoá `vanishop-cu` và file zip.

**Quay lui** khi bản mới lỗi:

```bash
cd ~
(cd vanishop && $PHP artisan down)
[ ! -d vanishop/public/cache ] || mv vanishop/public/cache vanishop-cu/public/cache
mv vanishop/storage vanishop-cu/storage && mv vanishop vanishop-loi && mv vanishop-cu vanishop
cd vanishop && $PHP artisan optimize && $PHP artisan up && $PHP artisan vani:page-cache:invalidate --all
```

Lệnh `down` không chạy được thì vẫn làm tiếp các dòng sau. Cách này chỉ đưa **mã nguồn** về bản cũ. Nếu bước 5 đã chạy migration mà bản cũ không đọc được thì phải nạp lại bản sao lưu ở bước 2, và **mất các đơn phát sinh sau đó**: đối chiếu đơn trước khi nạp ([§8](#8-rollback)).

### 5.4 VPS: dựng bản mới từ git trên máy chủ

Thứ tự quan trọng. CI chạy test, pint, phpstan và build asset ([testing §8](../17-testing/testing.md)). Trên candidate, xem `php artisan migrate:status` trước khi chạy `vani:install`. Chỉ dùng trình tự dưới đây nếu release đang phục vụ và worker cũ đọc được dữ liệu sau tất cả migration Core và plugin. Khi nâng qua bước đổi định dạng collection, thực hiện [deploy bảo trì](#nâng-qua-migration-đổi-định-dạng-bộ-sưu-tập).

```bash
# Dựng thư mục release từ hai repo như §4.6, rồi chạy trong đó (chưa trỏ current vào)
scripts/ci/deploy-gate.sh || exit 1    # chỉ deploy cặp Core + plugin đã qua CI (lưu ý 0); script deploy đặt dòng này đầu tiên
composer install --no-dev --optimize-autoloader --no-interaction
# public/build dựng từ đúng cặp Core + plugin này (npm ci && npm run build)
ln -sfn ../../shared/.env .env
rm -rf storage && ln -s ../../shared/storage storage
rm -rf public/cache && ln -s ../../../shared/public-cache public/cache
ln -sfn ../storage/app/public public/storage    # ảnh tải lên khi VANI_MEDIA_DISK=public
mkdir -p public/plugins && setfacl -R -m u:www-data:rwX,u:deploy:rwX,d:u:www-data:rwX,d:u:deploy:rwX bootstrap/cache public/plugins

php artisan vani:install                # dừng trước migrate nếu thiếu mã của plugin đang bật; dừng nếu migrate lỗi; sau đó mới cài plugin hệ thống còn thiếu
php artisan vani:plugin:doctor          # báo plugin cần nâng version / lỗi tương thích
php artisan vani:plugin:upgrade <id>    # cho từng plugin doctor báo upgrade_pending hoặc migrations_pending
php artisan optimize                    # BẮT BUỘC — gồm vani:plugin:cache (xem lưu ý 1)
php artisan vani:production:check       # mã thoát 1 → dừng deploy và xem kiểm tra bị lỗi

ln -sfn releases/<mới> current          # chuyển traffic
sudo systemctl reload php8.4-fpm        # xoá OPcache của bản cũ
php artisan horizon:terminate           # nhiều node (Horizon); một node: php artisan queue:restart
php artisan vani:page-cache:invalidate --all   # sau khi chuyển traffic (lưu ý 14)
# Sau khi worker khởi động lại, kiểm tra từ release đang phục vụ (queue_worker: Horizon chạy, hoặc job queue database không chờ quá VANI_ALERT_QUEUE_WAIT):
php artisan vani:production:check --runtime
curl -fsS -H "X-Health-Token: $TOKEN" https://ten-mien/health
```

### Lưu ý khi deploy

0. **Cổng deploy.** `scripts/ci/deploy-gate.sh` cho qua khi đủ ba điều: CI do push lên `main` xanh ở commit Core, xanh ở commit plugin, và `CORE_REF` của commit plugin trỏ đúng commit Core đó. Mã thoát 1 khi thiếu một điều, CI còn chạy, không hỏi được GitHub, thiếu `custom/plugin`, hoặc một trong hai repo có sửa đổi chưa commit (không tính `storage`, đã thay bằng link).
   - Chỉ sửa Core vẫn cần một commit ở repo plugin để cập nhật `CORE_REF`: CI của commit đó là lần kiểm hai bên chạy cùng nhau.
   - Thư mục release không có `.git`: truyền `<SHA Core> <SHA plugin>`, mỗi SHA đủ 40 ký tự.
   - Cửa hàng không dùng plugin tuỳ chọn nào: `deploy-gate.sh --core-only`.
   - Repo riêng tư hoặc hết hạn mức API: đặt `GITHUB_TOKEN` chỉ có quyền đọc Actions và Contents của hai repo.
   - Rollback về release cũ (§8) không qua cổng này.
1. **Plugin chỉ được nạp từ `bootstrap/cache/vanishop-plugins.php`.** File này ghi khi install/enable/disable, nên một release mới (thư mục release mới) chưa có nó → **không plugin nào được nạp**: mất COD, cổng thanh toán, phí giao, thuế… mà không báo lỗi lúc boot. `vani:install` dựng file này để `vani:plugin:doctor` kế tiếp chẩn đoán đúng; `php artisan optimize` đã gồm `vani:plugin:cache` (dựng lại từ DB, và publish tài nguyên tĩnh của plugin sang `public/plugins/` — thư mục này không nằm trong git, mỗi release tự sinh); có thể chạy riêng `php artisan vani:plugin:cache`. `optimize:clear` **không** xoá file này. Không xoá thủ công `bootstrap/cache/vanishop-plugins.php` trên server đang chạy.
2. **Đổi `.env` phải chạy lại `php artisan optimize`** (config đã cache); sau đó reload PHP-FPM và `horizon:terminate` (một node: `queue:restart`).
3. **Queue worker giữ mã cũ trong bộ nhớ**: luôn `php artisan horizon:terminate` (một node: `php artisan queue:restart`) sau khi chuyển `current`, nếu không job sẽ chạy code cũ với schema mới.
4. **Migration chạy trước khi chuyển traffic** trên luồng deploy tương thích. Cả schema lẫn định dạng dữ liệu phải đọc/ghi được ở hai release. Thêm cột nullable/bảng mới trước, chuyển code, rồi xoá cột cũ ở release sau.
5. **Plugin có migration riêng**: `migrate` không chạy migration plugin. Nâng code plugin xong phải `vani:plugin:upgrade <id>` (chạy cả migration thêm mới khi version không đổi); `vani:production:check` không đạt khi còn migration plugin chưa chạy; `vani:plugin:doctor` liệt kê plugin cần nâng, plugin hệ thống chưa cài (`system_not_installed`) và trả mã thoát 1 khi có lỗi — dùng làm cổng chặn deploy.
6. **Scheduler chỉ chạy trên một server** (`onOneServer`, cần cache dùng chung `CACHE_STORE=redis` hoặc `database`). Cron có thể đặt trên mọi node nhưng cache phải chung, không thì lệnh chạy trùng. Deploy không cần khởi động lại cron (§6).
7. **Nginx phải chuyển request `/cache/` chưa có file về Laravel** (§7). Cấu hình kiểu `location ~* \.(jpg|png|webp)$ { try_files $uri =404; }` áp lên `/cache/` làm ảnh thu nhỏ không bao giờ được tạo (storefront mất ảnh). Sau khi bật/tắt `vani.media-webp` hoặc đổi chất lượng: `php artisan vani:media:cache --clear`.
8. **Callback/webhook phải vào được từ Internet**, không bị allowlist Admin hay WAF chặn: `/api/payments/{gateway}/callback` (IPN cổng thanh toán, GET+POST), `/api/shipping/{carrier}/webhook`, `/api/integration/v1/*` (ERP/POS, xác thực HMAC). URL đăng ký với nhà cung cấp phải là `https://` theo `APP_URL`.
9. **Đổi đường dẫn Admin** làm mất đường dẫn cũ (kể cả Horizon/Pulse dưới `/{admin}/system/...`) và đăng xuất mọi nhân viên; báo nhân viên trước. Route đã cache (`route:cache`) được dựng lại tự động; nhiều máy chủ dùng chung cache thì máy khác nhận giá trị mới ở request kế tiếp nhưng route cache của từng máy phải dựng lại (`php artisan route:cache`). Quên đường dẫn: `php artisan vani:admin-path`.
10. **Cài/gỡ plugin trên production** (0.5.121), ở Admin hay bằng `vani:plugin:*`: Core tự dựng lại route cache (route của plugin chỉ đăng ký khi chưa có cache — thiếu bước này trang theme gọi `route()` của plugin lỗi 500) và gửi `queue:restart` để Horizon nạp tập plugin mới. Bật/tắt plugin đã cài không cần các bước này. Opcache `validate_timestamps=0` vẫn dùng được, **không cần reload PHP-FPM** sau lệnh: file cache plugin/route ghi lại (kể cả `php artisan route:cache` chạy tay) để dấu ở `bootstrap/cache/opcache-stamp.json`, request web kế tiếp của từng máy/pool PHP-FPM tự bỏ bản biên dịch cũ. Deploy mã mới vẫn reload PHP-FPM như §5. Nhiều máy chủ: chạy `php artisan optimize` trên từng máy.
11. **Không đổi `APP_KEY`** trên hệ thống đang chạy: secret plugin lưu mã hoá trong Cấu hình sẽ không đọc được.
12. **Upload ảnh tối đa 10 MB/ảnh**: đặt `client_max_body_size` (Nginx) và `upload_max_filesize`/`post_max_size` (PHP) ≥ 12M, lớn hơn nếu upload nhiều ảnh một lần. **Video** (Thư viện ảnh, 0.3.91) giới hạn riêng `VANI_MEDIA_MAX_VIDEO_KB` (mặc định 100 MB): Nginx/PHP phải ≥ giới hạn này, nếu không request bị chặn trước khi tới ứng dụng. Mẫu ở §4.2 và §7 đã đủ cho cả video.
13. **Đóng băng deploy** 48 giờ trước và trong các đợt sale lớn ([operations §9](operations.md)).
14. **Xoá cache trang sau khi chuyển `current`.** `php artisan optimize` đã xoá một lần, nhưng lúc đó bản cũ còn phục vụ nên CDN có thể lưu lại HTML của bản cũ, trỏ tới file JS/CSS mà bản mới không có. Lần xoá thứ hai chạy khi chỉ còn bản mới trả trang.

### Nâng qua migration đổi định dạng bộ sưu tập

Migration `2026_12_16_180000_convert_collection_rules_to_conditions` thay nội dung cột `collections.rules` từ `category_ids` và `brand_ids` sang `conditions`. Release trước migration có thể dựng bộ sưu tập thành rỗng nếu đọc cấu trúc mới. Phương thức `down()` không đảo chuyển đổi dữ liệu. Cài mới hoặc nâng từ release đã đọc `conditions` có thể đi theo luồng tương thích nếu các migration còn lại đạt điều kiện. [Migration collection](../../modules/Catalog/Persistence/Database/migrations/2026_12_16_180000_convert_collection_rules_to_conditions.php)

1. Diễn tập trên clone từ SHA đang phục vụ. Chọn bộ sưu tập tự động theo danh mục, theo thương hiệu và theo cả hai, ghi lại ID sản phẩm thành viên. Ghi mã một đơn thử và số dư tiền/tồn của đơn trước nâng cấp.
2. Trước cutover production, thông báo cửa sổ bảo trì, bật bảo trì trên tất cả node, chờ request dở kết thúc rồi dừng scheduler, worker và các nguồn ghi khác. Ghi SHA cũ, bản backup đã kiểm tra có thể đọc và mốc PITR **sau khi ngừng ghi**. Lưu số đơn cuối cùng và đối chiếu các tiền/giao vận đang chờ trước khi chạy migration.
3. Giữ bảo trì khi chạy `vani:install`, upgrade plugin, `optimize` và preflight. Đổi `current`, reload PHP-FPM và smoke release mới với quyền truy cập bảo trì. Kiểm bộ sưu tập sau khi dựng lại và đọc các đơn đã có trước cutover. Dùng clone staging để thử checkout ghi dữ liệu trong diễn tập. Trên production, giữ đích rollback trước khi bắt đầu nhận ghi nghiệp vụ trở lại.
4. Nếu thất bại trước khi nhận ghi trở lại, phục hồi bản sao tại mốc đã ghi vào DB riêng, đối chiếu đơn và tồn, rồi khởi động SHA cũ trên DB đã phục hồi. Sau khi đã nhận giao dịch trên release mới, xử lý bằng bản vá tiến tới. Nếu buộc phải phục hồi, bảo toàn DB hiện tại và đối chiếu các đơn, tiền, tồn phát sinh sau mốc trước khi mở lại. Khởi động worker và scheduler với release đã chọn.

## 6. Tiến trình nền

**Queue worker một web node** (`QUEUE_CONNECTION=database`, supervisor):

```ini
[program:vanishop-queue]
command=php /var/www/vanishop/current/artisan queue:work database --queue=notifications,fulfillment,default,catalog-sync,low --sleep=1 --tries=3 --timeout=80 --max-time=3600
user=www-data
numprocs=2
process_name=%(program_name)s_%(process_num)02d
autostart=true
autorestart=true
stopwaitsecs=680
stdout_logfile=/var/www/vanishop/shared/storage/logs/queue.log

[program:vanishop-queue-bulk]
command=php /var/www/vanishop/current/artisan queue:work database --queue=bulk --sleep=1 --tries=3 --timeout=620 --max-time=3600
user=www-data
autostart=true
autorestart=true
stopwaitsecs=680
stdout_logfile=/var/www/vanishop/shared/storage/logs/queue-bulk.log
```

Queue `bulk` xử lý nhập sản phẩm, cập nhật tồn kho hàng loạt và phát mã giảm giá theo nhóm. Job dài nhất có timeout 600 giây. Redis và database giữ chỗ tối thiểu 660 giây (`REDIS_QUEUE_RETRY_AFTER`, `DB_QUEUE_RETRY_AFTER`) để worker khác chỉ lấy lại job sau khi đã qua timeout. Nếu worker chết khi đang giữ job, job có thể chờ hết khoảng giữ chỗ mới được nhận lại.

Worker rảnh hỏi lại queue sau 1 giây (`--sleep=1`; Horizon: `sleep` trong `config/horizon.php`). Đo ngày 2027-01-01 trên MySQL 8.0 với 2 worker rảnh, 20 job: job chờ trung bình 0,3 giây, so với 1,2 giây khi đặt 3; mỗi worker rảnh dùng dưới 1% một nhân CPU.

Sau deploy chạy `php artisan queue:restart` để các worker database nạp mã mới sau khi xong job hiện tại. Cảnh báo `queue.wait` báo khi job chờ quá `VANI_ALERT_QUEUE_WAIT` (mặc định 120 giây).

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

Khi dùng `QUEUE_CONNECTION=redis`, scheduler chạy `horizon:snapshot` mỗi 5 phút. Không có worker thay Horizon: Horizon dừng thì job chờ trên Redis tới khi Horizon chạy lại (supervisor tự khởi động lại).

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
| 5 phút | `vani:cart:detect-abandoned`, `vani:payment:refunds`, `vani:payment:authorizations`, `vani:plugin:finish-draining`, `vani:notifications:release-marketing`, `horizon:snapshot` |
| 15 phút | `vani:plugin:health` |
| Hằng giờ | `vani:inventory:notice-low-stock`, `vani:integration:reconcile-orders`, `vani:orders:complete-delivered`, `vani:cache:prune-durable` (dọn dòng hết hạn của bảng `cache_durable` và `cache`) |
| Hằng ngày | 01:30 `backup:clean` · 02:00 `backup:run` · 03:10 `vani:pricing:sync-list-prices` · 03:15 `vani:pricing-campaign:sync` · 03:20 `vani:catalog:refresh-collections` · 03:25 `vani:catalog:search-index --repair` · 03:30 `vani:search-terms:prune` (plugin), `vani:inventory:verify`, `model:prune` · 03:45 `vani:returns:purge-attachments` · 03:50 `vani:orders:verify-holds` · 03:55 `vani:fulfillment:verify-shipments` · 04:00 `vani:payment:verify` · 04:05 `vani:customers:replay` · 04:10 `vani:integration:prune` · 04:25 `auth:clear-resets` (staff, staff_invites, customers, customer_email_verifications), `sanctum:prune-expired` · 04:30 `vani:audit:archive` · 04:40 `vani:product-views:flush --compact` (plugin `vani.product-views`) · 09:00 `backup:monitor` |

Kiểm tra sau khi cài:

| Kiểm tra | Cách |
|---|---|
| Lịch đã nạp đủ | `php artisan schedule:list` |
| Tác vụ chạy đúng lịch | Admin → Hệ thống → Tác vụ vận hành: trạng thái *Lỗi*, *Bị ngắt*, *Trễ lịch* (§14) |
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
    client_max_body_size 120M;      # ≥ post_max_size của PHP (§4.2)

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

- Ở chế độ `cdn`: trang chủ, danh mục, thương hiệu, tìm kiếm, sản phẩm, CMS trả `Cache-Control: public, max-age=0, s-maxage=300, stale-while-revalidate=600` và không `Set-Cookie`. Cấu hình CDN **tôn trọng header gốc** (không ép cache mọi thứ), khoá cache theo URL đầy đủ (gồm query cho tìm kiếm/lọc), không cache response có `Set-Cookie` hoặc `private`.
- **Không** cache: `/_vani/*`, `/gio-hang`, `/thanh-toan`, `/don-hang/*`, `/tai-khoan/*`, `/api/*`, đường dẫn Admin. Các route này đã trả `private`/`no-store`, nhưng nên có rule loại trừ ở CDN cho chắc.
- TTL đổi bằng `VANI_PAGE_CACHE_TTL` (giây); gỡ CDN thì về `VANI_PAGE_CACHE=app` trước. Header tag (`Cache-Tag`, đổi bằng `VANI_PAGE_CACHE_TAG_HEADER`) dùng khi xoá CDN theo tag (không có plugin tự xoá). Giá/tồn mới hiện trên CDN sau tối đa TTL — khi đổi giá đồng loạt (sale lớn), purge ở CDN hoặc hạ TTL trước đó.

## 8. Rollback

- Giữ 5 release gần nhất. Mỗi thư mục release chứa sẵn cặp Core + plugin của nó nên hai bên lùi cùng nhau; không lùi riêng `custom/plugin`. Rollback = trỏ `current` về release trước, `php artisan optimize` trong release đó, reload PHP-FPM, `horizon:terminate`, rồi `php artisan vani:page-cache:invalidate --all` (§5 lưu ý 14).
- cPanel: quay lui bằng thư mục `vanishop-cu` theo [§5.3](#53-cập-nhật-trên-cpanel).
- Chỉ rollback binary khi release đích đã được kiểm với schema và dữ liệu đang có. Release đi qua chuyển đổi dữ liệu không tương thích dùng mốc cutover và phương án phục hồi ở [quy trình bảo trì](#nâng-qua-migration-đổi-định-dạng-bộ-sưu-tập).
- Plugin vừa bật gây lỗi: `vani:plugin:disable <id>`. Còn giao dịch dở (thanh toán chờ, vận đơn đang giao) thì lệnh từ chối: dùng `--drain` (ngừng nhận giao dịch mới, tự tắt khi xong) hoặc `--force --yes` (tắt ngay, có audit).

## 9. Sao lưu & khôi phục

- `backup:run` (02:00) sao lưu **DB + `storage/app`** (mã nguồn không backup — triển khai lại từ git). Ảnh trên S3 dùng versioning của nhà cung cấp. Giữ: mọi bản 7 ngày, hằng ngày 16 ngày, hằng tuần 8 tuần, hằng tháng 4 tháng.
- Cấu hình mở bán dùng bucket backup ngoài VPS. `vani:production:check` chặn release nếu danh sách đích backup thiếu disk S3 có tên bucket. Xác nhận quyền ghi/đọc, vị trí thực của bucket và log lần sao lưu thành công khi nghiệm thu hạ tầng.
- `backup:monitor` (09:00) gửi email cảnh báo nếu backup cũ/thiếu (`MAIL_*` phải đúng).
- Khôi phục: tải file zip từ bucket backup → giải nén (mật khẩu `BACKUP_ARCHIVE_PASSWORD`) → import dump SQL vào DB mới → **`php artisan vani:catalog:search-index --repair`** → chép `storage/app` → `php artisan optimize` → `vani:plugin:doctor`.
- **Vì sao phải chạy `vani:catalog:search-index --repair` sau khi import:** client `mysql` dựng lại chỉ mục tìm kiếm với danh sách từ bỏ qua mặc định của MySQL, nên khách tìm "đầm", "áo", "váy" ra 0 kết quả mà không có lỗi. Gặp thật trên staging 2026-12-23. PITR hoặc snapshot của MySQL managed giữ nguyên chỉ mục, nhưng vẫn chạy lệnh để kiểm. MySQL cho đổi tham số server thì đặt `innodb_ft_enable_stopword=OFF`.
- Diễn tập khôi phục mỗi quý và sau mỗi lần đổi cấu hình backup bằng `php artisan vani:backup:drill --fresh`. Lệnh nạp đúng bản vừa tạo vào DB tạm, đối chiếu, xoá DB tạm và ghi `backup_drills`. Tài khoản DB cần quyền `CREATE`/`DROP` database (hoặc chạy lệnh trên staging trỏ tới cùng bucket backup). Cần `mysql`/`mysqldump` cùng phiên bản server trên PATH (hoặc `DB_DUMP_BINARY_PATH`). Mục tiêu RPO/RTO ở [operations §8](operations.md).
- `--fresh --with-files` chạy backup đầy đủ (DB + `storage/app`) rồi diễn tập cả phần file: giải nén toàn bộ file (kiểm CRC — file hỏng/sai mật khẩu → không đạt) và đối chiếu số file với `storage/app` hiện tại. Bản chỉ có DB → cảnh báo "phần file chưa được diễn tập". Diễn tập quý nên dùng `--with-files`.
- Diễn tập và `backup:run` chạy cùng lúc được: mỗi lượt diễn tập có thư mục tạm riêng `storage/framework/backup-drill-*`, `backup:run` dùng `storage/framework/backup-temp`. Cả hai nằm ngoài `storage/app` nên không lọt vào bản backup. Tiến trình bị kill giữa chừng thì `backup-drill-*` còn lại, xoá tay được khi không có lượt nào đang chạy.

### Diễn tập mất VPS trước khi mở bán

Cách bấm giờ và bảng ghi kết quả: [gate-a-runbook §5.3](gate-a-runbook.md#53-mất-máy-đo-rpo-và-rto).

1. Chọn backup đã tải được từ nơi lưu ngoài VPS. Ghi SHA release và mốc bắt đầu của chuỗi binlog hoặc mốc PITR do dịch vụ MySQL quản lý cấp. Đo độ trễ bản sao binlog ngoài máy bằng giao dịch đánh dấu có thời gian commit.
2. Trên VPS và MySQL độc lập, dựng cùng release từ artifact, phục hồi secret từ nơi lưu riêng, import bản gốc và replay đến điểm cắt đã chọn. Với MySQL tự quản, chuẩn bị sẵn `mysqlbinlog` tương thích trên máy dùng để khôi phục. Giữ mail và các tích hợp ở chế độ thử trong toàn bộ diễn tập. Khôi phục `storage/app` và kiểm các phiên bản object của media nếu dùng S3. [MySQL 8.4 PITR](https://dev.mysql.com/doc/refman/8.4/en/point-in-time-recovery.html)
3. Trong cửa sổ chưa mở ghi, đối chiếu đơn, tiền, voucher, tồn giữ, ledger và các job đang chờ với mốc cắt. Đối chiếu số đơn đã xuất hiện trong email, chứng từ và dữ liệu của hãng/ngân hàng, kể cả đơn phát sinh sau điểm cắt. Nếu số đơn đã phát hành cao hơn `number_sequences.last_value` đã khôi phục, quản trị DB nâng bộ đếm phạm vi `order`, đúng kỳ `YYMM`, lên ít nhất hậu tố cao nhất đã xác minh. Lưu nguồn đối chiếu và giá trị trước/sau. Giữ cửa hàng ở chế độ bảo trì nếu chưa xác định được số đã cấp. Kiểm đơn thử mới có số lớn hơn mốc này.
4. Chạy `optimize`, `vani:plugin:doctor`, health và kiểm tra checkout. Nghiệm thu queue và scheduler trước khi mở lại cửa hàng.
5. Lưu giờ mất hệ thống, giờ commit mới nhất đã khôi phục và giờ hoàn tất đơn thử trên hệ thay thế. Từ đó tính RPO và RTO toàn cửa hàng theo [operations §8](operations.md#8-sao-lưu--khôi-phục). Lưu cùng manifest backup, điểm cắt binlog và kết quả đối soát.

## 10. Kiểm tra sau deploy & khi có sự cố

Chạy `vani:production:check` trên candidate trước khi chuyển traffic. Lệnh kiểm tra cấu hình bảo mật, đích backup ngoài VPS, kết nối DB/cache, migration, plugin, chỉ mục tìm kiếm và file trong manifest Vite. Thêm `--runtime` trên release đang phục vụ để kiểm tra scheduler, outbox và Horizon. Lỗi trả mã thoát 1. Outbox đang tồn đọng hoặc có lỗi trả cảnh báo để đối chiếu. Dùng `--json` để lưu kết quả vào hồ sơ phát hành. Kết quả này dùng cùng bằng chứng sandbox, thử tải staging và diễn tập khôi phục ở [go-live gate](../20-roadmap/roadmap.md#5-go-live-gate).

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
| Đơn thanh toán online treo "chờ thanh toán" | IPN bị chặn (WAF, allowlist), sai `APP_URL` | Mở `/api/payments/{gateway}/callback`; `vani:payment:reconcile` tự hỏi cổng mỗi phút |
| Ảnh storefront 404 | Nginx chặn fallback `/cache/`; thư mục `public/cache` không ghi được | Sửa location §7; quyền ghi cho user PHP-FPM |
| Một plugin làm sập site | Lỗi trong plugin | Tạm đặt `VANI_PLUGINS_SAFE_MODE=true` + `optimize` (không nạp plugin nào — site chạy Core, **không có thanh toán/giao hàng**), xác định plugin, `vani:plugin:disable <id>`, tắt safe mode |
| `integration_outbox` degraded | Đối tác/ERP lỗi, message dead | Admin → Tích hợp; `vani:integration:replay` sau khi đối tác ổn |
| Trang lỗi 500 (trang tĩnh, không theo theme, có mã lỗi để tra log), `/health` cache `fail` (503) | Redis chết, đầy bộ nhớ hoặc mất mạng ([ADR-056](../19-adr/ADR-056-redis-without-fallback.md)) | Không có dự phòng: sửa Redis (`redis-cli ping`, `INFO memory`, `maxmemory`). Redis chạy lại thì trang chạy tiếp; job đẩy trong lúc lỗi không vào queue, kiểm tra đơn trong khoảng đó (email, vận đơn) |
| IP khách trong log/allowlist toàn là IP LB | Thiếu `VANI_TRUSTED_PROXIES` | Đặt biến, `optimize` |

## 11. Bảo mật tối thiểu

- Chỉ mở 80/443 ra Internet; MySQL/Redis trong mạng riêng.
- HTTPS bắt buộc (HSTS ở CDN/Nginx), `SESSION_SECURE_COOKIE=true`.
- Admin: đường dẫn riêng + allowlist IP + tài khoản nhân viên theo vai trò; mật khẩu bị lộ bị chặn (`VANI_ADMIN_CHECK_BREACHED_PASSWORDS`, mặc định bật ở production).
- Bí mật (`APP_KEY`, secret cổng thanh toán, key S3, mật khẩu backup) không commit, không gửi qua chat; secret plugin nhập ở Admin → Cài đặt được lưu mã hoá.
- Không copy DB production xuống môi trường khác khi chưa ẩn danh hoá.

## 12. Chưa có (cần biết khi vận hành)

- **Giám sát từ bên ngoài và gọi điện on-call.** Cảnh báo tự động qua email đã có ([observability §7.1](../16-observability/observability.md)), nhưng scheduler hoặc máy chủ chết thì không còn gì tự gửi: phải có dịch vụ ngoài gọi `/health` mỗi 1–5 phút. Kênh Telegram/Slack/Zalo cần plugin `AlertChannel`.
- Tracing, Prometheus/Grafana chưa có ([observability](../16-observability/observability.md)).
- PHP-FPM: đặt `pm.max_children` theo RAM (≈ RAM dành cho PHP ÷ bộ nhớ một tiến trình, thường 60–100 MB) và tăng `listen.backlog`. Số tiến trình quá ít thì quá tải sẽ thành lỗi `Connection refused` ở Nginx thay vì chậm dần — đo local 2026-12-03 với 5 tiến trình chịu được 500 đơn/phút nhưng không chịu được gấp đôi.
- Một web node là cấu hình đã kiểm chứng và là cấu hình mở bán SME ([ADR-052](../19-adr/ADR-052-sme-load-targets.md)); nhiều node cần Redis dùng chung (`VANI_WEB_NODES` > 1), media trên S3 và cân nhắc CDN trước `/cache/`.

## 13. Staging và dev bằng Docker

Chỉ dùng cho **staging và dev** (Owner chốt 2026-12-03). Supervisor trong container `app` chạy Nginx, PHP-FPM, hai worker database cho queue thường, một worker database cho `bulk` và `schedule:work`. MySQL 8.4 nối qua unix socket (§2). Mailpit nhận email staging. Profile `load` chạy k6 để đo tải. File triển khai gồm `compose.yaml` (staging), `compose.dev.yaml` (dev) và `docker/`.

**Dựng staging** (máy Linux có Docker; đã kiểm 2026-12-03 trên Docker 29):

```bash
git clone <repo-plugin> custom/plugin    # trong thư mục Core; image chép cả hai repo
cp .env.example .env    # APP_ENV=staging, APP_DEBUG=false, APP_KEY (php artisan key:generate --show), APP_URL,
                        # DB_DATABASE/DB_USERNAME (không dùng root)/DB_PASSWORD, DB_ROOT_PASSWORD
docker compose up -d --build
docker compose exec -u www-data app php artisan vani:install          # migrate + plugin hệ thống + VANI_INSTALL_PLUGINS
docker compose exec -u www-data app php artisan vani:staff:create-owner <email> <tên>
docker compose restart app                                            # dựng lại cache (optimize) với DB đã có
docker compose exec -u www-data app php artisan vani:production:check --runtime
```

- Máy đang có `.env` của dev: clone repo ra thư mục riêng (vd. `../vanishop-staging`) và đặt `COMPOSE_PROJECT_NAME`, vì compose đọc `.env` cùng thư mục. `APP_PORT=127.0.0.1:8080` để máy khác trong mạng không vào được.
- Cổng: web `APP_PORT` (mặc định 8080), Mailpit `MAILPIT_PORT` (8025). Tên miền + HTTPS: đặt reverse proxy (Caddy, Nginx) trước cổng web và `VANI_TRUSTED_PROXIES`.
- `vani:security:check` trên staging báo lỗi `APP_ENV`/`APP_URL`/`VANI_LOAD_TEST_IPS` là đúng (staging không phải production); các kiểm tra còn lại phải sạch.
- Email: compose ép `MAIL_MAILER=smtp` tới Mailpit. SMTP nhập ở Admin → Cài đặt → Email gửi đi không được dùng trên staging, kênh tin của plugin cũng không gửi, trừ khi đặt `VANI_LIVE_DELIVERY=true`.
- Dữ liệu nằm ở volume `mysql` và `storage` (ảnh, backup `storage/app`). `docker compose down -v` xoá hết.
- Lần khởi động đầu (DB chưa migrate) entrypoint báo `optimize` lỗi — bình thường; `restart app` sau `vani:install`.

**Deploy bản mới lên staging:** `git -C custom/plugin pull && git fetch && git checkout --detach "$(cat custom/plugin/CORE_REF)" && docker compose up -d --build app`, rồi chạy trong container các bước DB của §5 (`migrate --force`, `vani:install`, `vani:plugin:doctor`, `vani:plugin:upgrade <id>`). Container mới tự chạy `php artisan optimize` khi khởi động; queue worker và scheduler khởi động lại cùng container. Dừng/chạy từng tiến trình: `docker compose exec app supervisorctl -c /etc/supervisor/vanishop.conf status|stop|start <program>`.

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

k6 chạy cùng máy thì tranh CPU với app: số nghiệm thu nên lấy khi chạy k6 từ máy khác (`BASE` là URL công khai của staging, IP máy đó trong `VANI_LOAD_TEST_IPS`). Đặt `PHP_FPM_MAX_CHILDREN` theo RAM của máy staging (mặc định 20, §12). Dùng `PHP_FPM_PROCESS_MANAGER=static` để diễn tập cấu hình khởi động sẵn toàn bộ worker. Ghi riêng kết quả tải khi cache lạnh và sau khi làm ấm để phát hiện độ trễ lúc vừa mở traffic.

**Dev bằng Docker** (thay Herd khi cần): mã nguồn bind-mount từ máy, `vendor` và asset lấy từ máy (`composer install`, `npm run build` hoặc `npm run dev`), DB riêng trong container (không đụng DB của Herd), cache plugin/route riêng (volume `bootstrap-cache`, không ghi đè `bootstrap/cache` của Herd), opcache đọc lại code mỗi request.

```bash
docker compose -f compose.yaml -f compose.dev.yaml up -d --build
docker compose -f compose.yaml -f compose.dev.yaml exec -u www-data app php artisan vani:install
```

**Redis + Horizon trên staging** (diễn tập cấu hình nhiều node — [ADR-056](../19-adr/ADR-056-redis-without-fallback.md)):

1. Trong `.env`, đặt `REDIS_HOST=redis`, `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`, `HORIZON_AUTOSTART=true`.
2. Chạy `COMPOSE_PROFILES=redis docker compose up -d`.

Container chạy thêm Horizon (worker `queue:work database` vẫn chạy nhưng không có job). Thử sự cố: `docker compose stop redis` thì trang lỗi 500 và `/health` trả 503; `docker compose start redis` thì chạy tiếp ngay.

`public/storage` do Herd tạo là link tuyệt đối tới thư mục trên máy — container không đi theo được (ảnh không hiện trong Docker dev). Chạy một lần `php artisan storage:link --relative --force` trên máy: link tương đối dùng được cả Herd lẫn Docker. Chạy staging và dev cùng lúc trên một máy: đổi `APP_PORT`, `MAILPIT_PORT`, `DOCKER_SUBNET`, `DOCKER_K6_IP` và tên project (`-p`).

## 14. Danh mục lệnh `vani:*`

### Tác vụ vận hành trong Admin

Lệnh vận hành (nhóm 14.3–14.7, trừ lệnh cần tham số nhập tay) hiện ở **Admin → Hệ thống → Tác vụ vận hành**, giống trang Index Management của Magento. Mọi lệnh chạy theo lịch đều có ở đây, trừ `auth:clear-resets`, `horizon:snapshot`, `vani:pulse:digest`. Lệnh cài đặt và kiểm tra bản phát hành (14.1), bật/gỡ plugin (14.2) và lệnh dev (14.8) không có trong danh sách: plugin, đường dẫn Admin và nhân viên có màn hình Admin riêng, phần còn lại chỉ chạy bằng dòng lệnh.

Gặp tình huống nào thì chạy tác vụ nào: [hướng dẫn hệ thống §2](../../modules/Extension/resources/guides/vi/2-system.md#2-tác-vụ-vận-hành) (Admin → Hướng dẫn).

- **Danh sách tác vụ:** mỗi dòng có nhóm, lịch chạy (đọc từ scheduler), lần chạy gần nhất, thời gian chạy và nguồn chạy. Nguồn chạy là *Lịch / dòng lệnh* hoặc *Nhân viên*. Trạng thái gồm *Bình thường*, *Đang chờ*, *Đang chạy*, *Lỗi*, *Trễ lịch*, *Bị ngắt* và *Chưa chạy*:
  - *Trễ lịch*: lượt theo lịch đã đến hạn hơn 10 phút mà chưa chạy, thường do cron dừng hoặc khoá `withoutOverlapping` còn sót (§6).
  - *Bị ngắt*: tiến trình của lượt đang chạy đã chết. Trang lưu PID và tên máy chủ của lượt chạy, nên biết ngay khi worker bị kill vì hết giờ hoặc tiến trình bị dừng. Khi không kiểm tra được (tiến trình ở máy chủ khác, PHP thiếu extension `posix`), trang coi lượt chạy là bị ngắt sau 2 giờ.
- **Chạy ngay:** chọn một hoặc nhiều tác vụ (tối đa 50) hoặc bấm ở trang chi tiết. Lệnh chạy với tham số cố định của tác vụ, ví dụ `vani:catalog:refresh-collections --all` hay `vani:page-cache:invalidate --all`. Mỗi tác vụ thuộc một trong hai loại chạy, module hoặc plugin khai khi đăng ký. Danh sách có cột và bộ lọc *Loại chạy*, hộp xác nhận ghi tác vụ nào chạy luôn, tác vụ nào chạy ngầm:
  - *Chạy luôn*: tác vụ xong trong vài giây (hết hạn giữ hàng, hết hạn thanh toán, dọn dữ liệu theo ngày, xoá cache, cảnh báo, số liệu) chạy trong tiến trình `php artisan …` riêng, request của Admin chờ tối đa 30 giây. Kết quả hiện ngay, không cần worker. Quá 30 giây thì tiến trình bị dừng và lượt đó ghi lỗi. Bấm nhiều tác vụ một lần thì cả request dừng trong khoảng 45 giây (dưới giới hạn 60 giây mặc định của nginx); tác vụ chưa kịp chạy tự chuyển sang chạy ngầm. PHP-FPM cần tìm được binary PHP CLI: Symfony tự tìm (`/usr/bin/php` khi đã cài `php8.4-cli`), hoặc đặt biến môi trường `PHP_BINARY` cho pool FPM. Không mở được tiến trình thì lượt đó ghi lỗi kèm thông báo kiểm tra binary PHP.
  - *Chạy ngầm* (mặc định): tác vụ dài hoặc gọi dịch vụ ngoài chạy bằng job trên queue `bulk` (§6), tối đa 600 giây.
  - *Chạy ngầm không giới hạn thời gian* (hiện có *Tạo trước ảnh thu nhỏ* và *Diễn tập khôi phục*, chỉ dùng cho tác vụ không có lịch): job chỉ mở tiến trình `php artisan …` tách rời trên máy của worker rồi kết thúc, nên lệnh chạy đến khi xong. Đầu ra ghi vào `storage/logs/operations/<mã tác vụ>.log`, lịch sử giữ phần cuối file. Nếu tiến trình không khởi động được (sau 2 phút chưa tự ghi nhận) thì tác vụ thành *Bị ngắt*. Khi không kiểm tra được PID, ngưỡng là 24 giờ. Tiến trình này không do supervisor quản lý: deploy không dừng nó, khởi động lại máy thì mất.
  - Tác vụ đang chạy theo lịch thì lượt chạy tay bị bỏ qua (dùng chung khoá `withoutOverlapping`); tác vụ không có lịch có khoá riêng. Tác vụ đang chờ hoặc đang chạy thì không nhận thêm lượt, kể cả khi hai người bấm cùng lúc.
  - Lượt chạy tay quá giờ thì tác vụ thành *Lỗi* và khoá được nhả. Nếu tiến trình chết đột ngột (hết bộ nhớ, tắt máy), khoá tự hết sau giới hạn thời gian của lượt đó cộng 1 phút, rồi lịch chạy lại bình thường.
  - Plugin bị tắt trong lúc lượt chạy còn chờ thì lượt đó bị bỏ qua, ghi lý do trong lịch sử.
  - Mỗi lần bấm ghi nhật ký thao tác `operations.task_run`.
- **Trang chi tiết:** dòng lệnh, lỗi gần nhất và lịch sử chạy kèm đầu ra của lượt chạy tay. Lịch sử giữ 30 ngày (`model:prune`), gồm lượt lỗi, lượt chạy tay và mọi lượt của tác vụ chạy từ hằng giờ trở lên. Tác vụ chạy mỗi phút chỉ giữ trạng thái lượt gần nhất.
- **Quyền:** xem cần `system.monitor` (như Horizon, Pulse). Bấm chạy cần thêm `system.operations.run`.
- Lượt chạy bằng dòng lệnh trên máy chủ cũng được ghi nhận, với nguồn *Lịch / dòng lệnh*.
- **Tab Việc nền bị lỗi:** việc trong hàng đợi đã hết lần thử (bảng `failed_jobs`), dùng được với cả queue `database` lẫn Redis. Sửa nguyên nhân rồi bấm *Chạy lại*, hoặc *Bỏ khỏi danh sách*. Quyền như trên; hai thao tác đều ghi nhật ký.
  - Job khai `$tries = 1` (nhập file, sửa tồn hàng loạt…) không chạy lại được từ đây vì có thể đã ghi một phần. Kiểm tra dữ liệu rồi làm lại ở màn hình ban đầu; không dùng `php artisan queue:retry` hay nút Retry của Horizon cho các job này.
- Lượt *Chạy ngầm* cần worker của queue `bulk` (§6). Một node: chương trình `vanishop-queue-bulk`. Lệnh `php artisan queue:work` không có `--queue` chỉ nhận queue `default`. Nhiều node (Horizon): `supervisor-bulk` trong `config/horizon.php`. Khi lượt chạy tay chờ quá 2 phút, trang hiện cảnh báo theo queue đang dùng. Với queue `database`, cảnh báo kèm lệnh `php artisan queue:work --queue=bulk --timeout=620`. Với `redis`, cảnh báo nhắc kiểm tra `horizon:status`, chương trình `vanishop-horizon`, `horizon:continue` khi Horizon đang tạm dừng, và kèm lệnh `php artisan horizon`. Sau 30 phút ở *Đang chờ*, có thể bấm chạy lại.
- Trong Horizon, job `RunOperationTaskJob` có tag `operation-task:<mã tác vụ>` và `staff:<id>`. Tag hiện ở chi tiết job. Trang *Failed Jobs* tìm được theo tag. Muốn theo dõi mọi lượt của một tác vụ, thêm tag đó ở *Monitoring*, vì Horizon chỉ lưu danh sách job theo tag cho tag đang theo dõi.
- Tiến trình không giới hạn thời gian tự tách khỏi nhóm tiến trình của worker (`posix_setsid`). Vì vậy `horizon:terminate`, Horizon thu nhỏ worker, `supervisorctl stop` hay Ctrl+C ở terminal đều không dừng nó. Nó chạy trên máy của worker đã nhận job, và đầu ra ghi vào `storage` của máy đó. Lịch sử trong Admin vẫn có phần cuối đầu ra.
- Module và plugin khai tác vụ qua `Shared\Contracts\OperationTasks` hoặc `PluginServiceProvider::operationTasks()` ([plugin-system](../05-plugin/plugin-system.md)).

### Làm mới bộ nhớ đệm trong Admin

Màn hình **Admin → Cài đặt → Bộ nhớ đệm** dùng khi khách vẫn thấy nội dung cũ quá vài phút sau khi sửa. Chọn cách ảnh hưởng ít nhất đủ dùng, vì trang được dựng lại ở lượt xem kế tiếp nên cửa hàng chậm hơn trong ít phút.

Chọn phần nào theo tình huống: [hướng dẫn hệ thống §5](../../modules/Extension/resources/guides/vi/2-system.md#5-bộ-nhớ-đệm) (Admin → Hướng dẫn).

- Quyền: xem và làm mới cần `settings.cache`, không cần quyền sửa cài đặt; *Xoá toàn bộ* cần `settings.manage`. Mọi lần làm mới đều ghi nhật ký thao tác.
- Kho cache hỏng thì trang báo đỏ và từ chối thao tác, không báo nhầm là đã xong.
- Chế độ `cdn` không có plugin xoá CDN theo tag: khách còn thấy bản cũ tới hết `s-maxage` cộng `stale-while-revalidate`. Cần ngay thì xoá ở trang quản lý CDN.
- Storefront ngoài nhận webhook theo tag dữ liệu. Cần làm mới hết trang của nó thì chọn *Mọi trang cửa hàng*.

### Tra cứu lệnh

Danh sách tra cứu đầy đủ tất cả lệnh Artisan riêng của VaniShop. Tham số chép từ `$signature` của từng lệnh. Xem trợ giúp bằng `php artisan <lệnh> --help`. Đếm lại bằng:

```bash
php artisan list vani --raw | wc -l                    # gồm lệnh của plugin đang bật
grep -rhoE "signature = 'vani:[a-z:-]+" modules custom app | sort -u | wc -l   # mọi lệnh trong mã nguồn
```

Cột **Lịch** ghi lệnh mà scheduler tự chạy, theo giờ cửa hàng (§6). Ô trống nghĩa là chỉ chạy tay. Lệnh của plugin chỉ có khi plugin đã bật. Lệnh có ghi *mã thoát 1* dùng được làm cổng chặn trong script deploy.

### 14.1 Cài đặt, deploy, kiểm tra phát hành

| Lệnh | Tham số | Lịch | Việc làm / khi dùng |
|---|---|---|---|
| `vani:install` | `--no-migrate` | | Dừng nếu release thiếu mã của plugin đang bật. Chạy `migrate --force`, cài và bật plugin hệ thống (COD, chuyển khoản, phí giao, trang nội dung, trình soạn thảo, khối trang chủ), cài plugin trong `VANI_INSTALL_PLUGINS`, tạo "Kho chính". Chạy lại an toàn: lần đầu (§4.7) và mỗi lần deploy (§5) |
| `vani:setup` | `--domain=`, `--name=`, `--owner-email=`, `--db-name=`, `--db-user=`…, `--force` | | Cài cửa hàng mới từ dòng lệnh (§4.0): ghi `.env`, chạy `vani:install`, tạo chủ shop, đổi đường dẫn Admin, dựng cache. Mật khẩu qua câu hỏi ẩn hoặc biến `VANI_SETUP_DB_PASSWORD`, `VANI_SETUP_OWNER_PASSWORD`. Từ chối khi `.env` đã có `APP_KEY`; `--force` để cài tiếp, giữ các khoá đã sinh |
| `vani:production:check` | `--runtime`, `--json` | | Kiểm tra mức sẵn sàng của release: bảo mật, DB/cache, migration, plugin (gồm plugin đã cài mà thiếu mã nguồn), manifest Vite (gồm trang Admin của mọi plugin); cảnh báo khi chưa nhập mô tả và ảnh chia sẻ link. `--runtime` kiểm thêm scheduler, outbox, queue worker. *Mã thoát 1* khi lỗi (§10) |
| `vani:security:check` | | | Kiểm tra cấu hình bảo mật/vận hành theo chuẩn production: `APP_DEBUG`, `APP_URL`, Redis `noeviction`, `VANI_LOAD_TEST_IPS`… *Mã thoát 1* khi lỗi |
| `vani:admin-path` | `{path?}`, `--reset` | | Không có tham số: in đường dẫn Admin hiện tại (dùng khi quên). Có `path`: đổi đường dẫn, làm đăng xuất mọi nhân viên (§5 lưu ý 9). `--reset`: về `admin` |
| `vani:staff:create-owner` | `{email} {name}`, `--password=`, `--skip-existing` | | Tạo nhân viên vai trò `owner_admin`. Bỏ trống `--password` thì lệnh hỏi, tránh lộ mật khẩu trong lịch sử shell |
| `vani:staff:reset-password` | `{email}` | | In link đặt lại mật khẩu cho nhân viên Admin. Tài khoản chưa kích hoạt thì in lời mời mới. Dùng khi email không gửi được |

### 14.2 Plugin

| Lệnh | Tham số | Lịch | Việc làm / khi dùng |
|---|---|---|---|
| `vani:plugin:list` | | | Liệt kê plugin: phiên bản, trạng thái, tương thích |
| `vani:plugin:doctor` | `--json` | | Chẩn đoán tương thích, phụ thuộc, version, migration, provider và báo plugin cần `upgrade`. *Mã thoát 1* khi lỗi. Chạy sau mỗi deploy (§5) |
| `vani:plugin:install` | `{plugin}` | | Cài plugin: kiểm tra phụ thuộc, chạy migration và seeder. Chưa bật |
| `vani:plugin:enable` | `{plugin}` | | Bật plugin đã cài |
| `vani:plugin:disable` | `{plugin}`, `--drain`, `--force`, `--yes` | | Tắt plugin. Lệnh từ chối khi còn giao dịch dở. `--drain` ngừng nhận giao dịch mới và tự tắt khi xong. `--force --yes` tắt ngay, có audit (§8) |
| `vani:plugin:upgrade` | `{plugin}` | | Nâng plugin đã cài lên version trong code: kiểm tra tương thích, chạy migration chưa chạy kể cả khi version không đổi. Chạy cho từng plugin mà `doctor` báo |
| `vani:plugin:uninstall` | `{plugin}`, `--purge`, `--drop-retained`, `--yes` | | Gỡ plugin, mặc định giữ dữ liệu. `--purge` rollback migration và xoá bảng `plg_*` (chặn khi còn tham chiếu). `--drop-retained --yes` xoá cả bảng chứng từ |
| `vani:plugin:seed` | `{plugin}`, `--rerun` | | Chạy seeder chưa chạy của plugin đã cài, dùng sau khi sửa seeder lỗi. `--rerun` chạy lại mọi seeder |
| `vani:plugin:cache` | | | Dựng lại `bootstrap/cache/vanishop-plugins.php` từ DB và publish tài nguyên tĩnh sang `public/plugins/`. Đã gồm trong `php artisan optimize` (§5 lưu ý 1) |
| `vani:plugin:health` | | 15 phút | Kiểm tra cấu hình và kết nối của plugin, lưu kết quả cho Admin. *Mã thoát 1* khi lỗi |
| `vani:plugin:finish-draining` | | 5 phút | Tắt plugin đang `--drain` khi đã hết giao dịch dở |
| `vani:plugin:hooks` | `{plugin?}` | | Liệt kê hook đã khai báo và listener. Có `plugin` thì chỉ in phần plugin đó đóng góp. Dùng khi chẩn đoán |
| `vani:flows` | `{flow?}` | | In các bước của luồng nghiệp vụ (vd. `checkout.place_order`): thứ tự, plugin chen vào, trong/ngoài transaction |

### 14.3 Đơn hàng, thanh toán, kho

| Lệnh | Tham số | Lịch | Việc làm / khi dùng |
|---|---|---|---|
| `vani:inventory:release-expired` | `--limit=500` | Mỗi phút | Giải phóng hàng giữ đã hết hạn |
| `vani:inventory:notice-low-stock` | | Hằng giờ | Báo nhân viên SKU vừa sắp hết hoặc hết hàng (Cài đặt → Tồn kho → Email nhận báo hàng sắp hết). Chạy lại an toàn |
| `vani:inventory:verify` | `--repair-reserved` | 03:30 | Đối soát tồn: reserved ↔ hàng giữ, tồn ↔ sổ biến động, không âm. Kết quả lưu vào bảng đối soát. `--repair-reserved` sửa reserved và ghi biến động reconcile. Chạy sau load test (operations §9) |
| `vani:inventory:ensure-location` | | | Tạo "Kho chính" khi chưa có kho nào. `vani:install` đã gọi. Chạy lại an toàn |
| `vani:inventory:sync-stock-grid` | | | Tính lại số bán được của lưới tồn Admin cho mọi SKU. Chạy lại an toàn |
| `vani:payment:expire` | | Mỗi phút | Huỷ đơn chưa thanh toán quá hạn, nhả hàng, hoàn lượt khuyến mãi |
| `vani:payment:reconcile` | | Mỗi phút | Hỏi cổng thanh toán trạng thái giao dịch treo (IPN không tới) |
| `vani:payment:refunds` | `--older-than=10` | 5 phút | Hỏi cổng trạng thái các khoản hoàn đang xử lý quá N phút |
| `vani:payment:authorizations` | | 5 phút | Gửi lại lệnh thu/huỷ khoản giữ tiền chưa xong; thu khoản còn giữ của đơn đã rời kho |
| `vani:payment:verify` | `--days=7` | 04:00 | Đối soát khoản đã thu với cổng. Chỉ ghi chênh lệch, không tự sửa |
| `vani:orders:verify-holds` | `--grace=10` | 03:50 | Tìm hàng còn giữ cho đơn đã huỷ, hoàn tất hoặc đã rời kho. Kết quả ở màn Đối soát tồn kho. Chỉ ghi, không tự nhả |
| `vani:fulfillment:verify-shipments` | `--grace=10` | 03:55 | Tìm vận đơn chưa rời kho của đơn đã đóng, hoặc sai hàng, sai tiền thu hộ so với đơn. In số đơn và lý do. Chỉ báo: nhân viên huỷ vận đơn rồi tạo lại |
| `vani:customers:replay` | `--days=7` | 04:05 | Phát lại sự kiện gộp và ẩn danh hồ sơ khách: chuyển nốt điểm, voucher, lượt dùng mã còn kẹt. Chạy lại không cộng trùng. Plugin tắt lâu hơn 7 ngày thì tăng `--days` |
| `vani:orders:complete-delivered` | | Hằng giờ | Hoàn tất đơn đã giao và đã quá hạn đổi trả |
| `vani:notifications:release-marketing` | | 5 phút | Gửi tin quảng cáo đã giữ lại vì ngoài khung giờ. Lệnh không chạy thì các tin này nằm mãi ở "Chờ gửi" |
| `vani:cart:detect-abandoned` | `--minutes=` | 5 phút | Phát sự kiện giỏ bị bỏ quên cho plugin nhắc giỏ |
| `vani:returns:purge-attachments` | `--days=` | 03:45 | Xoá ảnh đổi trả của yêu cầu đã đóng quá hạn lưu (mặc định 90 ngày) |

### 14.4 Catalog, giá, ảnh, cache trang

| Lệnh | Tham số | Lịch | Việc làm / khi dùng |
|---|---|---|---|
| `vani:catalog:rebuild-listing` | `--product=` | | Dựng lại read model danh sách sản phẩm và chỉ mục giá. Dùng khi listing/lọc sai lệch dữ liệu gốc. Chạy lại an toàn |
| `vani:catalog:refresh-collections` | `--all` | 03:20 | Tính lại thành viên bộ sưu tập tự động theo thời gian. `--all` tính lại mọi bộ sưu tập |
| `vani:catalog:search-index` | `--repair` | 03:25 | So kết quả tìm kiếm với dữ liệu sản phẩm. `--repair` dựng lại khi sai (vài giây, lưu sản phẩm phải chờ). *Mã thoát 1* khi còn sai. Bắt buộc chạy sau khi nạp bản sao lưu (§9) |
| `vani:pricing:sync-list-prices` | | 03:10 | Tính lại giá set theo giá các món, rồi ghi giá niêm yết thấp nhất sang Catalog để lọc/sắp xếp theo giá. Chạy lại an toàn |
| `vani:pricing:sync-sale-prices` | | Mỗi phút | Tính lại giá bán thấp nhất khi đã qua mốc lịch bảng giá |
| `vani:pricing:explain` | `{sku}`, `--customer=` | | Giải thích giá hiện tại của SKU: bảng giá đã xét, lý do thắng, bảng bị loại, plugin đổi giá. Dùng khi khách hoặc nhân viên hỏi "sao giá này". Nhân viên xem ở Admin → Giá bán → Giải thích giá; lệnh xét thêm được một khách cụ thể |
| `vani:media:cache` | `--clear`, `--warm` | | Xoá và/hoặc tạo trước ảnh thu nhỏ (`public/cache`). Chạy sau khi đổi kích thước, chất lượng, bật/tắt `vani.media-webp` (operations §5). Nhiều máy: chạy trên từng máy |
| `vani:page-cache:invalidate` | `--all` | Mỗi phút | Xoá cache trang theo tag đang chờ. `--all` xoá ngay toàn bộ, tương đương nút Admin → Giao diện → Xoá cache trang |
| `vani:page-cache:tags` | `{url}` | | Xem trạng thái cache và tag của một trang công khai. Dùng khi trang không cập nhật |

### 14.5 Tích hợp (ERP, POS, webhook)

| Lệnh | Tham số | Lịch | Việc làm / khi dùng |
|---|---|---|---|
| `vani:integration:client` | `{code}`, `--name=`, `--scope=*`, `--ip=*`, `--rate-limit=600`, `--suspend`, `--new-key`, `--revoke=` | | Tạo/sửa Integration Client và key HMAC. Tối đa 2 key còn hiệu lực. Xoay key: `--new-key` rồi `--revoke=<key_id>` cũ |
| `vani:integration:webhook` | `{client} {url}`, `--event=*` | | Đăng ký webhook cho client. Secret ký chỉ hiện một lần |
| `vani:integration:dispatch` | `--limit=500`, `--work`, `--max-time=3600`, `--sleep=2` | Mỗi phút | Gửi outbox tới webhook đối tác và connector (retry, backoff, dead letter). `--work` chạy liên tục dưới supervisor khi cần độ trễ thấp |
| `vani:integration:process-inbox` | `--limit=500`, `--work`, `--max-time=3600`, `--sleep=2` | Mỗi phút | Xử lý inbox bằng handler của plugin |
| `vani:integration:replay` | `--box=outbox`, `--status=`, `--target=`, `--since=`, `--id=*` | | Phát lại message `failed`/`dead`, giữ nguyên message id, có audit. Dùng sau khi đối tác ổn định lại (§10) |
| `vani:integration:reconcile-orders` | `--hours=25`, `--grace=5`, `--dry-run` | Hằng giờ | Đối soát đơn ↔ event feed và phát bù event bị thiếu |
| `vani:integration:prune` | | 04:10 | Xoá event/outbox/inbox đã xong và cũ hơn `integration.retention_months` (mặc định 3) |

### 14.6 Giám sát, queue, cache, backup

| Lệnh | Tham số | Lịch | Việc làm / khi dùng |
|---|---|---|---|
| `vani:alerts:check` | `--dry-run` | Mỗi phút | Đánh giá điều kiện cảnh báo và gửi qua email `VANI_ALERT_EMAILS` hoặc kênh plugin. `--dry-run` chỉ in, không gửi |
| `vani:metrics:snapshot` | | Mỗi phút | Chụp gauge vận hành vào Pulse (thanh toán chờ, outbox tồn…) và ghi nhịp tim scheduler cho `/health` |
| `vani:pulse:digest` | `--trim` | Mỗi phút (`--trim` phút 50 mỗi giờ) | Đưa số liệu Pulse từ Redis vào DB. Chỉ đăng ký khi `PULSE_INGEST_DRIVER=redis` |
| `vani:cache:prune-durable` | | Hằng giờ | Xoá dòng hết hạn của store cache `durable` và bảng `cache` |
| `vani:audit:archive` | | 04:30 | Chuyển nhật ký thao tác quá 24 tháng sang `audit_logs_archive` |
| `vani:backup:drill` | `--fresh`, `--with-files`, `--disk=`, `--keep` | | Diễn tập khôi phục: nạp bản backup mới nhất vào DB tạm, đối chiếu, xoá DB tạm, ghi `backup_drills`. *Mã thoát 1* khi không đạt. Chạy mỗi quý với `--fresh --with-files` (§9) |

Lịch của các lệnh Laravel/gói ngoài không có tiền tố `vani:`: `backup:clean` 01:30, `backup:run` 02:00, `backup:monitor` 09:00, `auth:clear-resets` và `sanctum:prune-expired` 04:25, `horizon:snapshot` 5 phút (§6). `model:prune` 03:30 (tác vụ "Dọn dữ liệu cũ"): xoá dữ liệu quá hạn của mọi model module/plugin đang bật đã khai `prunableModels()` — giỏ không hoạt động quá số ngày cài đặt (Admin → Cài đặt), nhật ký gửi tin quá `notification.retention_months`, lịch sử lượt chạy tác vụ vận hành quá 30 ngày, `Idempotency-Key` hết hạn, mã OTP hết hạn, lượt tự động hoá đã kết thúc quá 90 ngày (`vani.workflow`). Xem trước: `php artisan model:prune --pretend`; một model: `--model="Modules\\Cart\\Persistence\\Models\\Cart"`.

### 14.7 Lệnh của plugin

| Lệnh | Plugin | Tham số | Lịch | Việc làm / khi dùng |
|---|---|---|---|---|
| `vani:product-views:flush` | `vani.product-views` | `--compact` | Mỗi phút (`--compact` 04:40) | Ghi lượt xem từ cache xuống DB. `--compact` gộp dữ liệu theo giờ quá 30 ngày thành theo ngày |
| `vani:search-terms:prune` | `vani.search-terms` | | 03:30 | Xoá thống kê từ khoá khách tìm cũ hơn 400 ngày |
| `vani:loyalty:expire` | `vani.loyalty` | | 03:30 | Hết hạn điểm quá hạn, nhắc điểm sắp hết hạn |
| `vani:loyalty:replay` | `vani.loyalty` | `--days=7` | 03:15 | Bù điểm cho đơn huỷ, trả hàng, hoàn tất mà sổ điểm chưa ghi. Chạy lại an toàn. Tăng `--days` khi plugin đã tắt lâu hơn 7 ngày |
| `vani:loyalty:tiers` | `vani.loyalty` | | 03:40 | Xét lại hạng thành viên, thưởng điểm sinh nhật |
| `vani:loyalty:verify` | `vani.loyalty` | | 03:55 | Đối soát số dư điểm với sổ điểm và lô. Chỉ báo chênh lệch, không tự sửa; lệch thì tác vụ báo lỗi ở Admin → Hệ thống → Tác vụ vận hành |
| `vani:pricing-campaign:sync` | `vani.pricing-campaign` | | 03:15 | Tính lại giá chiến dịch chưa kết thúc bị lệch với giá niêm yết. Chiến dịch không tính được (vd. vượt trần giảm) giữ giá cũ, in lý do và báo lỗi |
| `vani:preorder:replay` | `vani.preorder` | | Hằng giờ | Trừ hàng đang về cho lần nhập kho mà sự kiện bị mất. Chạy lại không trừ trùng |
| `vani:einvoice:process` | `vani.einvoice` | `--limit=100` | 5 phút | Phát hành hoá đơn điện tử đến hạn thử lại |
| `vani:einvoice:verify` | `vani.einvoice` | `--days=7` | 04:15 | Lập bù hoá đơn điều chỉnh khi trả hàng. In số đơn đã giao (hoặc hoàn tất) chưa có hoá đơn: nhân viên lập ở trang đơn. Tuần đầu sau khi bật plugin có thể gồm đơn giao trước đó |
| `vani:workflow:run-due` | `vani.workflow` | `--limit=100` | Mỗi phút | Chạy lượt tự động hoá đến hạn: hết hạn chờ, thử lại, job bị mất |
| `vani:workflow:catch-up` | `vani.workflow` | | Hằng giờ (phút 25) | Tạo lượt cho việc trong 24 giờ qua mà luật chưa nhận được sự kiện, gồm cả phát mã và gửi tin. Chạy lại không phát trùng. Log cảnh báo khi có lượt bù |
| `vani:back-in-stock:sweep` | `vani.back-in-stock` | | Hằng giờ | Báo lô khách chờ kế tiếp cho SKU đang có hàng |
| `vani:back-in-stock:prune` | `vani.back-in-stock` | | 03:40 | Đóng đăng ký chờ hàng quá hạn và xoá liên hệ cũ |
| `vani:product-reviews:invite` | `vani.product-reviews` | | Hằng giờ (phút 20) | Gửi tin mời đánh giá cho đơn đã giao |
| `vani:product-reviews:backfill` | `vani.product-reviews` | `--days=` | 03:50 (`--days=3`) | Nạp đơn đã giao để khách đánh giá được. Không ghi `--days` thì xét theo hạn đánh giá |
| `vani:zalo-zns:sync` | `vani.zalo-zns` | | 04:20 | Đồng bộ mẫu tin và hạn mức gửi từ Zalo |
| `vani:warehouse:stock-card` | `vani.warehouse` | `{sku}`, `--location=`, `--limit=100` | | Xem thẻ kho của SKU từ sổ biến động. Nhân viên xem ở Admin → Kho → Tồn kho → **Lịch sử** trên dòng SKU |
| `vani:warehouse:reconcile` | `vani.warehouse` | `--source=`, `--file=`, `--json=`, `--dry-run` | | Đối soát tồn với nguồn ngoài theo snapshot JSON. `--dry-run` chỉ ghi bảng đối soát, không áp số |

### 14.8 Chỉ dùng cho dev / đo hiệu năng — không chạy ở production

| Lệnh | Tham số | Việc làm |
|---|---|---|
| `vani:bench:seed` | `--fresh`, `--continue`, `--products=100000`, `--orders=5000000`, `--customers=500000` | Sinh dữ liệu quy mô lớn vào DB đo hiệu năng `*_bench` (MySQL) |
| `vani:bench:measure` | `--only=`, `--runs=5`, `--output=` | Đo truy vấn nóng trên DB `*_bench` |
| `vani:docs:schema` | `--check`, `--path=` | Sinh từ điển dữ liệu [schema.generated.md](../07-database/schema.generated.md). `--check` chỉ so sánh (dùng ở CI) |
