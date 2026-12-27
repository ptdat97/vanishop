# Tách plugin tuỳ chọn khỏi Core

- Ngày: 2026-12-27 · Yêu cầu: tách `vanishop` thành hai git (Core, plugin) để phát triển Core độc lập · Quyết định: [ADR-063](../../docs/19-adr/ADR-063-optional-plugins-separate.md)
- Trạng thái: giai đoạn 1 xong; giai đoạn 2 xong; giai đoạn 3 xong mục 1–5, còn mục 6; giai đoạn 4 xong (Owner duyệt 2026-12-27)

## Giai đoạn 1 — tách ranh giới, vẫn một repo

| # | Việc | Trạng thái |
|---|---|---|
| 1 | ADR-063, sửa ADR-003, ADR-026 | ✅ |
| 2 | `vanishop.plugins.paths`, `ManifestRepository`, Composer, Vite, Tailwind, tsconfig, PHPStan, Rector, Pest, PHPUnit nhận hai thư mục | ✅ |
| 3 | Test kiến trúc lấy danh sách plugin từ `tests/plugins.php` | ✅ |
| 4 | 10 plugin hệ thống sang `custom/plugin-base`; 29 plugin tuỳ chọn ở lại `custom/plugin` (Owner chọn 2026-12-27, thay phương án `custom/extra`) | ✅ |
| 5 | Test Core không dùng plugin tuỳ chọn; test phối hợp sang `custom/plugin/tests` | ✅ |
| 6 | Job CI `core-only` (bỏ ở giai đoạn 2: mọi job của Core đều chạy khi không có `custom/plugin`) | ✅ |

## Giai đoạn 2 — tách repo

| # | Việc | Trạng thái |
|---|---|---|
| 1 | `git filter-repo` trên một bản clone → `vanishop-plugins`. Giữ cả đường dẫn cũ `custom/plugin/<Tên>` của 29 plugin để không mất lịch sử. Không viết lại lịch sử `vanishop` | ✅ |
| 2 | Bỏ `custom/plugin` khỏi Core, thêm `/custom/plugin` vào `.gitignore` | ✅ |
| 3 | CI plugin: checkout Core theo `CORE_REF`, chạy suite Plugins, Architecture, Browser, Concurrency; lượt hằng đêm với Core `main` | ✅ |
| 4 | `plugin-versions.snapshot`: phần của plugin tuỳ chọn ở `custom/plugin/tests/`, `PluginVersionTest` so từng file (bỏ qua ở giai đoạn `dev`) | ✅ |
| 5 | 14 đặc tả plugin tuỳ chọn thành `custom/plugin/<Tên>/SPEC.md`; `CHANGELOG-extension` và đặc tả plugin hệ thống, plugin chưa có mã ở lại Core | ✅ |
| 6 | Quét khoá lộ, clean-room, Pint cho repo plugin | ✅ |

## Giai đoạn 3 — deploy

| # | Việc | Trạng thái |
|---|---|---|
| 1 | Bản phát hành = SHA plugin + `CORE_REF` của nó ([production §4.6, §5](../../docs/18-operations/production.md)) | ✅ |
| 2 | `deploy-gate.sh` kiểm CI của cả hai repo và thay đổi chưa commit trong `custom/plugin`; `CORE_REF` phải khớp | ✅ |
| 3 | Chặn deploy khi plugin đang bật trong DB mà thiếu mã nguồn (`vani:install`, trước migrate) hoặc bản build thiếu trang của plugin (`vani:production:check`) | ✅ |
| 4 | Diễn tập trên máy dev theo production §4.6, §5, §8: thư mục release, database riêng, 39 plugin, dữ liệu mẫu; nâng từ bản trước khi tách (`54d509d23`), thử thiếu `custom/plugin`, rollback | ✅ |
| 5 | Diễn tập trên Linux trong Docker, cổng deploy với CI xanh thật: staging theo §13 và bố cục VPS theo §4.6, §5, §8 (Nginx HTTPS, PHP-FPM, queue, cron, user `deploy` tách `www-data`) | ✅ |
| 6 | Diễn tập trên hạ tầng thật: VPS, MySQL managed, bucket backup S3, tên miền và chứng chỉ | ⬜ |

Mục 4 tìm ra và đã sửa: `vani:install`, `vani:plugin:doctor` trả mã 1 ở thư mục release mới vì chưa có cache nạp plugin; `deploy-gate.sh` từ chối khi `storage` đã thay bằng link.

Mục 5 tìm ra và đã sửa: cài plugin từ Admin lỗi 500 và lệch trạng thái vì `www-data` không ghi được `bootstrap/cache` (thêm `setfacl` vào quy trình, Core từ chối trước khi đổi DB); reload PHP-FPM cắt request đang chạy, khách nhận 502 (`process_control_timeout = 30s`).

## Giai đoạn 4 — test của mỗi bên độc lập

| # | Việc | Trạng thái |
|---|---|---|
| 1 | `pest`, PHPStan, type coverage của Core chỉ xét Core và plugin hệ thống, kể cả khi có `custom/plugin`; test chặn Core đọc `custom/plugin` | ✅ |
| 2 | Test trình duyệt, concurrency, bất biến của từng plugin về `<Plugin>/Tests`; `custom/plugin/tests` chỉ còn test cần nhiều plugin | ✅ |
| 3 | Khai báo của plugin trong test kiến trúc về `Tests/architecture.php`; phiên bản phát hành về `Tests/version.snapshot` | ✅ |
| 4 | Repo plugin có lệnh `custom/plugin/pest`, `phpstan.neon`, `type-coverage.xml`; CI plugin không chạy lại bộ test riêng của Core | ✅ |

## Lưu ý

- Sau khi gộp giai đoạn 1 vào máy đang chạy: `composer dump-autoload`, `npm run build`, `php artisan optimize` (hoặc `vani:plugin:cache`). Cache plugin cũ giữ đường dẫn cũ của plugin hệ thống.
- Owner duyệt tách repo 2026-12-27, khi 72% (93/130) commit chạm plugin tuỳ chọn từ 2026-12-15 cũng sửa Core: những việc đó giờ cần hai commit.
