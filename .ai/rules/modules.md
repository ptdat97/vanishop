---
paths:
  - 'modules/**'
---

# Core modules

## Ranh giới
Chỉ dùng `Contracts/` và `Events/` của module khác, và chỉ của module đứng trước trong `config/modules.php` (Events thì từ mọi module). Vòng 0 (Shared, Tenancy, Identity, Extension) không tham chiếu module thương mại. Không tham chiếu `Plugin\`. Chi tiết: `.ai/architecture/boundaries.md`.

## Đặt code đúng tầng
`Domain/` không dùng Eloquent, Facade, HTTP. Use case ghi ở `Application/*Service.php` hoặc class use case riêng; query cho Admin ở `Application/AdminQueries.php`. Controller không `::query()`, không `DB::`. Không tạo `Application/Commands|Queries`, không thêm `JsonResource` (code thật không dùng — `.ai/conventions/backend.md`).

## Tiền, tồn, đơn
Tiền dùng `Modules\Shared\Domain\Money`, không `float`. Sổ (stock movement, payment, audit) chỉ ghi thêm. Ghi nhiều bảng bọc `DB::transaction` trong Application; không gọi HTTP ra ngoài trong transaction (`ExternalCalls::guard()`). Event Core phát sau commit (`ShouldDispatchAfterCommit` / `DB::afterCommit`). Lỗi concurrency đã gặp phải có regression test (R33).

## Core không biết plugin
Không ghi id/mã plugin, không nhánh `if (plugin X)`, không ghi cứng múi giờ/ngôn ngữ/tiền tệ (lấy từ `config/vanishop.php` qua `StoreClock`, `StoreLocale`, `MoneyFormatter`). Hàm toàn cục chỉ có ở `modules/helpers.php` và chỉ cho view Blade (ADR-037, danh sách đóng); class PHP inject contract.

## Hợp đồng
Sửa `Contracts/`, `Events/`, `hooks.php`, class `#[PluginApi]` là đổi hợp đồng: theo `.ai/workflows/contract-changes.md`. Hook mới khai trong `hooks.php` của module và `docs/04-extension/extension-point-catalog.md`.

## Quyền và chữ
Action Admin bắt đầu bằng `Gate::authorize('<module>.<quyền>')`; quyền mới đăng ký trong `<M>ServiceProvider` qua `PermissionRegistry`. Chữ hiển thị qua `__('<module>::<nhóm>.<khoá>')`, đủ `vi` và `en`.
