<?php

use Modules\Shared\Support\StorefrontKeys;

$relativeToBase = fn (string $path): string => str_starts_with($path, '/') ? $path : base_path($path);

return [
    /*
    | Phiên bản Core — plugin khai báo "requires.vanishop" dựa trên giá trị này (semver).
    */
    'version' => '0.5.214',

    /*
    | Version API cho plugin (ADR-048) — tách khỏi version Core: chỉ tăng khi bề mặt trong plugin-api.snapshot đổi
    | (class #[PluginApi], hook, PluginServiceProvider, helper). Đổi phá vỡ class stable → tăng major. Plugin khai
    | requires.extension_api.
    */
    'extension_api' => '1.101.0',

    /*
    | Kết nối đọc cho thống kê/báo cáo (OrderStatistics, plugin Reports) — db-refactor G3. Đặt DB_REPORT_CONNECTION=mysql_report
    | (config/database.php, host DB_REPORT_HOST — thường là read replica). Trống = kết nối mặc định.
    */
    'database' => [
        'report_connection' => env('DB_REPORT_CONNECTION'),
    ],
    // Giai đoạn của API cho plugin (Owner 2026-11-18): `dev` = đang phát triển, API chưa chốt — ưu tiên Core; thay đổi phá
    // vỡ (đổi constructor DTO, đổi/xoá method…) chỉ cần tăng minor + ghi CHANGELOG-extension, plugin trong repo cập nhật
    // theo trong cùng commit. `stable` = đã chốt: xoá/đổi phần stable bắt tăng major (ADR-048 §5).
    'extension_api_stage' => env('VANI_EXTENSION_API_STAGE', 'dev'),

    // Dấu báo PHP-FPM đọc lại file cache PHP do CLI ghi lại (opcache `validate_timestamps=0`) — Shared\Support\CompiledPhpFiles.
    'opcache_stamp_path' => $relativeToBase(env('VANI_OPCACHE_STAMP_PATH', 'bootstrap/cache')),

    'plugins' => [
        'path' => $relativeToBase(env('VANI_PLUGINS_PATH', 'custom/plugin')),
        'cache' => $relativeToBase(env('VANI_PLUGINS_CACHE', 'bootstrap/cache/vanishop-plugins.php')),
        // Tài nguyên tĩnh của plugin (manifest `assets`) publish ra đây khi bật plugin / `vani:plugin:assets` (deploy).
        'assets' => [
            'path' => env('VANI_PLUGINS_ASSETS_PATH', public_path('plugins')),
            'url' => env('VANI_PLUGINS_ASSETS_URL'),
        ],
        // Tắt toàn bộ plugin khi có sự cố (xem docs/05-plugin/plugin-system.md §8).
        'safe_mode' => (bool) env('VANI_PLUGINS_SAFE_MODE', false),
        // Circuit breaker cho lời gọi plugin trên luồng tuỳ chọn (Extensions::call): N lỗi trong 1 phút → bỏ qua M giây.
        'breaker' => [
            'threshold' => (int) env('VANI_PLUGIN_BREAKER_THRESHOLD', 5),
            'cooldown' => (int) env('VANI_PLUGIN_BREAKER_COOLDOWN', 300),
        ],
    ],

    /*
    | Admin trên domain chung (ADR-020): đường dẫn cấu hình được, không dùng 2FA nên cần kiểm soát bù trừ.
    */
    'admin' => [
        // Nạp từ DB lúc khởi động (super admin đổi ở Admin → Đường dẫn Admin, hoặc `php artisan vani:admin-path`).
        // Production: đặt giá trị khó đoán, ví dụ "quan-tri-7f3k".
        'path' => 'admin',
        // IP/CIDR được phép vào Admin, phân tách bằng dấu phẩy. Rỗng = không giới hạn.
        'ip_allowlist' => array_values(array_filter(array_map('trim', explode(',', (string) env('VANI_ADMIN_IP_ALLOWLIST', ''))))),
        // Cookie phiên riêng của Admin (tách khỏi phiên khách hàng trên storefront).
        'session_cookie' => env('VANI_ADMIN_SESSION_COOKIE', 'vanishop_admin_session'),
        // Hết phiên sau N phút không hoạt động.
        'idle_minutes' => (int) env('VANI_ADMIN_IDLE_MINUTES', 30),
        // Đăng nhập sai quá N lần (theo email + IP) → khoá tạm (thời gian khoá do RateLimiter, 60 giây).
        'login_max_attempts' => (int) env('VANI_ADMIN_LOGIN_MAX_ATTEMPTS', 5),
        // Kiểm tra mật khẩu có trong danh sách bị lộ (gọi dịch vụ ngoài, chỉ gửi 5 ký tự đầu của hash SHA-1).
        'check_breached_passwords' => (bool) env('VANI_ADMIN_CHECK_BREACHED_PASSWORDS', env('APP_ENV') === 'production'),
    ],

    /*
    | Đường dẫn gốc dành riêng của storefront — đường dẫn Admin không được trùng.
    */
    'reserved_paths' => [
        'api', 'tai-khoan', 'up', 'build', 'storage', 'sitemap.xml', 'robots.txt', 'favicon.ico',
        'danh-muc', 'thuong-hieu', 'tim-kiem', 'san-pham', 'gio-hang', 'thanh-toan', 'don-hang', 'p', 'tra-cuu-don', 'cache', '_vani',
        // Tiền tố ngôn ngữ không mặc định (ADR-038).
        'en',
    ],

    /*
    | Native storefront (ADR-025): thư mục theme và theme mặc định (Admin → Cấu hình `core.theme` ghi đè).
    */
    'storefront' => [
        'themes_path' => $relativeToBase(env('VANI_THEMES_PATH', 'custom/theme')),
        'theme' => env('VANI_THEME', 'vani-base'),
        // Nguồn đơn storefront nhận qua header X-Vani-Source (báo cáo theo kênh); giá trị lạ → mục đầu tiên.
        'sources' => ['web', 'app', 'zalo'],
        // Chế độ storefront (0.5.164, G35): `native` (mặc định) = theme Blade phục vụ khách; `headless` = storefront ngoài
        // (Next.js…) phục vụ khách, mọi route web `storefront.*` (Core và trang plugin) trả 404. Admin, Storefront API,
        // Integration API, callback/IPN, webhook giữ nguyên. `headless` bắt buộc có `url` (vani:security:check, /health).
        'mode' => env('VANI_STOREFRONT_MODE', 'native'),
        // Origin công khai của storefront ngoài (0.5.164, G36), vd. https://shop.example.vn. Đặt → mọi URL tuyệt đối của route
        // `storefront.*` (API `url`, email, chuyển hướng sau thanh toán, sitemap…) dùng origin này với cùng đường dẫn
        // (storefront ngoài giữ sơ đồ URL của Blade). Trống = host của VaniShop.
        'url' => rtrim((string) env('VANI_STOREFRONT_URL', ''), '/') ?: null,
        'revalidate_url' => env('VANI_STOREFRONT_REVALIDATE_URL'),
        'revalidate_secret' => env('VANI_STOREFRONT_REVALIDATE_SECRET'),
        'allowed_origins' => array_values(array_filter(array_map('trim', explode(',', (string) env('VANI_STOREFRONT_ALLOWED_ORIGINS', ''))))),
        'viewer_proxies' => array_values(array_filter(array_map('trim', explode(',', (string) env('VANI_STOREFRONT_VIEWER_PROXIES', ''))))),
        'trusted_read_routes' => array_values(array_filter(array_map('trim', explode(',', (string) env('VANI_STOREFRONT_TRUSTED_READ_ROUTES', ''))))),
        'trusted_keys' => ['sha256' => StorefrontKeys::hashes((string) env('VANI_STOREFRONT_KEYS', ''))],
        // Cache trang công khai (ADR-051, storefront §5). `app` (mặc định): trang công khai render không phiên, HTML lưu
        // trong ứng dụng kèm tag dữ liệu, xoá theo lô mỗi phút; phần riêng của khách (giỏ, đăng nhập, thông báo) lấy bằng
        // JS qua GET /_vani/phien. `cdn`: như `app` + header cho CDN (s-maxage, danh sách tag). `off`: có phiên, không cache.
        'page_cache' => [
            'mode' => env('VANI_PAGE_CACHE', 'app'),
            // Hạn tối đa của bản trong ứng dụng (lưới an toàn khi sót tag).
            'ttl' => (int) env('VANI_PAGE_CACHE_APP_TTL', 3600),
            // Trang ghi quá số tag sản phẩm này thì dùng tag thô `catalog:listing`.
            'max_product_tags' => 200,
            // Quá số giá trị lọc trong query thì không lưu (tổ hợp quá nhiều so với lượt trúng).
            'max_filter_values' => 4,
            // Tham số query được lưu cache (trang danh sách, sản phẩm, API). Có tham số khác → không lưu (`X-Vani-Cache-Reason:
            // query`). Plugin có trang công khai dùng tham số riêng thì thêm vào đây.
            'query_params' => ['page', 'per_page', 'sort', 'status', 'category', 'collection', 'brand', 'opt', 'attr', 'price_min', 'price_max', 'sku', 'q'],
            // Tham số theo dõi bỏ khỏi khoá cache và khỏi request trước khi render (mẫu fnmatch).
            'ignored_query' => ['utm_*', 'gclid', 'gbraid', 'wbraid', 'fbclid', 'msclkid', 'ttclid', 'zarsrc', 'zarsi', '_gl', 'mc_cid', 'mc_eid'],
            // Request của nhân viên (Admin) gom tối đa số tag này thì xoá ngay khi request xong; nhiều hơn → theo lô mỗi phút.
            'immediate_max_tags' => 200,
            // Chống dồn tải: một request render, request khác cùng trang chờ tối đa lock_wait_ms.
            'lock_seconds' => 10,
            'lock_wait_ms' => 3000,
            // Chế độ `cdn`.
            's_maxage' => (int) env('VANI_PAGE_CACHE_TTL', 300),
            'stale_while_revalidate' => 600,
            'cdn_tag_header' => env('VANI_PAGE_CACHE_TAG_HEADER', 'Cache-Tag'),
        ],
    ],

    // Rate limit (số request mỗi phút theo IP; integration-api có client dùng hạn mức riêng của client).
    'rate_limits' => [
        'storefront_api' => (int) env('VANI_RATE_STOREFRONT_API', 240),
        // Request có header X-Vani-Storefront-Key khớp `storefront.trusted_keys` (máy chủ storefront ngoài gọi cho chính nó):
        // một hạn mức chung theo khoá thay vì theo IP máy chủ (0.5.162, G23).
        'storefront_trusted' => (int) env('VANI_RATE_STOREFRONT_TRUSTED', 3000),
        'cart_create' => 30,
        'checkout' => 20,
        // Áp mã giảm giá (API + form): chặn dò mã (security §5).
        'voucher' => 10,
        'order_track' => 10,
        'customer_auth' => 20,
        // Callback/webhook từ cổng, hãng: cao vì đối tác gửi dồn từ ít IP.
        'payment_callbacks' => 600,
        'shipping_webhooks' => 600,
        // Integration API khi chưa xác định được client.
        'integration_anonymous' => 60,
    ],

    // Proxy tin cậy (load balancer/CDN đứng trước app): IP/CIDR phân tách dấu phẩy, hoặc '*' khi app chỉ nhận
    // traffic qua LB. Trống = không tin X-Forwarded-* (IP khách, HTTPS sẽ sai nếu có LB).
    'trusted_proxies' => env('VANI_TRUSTED_PROXIES', ''),

    // vani:install: plugin cài + bật thêm sau plugin hệ thống (id phân tách dấu phẩy, thứ tự phụ thuộc tự xếp).
    // Danh sách mở bán SME: docs/20-roadmap/go-live-sme.md §2.
    'install' => [
        'plugins' => array_values(array_filter(array_map('trim', explode(',', (string) env('VANI_INSTALL_PLUGINS', ''))))),
    ],

    // Số web node phục vụ cửa hàng (ADR-052): 1 = cấu hình SME, queue/cache/session dùng database hoặc file là đủ;
    // > 1 thì vani:security:check yêu cầu Redis dùng chung (production §12).
    'deployment' => [
        'web_nodes' => max(1, (int) env('VANI_WEB_NODES', 1)),
    ],

    // Cảnh báo tự động (vani:alerts:check mỗi phút, observability §7). Kênh mặc định: email; plugin thêm kênh khác.
    'alerts' => [
        'mail_to' => array_values(array_filter(array_map('trim', explode(',', (string) env('VANI_ALERT_EMAILS', ''))))),
        // Nhắc lại khi cảnh báo còn (phút) theo mức độ.
        'repeat_minutes' => ['critical' => 30, 'high' => 120, 'normal' => 1440],
        'outbox_backlog' => (int) env('VANI_ALERT_OUTBOX_BACKLOG', 500),
        'outbox_lag_minutes' => 5,
        'queue_wait_seconds' => (int) env('VANI_ALERT_QUEUE_WAIT', 120),
        // Tỷ lệ thanh toán online thất bại trong 60 phút (khi có ít nhất `payment_min_sample` khoản đã có kết quả).
        'payment_failure_rate' => 0.3,
        'payment_min_sample' => 10,
        // Lượt đặt hàng lỗi hệ thống (không tính từ chối nghiệp vụ) trong N phút gần nhất, khi có ít nhất `checkout_min_sample` lượt.
        'checkout_error_rate' => 0.02,
        'checkout_window_minutes' => 5,
        'checkout_min_sample' => 20,
        // Cổng thu tiền ngoài hệ thống (thu khi giao, xác nhận thủ công) không tính vào tỷ lệ: lấy theo capability của cổng.
        // Diễn tập khôi phục backup thành công gần nhất không quá N ngày (production; operations §8 — mỗi quý).
        'backup_drill_days' => (int) env('VANI_ALERT_BACKUP_DRILL_DAYS', 100),
    ],

    // Load test (scripts/load): IP máy phát tải được bỏ qua rate limit storefront — chỉ staging/dev, bị bỏ qua ở production.
    'load_test' => [
        'bypass_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('VANI_LOAD_TEST_IPS', ''))))),
    ],

    'security' => [
        // HSTS (giây) khi HTTPS + production. Hạ xuống (vd. 300) trong tuần đầu go-live nếu chưa chắc mọi subdomain có HTTPS.
        'hsts_max_age' => (int) env('VANI_HSTS_MAX_AGE', 31536000),
    ],

    'health' => [
        // Token để GET /health trả chi tiết từng kiểm tra (header X-Health-Token). Trống = chỉ trả status.
        'token' => env('VANI_HEALTH_TOKEN', ''),
    ],

    'media' => [
        // Disk lưu ảnh catalog: 'public' cho dev (cần php artisan storage:link), S3-compatible tại VN cho production.
        'disk' => env('VANI_MEDIA_DISK', 'public'),
        // Thư viện ảnh: dung lượng tối đa mỗi ảnh (KB) và số ảnh mỗi lần tải lên.
        'max_upload_kb' => (int) env('VANI_MEDIA_MAX_UPLOAD_KB', 10 * 1024),
        // Video (mp4, webm) trong Thư viện ảnh (0.3.91): dung lượng tối đa mỗi file (KB). Video không thu nhỏ — phục vụ file
        // gốc (web server/CDN trả trực tiếp, hỗ trợ tua). Nhớ nâng upload_max_filesize/post_max_size của PHP và
        // client_max_body_size của Nginx tương ứng.
        'max_video_kb' => (int) env('VANI_MEDIA_MAX_VIDEO_KB', 100 * 1024),
        'max_files_per_upload' => 20,

        // Ảnh thu nhỏ tạo khi có request đầu tiên, lưu tại public/cache (lần sau web server trả file tĩnh). Giữ định
        // dạng gốc; plugin đóng góp ImageFormat (vd. vani.media-webp) để đổi định dạng đầu ra.
        'cache' => [
            'path' => env('VANI_MEDIA_CACHE_PATH', public_path('cache')),
            // Chỉ các chiều rộng này được tạo (chặn request tuỳ ý kích thước làm đầy đĩa/CPU).
            'widths' => [160, 400, 800, 1600],
            'quality' => 80,
            // "Ảnh gốc" phục vụ ra ngoài (ImageCache::original): file tải lên thu vừa khung này (không phóng to), nén theo
            // `quality`, bỏ EXIF/GPS. File tải lên giữ nguyên trên disk, chỉ Core dùng (Admin, dự phòng khi lỗi xử lý).
            'original' => ['width' => 4160, 'height' => 6240],
        ],
    ],

    /*
    | Thị trường của cửa hàng: ngôn ngữ, múi giờ, định dạng hiển thị. Core không ghi cứng giá trị nào trong số này.
    */
    'locale' => [
        // Ngôn ngữ mặc định + danh sách hỗ trợ (storefront đổi bằng header X-Vani-Locale). Mặc định cũng là ngôn ngữ
        // dự phòng của bản dịch, mẫu thông báo và dữ liệu nhập (tên sản phẩm bắt buộc có bản dịch này).
        'default' => env('VANI_LOCALE', 'vi'),
        // Hiện cửa hàng chỉ bán tiếng Việt (Owner 2026-11-05). Cơ chế đa ngôn ngữ (bản dịch, URL `/<mã>`, hreflang,
        // tab bản dịch Admin) vẫn giữ: thêm ngôn ngữ = `VANI_LOCALES=vi,en` + khai `labels`/`paths`. Test chạy `vi,en`.
        'supported' => array_values(array_filter(array_map('trim', explode(',', (string) env('VANI_LOCALES', 'vi'))))),
        // Tên hiển thị của ngôn ngữ (tab bản dịch trong Admin).
        'labels' => ['vi' => 'Tiếng Việt', 'en' => 'English'],
        // Mã ngôn ngữ_vùng cho thẻ chia sẻ `og:locale` (Facebook, Zalo); chưa khai thì dùng nguyên mã ngôn ngữ.
        'og_locales' => ['vi' => 'vi_VN', 'en' => 'en_US'],
        // Đường dẫn storefront theo ngôn ngữ (ADR-038), khoá = tên route bỏ `storefront.`. Ngôn ngữ mặc định không tiền
        // tố; ngôn ngữ khác dưới `/<mã>`. Ngôn ngữ (hoặc khoá) chưa khai báo dùng đường dẫn của ngôn ngữ mặc định.
        'paths' => [
            'vi' => [
                'home' => '/',
                'categories' => 'danh-muc',
                'category' => 'danh-muc/{slug}',
                'collection' => 'bo-suu-tap/{slug}',
                'brands' => 'thuong-hieu',
                'brand' => 'thuong-hieu/{slug}',
                'search' => 'tim-kiem',
                'product' => 'san-pham/{slug}',
                'cart' => 'gio-hang',
                'cart.update' => 'gio-hang/{line}',
                'cart.remove' => 'gio-hang/{line}/xoa',
                'cart.select' => 'gio-hang/chon',
                'cart.voucher' => 'gio-hang/ma-giam-gia',
                'checkout' => 'thanh-toan',
                'order' => 'don-hang/{order}',
                'order.returns.store' => 'don-hang/{order}/doi-tra',
                'order.returns.cancel' => 'don-hang/{order}/doi-tra/{return}/huy',
                'order.returns.shipped' => 'don-hang/{order}/doi-tra/{return}/da-gui',
                'order.returns.photos' => 'don-hang/{order}/doi-tra/{return}/anh',
                'order.pay' => 'don-hang/{order}/thanh-toan',
                'order.received' => 'don-hang/{order}/da-nhan',
                'track' => 'tra-cuu-don',
                'account' => 'tai-khoan',
                'account.login' => 'tai-khoan/dang-nhap',
                'account.register' => 'tai-khoan/dang-ky',
                'account.register.verify' => 'tai-khoan/dang-ky/xac-minh/{token}',
                'account.register.otp' => 'tai-khoan/dang-ky/nhap-ma',
                'account.password.forgot' => 'tai-khoan/quen-mat-khau',
                'account.password.reset' => 'tai-khoan/dat-lai-mat-khau/{token}',
                'account.orders' => 'tai-khoan/don-hang',
                'account.order' => 'tai-khoan/don-hang/{order}',
                'account.order.cancel' => 'tai-khoan/don-hang/{order}/huy',
                'account.addresses' => 'tai-khoan/dia-chi',
                'account.addresses.create' => 'tai-khoan/dia-chi/them',
                'account.addresses.edit' => 'tai-khoan/dia-chi/{address}/sua',
                'account.addresses.item' => 'tai-khoan/dia-chi/{address}',
                'account.addresses.default' => 'tai-khoan/dia-chi/{address}/mac-dinh',
                'account.profile' => 'tai-khoan/ho-so',
                'account.marketing' => 'tai-khoan/nhan-tin',
                'account.unsubscribe' => 'tai-khoan/huy-nhan-tin/{customer}/{channel}',
                'account.email.verify' => 'tai-khoan/xac-minh-email/{token}',
                'account.email.resend' => 'tai-khoan/xac-minh-email',
                'account.password' => 'tai-khoan/mat-khau',
                'account.delete' => 'tai-khoan/xoa',
                'account.delete.code' => 'tai-khoan/xoa/gui-ma',
                'account.logout' => 'tai-khoan/dang-xuat',
            ],
            'en' => [
                'home' => '/',
                'categories' => 'categories',
                'category' => 'category/{slug}',
                'collection' => 'collections/{slug}',
                'brands' => 'brands',
                'brand' => 'brands/{slug}',
                'search' => 'search',
                'product' => 'products/{slug}',
                'cart' => 'cart',
                'cart.update' => 'cart/{line}',
                'cart.remove' => 'cart/{line}/remove',
                'cart.select' => 'cart/select',
                'cart.voucher' => 'cart/voucher',
                'checkout' => 'checkout',
                'order' => 'orders/{order}',
                'order.returns.store' => 'orders/{order}/returns',
                'order.returns.cancel' => 'orders/{order}/returns/{return}/cancel',
                'order.returns.shipped' => 'orders/{order}/returns/{return}/shipped',
                'order.returns.photos' => 'orders/{order}/returns/{return}/photos',
                'order.pay' => 'orders/{order}/pay',
                'order.received' => 'orders/{order}/received',
                'track' => 'track-order',
                'account' => 'account',
                'account.login' => 'account/login',
                'account.register' => 'account/register',
                'account.register.verify' => 'account/register/verify/{token}',
                'account.register.otp' => 'account/register/code',
                'account.password.forgot' => 'account/forgot-password',
                'account.password.reset' => 'account/reset-password/{token}',
                'account.orders' => 'account/orders',
                'account.order' => 'account/orders/{order}',
                'account.order.cancel' => 'account/orders/{order}/cancel',
                'account.addresses' => 'account/addresses',
                'account.addresses.create' => 'account/addresses/new',
                'account.addresses.edit' => 'account/addresses/{address}/edit',
                'account.addresses.item' => 'account/addresses/{address}',
                'account.addresses.default' => 'account/addresses/{address}/default',
                'account.profile' => 'account/profile',
                'account.marketing' => 'account/marketing',
                'account.unsubscribe' => 'account/unsubscribe/{customer}/{channel}',
                'account.email.verify' => 'account/verify-email/{token}',
                'account.email.resend' => 'account/verify-email',
                'account.password' => 'account/password',
                'account.delete' => 'account/delete',
                'account.delete.code' => 'account/delete/code',
                'account.logout' => 'account/logout',
            ],
        ],
        // Luật số điện thoại (PhoneNumberPolicy): `vn` — plugin hệ thống vani.phone-vn (0912…, 84…, +84…); Core chỉ có
        // `international` (chỉ nhận số dạng +…). Implementation không có hiệu lực → `international`.
        'phone_policy' => env('VANI_PHONE_POLICY', 'vn'),
        // Múi giờ hiển thị và nhập liệu (Admin, email, số đơn theo tháng, kỳ báo cáo). DB lưu UTC.
        'timezone' => env('VANI_TIMEZONE', 'Asia/Ho_Chi_Minh'),
        // Định dạng ngày giờ hiển thị (PHP date()).
        'formats' => [
            'date' => 'd/m/Y',
            'datetime' => 'd/m/Y H:i',
            'datetime_seconds' => 'd/m/Y H:i:s',
            'short_datetime' => 'd/m H:i',
        ],
        // Định dạng tiền: 1.250.000 ₫. Ký hiệu theo mã tiền tệ (thiếu → in mã).
        'money' => [
            'thousands_separator' => '.',
            'decimal_separator' => ',',
            'symbols' => ['VND' => '₫', 'USD' => '$'],
        ],
        // Số rút gọn cho dashboard/báo cáo (định dạng `compact`): 1,3 N · 2,4 Tr · 1,2 Tỷ — đơn vị nghìn/triệu/tỷ theo ngôn ngữ.
        'compact_units' => [
            'vi' => ['N', 'Tr', 'Tỷ'],
            'en' => ['K', 'M', 'B'],
        ],
    ],

    /*
    | Tiền tệ của cửa hàng (một cửa hàng — một tiền tệ, ADR-028).
    */
    'currency' => env('VANI_CURRENCY', 'VND'),

    /*
    | Đơn hàng: số đơn một dãy cho cả cửa hàng (ADR-028), dạng <tiền tố><yymm>-<6 số>.
    */
    // Các mục đánh dấu [Admin] là giá trị mặc định: chủ shop đổi ở Admin → Cài đặt (namespace core), Admin để trống thì
    // dùng giá trị ở đây.
    'orders' => [
        'number_prefix' => env('VANI_ORDER_NUMBER_PREFIX', 'VN'), // [Admin]
    ],

    'pricing' => [
        // Chiến lược chọn giá (extension point PricingStrategy).
        'strategy' => env('VANI_PRICING_STRATEGY', 'price_list_priority'),
    ],

    'cart' => [
        // Giới hạn chống giỏ ảo / gom hàng.
        'max_line_quantity' => (int) env('VANI_CART_MAX_LINE_QUANTITY', 20), // [Admin]
        'max_lines' => (int) env('VANI_CART_MAX_LINES', 50), // [Admin]
        // Giỏ không hoạt động quá số ngày này bị xoá (vani:cart:prune, chạy hằng ngày).
        'ttl_days' => (int) env('VANI_CART_TTL_DAYS', 30), // [Admin]
        // Giỏ của khách không hoạt động quá số phút này → CartAbandoned (vani:cart:detect-abandoned, 5 phút/lần).
        'abandoned_after_minutes' => (int) env('VANI_CART_ABANDONED_AFTER_MINUTES', 60), // [Admin]
    ],

    /*
    | COD, chuyển khoản, phí giao cố định, VAT VN là plugin hệ thống (ADR-029) — cấu hình nằm trong
    | custom/plugin/{Cod,BankTransfer,ShippingFlatRate,TaxVnVat}/Config và Admin → Cấu hình.
    */

    'payment' => [
        // Cổng giữ tiền (CapturesLater): `shipped` = thu khi vận đơn rời kho; `manual` = nhân viên bấm thu.
        'capture_on' => env('VANI_PAYMENT_CAPTURE_ON', 'shipped'), // [Admin]
        // vani:payment:reconcile chỉ hỏi cổng về khoản pending tạo trước N phút (tránh đua với callback đang tới).
        'reconcile_after_minutes' => (int) env('VANI_PAYMENT_RECONCILE_AFTER_MINUTES', 5),
    ],

    'fulfillment' => [
        // Tự tạo vận đơn khi đơn được xác nhận.
        'auto_create' => (bool) env('VANI_FULFILLMENT_AUTO_CREATE', true), // [Admin]
        // Đặt vận đơn ở hãng có API (ADR-046 chốt ②): `manual` — khi nhân viên bấm "Đẩy lên hãng" sau khi đóng gói (mặc định);
        // `on_create` — đặt ngay khi tạo vận đơn. Plugin tự động hoá gọi Fulfillment\Contracts\ShipmentBooking.
        'booking' => env('VANI_FULFILLMENT_BOOKING', 'manual'), // [Admin]
        // Carrier mặc định cho vận đơn mới (plugin hãng: ghn, ghtk…).
        'default_carrier' => env('VANI_FULFILLMENT_CARRIER', 'manual'), // [Admin]
        'sourcing' => env('VANI_FULFILLMENT_SOURCING', 'reserved_locations'),
        // Menu Admin "Giao hàng" (trang vận đơn riêng, ADR-043): `auto` — chỉ hiện khi có hãng kết nối API (tự đặt vận đơn)
        // hoặc từ 2 kho giao online (vani.warehouse); shop nhỏ làm mọi việc giao hàng ngay trên trang đơn. `always` | `never`.
        'admin_menu' => env('VANI_FULFILLMENT_MENU', 'auto'),
        // Khối lượng mỗi sản phẩm khi biến thể chưa khai báo (file gửi hãng, 0.3.97).
        'default_item_weight_gram' => (int) env('VANI_FULFILLMENT_DEFAULT_ITEM_GRAM', 300), // [Admin]
        // Số ngày sau khi giao để đơn chuyển "completed" (hết hạn đổi trả).
        'return_window_days' => (int) env('VANI_RETURN_WINDOW_DAYS', 7), // [Admin]
        // Khách bấm "Đã nhận hàng" được khi đơn đang giao quá số ngày này (đã giao hết thì bấm được ngay).
        'confirm_receipt_after_days' => (int) env('VANI_CONFIRM_RECEIPT_AFTER_DAYS', 5), // [Admin]
    ],

    'returns' => [
        // ReturnPolicy (extension point). days_window dùng VANI_RETURN_WINDOW_DAYS.
        'policy' => env('VANI_RETURN_POLICY', 'days_window'),
        // Ảnh đính kèm yêu cầu đổi trả (§3.13-3): disk riêng tư (không public), tối đa 5 ảnh, mỗi ảnh ≤ 5 MB.
        'attachments_disk' => env('VANI_RETURN_ATTACHMENTS_DISK', 'local'),
        // Ảnh là dữ liệu cá nhân (L16): xoá khi yêu cầu đã đóng quá số ngày này (lệnh hằng đêm vani:returns:purge-attachments).
        'attachments_retention_days' => (int) env('VANI_RETURN_ATTACHMENTS_RETENTION_DAYS', 90), // [Admin]
        // Chỉ là dữ liệu ban đầu của danh mục lý do (migration 0.3.74); sau đó quản lý ở Admin → Đổi trả → Lý do.
        'reasons' => ['wrong_size', 'not_as_described', 'defective', 'changed_mind', 'other'],
    ],

    'tax' => [
        // Mã TaxCalculator mặc định (plugin vani.tax-vn-vat: `vn_vat_inclusive`); không có hiệu lực → `none`.
        'calculator' => env('VANI_TAX_CALCULATOR', 'vn_vat_inclusive'),
    ],

    'promotion' => [
        // Giá sàn: tổng giảm của một dòng không vượt tỷ lệ này (basis points; 5000 = 50%, NĐ 81/2018 — pháp chế xác nhận).
        // Chính sách của cửa hàng tại VN; Core không cấu hình = 10000 (không giới hạn).
        'max_discount_bp' => (int) env('VANI_PROMOTION_MAX_DISCOUNT_BP', 5000), // [Admin]
    ],

    // Dữ liệu demo (`php artisan db:seed --class=DemoSeeder`, chỉ dev): thư mục ảnh sản phẩm (trống = bộ ảnh đi kèm
    // database/seeders/Demo/photos). Seed lưu file nguồn vào Thư viện ảnh.
    'demo' => [
        'images' => env('VANI_DEMO_IMAGES'),
    ],

    'inventory' => [
        // Extension point InventoryStrategy (ví dụ channel allocation). Chỉ được giảm ATS.
        'strategy' => env('VANI_INVENTORY_STRATEGY', 'standard'),
        // Mặc định của ngưỡng "sắp hết hàng" (ATS <= ngưỡng; không lộ số tồn chính xác). Cửa hàng đổi ở Admin → Cấu hình
        // (`inventory.low_stock_threshold`).
        'low_stock_threshold' => (int) env('VANI_LOW_STOCK_THRESHOLD', 3),
    ],

    'customer' => [
        // Token Bearer của Storefront API (ADR-024).
        'token_ttl_days' => (int) env('VANI_CUSTOMER_TOKEN_TTL_DAYS', 90),
        // Đăng nhập mạng xã hội (AuthProvider): redirect_uri phải bắt đầu bằng một trong các tiền tố này (chống open redirect).
        'auth_redirect_uris' => array_values(array_filter(array_map('trim', explode(',', (string) env('VANI_AUTH_REDIRECT_URIS', (string) env('APP_URL', '')))))),
        // Đăng ký bằng email (mặc định của Core, 0.5.12): link xác minh và link đặt lại mật khẩu gửi qua email.
        'email_auth' => [
            'verify_ttl_hours' => (int) env('VANI_CUSTOMER_VERIFY_TTL_HOURS', 24),
            'reset_ttl_minutes' => (int) env('VANI_CUSTOMER_RESET_TTL_MINUTES', 60),
            // URL trong email trỏ về app riêng (`{token}` được thay).
            'verify_url' => env('VANI_CUSTOMER_VERIFY_URL'),
            'reset_url' => env('VANI_CUSTOMER_RESET_URL'),
            // Xác minh email sau khi đổi/thêm email trong hồ sơ (0.5.32).
            'verify_email_url' => env('VANI_CUSTOMER_VERIFY_EMAIL_URL'),
            // Link huỷ nhận tin marketing (0.5.163, G34): `{token}` được thay; trống = trang Blade có chữ ký như trước.
            // Có storefront ngoài → mặc định `<storefront>/huy-nhan-tin/{token}`.
            'unsubscribe_url' => env('VANI_CUSTOMER_UNSUBSCRIBE_URL'),
        ],
        // OTP: khung gửi mã (OtpSender) dùng bởi plugin đăng nhập OTP (`vani.phone-otp-login`).
        'otp' => [
            // Giới hạn yêu cầu OTP trong cửa sổ `window` giây (chống SMS pumping).
            'per_phone' => (int) env('VANI_OTP_PER_PHONE', 3),
            'per_ip' => (int) env('VANI_OTP_PER_IP', 10),
            'window' => (int) env('VANI_OTP_WINDOW', 600),
            // Hiệu lực mã (giây) và số lần nhập sai tối đa.
            'ttl' => (int) env('VANI_OTP_TTL', 300),
            'max_attempts' => (int) env('VANI_OTP_MAX_ATTEMPTS', 5),
            // CHỈ dev: ghi mã OTP vào log khi chưa có kênh SMS/ZNS.
            'log_sender' => (bool) env('VANI_OTP_LOG_SENDER', env('APP_ENV') === 'local'),
        ],
    ],

    'integration' => [
        // Backoff giữa các lần gửi lại (giây); hết danh sách → dead. docs/11-integration/integration-platform.md §7
        'retry_delays' => [60, 300, 900, 3600, 21600, 86400],
        'retry_jitter' => 0.2,
        // Message "processing" quá lâu (worker chết) được trả về hàng đợi.
        'processing_timeout' => (int) env('VANI_INTEGRATION_PROCESSING_TIMEOUT', 600),
        // Webhook lỗi liên tục quá số giờ này → subscription tạm dừng.
        'webhook_pause_after_hours' => (int) env('VANI_WEBHOOK_PAUSE_AFTER_HOURS', 24),
        // Circuit breaker theo connector: mở sau N lỗi retryable liên tiếp, thử lại sau M giây.
        'circuit_threshold' => (int) env('VANI_INTEGRATION_CIRCUIT_THRESHOLD', 5),
        'circuit_cooldown' => (int) env('VANI_INTEGRATION_CIRCUIT_COOLDOWN', 60),
        // Integration API: lệch thời gian tối đa (giây) giữa timestamp trong chữ ký HMAC và giờ server (chống replay).
        'signature_tolerance' => (int) env('VANI_INTEGRATION_SIGNATURE_TOLERANCE', 300),
    ],

    'hooks' => [
        // Gọi hook chưa khai báo sẽ ném lỗi (local/testing) thay vì bị bỏ qua.
        'strict' => (bool) env('VANI_HOOKS_STRICT', in_array(env('APP_ENV'), ['local', 'testing'], true)),
        // Listener chạy lâu hơn ngưỡng này (ms) được ghi cảnh báo `hook_duration_ms` kèm plugin.
        'slow_ms' => (float) env('VANI_HOOKS_SLOW_MS', 50),
        // Ghi log debug mỗi lần gọi hook (tên, loại, plugin đang nghe) để dò luồng. Mặc định theo APP_DEBUG; rất nhiều
        // dòng (mỗi view/trang Admin có điểm tự động) → tắt bằng VANI_HOOKS_TRACE=false khi không cần.
        'trace' => (bool) env('VANI_HOOKS_TRACE', env('APP_DEBUG', false)),
    ],
];
