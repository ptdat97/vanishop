# Operations

> Trạng thái: **Partially Implemented** — queue, scheduler, cache, ảnh thu nhỏ, backup theo code; kiến trúc nhiều node, CDN và PITR là mục tiêu. Cài đặt, deploy và xử lý sự cố với mã nguồn hiện tại: [production](production.md). Hạ tầng tại Việt Nam ([ADR-018](../19-adr/ADR-018-infrastructure-vietnam.md)). Giám sát: [observability](../16-observability/observability.md). CI: [testing §8](../17-testing/testing.md).

## 1. Môi trường

| Môi trường | Mục đích | Dữ liệu | Tích hợp |
|---|---|---|---|
| `local` | Phát triển | Seeder/factory | Fake connector |
| `ci` | Test tự động | SQLite in-memory (unit) + MySQL 8.4 service (feature, concurrency) | Fake |
| `staging` | UAT, demo nghiệp vụ | Dữ liệu giả lập/ẩn danh | Sandbox ERP/cổng TT/hãng VC (ODO khi có) |
| `production` | Vận hành | Thật | Thật |

Không bao giờ copy dữ liệu khách production xuống môi trường thấp hơn nếu chưa ẩn danh hoá.

## 2. Kiến trúc triển khai

Sơ đồ là cấu hình nhiều web node. Mở bán chạy một web node, queue và cache trên database, chưa cần Redis, Horizon và CDN ([ADR-052](../19-adr/ADR-052-sme-load-targets.md)).

```mermaid
flowchart TB
    U([Người dùng]) --> CDN[CDN + WAF<br/>cache trang public, ảnh]
    CDN --> LB[Load Balancer]
    LB --> W1[Web node 1<br/>PHP-FPM]
    LB --> W2[Web node N]
    W1 & W2 --> PG[(MySQL 8.4<br/>primary + replica)]
    W1 & W2 --> RD[(Redis<br/>cache, session, queue, lock)]
    W1 & W2 --> S3[(Object Storage)]
    Q1[Queue workers<br/>Horizon] --> PG & RD & S3
    SCH[Scheduler<br/>1 instance] --> RD
    Q1 --> EXT[[ERP / Cổng TT / Hãng VC / đối tác webhook]]
```

