# ADR-063 — Plugin tuỳ chọn ở `custom/plugin`, tách được khỏi Core

- Trạng thái: **Accepted** · Ngày: 2026-12-27 · Người quyết định: Owner
- Code: giai đoạn 1 (tách ranh giới), 2 (repo riêng) và 3 (deploy) **Implemented**; chưa deploy thật lần nào. Tiến độ: [kế hoạch](../../.ai/plans/2026-12-27-split-optional-plugins.md).
- Sửa đổi bởi: [ADR-064](ADR-064-market-plugins-optional.md) — bốn plugin thị trường Việt Nam cũng ở `custom/plugin`; bỏ `bundled`, thư mục quyết định loại plugin.
- Sửa đổi: [ADR-003](ADR-003-plugin-architecture.md) (nơi đặt plugin), [ADR-026](ADR-026-plugin-deploy-via-code.md) ("một repo"). Bổ sung: [ADR-029](ADR-029-commerce-microkernel.md), [ADR-055](ADR-055-laravel-first-simplification.md).

## Context

Owner muốn phát triển Core độc lập với plugin. Core đã không import plugin, và R38 cho phép plugin cập nhật sau. Nhưng test Core, build và công cụ phân tích vẫn giả định 39 plugin luôn có mặt trong `custom/plugin`.

Đo trên bản sao, 2.998 test Core: bỏ hết plugin thì 970 test hỏng ở 140 file; giữ 10 plugin hệ thống thì chỉ còn 11 file. Từ 2026-12-15, 93 trong 130 commit chạm plugin tuỳ chọn cũng sửa Core.

## Decision

1. **Plugin hệ thống (`"bundled": true`) ở lại cùng Core**, trong `custom/plugin-base`. Thiếu chúng thì không đặt được đơn đầu tiên.
2. **Plugin tuỳ chọn ở `custom/plugin`**, cùng namespace `Plugin\`. Thư mục này có thể vắng mặt. `vanishop.plugins.paths` liệt kê hai thư mục.
3. **Core không phụ thuộc `custom/plugin`**: test trong `modules/` và `tests/` không dùng plugin tuỳ chọn, cần thì viết plugin giả. Test, PHPStan và type coverage của Core chỉ xét Core và plugin hệ thống, kể cả khi có `custom/plugin`. **Mỗi plugin tự mang test**, chạy bằng `custom/plugin/pest`; `custom/plugin/tests` chỉ giữ test cần nhiều plugin cùng lúc. CI của Core chạy khi không có thư mục này.
4. **Test kiến trúc lấy danh sách plugin từ `tests/plugins.php`**, không tự glob. Repo plugin chạy chính các test này trên mã của mình. Phần riêng của từng plugin nằm ở `Tests/architecture.php`, `Tests/version.snapshot` của plugin, không ghi trong Core.
5. **Điểm mở rộng chỉ plugin tuỳ chọn dùng** được khai trong `tests/Architecture/external-extension-points.php`. Core kiểm danh sách đủ; repo plugin kiểm mỗi mục có plugin dùng.
6. **`custom/plugin` là repo `vanishop-plugins`**, giữ lịch sử; Core bỏ qua thư mục này trong `.gitignore`. File `CORE_REF` trong repo đó ghi SHA Core đã test cùng. Phụ thuộc chỉ đi một chiều, từ plugin tới Core.
7. **Bản phát hành là một commit của `vanishop-plugins`**; `CORE_REF` chọn commit Core. Cổng deploy đòi CI xanh ở cả hai repo và `CORE_REF` khớp. Release thiếu mã của plugin đang bật bị `vani:install` chặn trước khi migrate.

## Alternatives

- **Chuyển cả 39 plugin sang repo mới:** test Core không chạy được nếu thiếu repo plugin. Loại.
- **Git submodule trong Core:** Core lại phải trỏ tới phiên bản plugin. Loại.
- **Mỗi plugin một Composer package:** 29 lần phát hành cho một đội (ADR-003). Loại.
- **Chỉ dựa vào `requires.extension_api`:** giai đoạn `dev` không tăng version (ADR-055) nên không phân biệt được hai bản Core. Vì vậy dùng `CORE_REF`.

## Consequences

- (+) Core sửa và kiểm được mà không cần mã plugin tuỳ chọn.
- (+) Plugin mới đặt sai chỗ, hay test Core lỡ dùng plugin tuỳ chọn, làm CI đỏ.
- (−) Checkout một commit Core trước lúc tách trong thư mục đang có repo plugin sẽ ghi đè `custom/plugin` (lúc đó còn được Core theo dõi). Xem commit cũ bằng `git worktree`.
- (−) Đưa một bản sửa chỉ ở Core lên production vẫn cần một commit cập nhật `CORE_REF`.
- (−) Việc đụng cả hai bên cần hai commit ở hai repo, Core trước.

## Trade-offs

Thêm một bộ CI, một lệnh chạy test và các khai báo theo plugin để đổi lấy một ranh giới được kiểm bằng máy.
