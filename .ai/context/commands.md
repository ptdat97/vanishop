# Lệnh hay dùng

Ứng dụng do Herd/Laragon phục vụ — không tự chạy server. URL lấy bằng tool Boost `get-absolute-url`.

## Kiểm thử (chạy hẹp trước, rộng sau)

| Mục đích | Lệnh |
|---|---|
| Một file / một test | `php artisan test --compact modules/<M>/Tests/Feature/XTest.php --filter='tên test'` |
| Theo suite (`phpunit.xml`) | `--testsuite=Modules` · `Plugins` · `Architecture` · `Unit` · `Feature` |
| Ranh giới + hợp đồng (bắt buộc khi đụng `Contracts/`, `Events/`, `hooks.php`, route API, plugin) | `php artisan test --compact --testsuite=Architecture` |
| Concurrency (MySQL) | `vendor/bin/pest --compact --group=concurrency` |
| Trình duyệt Admin | `vendor/bin/pest --compact --group=browser` |
| Type coverage như CI | `vendor/bin/pest --type-coverage --min=100` |
| Admin TS | `npm run test:admin`, `npm run test:dnd`; build: `npm run build` |

Cập nhật snapshot/baseline **chỉ sau khi đã cố ý đổi hợp đồng** ([workflows/contract-changes](../workflows/contract-changes.md)):
`VANI_UPDATE_API_SNAPSHOT=1` (public-api, plugin-api, plugin-versions, storefront-api) · `VANI_UPDATE_TRANSLATION_BASELINE=1` (TranslationKeysTest).

## Chất lượng (CI chạy đúng các lệnh này — `.github/workflows/ci.yml`)

```bash
vendor/bin/pint --dirty --format agent      # sau mọi thay đổi PHP
php -d memory_limit=2G vendor/bin/phpstan analyse --no-progress   # Larastan level 6, không baseline
scripts/ci/clean-room-check.sh              # clean-room
php artisan vani:docs:schema --check        # schema.generated.md khớp migration
```

## Vận hành / chẩn đoán (`php artisan list vani`)

| Việc | Lệnh |
|---|---|
| Plugin | `vani:plugin:list`, `vani:plugin:doctor`, `vani:plugin:hooks`, `vani:plugin:enable` / `disable` / `upgrade` + id |
| Đối soát | `vani:inventory:verify`, `vani:payment:reconcile`, `vani:integration:reconcile-orders` |
| Cache trang | `vani:page-cache:tags`, `vani:page-cache:invalidate` |
| Kiểm production | `vani:production:check`, `vani:security:check`, `vani:backup:drill` |
| Route | `php artisan route:list --path=admin/<khu>` · `--name=` |

Dữ liệu: dùng tool Boost `database-query` (chỉ đọc), `database-schema`; log: `last-error`, `read-log-entries`, `browser-logs`.
