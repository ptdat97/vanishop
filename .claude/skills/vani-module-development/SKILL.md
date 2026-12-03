---
name: vani-module-development
description: "Add or change a feature inside a VaniShop Core module (modules/<Name>): admin screens, services, domain rules, permissions, events, hooks, migrations, translations. Use when the change lives in modules/ and is not mainly a public API endpoint (use vani-api-development) or a plugin (use vani-plugin-development). Covers where code goes, module boundaries, reuse, tests and docs to update."
---

# Phát triển trong module Core

Làm theo quy trình `.ai/workflows/development.md`. Skill này là phần riêng cho `modules/`.

## 1. Có nên vào Core không

- Nghiệp vụ tuỳ chọn, theo thị trường, theo nhà cung cấp → **plugin**, không phải Core ([commerce-kernel](../../../docs/02-architecture/commerce-kernel.md), R1–R3). Core giữ primitive, bất biến, extension point.
- Hạng mục ngoài phạm vi ADR-033 → dừng, báo người dùng.
- R36: làm luồng SME dùng được ngay; không xây trước giao diện doanh nghiệp lớn.

## 2. Định vị

1. Module sở hữu: `docs/00-overview/module-features.md`, `modules/<M>/README.md` (bảng sở hữu).
2. Tài liệu gốc của tính năng trong `docs/` (bảng ở `.ai/context/project.md`).
3. Đọc: route (`modules/<M>/Http/routes/*.php`), controller, service trong `Application/`, `AdminQueries`, `Contracts/`, test trong `modules/<M>/Tests/Feature`.
4. Cần dữ liệu module khác → `modules/<Khác>/Contracts/*Reader|*Directory`. Không có → dừng, đề xuất thêm contract (module khác đứng trước trong `config/modules.php`) hoặc nghe Event.

## 3. Viết

Đặt file theo `.ai/architecture/boundaries.md` §1; viết theo `.ai/conventions/backend.md` và file cùng loại trong module. Điểm hay quên:

- [ ] `Gate::authorize(...)` ở mọi action; quyền mới → `PermissionRegistry::register()` trong `<M>ServiceProvider` (preset nếu hợp lý) + khoá dịch nhãn quyền.
- [ ] Ghi nhiều bảng: `DB::transaction` trong Application; gọi ngoài sau `ExternalCalls::guard()`, ngoài transaction.
- [ ] Event mới: `Events/`, phát sau commit; payload là dữ liệu (không model).
- [ ] Thao tác lặp được (staff bấm lại, hàng loạt): idempotent; tái dùng method đơn lẻ của service thay vì viết luồng song song.
- [ ] Lỗi nghiệp vụ: exception kế thừa `BusinessRuleViolation`; controller bắt và trả lỗi ở ô / flash.
- [ ] Chữ: khoá `<module>::{admin,labels,messages,texts}.*` đủ `vi`/`en`.
- [ ] Trang Admin: `Inertia::render('<Module>::<Khu>/<Trang>')`, component `@admin` (`.ai/conventions/frontend.md`).
- [ ] Migration: chạy được SQLite + MySQL, `down()` đúng; cập nhật `modules/<M>/README.md` + `php artisan vani:docs:schema`.
- [ ] Đụng `Contracts/`, `Events/`, `hooks.php`, `#[PluginApi]` → `.ai/workflows/contract-changes.md`.

## 4. Kiểm thử

- Feature test trong `modules/<M>/Tests/Feature`: thành công, validation, 403, nhánh bỏ qua/lỗi; kiểm trạng thái DB và event, không chỉ status code. Mẫu: `.ai/examples/README.md`.
- Đụng tồn/tiền/trạng thái dưới tranh chấp → cân nhắc test `tests/Concurrency` (MySQL).
- `php artisan test --compact modules/<M>/Tests` → `--testsuite=Architecture` → `vendor/bin/pint --dirty --format agent` → `npm run build` nếu đổi Vue.

## 5. Docs

Cập nhật tài liệu gốc của tính năng và `docs/00-overview/module-features.md` (màn hình/route/lệnh mới) trong cùng commit. Trạng thái đổi → `docs/00-overview/status.md`.
