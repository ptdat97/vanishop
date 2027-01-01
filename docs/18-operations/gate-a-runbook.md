# Dựng máy chủ thật và nghiệm thu trước mở bán mềm

> Trạng thái: **Planned** — chưa chạy trên hạ tầng thật. Lệnh và màn hình dùng ở đây đã có trong code; số đo chỉ có khi các bảng ghi kết quả được điền.

Dành cho người dựng và vận hành máy chủ. Làm xong tài liệu này là đủ bằng chứng cho P0-2, P0-3, P0-5, P0-6, P0-7 ([modernization-roadmap §3](../20-roadmap/modernization-roadmap.md#3-p0--trước-mở-bán-mềm-must-have)). Lệnh cài đặt nằm ở [production §4](production.md#4-cài-đặt-lần-đầu-từ-vps-trắng-đến-mở-bán), ở đây chỉ dẫn tới. Phần của nhân viên cửa hàng: [staff-trial](staff-trial.md).

## 1. Trình tự

Máy production dùng làm staging cho tới khi mở bán: cùng máy, cùng MySQL, mỗi giai đoạn một DB riêng.

| Bước | Việc | DB | `APP_ENV` | Đạt khi |
|---|---|---|---|---|
| 1 | Thuê hạ tầng, cài đặt (§3) | `vanishop_bench` | `staging` | Bảng nghiệm thu máy ở §3 đủ |
| 2 | Đo tải (§4) | `vanishop_bench` | `staging` | Đủ ngưỡng 30/50/20, sổ khớp |
| 3 | Diễn tập khôi phục (§5) | `vanishop_bench` | `staging` | RPO ≤ 5 phút, RTO ≤ 2 giờ |
| 4 | Đổi sang DB thật (§3), cài lại theo [production §4.7](production.md#47-cài-ứng-dụng) trừ `key:generate`, rồi nhập dữ liệu thật ([§4.10](production.md#410-cấu-hình-cửa-hàng-và-đặt-đơn-thử)) | `vanishop` | `staging` | Có đủ sản phẩm, giá, tồn, chính sách |
| 5 | Thử cảnh báo (§6), nhân viên chạy thử (§7) | `vanishop_trial`, chép từ `vanishop` | `staging` | Người trực nhận báo trong 10 phút; sáu kịch bản đạt, sổ khớp |
| 6 | Chuyển sang mở bán (§8) | `vanishop` | `production` | `vani:production:check --runtime` mã thoát 0 |

Hỏng ở bước nào thì sửa rồi làm lại từ bước đó. Sửa mã hoặc đổi cấu hình máy sau bước 2 thì đo tải lại.

## 2. Cần có trước khi bắt đầu

**Owner quyết định:**

| Việc | Cần trước bước |
|---|---|
| Gói máy chủ và MySQL; mức khởi điểm ở [production §4.4a](production.md#44a-mysql-managed-viettel-cloud) | 1 |
| Người nhận cảnh báo, khung giờ trực, người thay khi vắng | 5 |
| Tài khoản nhận chuyển khoản, nội dung chính sách, thông tin pháp lý | 4 |
| Nhân viên tham gia chạy thử và người chấm | 5 |
| Số khách mời tối đa lúc mở bán mềm | 6 |

**Hỏi nhà cung cấp MySQL và lưu câu trả lời bằng văn bản:**

1. Bản MySQL có đúng 8.4 không? PITR giữ được bao nhiêu ngày?
2. Binlog được chép ra khỏi máy DB bao lâu một lần? Con số này quyết định RPO khi máy DB hỏng hẳn; quá 5 phút thì không dùng gói đó.
3. Khôi phục ra instance mới thường mất bao lâu, có giữ mạng riêng và tài khoản DB không?
4. Tài khoản quản trị tạo được DB và cấp quyền cho user khác không?

**Chuẩn bị sẵn:** tên miền và quyền sửa DNS (đặt TTL 300 giây), kho bí mật (`APP_KEY`, mật khẩu DB, khoá S3, `BACKUP_ARCHIVE_PASSWORD`), SHA của `vanishop-plugins` đã qua `scripts/ci/deploy-gate.sh`, `public/build` dựng từ đúng SHA đó, một máy khác có k6.

## 3. Bước 1: dựng máy

1. Tạo mạng, máy chủ, MySQL, hai bucket theo [production §4.4a](production.md#44a-mysql-managed-viettel-cloud). Chạy câu SQL kiểm instance ở đó trước khi cài gì khác.
2. Tạo thêm hai DB nháp bằng tài khoản quản trị của instance:

   ```sql
   CREATE DATABASE vanishop_bench CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE DATABASE vanishop_trial CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   GRANT ALL PRIVILEGES ON vanishop_bench.* TO 'vanishop'@'<ip-riêng-của-cloud-server>';
   GRANT ALL PRIVILEGES ON vanishop_trial.* TO 'vanishop'@'<ip-riêng-của-cloud-server>';
   GRANT ALL PRIVILEGES ON `vanishop\_bench\_drill\_%`.* TO 'vanishop'@'<ip-riêng-của-cloud-server>';
   ```

3. Làm [production §4.1–§4.3](production.md#41-hệ-điều-hành), cài `mysql-client` 8.4, rồi §4.5. Cài Redis để dùng `PULSE_INGEST_DRIVER=redis`.
4. **Chụp ảnh máy (snapshot) lúc này**, khi chưa có `.env` và khoá nào trên máy. Bước 3 dựng máy thay thế từ ảnh này nên nhanh hơn cài lại từ đầu.
5. Làm §4.6 đến §4.8 với các giá trị `.env` tạm:

   ```dotenv
   APP_ENV=staging
   DB_DATABASE=vanishop_bench
   MAIL_MAILER=log        # đơn đo tải có email giả, không gửi ra ngoài
   ```

   Chưa cần `vani:staff:create-owner`: bước 2 tạo lại DB nháp.

**Đổi DB giữa các bước.** Cấu hình đã cache nên đặt biến trước lệnh (`DB_DATABASE=… php artisan …`) không có tác dụng. Mỗi lần đổi, sửa `.env` rồi chạy trong `/var/www/vanishop/current`:

```bash
php artisan optimize && php artisan cache:clear
sudo systemctl reload php8.4-fpm && php artisan queue:restart
php artisan config:show database.connections.mysql.database    # phải đúng DB định dùng
```

**Nghiệm thu máy**

| Kiểm tra | Cần | Kết quả |
|---|---|---|
| `https://ten-mien/up` | 200; `http://` tự chuyển sang `https://` | |
| Cổng mở từ Internet | Chỉ 80, 443; 22 chỉ từ IP quản trị; không vào được MySQL, Redis | |
| `php artisan vani:plugin:doctor` | Mã thoát 0 | |
| `php artisan vani:security:check` | Chỉ còn các lỗi do đang thử: `APP_ENV`, email chưa gửi thật, đường dẫn Admin mặc định, `VANI_LOAD_TEST_IPS` (bước 2). Hết hẳn ở §8 | |
| `/health` có `X-Health-Token` | Mọi mục `ok` | |
| Khởi động lại máy | Web, worker, cron tự chạy lại; `/health` vẫn `ok` | |

## 4. Bước 2: đo tải

Ngưỡng cổng A: 30 đơn/phút, 50 trang/giây, 20 API/giây trong 10 phút ([ADR-060](../19-adr/ADR-060-launch-gates.md)).

**Chuẩn bị**

1. Sinh dữ liệu cỡ vừa. Lệnh xoá sạch DB hiện tại và chỉ chạy khi tên DB kết thúc bằng `_bench`:

   ```bash
   php artisan vani:bench:seed --fresh --products=5000 --orders=200000 --customers=50000
   php artisan optimize && php artisan vani:catalog:search-index --repair
   ```

2. Chạy k6 trên **máy khác**, đặt tại Việt Nam và nối mạng dây: thời gian đường truyền tính vào p95. Đặt `VANI_LOAD_TEST_IPS` bằng IP công khai của máy đó (xem IP trong `access.log` của Nginx), rồi chạy lại `optimize` và reload PHP-FPM. Bỏ qua bước này thì k6 nhận lỗi 429.
3. Lấy `scripts/load/storefront.js` từ đúng SHA đang chạy trên máy chủ.

**Chạy**

```bash
# Khởi động 2 phút, ghi riêng: số đo lúc cache còn lạnh
k6 run -e BASE=https://ten-mien -e ORDERS_PER_MIN=30 -e PAGE_RPS=50 -e API_RPS=20 -e DURATION=2m storefront.js | tee k6-lanh.txt
# Lượt nghiệm thu
k6 run -e BASE=https://ten-mien -e ORDERS_PER_MIN=30 -e PAGE_RPS=50 -e API_RPS=20 -e DURATION=10m storefront.js | tee k6-10m.txt
```

Trong lúc chạy, theo dõi trên máy chủ: `vmstat 5` và `sudo tail -f /var/log/php8.4-fpm.log` (dòng `reached pm.max_children` là thiếu tiến trình). Xem CPU và số kết nối của MySQL ở trang nhà cung cấp.

**Đối chiếu.** Đợi 10 phút để `vani:orders:verify-holds` xét cả đơn cuối, rồi chạy:

```bash
php artisan vani:inventory:verify
php artisan vani:orders:verify-holds
php artisan vani:payment:verify
```

```sql
-- Thay <mã-lượt> bằng mã k6 in ở đầu lượt chạy (load-<mã-lượt>-*)
SELECT COUNT(*) AS so_don, COUNT(DISTINCT customer_snapshot->>'$.email') AS so_lan_dat
FROM orders WHERE customer_snapshot->>'$.email' LIKE 'load-<mã-lượt>-%';
```

`so_don` phải bằng `so_lan_dat` (không đặt trùng) và không nhỏ hơn `orders_created` của k6.

| Chỉ số | Ngưỡng | Lượt lạnh | Lượt 10 phút |
|---|---|---|---|
| p95 trang | < 300 ms | | |
| p95 API | < 200 ms | | |
| p95 đặt đơn (`checkout_duration`) | < 1.000 ms | | |
| Request lỗi | < 1% | | |
| Lượt bị bỏ (`dropped_iterations`) | 0 | | |
| `orders_created` | ≥ 298 (lượt 10 phút) | | |
| Ba lệnh đối soát | 0 chênh lệch | — | |
| CPU ứng dụng / CPU DB cao nhất | Ghi lại | | |

Ghi kèm SHA Core, SHA plugin, cấu hình máy, `pm.max_children`, nơi đặt máy k6.

**Không đạt thì xem gì trước**

| Dấu hiệu | Xử lý |
|---|---|
| Lỗi 502, log có `max_children` | Tăng `pm.max_children` theo RAM ([production §4.2](production.md#42-php-84-và-composer)) |
| CPU ứng dụng chạm trần | Tăng vCPU |
| CPU thấp mà vẫn chậm | Đo vòng mạng tới DB; máy và DB phải cùng trung tâm dữ liệu |
| CPU DB cao | Xem truy vấn chậm ở Pulse trước khi tăng gói DB |
| Lỗi 429 | Sai `VANI_LOAD_TEST_IPS`, hoặc sai `VANI_TRUSTED_PROXIES` khi có CDN/LB |

Mức mở bán chính thức 500/200/50 là bài đo riêng ([P1-6](../20-roadmap/modernization-roadmap.md)); không đạt mức đó không chặn cổng A.

## 5. Bước 3: đo khôi phục

Ba bài, làm lần lượt trên `vanishop_bench`. `VANI_LOAD_TEST_IPS` vẫn giữ như bước 2.

### 5.1 Bản sao lưu hằng ngày

```bash
php artisan backup:run
php artisan vani:backup:drill --fresh --with-files
```

Đạt khi lệnh in "Diễn tập khôi phục đạt" và file có trong bucket backup ngoài máy. Kết quả lưu ở bảng `backup_drills` của DB đang dùng; chép lại vào biên bản vì DB nháp sẽ bị xoá.

### 5.2 Đứt kết nối DB khi đang nhận đơn

Ở máy k6, chạy `ORDERS_PER_MIN=240 PAGE_RPS=1 API_RPS=1 DURATION=5m`. Ngưỡng của k6 chắc chắn đỏ ở bài này, chỉ lấy `orders_created`. Trong lúc đó, làm trên máy chủ:

```bash
# 1. Cắt mọi kết nối của ứng dụng mỗi giây, trong 1 phút: rơi vào trước, trong và sau commit của nhiều đơn
#    Thông tin đăng nhập của user vanishop đặt trong ~/.my.cnf, không ghi trên dòng lệnh
for i in $(seq 60); do
  mysql -N -e "SELECT CONCAT('KILL ', ID, ';') FROM information_schema.PROCESSLIST WHERE DB = 'vanishop_bench' AND ID <> CONNECTION_ID()" | mysql -f
  sleep 1
done

# 2. Mất đường tới DB trong 30 giây. Lệnh thứ ba BẮT BUỘC chạy để mở lại
sudo iptables -I OUTPUT -p tcp -d <DB_HOST> --dport <DB_PORT> -j REJECT --reject-with tcp-reset
sleep 30
sudo iptables -D OUTPUT -p tcp -d <DB_HOST> --dport <DB_PORT> -j REJECT --reject-with tcp-reset
```

Dòng `Unknown thread id` khi cắt là kết nối đã tự đóng, bỏ qua được. Chạy lại phần đối chiếu ở §4. Đạt khi:

- `so_don` không nhỏ hơn `orders_created`. DB nhiều hơn vài đơn là đúng: đơn đã ghi nhưng câu trả lời bị đứt.
- `so_don` bằng `so_lan_dat`, ba lệnh đối soát 0 chênh lệch.
- `/health` tự về `ok`, không cần khởi động lại gì.

### 5.3 Mất máy: đo RPO và RTO

Coi như mất cả máy chủ và máy DB. Người làm chỉ được dùng: kho bí mật, git, artifact `public/build`, bucket, ảnh máy ở §3, trang của nhà cung cấp. **Không mở máy cũ để chép file.** Đồng hồ hai máy phải cùng giờ (`timedatectl`), và DB lưu giờ UTC.

1. Chạy k6 `ORDERS_PER_MIN=30 PAGE_RPS=1 API_RPS=1 DURATION=20m` để có đơn đều mỗi 2 giây.
2. Sau ít nhất 10 phút, tắt máy chủ từ trang nhà cung cấp. Ghi giờ này là **T0**. Dừng k6.
3. Ngay lập tức yêu cầu khôi phục MySQL ra **instance mới** tới mốc mới nhất nhà cung cấp cho chọn. Không đợi thêm: đợi thì số đo đẹp hơn sự cố thật.
4. Trong lúc chờ, tạo máy mới từ ảnh ở §3, cài release cùng SHA ([production §4.6](production.md#46-thư-mục-release-mã-nguồn-và-env)), lấy `.env` từ kho bí mật. Dùng tên miền phụ (ví dụ `khoi-phuc.ten-mien`) cho `APP_URL` và chứng chỉ HTTPS, để trống `VANI_LOAD_TEST_IPS`, giữ `MAIL_MAILER=log` và đặt `VANI_LIVE_DELIVERY=false` để SMTP và kênh tin lưu trong DB không gửi tới khách. **Chưa bật worker và cron.**
5. Khôi phục `storage/app` từ bản backup trong bucket. Ảnh trên S3 thì mở thử vài ảnh.
6. Trỏ `.env` tới instance mới, chạy `optimize`, `vani:plugin:doctor`, `vani:catalog:search-index --repair`. Lấy mốc cuối còn lại:

   ```sql
   SELECT number, placed_at FROM orders ORDER BY id DESC LIMIT 1;   -- placed_at là T1 (UTC)
   ```

7. Đối soát và nâng bộ đếm số đơn nếu cần, theo [production §9 bước 3](production.md#diễn-tập-mất-vps-trước-khi-mở-bán). Bật worker và cron.
8. Đặt một đơn COD, xác nhận trong Admin (tạo tài khoản bằng `vani:staff:create-owner`), xem tồn đã giữ đúng. Ghi giờ này là **T2**.
9. Đo xong mới mở lại hệ thống cũ, đếm số đơn có trong DB cũ mà không có trong bản khôi phục. Xoá máy và instance diễn tập để khỏi tốn phí.

| Mục | Giá trị |
|---|---|
| T0: mất máy | |
| T1: đơn cuối khôi phục được | |
| T2: đơn thử xong trên hệ thay thế | |
| **RPO = T0 − T1** (≤ 5 phút) | |
| **RTO = T2 − T0** (≤ 2 giờ) | |
| Trong đó: khôi phục DB / dựng máy / đối soát | |
| Số đơn mất | |
| SHA Core, SHA plugin, tên bản backup | |

RTO quá 2 giờ thì xem khâu nào lâu nhất trong ba khâu rồi diễn tập lại. Khi sự cố thật, cộng thêm thời gian đổi DNS (TTL 300 giây).

## 6. Bước 5a: thử cảnh báo

Trước đó, dựng DB chạy thử từ dữ liệu thật đã nhập ở bước 4:

```bash
mysqldump --single-transaction --no-tablespaces --set-gtid-purged=OFF vanishop | mysql vanishop_trial
```

Đổi `.env` sang `DB_DATABASE=vanishop_trial`, thay `MAIL_MAILER=log` bằng SMTP thật (`MAIL_MAILER=smtp` và `MAIL_*`; `APP_ENV=staging` không dùng SMTP nhập ở Admin), đặt `VANI_ALERT_EMAILS`, xoá `VANI_LOAD_TEST_IPS`, làm các lệnh đổi DB ở §3 rồi chạy `vani:catalog:search-index --repair`. Hai DB dùng chung thư mục ảnh: dặn nhân viên không xoá ảnh trong Thư viện.

Cấu hình dịch vụ giám sát ngoài gọi `https://ten-mien/health` mỗi 1–5 phút, **không gửi `X-Health-Token`**, và báo khi một trong hai điều xảy ra:

- không nhận được HTTP 200;
- nội dung trả về không chứa `"status":"ok"`. Thiếu điều kiện này thì cron chết không ai biết, vì `/health` vẫn trả 200 với `"status":"degraded"`. Gửi token thì câu trả lời có trạng thái từng mục, nên điều kiện này luôn khớp nhầm.

| Bài thử | Cách làm | Ai phải báo | Cần | Giờ dừng → giờ nhận |
|---|---|---|---|---|
| Máy chết | Tắt máy chủ từ trang nhà cung cấp | Giám sát ngoài | ≤ 10 phút | |
| Cron chết | Tạm bỏ dòng cron của `www-data` | Giám sát ngoài (`/health` đổi sau 5 phút) | ≤ 10 phút | |
| Worker chết | `sudo supervisorctl stop 'vanishop-queue:*'`, rồi đặt một đơn | Email `queue.wait` | ≤ 10 phút | |
| Hết sự cố | Bật lại từng thứ | Tin "đã ổn" | Có nhận | |

Người trực phải nhận trên điện thoại đang dùng, thử một lần ngoài giờ làm. Email cảnh báo vào thư rác tính là không đạt.

## 7. Bước 5b: nhân viên chạy thử

Người kỹ thuật:

1. Owner mời nhân viên bằng tài khoản riêng, đúng vai trò. Không dùng chung tài khoản Owner.
2. Đưa nhân viên [staff-trial](staff-trial.md) và ngồi cạnh nhưng không bấm hộ. Bấm hộ thì kịch bản đó tính là chưa đạt.
3. Cuối mỗi ngày chạy và lưu kết quả:

   ```bash
   php artisan vani:inventory:verify
   php artisan vani:orders:verify-holds
   php artisan vani:payment:verify
   php artisan vani:fulfillment:verify-shipments
   ```

4. Kịch bản thứ bảy (nhiều người tranh món cuối, gửi lặp đơn) do CI kiểm: ghi link lượt CI xanh của SHA đang chạy, job `concurrency + migration`.
5. Phần còn lại của P0-1: chọn vài đơn chuyển khoản đã quá hạn và tự huỷ, bật vòng lặp cắt kết nối ở §5.2 (đổi tên DB thành `vanishop_trial`) rồi bấm **Xác nhận đã nhận tiền** cho từng đơn. Mỗi khoản được ghi nhận tiền phải có đúng một khoản hoàn; khoản báo lỗi thì không có tiền và cũng không có khoản hoàn.

Đạt khi sáu kịch bản có mã đơn, bốn lệnh trên 0 chênh lệch (trừ các dòng lệch cố ý trong kịch bản), và không còn lỗi mức "Không làm tiếp được".

## 8. Bước 6: chuyển sang mở bán

1. `.env`: `APP_ENV=production`, `DB_DATABASE=vanishop`, `VANI_LOAD_TEST_IPS` để trống, bỏ `VANI_LIVE_DELIVERY` nếu đã đặt, SMTP thật, `VANI_ALERT_EMAILS`. Làm các lệnh đổi DB ở §3.
2. Kiểm `vanishop` chỉ có dữ liệu thật: không đơn thử, tồn đúng số kiểm kê, sửa những gì nhân viên phát hiện sai khi chạy thử.
3. Kiểm đường dẫn Admin đã khác `admin` (`vani:admin-path`), bật HSTS, thu hồi tài khoản tạm.
4. Chạy và lưu đầu ra:

   ```bash
   php artisan vani:security:check
   php artisan vani:production:check --runtime --json
   php artisan backup:run && php artisan vani:backup:drill --fresh --with-files
   ```

5. Đặt một đơn COD thật nhỏ, kiểm email, huỷ đơn.
6. Xoá `vanishop_bench`, `vanishop_trial` và các bản backup tạo trong lúc thử, sau khi đã chép biên bản. Xem lại tên trước khi xoá.

## 9. Biên bản

Lưu ngoài máy chủ, cùng các file `k6-*.txt` và đầu ra lệnh. Không ghi mật khẩu, khoá hay thông tin khách.

| Mục | Bằng chứng | Đạt? | Người làm, ngày |
|---|---|---|---|
| P0-2 Khôi phục | Bảng §5.3, đầu ra §5.1, số đối chiếu §5.2 | | |
| P0-3 Tải | Bảng §4 kèm SHA | | |
| P0-4 Cổng deploy | Đầu ra `scripts/ci/deploy-gate.sh` của SHA đang chạy | | |
| P0-5 Giám sát | Bảng §6 | | |
| P0-6 Bảo mật | Đầu ra hai lệnh kiểm ở §8 | | |
| P0-7 Nhân viên | Phiếu ở [staff-trial §5](staff-trial.md#5-phiếu-ghi-kết-quả), đầu ra §7 | | |

Owner ký khi mọi dòng đạt và [điều kiện mở bán](../20-roadmap/go-live-sme.md#4-điều-kiện-mở-bán) đủ. Sau đó cập nhật trạng thái P0 ở modernization-roadmap và [status](../00-overview/status.md).
