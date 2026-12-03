# Đổi hợp đồng: API plugin, public API, Storefront API, plugin, schema

Hợp đồng được khoá bằng snapshot trong `tests/Architecture/`. Test đỏ khi bề mặt đổi mà chưa làm đủ thủ tục. **Không chạy cập nhật snapshot để "cho xanh" khi chưa chủ ý đổi hợp đồng** — đọc diff snapshot, đối chiếu với kế hoạch.

| Bạn đổi | Test bắt | Thủ tục |
|---|---|---|
| Class/method/hằng `#[PluginApi]`, `PluginServiceProvider`, hook public | `PluginApiSnapshotTest` (`plugin-api.snapshot`) | Tăng `vanishop.extension_api` trong `config/vanishop.php` — giai đoạn `dev`: **minor** kể cả phá vỡ (R38); thêm dòng `Extension API x.y.z` vào [CHANGELOG-extension](../../docs/04-extension/CHANGELOG-extension.md) kèm mục **"Plugin cần cập nhật"** nếu phá vỡ; cập nhật [extension-point-catalog](../../docs/04-extension/extension-point-catalog.md) khi thêm điểm mở rộng |
| `Modules\*\Contracts`, `Events` (API giữa module) | `PublicApiSnapshotTest` (`public-api.snapshot`) | Ghi CHANGELOG-extension; snapshot mang `vanishop.version` |
| Route/trường Storefront API v1 | `StorefrontApiSnapshotTest` (`storefront-api.snapshot`) | Tăng `vanishop.version` **trước**, thêm mục `## <version> ` vào CHANGELOG-extension; chỉ thêm trường/endpoint tuỳ chọn trong `v1` — phá vỡ thì `v2` ([api §6](../../docs/06-api/api.md#6-versioning)); cập nhật `docs/api/openapi/storefront-v1.json` |
| File trong `custom/plugin/<P>` (trừ `Tests/`, `*.md`, `vanishop.json`) | `PluginVersionTest` (`plugin-versions.snapshot`) | Tăng `version` trong `vanishop.json` của plugin |
| `requires` của plugin | `PluginDependencyTest` | Chỉ dùng Contracts/Events/Testing của plugin đã khai trong `requires.plugins`; `requires.extension_api` theo major hiện tại |
| Payload event tích hợp / Integration API | `PayloadSchemaTest`, `IntegrationApiContractTest` | Sửa `docs/api/schemas/`, `docs/api/openapi/integration-v1.json`; đổi phá vỡ → tăng `schema_version` |
| Khoá dịch | `TranslationKeysTest` | Đủ `vi`/`en`, cùng tham số `:name`; baseline chỉ cập nhật khi giảm nợ cũ (`VANI_UPDATE_TRANSLATION_BASELINE=1`) |
| Migration | CI `vani:docs:schema --check`, migrate rollback | `php artisan vani:docs:schema` để sinh lại `docs/07-database/schema.generated.md`; bảng mới liệt kê trong `modules/<M>/README.md` (D5); plugin dùng bảng `plg_<plugin>_*` |

## Trình tự

1. Sửa code + test.
2. Tăng version tương ứng (bảng trên).
3. Ghi CHANGELOG-extension (mục mới ở đầu file, theo mẫu các mục sẵn có).
4. `VANI_UPDATE_API_SNAPSHOT=1 php artisan test --compact --testsuite=Architecture` → xem `git diff tests/Architecture/*.snapshot` có đúng những gì định đổi.
5. Chạy lại `--testsuite=Architecture` không biến môi trường — phải xanh (trừ test đỏ sẵn trên Windows).
6. R38: plugin trong repo bị vỡ được cập nhật ở commit sau, **trừ** plugin hệ thống `vani.cod`, `vani.bank-transfer`, `vani.shipping-flat-rate` — phải còn chạy trong cùng commit.
