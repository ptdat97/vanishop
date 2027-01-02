# Lệnh hay dùng

Ứng dụng do Herd/Laragon phục vụ — không tự chạy server. URL lấy bằng tool Boost `get-absolute-url`.

## Kiểm thử (chạy hẹp trước, rộng sau)

| Mục đích | Lệnh |
|---|---|
| Một file / một test | `php artisan test --compact modules/<M>/Tests/Feature/XTest.php --filter='tên test'` |
| Theo suite (`phpunit.xml`) | `--testsuite=Modules` · `Plugins` · `Architecture` · `Unit` · `Feature` |
| Ranh giới + hợp đồng (bắt buộc khi đụng `Contracts/`, `Events/`, `hooks.php`, route API, plugin) | `php artisan test --compact --testsuite=Architecture` |
| Plugin tuỳ chọn (`custom/plugin`, không nằm trong `phpunit.xml`): một plugin · tất cả · kiến trúc | `custom/plugin/pest --compact <P>/Tests` · `--compact --parallel` · `--compact tests/Architecture` |
| Concurrency (MySQL) | `vendor/bin/pest --compact --group=concurrency` |
| Horizon (MySQL + Redis) | `vendor/bin/pest --compact --group=horizon` |
| Trình duyệt (Admin, storefront), điều kiện như CI | `npm run build && APP_URL=http://localhost:8000 REDIS_PORT=1 vendor/bin/pest --compact --group=browser` |
| `php artisan migrate*` trên DB tạm | Phải đặt `VANI_PLUGINS_CACHE` riêng, xem [testing](../../docs/17-testing/testing.md) |
| Cả bộ, chia phần như CI (chạy song song tại máy thì mỗi tiến trình một `TEST_TOKEN`, dùng MySQL thì thêm một DB riêng) | `TEST_TOKEN=1 vendor/bin/pest --compact --shard=1/3` |
| Cặp Core + plugin có được phép deploy không (CI xanh ở cả hai repo, `CORE_REF` khớp) | `scripts/ci/deploy-gate.sh [SHA-Core SHA-plugin]` |
| Ghi lại tài liệu Storefront API cho client ngoài (Core + mọi plugin); thêm `--check` để chỉ kiểm | `php artisan vani:api:spec custom/plugin/api/storefront-v1.json` |
| Ghi lại tài liệu endpoint Storefront API (Markdown) từ OpenAPI của Core; thêm `--check` để chỉ kiểm | `php artisan vani:docs:api` |
| Type coverage như CI | `vendor/bin/pest --type-coverage --min=100` |
| Admin TS | `npm run test:admin`, `npm run test:dnd`; build: `npm run build` |

Cập nhật snapshot/baseline **chỉ sau khi đã cố ý đổi hợp đồng** ([workflows/contract-changes](../workflows/contract-changes.md)):
`VANI_UPDATE_API_SNAPSHOT=1` (public-api, plugin-api, storefront-api; `Tests/version.snapshot` của plugin, plugin tuỳ chọn thì qua `custom/plugin/pest`) · `VANI_UPDATE_TRANSLATION_BASELINE=1` (TranslationKeysTest).

## Chất lượng (CI chạy đúng các lệnh này — `.github/workflows/ci.yml`)

```bash
vendor/bin/pint --dirty --format agent      # sau mọi thay đổi PHP
php -d memory_limit=2G vendor/bin/phpstan analyse --no-progress   # Larastan level 6, không baseline; plugin tuỳ chọn: thêm -c custom/plugin/phpstan.neon
npx vue-tsc --noEmit -p tsconfig.json       # sau mọi thay đổi .vue/.ts; `npm run build` không kiểm kiểu
scripts/ci/clean-room-check.sh              # clean-room
scripts/ci/secret-scan.sh                   # khoá lộ trong lịch sử git (cần gitleaks, hoặc đặt GITLEAKS_BIN)
php artisan vani:docs:schema --check        # schema.generated.md khớp migration
```

## Vận hành / chẩn đoán (`php artisan list vani`)

| Việc | Lệnh |
|---|---|
| Plugin | `vani:plugin:list`, `vani:plugin:doctor`, `vani:plugin:hooks`, `vani:plugin:enable` / `disable` / `upgrade` + id |
| Đối soát | `vani:inventory:verify`, `vani:orders:verify-holds`, `vani:fulfillment:verify-shipments`, `vani:payment:reconcile`, `vani:customers:replay`, `vani:integration:reconcile-orders` |
| Cache trang | `vani:page-cache:tags`, `vani:page-cache:invalidate` |
| Kiểm production | `vani:production:check`, `vani:security:check`, `vani:backup:drill` |
| Route | `php artisan route:list --path=admin/<khu>` · `--name=` |

Dữ liệu: dùng tool Boost `database-query` (chỉ đọc), `database-schema`; log: `last-error`, `read-log-entries`, `browser-logs`.
