---
name: vani-plugin-development
description: "Create or change a VaniShop plugin in custom/plugin/<Name> (system plugins: custom/plugin-base/<Name>) (manifest vanishop.json, PluginServiceProvider, hooks, contracts such as payment gateway, shipping carrier, promotion rule, admin pages, storefront API, plg_* tables). Use for any work under custom/plugin-base, for porting a VaniCommerce plugin, or when deciding whether a feature should be a plugin. Covers allowed APIs, the missing-extension-point procedure, versioning and contract tests."
---

# Phát triển plugin

Tài liệu gốc: [plugin-system](../../../docs/05-plugin/plugin-system.md) (cấu trúc §2, manifest §3, vòng đời §4, quy tắc §10, thiếu điểm mở rộng §10a, API-first §10b), checklist theo loại: [contracts/](../../../docs/05-plugin/contracts/README.md). Chuyển plugin VaniCommerce: [vanicommerce-plugin-migration](../../../docs/05-plugin/vanicommerce-plugin-migration.md) — đặc tả rồi viết lại, **không chép code** (clean-room).

## 1. Trước khi viết

1. Plugin tương tự đã có? `ls custom/plugin custom/plugin-base`, [plugin-catalog](../../../docs/05-plugin/plugin-catalog.md). Plugin mẫu: `.ai/examples/README.md` (CodRiskGuard nhỏ, Bundles đủ lớp).
2. Tìm điểm mở rộng: [extension-point-catalog](../../../docs/04-extension/extension-point-catalog.md), `php artisan vani:plugin:hooks`, `grep -rn "#\[PluginApi\]" modules/*/Contracts`.
3. **Không đủ để làm đúng nghiệp vụ → dừng.** Viết bảng đề xuất theo §10a, chờ Owner duyệt. Sau khi duyệt: sửa Core trước (commit riêng, theo `.ai/workflows/contract-changes.md`), plugin sau. Không ghi bảng Core, không thay binding, không chép logic Core, không âm thầm làm bản kém hơn.

## 2. Khung plugin

- `custom/plugin/<Name>/vanishop.json` (plugin hệ thống `bundled`: `custom/plugin-base/`): `id` dạng `vani.<kebab>`, `version`, `kind`, `provider`, `requires.extension_api` = `^<major>.<minor hiện tại>` khi dùng API mới, `requires.plugins` khi dùng Contracts/Events của plugin khác.
- `<Name>ServiceProvider extends Modules\Extension\PluginServiceProvider`; đăng ký qua các method của lớp cha (`translations`, `permissions`, `adminMenu`, `settings`, hook `on*`…) — đọc lớp cha trước khi tự viết cơ chế.
- Namespace `Plugin\<Name>\`; bảng `plg_<plugin>_*` trong `Database/migrations`.
- Chữ: `vani-<plugin>::<nhóm>.<khoá>` trong `Resources/lang/{vi,en}`; Admin Vue `t('vani-<plugin>::admin.…')`.
- Storefront: endpoint Storefront API trước (`Http/routes/storefront-api.php`, `openapi.json`, `schemas/` như Bundles), view chỉ in dữ liệu.
- `README.md`: phạm vi, cấu hình, bảng, event nghe/phát.

## 3. Kiểm thử

- `Tests/Feature`: hành vi qua HTTP/hook; implement contract Core → `…Contract::define(...)` từ `Modules\<Ctx>\Testing`.
- Gọi HTTP ra ngoài: `Http::fake()`; timeout, retry, log `integration_logs` theo §10 quy tắc 3.
- `custom/plugin/pest --compact <Name>/Tests` + `custom/plugin/pest --compact tests/Architecture`; plugin hệ thống: `php artisan test --compact custom/plugin-base/<Name>/Tests` + `--testsuite=Architecture` (R5, R35, phụ thuộc, version).
- Bật thử: `php artisan vani:plugin:enable <id>`, `vani:plugin:doctor`.

## 4. Version

Giai đoạn dev không tăng `version` plugin; khi phát hành (`contract_stage = stable`) plugin đổi code phải tăng (`PluginVersionTest`, ADR-055). Thêm plugin mới → cập nhật [plugin-catalog](../../../docs/05-plugin/plugin-catalog.md).
