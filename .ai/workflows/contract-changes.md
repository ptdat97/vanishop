# Đổi hợp đồng: API plugin, public API, Storefront API, plugin, schema

Hợp đồng được khoá bằng snapshot trong `tests/Architecture/`. Test đỏ khi bề mặt đổi mà chưa làm đủ thủ tục.

**Giai đoạn** (`vanishop.contract_stage`, [ADR-055](../../docs/19-adr/ADR-055-laravel-first-simplification.md)): hiện là `dev` — snapshot vẫn kiểm, **không tăng** `vanishop.version`, `extension_api`, version plugin; ghi thay đổi vào mục `## Chưa phát hành` đầu CHANGELOG-extension. Cột "Thủ tục" dưới đây ghi phần chỉ áp ở `stable` bằng *(stable)*. **Không chạy cập nhật snapshot để "cho xanh" khi chưa chủ ý đổi hợp đồng** — đọc diff snapshot, đối chiếu với kế hoạch.

| Bạn đổi | Test bắt | Thủ tục |
|---|---|---|
| Class/method/hằng `#[PluginApi]`, `PluginServiceProvider`, hook public | `PluginApiSnapshotTest` (`plugin-api.snapshot`) | Ghi [CHANGELOG-extension](../../docs/04-extension/CHANGELOG-extension.md) kèm mục **"Plugin cần cập nhật"** nếu phá vỡ; *(stable)* tăng `vanishop.extension_api` đúng mức (xoá/đổi phần stable → major); cập nhật [extension-point-catalog](../../docs/04-extension/extension-point-catalog.md) khi thêm điểm mở rộng |
| `Modules\*\Contracts`, `Events` (API giữa module) | `PublicApiSnapshotTest` (`public-api.snapshot`) | Ghi CHANGELOG-extension; snapshot mang `vanishop.version` |
| Route/trường Storefront API v1 | `StorefrontApiSnapshotTest` (`storefront-api.snapshot`: Core + plugin hệ thống); `custom/plugin/tests/Architecture/StorefrontApiSpecTest` (bản đầy đủ); `StorefrontApiSourcesTest` (nguồn của định danh, slot, cài đặt); `custom/plugin/tests/Feature/DemoStoreApiTest` (mọi GET trên cửa hàng demo) | Ghi CHANGELOG-extension; *(stable)* tăng `vanishop.version` **trước**, thêm mục `## <version> `; chỉ thêm trường/endpoint tuỳ chọn trong `v1` — phá vỡ thì `v2` ([api §6](../../docs/06-api/api.md#6-versioning)); cập nhật `docs/api/openapi/storefront-v1.json` rồi chạy `php artisan vani:docs:api`; ghi lại bản đầy đủ bằng `php artisan vani:api:spec custom/plugin/api/storefront-v1.json`, commit ở repo plugin |
| File trong `custom/{plugin,plugin-base}/<P>` (trừ `Tests/`, `*.md`, `vanishop.json`) | `PluginVersionTest` (`Tests/version.snapshot` của plugin) | *(stable)* tăng `version` trong `vanishop.json` của plugin; `dev`: test bỏ qua |
| `requires` của plugin | `PluginDependencyTest` | Chỉ dùng Contracts/Events/Testing của plugin đã khai trong `requires.plugins`; `requires.extension_api` theo major hiện tại |
| Payload event tích hợp / Integration API | `PayloadSchemaTest`, `IntegrationApiContractTest` | Sửa `docs/api/schemas/`, `docs/api/openapi/integration-v1.json`; đổi phá vỡ → tăng `schema_version` |
| Khoá dịch | `TranslationKeysTest` | Đủ `vi`/`en`, cùng tham số `:name`; khoá không ai dùng phải xoá; baseline chỉ cập nhật khi giảm nợ cũ (`VANI_UPDATE_TRANSLATION_BASELINE=1`) |
| Migration | CI `vani:docs:schema --check`, migrate rollback | `php artisan vani:docs:schema` để sinh lại `docs/07-database/schema.generated.md`; bảng mới liệt kê trong `modules/<M>/README.md` (D5); plugin dùng bảng `plg_<plugin>_*` |

## Trình tự

1. Sửa code + test.
2. Ghi CHANGELOG-extension: giai đoạn `dev` thêm dòng vào `## Chưa phát hành`; `stable` tăng version (bảng trên) và mở mục version mới.
3. `VANI_UPDATE_API_SNAPSHOT=1 php artisan test --compact --testsuite=Architecture` → xem `git diff tests/Architecture/*.snapshot` có đúng những gì định đổi.
4. Chạy lại `--testsuite=Architecture` không biến môi trường — phải xanh (trừ test đỏ sẵn trên Windows).
5. R38: plugin trong repo bị vỡ được cập nhật ở commit sau, **trừ** plugin hệ thống `vani.cod`, `vani.bank-transfer`, `vani.shipping-flat-rate` — phải còn chạy trong cùng commit.

## Phát hành

Bật lại thủ tục đầy đủ một lần cho cả đợt phát hành:

1. Đặt `VANI_CONTRACT_STAGE=stable` (`.env` của CI phát hành, hoặc đổi mặc định trong `config/vanishop.php` khi đã mở cho plugin bên thứ ba).
2. Tăng `vanishop.version`; tăng `extension_api` theo thay đổi trong `## Chưa phát hành` (xoá/đổi phần stable → major).
3. Đổi tiêu đề `## Chưa phát hành` thành `## <version> — <ngày> · Extension API x.y.z`, mở lại mục `## Chưa phát hành` rỗng.
4. `php artisan test --compact tests/Architecture/PluginVersionTest.php` liệt kê plugin đổi code so với lần phát hành trước → tăng `version` từng plugin.
5. `VANI_UPDATE_API_SNAPSHOT=1 VANI_CONTRACT_STAGE=stable php artisan test --compact --testsuite=Architecture`, rồi chạy lại không có `VANI_UPDATE_API_SNAPSHOT`.