- **Toàn bộ hạ tầng và dữ liệu đặt tại Việt Nam** từ slice Foundation ([ADR-018](../19-adr/ADR-018-infrastructure-vietnam.md)): máy chủ ứng dụng và MySQL managed ở Viettel Cloud (Owner, 2026-12-22), object storage S3-compatible; Redis tự vận hành nếu không có managed. Không cần Meilisearch: tìm kiếm bằng truy vấn SQL (Owner, 2026-11-12).
- **Chạy trên máy chủ thường / VPS** (Owner, 2026-11-27, [ADR-018](../19-adr/ADR-018-infrastructure-vietnam.md)): Nginx + PHP-FPM, queue worker dưới supervisor, scheduler bằng cron. Production không dùng container; staging và dev chạy được bằng Docker ([production §13](production.md#13-staging-và-dev-bằng-docker)). Cửa hàng nhỏ chạy một VPS (web + `queue:work` + cron); tải cao thì thêm web node sau load balancer, chuyển queue sang Redis + Horizon, cron và Horizon vẫn chỉ cần một máy. Script cài đặt (Ansible…) tuỳ chọn để dựng lại máy chủ giống nhau. Cách cài: [production](production.md).
- Backup khác vùng: 2 DC (Hà Nội ↔ TP.HCM).
- Khi có nhiều node, web node **stateless**: session/cache ở Redis, file ở object storage.
- **Không dùng Laravel Octane** (Owner, 2026-11-27): web chạy Nginx + PHP-FPM, mỗi request một tiến trình sạch. Tải cao thì tăng web node, cache trang trong ứng dụng ([ADR-051](../19-adr/ADR-051-tagged-page-cache.md)) và CDN tuỳ chọn. Code vẫn giữ trạng thái theo request (scoped) đúng cho tiến trình phục vụ nhiều việc như queue worker, nhưng không thiết kế hay kiểm thử cho Octane.

## 3. Queue

Ba nhóm worker (`config/horizon.php`). Một web node dùng `queue:work`: một chương trình đọc hai nhóm đầu theo thứ tự trong bảng, một chương trình riêng cho `bulk` ([production §6](production.md#6-tiến-trình-nền)).

| Nhóm Horizon | Queue | Công việc |
|---|---|---|
| `supervisor-1` | `notifications` | Tin giao dịch (`SendNotificationJob`) |
| | `fulfillment` | Đẩy vận đơn lên hãng (`BookShipmentJob`) |
| | `default` | Việc không khai queue: báo storefront ngoài làm mới cache, hoá đơn điện tử (`vani.einvoice`), sự kiện mua hàng gửi từ máy chủ (`vani.tracking-pixels`) |
| `supervisor-background` | `catalog-sync` | Cập nhật read model danh sách: giá niêm yết, còn hàng, dựng lại listing (`SyncListPrices`, `SyncListPricesJob`, `SyncListingAvailability`, `RebuildProductListingJob`) |
| | `low` | Việc nền ưu tiên thấp của plugin (luật `vani.workflow`) |
| `supervisor-bulk` | `bulk` | Nhập file sản phẩm; nhập file hoặc sửa tồn trên 1.000 dòng (theo dõi ở bảng `job_batches`); tác vụ vận hành chạy ngầm từ Admin; phát mã giảm giá theo nhóm, báo có hàng lại, đồng bộ Zalo |

IPN thanh toán xử lý ngay trong request callback. Hàng giữ hết hạn, thanh toán quá hạn và gửi outbox tích hợp do lịch chạy mỗi phút, không qua queue.

Job phát giữa transaction DB: với `database`, dòng job được ghi cùng transaction; với `redis`, kết nối đặt `after_commit` nên job chỉ vào queue sau khi commit. Cả hai trường hợp, transaction bị huỷ thì job không chạy.

Job phải **idempotent**, có `tries`, `backoff`, `timeout`; việc không được chạy trùng dùng `ShouldBeUnique` hoặc `WithoutOverlapping`.

## 4. Scheduler

Lịch từng lệnh và cách cài cron: [production §6](production.md#6-tiến-trình-nền); ý nghĩa và tham số: [production §14](production.md#14-danh-mục-lệnh-vani). Lệnh hằng ngày chạy theo múi giờ cửa hàng, `php artisan schedule:list` in giờ UTC. Trạng thái và nút chạy ngay: Admin → Hệ thống → Tác vụ vận hành.

Khuyến mãi và bảng giá theo lịch có hiệu lực đúng giờ mà không cần tác vụ: thời gian được kiểm lúc tính giá. `vani:pricing:sync-sale-prices` chỉ cập nhật giá dùng cho bộ sưu tập theo khoảng giá.

Dữ liệu được dọn theo hạn:

| Dữ liệu | Hạn giữ | Lệnh |
|---|---|---|
| Nhật ký gửi tin | Cài đặt `notification.retention_months`, mặc định 6 tháng | `model:prune` |
| Giỏ không hoạt động | Cài đặt ở Admin, mặc định 30 ngày | `model:prune` |
| Lịch sử tác vụ vận hành | 30 ngày | `model:prune` |
| Lượt tự động hoá đã kết thúc (`vani.workflow`) | 90 ngày | `model:prune` |
| Idempotency-Key, mã OTP | Tới khi hết hạn | `model:prune` |
| Store cache `durable` và bảng `cache` | Tới khi hết hạn | `vani:cache:prune-durable` |
| Sự kiện, outbox đã gửi, inbox đã xử lý | `integration.retention_months`, mặc định 3 tháng | `vani:integration:prune` |
| Nhật ký thao tác | 24 tháng rồi chuyển sang `audit_logs_archive` | `vani:audit:archive` |
| Ảnh đổi trả của yêu cầu đã đóng | Cài đặt ở Admin, mặc định 90 ngày | `vani:returns:purge-attachments` |
| Từ khoá khách tìm (`vani.search-terms`) | 400 ngày | `vani:search-terms:prune` |
| Lượt xem theo giờ (`vani.product-views`) | 30 ngày rồi gộp theo ngày | `vani:product-views:flush --compact` |

Nhật ký nghiệp vụ (`order_events`, `shipment_events`, `return_events`, `customer_consent_events`) không xoá.

### 4.1 Bảng lớn: read replica và partition (db-refactor G3)

- **Read replica** (mặc định tắt): `DB_READ_HOST=host1,host2` → đọc từ replica, ghi vào `DB_HOST`, `sticky` (request vừa ghi đọc lại từ primary). Thống kê/báo cáo (`OrderStatistics`, plugin Reports) đọc qua kết nối `mysql_report` khi đặt `DB_REPORT_CONNECTION=mysql_report` + `DB_REPORT_HOST`. Màn hình cần số liệu tức thời (giữ hàng, checkout) luôn đọc primary trong transaction.
- **Partition** (chưa bật — làm khi `stock_movements` hoặc `price_history` vượt ~50 triệu dòng): hai bảng này append-only và không có khoá ngoại. Bảng partition không có FK và khoá chính phải gồm cột partition. Làm ngoài giờ cao điểm, sau khi sao lưu:

```sql
ALTER TABLE stock_movements DROP PRIMARY KEY, ADD PRIMARY KEY (id, created_at);
ALTER TABLE stock_movements PARTITION BY RANGE (TO_DAYS(created_at)) (
    PARTITION p2026_11 VALUES LESS THAN (TO_DAYS('2026-12-01')),
    PARTITION p2026_12 VALUES LESS THAN (TO_DAYS('2027-01-01')),
    PARTITION pmax VALUES LESS THAN MAXVALUE
);
-- Mỗi tháng: tách pmax thành tháng mới.
ALTER TABLE stock_movements REORGANIZE PARTITION pmax INTO (
    PARTITION p2027_01 VALUES LESS THAN (TO_DAYS('2027-02-01')),
    PARTITION pmax VALUES LESS THAN MAXVALUE
);
```

  Kiểm tra trước: `SELECT COUNT(*)` và truy vấn nóng có điều kiện `created_at` (EXPLAIN phải có `partitions: …` thu hẹp). Không dựng lại bảng có chỉ mục FULLTEXT (`products`) ngoài kết nối của ứng dụng: kết nối `mysql` tắt stopword (`innodb_ft_enable_stopword = OFF`); dựng lại bằng client khác thì đặt biến này trước.

## 5. Cache

- **Không cache từng sản phẩm hay thương hiệu.** Trang danh sách, tìm kiếm, bảng giá, lưới tồn đọc read model (`product_listing`, `product_facet_values`, `price_variant_index`, `stock_grid_index`) do projector cập nhật theo event — dữ liệu luôn đúng, không cần xoá cache.
- Cache theo khoá có phiên bản (không xoá hàng loạt): tổng số + facet trang danh sách `catalog:search:{phiên bản read model}:…` (600 giây, ngắn lại tới mốc hiện/ẩn kế tiếp của sản phẩm hẹn giờ; `ListingCacheVersion` đổi sau commit khi read model đổi); cài đặt cửa hàng `vani:settings:{phiên bản}:{namespace}` (`DatabaseSettings`: đổi phiên bản sau commit khi lưu cài đặt và sau `migrate`).
- Cache có hạn ngắn (chấp nhận trễ): số đơn của bước đã kết thúc (60 giây), dashboard kho (300 giây). Sitemap (1 giờ), khối bán chạy (1 giờ) dùng `Cache::flexible`: quá hạn tươi thì vẫn trả bản cũ và một request tính lại sau khi trả response.
- **Admin → Cài đặt → Bộ nhớ đệm → Xoá cache** (quyền `settings.manage`, 0.5.104): như `php artisan cache:clear` — xoá store mặc định (cache trang, cài đặt, số đếm, menu, sitemap) và phát `PageCacheTagsInvalidated` toàn bộ cho CDN; giữ store `durable` và ảnh thu nhỏ; có audit `settings.cache_cleared`. Từ chối khi Redis cache dùng chung database với phiên/queue, hoặc `CACHE_DURABLE_STORE` trùng store mặc định. Chỉ xoá cache trang: Admin → Giao diện → Xoá cache trang.
- Khoá không có hạn tự nhiên (plugin đang bật, đường dẫn Admin, kết quả health plugin) có hạn 1 ngày làm lưới an toàn.
- **Hai store:** store mặc định (`CACHE_STORE`) chỉ chứa dữ liệu tính lại được — có thể là Redis allkeys-lru và được `cache:clear`. Dữ liệu tạm phải giữ tới khi hết hạn (token đăng ký, xác minh email, đặt lại mật khẩu, state đăng nhập mạng xã hội, bản xem trước khi nhập file sản phẩm/tồn/giá/mã vận đơn/bảng kê COD, tiến độ thao tác hàng loạt) ở store `durable` (`Modules\Shared\Support\DurableCache`): mặc định bảng `cache_durable`, `cache:clear` không xoá, `vani:cache:prune-durable` (mỗi giờ) dọn dòng hết hạn. Muốn dùng Redis thì khai một store Redis **noeviction** rồi đặt `CACHE_DURABLE_STORE` — không trỏ vào instance allkeys-lru.
- Bộ đếm lượt xem sản phẩm cố ý ở store mặc định (không ghi DB mỗi lượt xem): cache bị xoá thì mất phần chưa ghi, thống kê gần đúng.
- **Cache trang công khai trong ứng dụng** ([ADR-051](../19-adr/ADR-051-tagged-page-cache.md), mặc định `VANI_PAGE_CACHE=app`): HTML trang chủ, danh mục, thương hiệu, sản phẩm, trang CMS lưu ở store mặc định (`vani:page:*`, nén deflate + base64: ~10–30 KB mỗi trang đã xem, trước khi nén 50–165 KB), hạn tối đa 1 giờ (`VANI_PAGE_CACHE_APP_TTL`). Mỗi bản kèm phiên bản các tag dữ liệu đã dùng (`vani:page-cache:tag:*`; quá 200 sản phẩm thì dùng tag `catalog:products`, đổi khi bất kỳ sản phẩm nào đổi); thế hệ cache (`vani:page-cache:generation`) ghi cùng lượt với phiên bản tag nên bản render dở không lưu được dữ liệu cũ, còn lượt xoá ở trang khác không làm bỏ bản đang dựng; đổi dữ liệu → tag vào hàng đợi ở store `durable` → `vani:page-cache:invalidate` (scheduler, **mỗi phút**) đổi phiên bản. Nhân viên sửa trong Admin với ít tag (≤ 200, `page_cache.immediate_max_tags`) thì xoá ngay khi request xong; giá hoặc tồn đổi với ít tag cũng xoá ngay dù do ai (đơn hàng, job), riêng đơn hàng của SKU còn trên ngưỡng sắp hết thì không xoá gì — ngưỡng cửa hàng càng cao, trang càng hay dựng lại; sửa hàng loạt, nhập file lớn thì khách thấy sau tối đa ~1 phút; bảo trì, chế độ hiện giá, theme, nút **Admin → Giao diện → Xoá cache trang** (`vani:page-cache:invalidate --all`) áp dụng ngay. Chưa chạy cron thì request trang công khai tự chạy lô khi lô cuối quá 2 phút. Store `database`: `vani:cache:prune-durable` (mỗi giờ) dọn cả bảng `cache`. Đang sửa theme/view ở máy dev: đặt `VANI_PAGE_CACHE=off` hoặc chạy `--all` sau khi sửa (view đổi không làm đổi khoá cache tới khi đổi version/build).
- **Tự xoá ngay toàn bộ cache trang (0.5.107):** bật/tắt/nâng cấp/gỡ plugin; lệnh deploy `optimize`, `optimize:clear`, `view:cache`, `view:clear`, `config:cache`, `config:clear`, `cache:clear` chạy từ CLI (deploy sửa Blade không đổi version vẫn thấy ngay). Store cache lỗi (Redis mất kết nối): trang công khai vẫn phục vụ, không cache (`X-Vani-Cache-Reason: cache_error`, log cảnh báo một lần mỗi request). Lô xoá lỗi giữa chừng (store, plugin CDN): tag chỉ gỡ khỏi hàng đợi sau khi áp dụng xong, lô sau xoá lại.
- Có CDN và bật hơn một thị trường: đặt quy tắc ở CDN **bỏ qua cache khi request có cookie `vani_ship_to`** (khách đã đổi "Giao đến"). Thiếu quy tắc này thì khách đó vẫn nhận bản ở tiền tệ mặc định của URL.
- Có CDN (`VANI_PAGE_CACHE=cdn`): thêm `s-maxage` ngắn (300s) + `stale-while-revalidate` và header tag; không có plugin xoá CDN theo tag.
- **Bật/tắt bảo trì storefront hoặc đổi chế độ hiện giá** (`core`/`storefront.maintenance`, `core`/`storefront.price_visibility`, [storefront §5](../14-storefront/storefront.md)): cache trong ứng dụng xoá ngay. CDN vẫn phục vụ bản đã cache tới khi hết `s-maxage` + `stale-while-revalidate` — sau khi đổi, **xoá cache CDN** của trang storefront (không có plugin xoá tự động). IPN cổng thanh toán và webhook vận chuyển vẫn chạy trong lúc bảo trì.

### Ảnh thu nhỏ

- Chỉnh bề rộng chung, bề rộng và tỉ lệ ảnh sản phẩm, kích thước tự tạo, kích thước plugin và chất lượng ở **Admin → Thư viện ảnh → Kích thước ảnh**. [Thông số và giới hạn cấu hình](../03-domains/catalog-pricing.md#41-kích-thước-ảnh-trong-admin)
- URL có dạng `/cache/media/{ab}/{checksum}-{kích thước}.{ext}`. Ví dụ `w400` là thu theo bề rộng, `w600h900` là thu vừa khung giữ tỉ lệ, `w400h600c` là cắt theo khung. Web server trả file tĩnh nếu đã có. Khi chưa có file, Laravel chỉ tạo kích thước nằm trong cấu hình và chỉ thu nhỏ ảnh. Bản thu nhỏ được ghi vào đường dẫn `VANI_MEDIA_CACHE_PATH`, mặc định là `public/cache`.
- Ảnh gốc phục vụ ra ngoài có khoá `o{rộng}h{cao}` (vd. `-o4160h6240.jpg`): file tải lên thu vừa khung `vanishop.media.cache.original`, nén, bỏ EXIF/GPS. Đổi khung trong config làm đổi URL. Lỗi xử lý ảnh → chuyển hướng về file tải lên dưới `/storage/media/`.
- Chọn **Điểm lấy nét** trên từng ảnh trong Thư viện ảnh. Bản cắt thuộc nhóm ảnh sản phẩm dùng URL riêng theo điểm lấy nét. Đặt điểm về giữa sẽ dùng URL cắt giữa mặc định.
- Đổi kích thước làm đổi URL khi kích thước đầu ra thay đổi. Có thể dùng nút **Xoá cache ảnh** trong Admin hoặc `php artisan vani:media:cache --clear` để dọn file cũ. File tĩnh đã tạo vẫn có thể được phục vụ cho URL cũ cho tới khi dọn cache.
- Hệ thống giữ định dạng gốc theo mặc định. Plugin `vani.media-webp` đổi đầu ra sang WebP. Khi đổi chất lượng hoặc định dạng, dọn cache ảnh trên máy chủ. Nếu đầu ra vẫn dùng cùng URL, CDN cần xoá bản đang giữ hoặc chờ hết hạn. Trình duyệt đã tải URL đó có thể giữ bản riêng đến hết hạn.
- Chạy `php artisan vani:media:cache --warm` để tạo trước ảnh gốc đã xử lý, các bản theo bề rộng chung và kích thước có tên. Lệnh tạo thêm các bản thuộc nhóm ảnh sản phẩm cho ảnh trong gallery SKU. Có thể chạy `--clear --warm` để dọn rồi tạo trước trong cùng một lượt.
- Nginx cần chuyển request `/cache/` chưa có file về Laravel, ví dụ `location /cache/ { try_files $uri /index.php?$query_string; expires 1y; }`. Khi mỗi app server dùng cache riêng, chạy lệnh dọn hoặc tạo trước trên từng máy. [Cấu hình Nginx production](production.md#7-nginx-mẫu)

## 6. Giám sát & cảnh báo

Xem [observability](../16-observability/observability.md) (log, metric, tracing, ngưỡng cảnh báo). Thêm synthetic check mỗi 5 phút cho: trang chủ, PDP, thêm giỏ, checkout COD với sản phẩm sandbox.

## 7. Triển khai (CI/CD)

1. Push lên `main` hoặc mở PR → CI chạy test, kiểm tra chất lượng và build asset ([testing §8](../17-testing/testing.md)).
2. Staging: cập nhật bằng tay theo [production §13](production.md#13-staging-và-dev-bằng-docker), rồi smoke test. Chưa có deploy tự động.
3. Production: chỉ deploy cặp Core + `vanishop-plugins` đã qua CI cùng nhau (`scripts/ci/deploy-gate.sh`), theo [quy trình deploy](production.md#5-quy-trình-mỗi-lần-deploy). **Zero-downtime** khi hai release tương thích cả schema và định dạng dữ liệu; migration không tương thích cần [cửa sổ bảo trì và mốc rollback](production.md#nâng-qua-migration-đổi-định-dạng-bộ-sưu-tập).
4. Rollback: giữ artifact 5 bản gần nhất và đối chiếu dữ liệu với release đích trước khi chuyển lại. [Quy trình rollback](production.md#8-rollback)

Tính năng lớn bật dần bằng cách bật/tắt plugin; không có thư viện feature flag.

## 8. Sao lưu & khôi phục

- **Production dùng MySQL 8.4 managed có PITR** (Owner chốt 2026-12-22, [ADR-060](../19-adr/ADR-060-launch-gates.md)), ở Viettel Cloud ([production §4.4a](production.md#44a-mysql-managed-viettel-cloud)). `backup:run` hằng ngày vẫn chạy làm bản sao độc lập.
- MySQL: binlog (row-based) cho PITR giữ 14 ngày + snapshot/backup hằng ngày (Percona XtraBackup hoặc snapshot dịch vụ managed) giữ 35 ngày, lưu khác vùng.
- Object storage: versioning.
- **RPO ≤ 5 phút, RTO ≤ 2 giờ**. Diễn tập trên hạ tầng độc lập trước lần mở bán đầu tiên và mỗi quý. RPO đo từ thời điểm sự cố về mốc commit mới nhất khôi phục được. RTO đo từ lúc gián đoạn đến khi hệ thay thế phục vụ lại một giao dịch thử đã đối soát. [Quy trình diễn tập](production.md#diễn-tập-mất-vps-trước-khi-mở-bán)
- Diễn tập tự động hoá bằng `php artisan vani:backup:drill [--fresh] [--with-files] [--disk=] [--keep]`: lấy bản backup mới nhất trên disk backup → giải nén dump (có mật khẩu nếu đặt) → nạp vào DB tạm `<db>_drill_<thời gian>` (không đụng DB đang chạy) → đối chiếu bảng `migrations` và số dòng các bảng nghiệp vụ chính với DB thật → xoá DB tạm → ghi kết quả vào `backup_drills` (bằng chứng). Mã thoát 1 nếu không đạt. Cảnh báo `backup.drill_stale` (production) khi không có lần đạt nào trong `VANI_ALERT_BACKUP_DRILL_DAYS` (100) ngày. Thời gian chạy (`duration_ms`) là số đo RTO phần DB.
- Dump dùng `--single-transaction` (snapshot InnoDB, không `LOCK TABLES`) — backup ban đêm không chặn ghi đơn hàng.

## 9. Chuẩn bị mùa cao điểm (11.11, 12.12, Tết)

- Load test (k6, `scripts/load/storefront.js`, overview §7) kịch bản flash sale trước 2 tuần với 3× tải dự kiến. Xoá `VANI_LOAD_TEST_IPS` khỏi staging sau khi chạy. Kịch bản gồm trang HTML và `/_vani/phien`, Storefront API đọc danh sách, chi tiết, tìm kiếm, `/store` và checkout COD. Đối chiếu số đơn theo tiền tố email của lượt chạy và chạy `vani:inventory:verify` sau bài đo.
- Số đo tham chiếu (2026-11-12, máy dev Herd, `APP_ENV=local`, dữ liệu demo, ApacheBench 5 kết nối song song, chỉ GET): `GET /products?per_page=24` p95 98 ms; `GET /products/{slug}` p95 70 ms; `GET /store` p95 30 ms; `GET /search/suggestions` p95 58 ms; trang chủ HTML p95 239 ms; trang sản phẩm HTML p95 44 ms; 0 lỗi. Trong NFR (API p95 < 200 ms, trang p95 < 300 ms) nhưng **chưa phải số liệu production**: một máy, không có tải ghi đồng thời, chưa đo luồng đặt đơn — đo lại bằng k6 trên staging cấu hình như production (Redis, opcache, `APP_DEBUG=false`).
- Pre-warm cache, tăng worker, tạm dừng job `bulk`.
- Flash sale: hàng đợi phòng chờ (waiting room) ở CDN nếu cần; counter tồn Redis chưa có, tồn đúng nhờ khoá dòng trong MySQL.
- Đóng băng deploy (code freeze) 48h trước và trong sự kiện.
- **Safe mode plugin** (`VANI_PLUGINS_SAFE_MODE=true`) khi nghi plugin gây sự cố ([plugin-system §8](../05-plugin/plugin-system.md)).
- Runbook sự cố: cổng thanh toán lỗi (ẩn phương thức, ưu tiên COD), đối tác tích hợp/ERP chậm (outbox giữ message, không ảnh hưởng checkout), sự cố dữ liệu cá nhân.
