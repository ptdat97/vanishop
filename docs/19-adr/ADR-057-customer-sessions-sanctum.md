# ADR-057 — Phiên khách dùng Laravel Sanctum

- Trạng thái: **Accepted** (2026-12-17) · Người quyết định: Owner · Thay [ADR-024](ADR-024-customer-api-token.md)
- Yêu cầu của Owner: "không phát minh lại bánh xe, chỉ build thứ Laravel không có hoặc dự án làm tốt hơn"; duyệt thêm `laravel/sanctum`.
- Liên quan: [ADR-044](ADR-044-storefront-api-first.md) (API nhận phiên web cùng nguồn), [ADR-055](ADR-055-laravel-first-simplification.md), [customer §Đăng nhập](../03-domains/customer.md).

## Context

ADR-024 tự viết token Bearer (`customer_tokens`, băm sha256, hạn 90 ngày, `last_used_at`) vì `laravel/sanctum` chưa được duyệt, và ghi rằng có thể chuyển sang Sanctum mà không đổi API. Phần tự viết gồm bảng, model, sinh/băm token, tra token, thu hồi; không có lệnh dọn token hết hạn.

## Decision

- Phiên khách là **personal access token của Sanctum**: `Customer` dùng `HasApiTokens`, bảng `personal_access_tokens` (schema gốc của Sanctum, module Customer sở hữu), `tokenable_type` = `customer` (morph map). Token tạo bằng `createToken($device, ['*'], now()->addDays(token_ttl_days))`; `meta.token` có dạng `<id>|<chuỗi ngẫu nhiên>`.
- Middleware `vani.customer` đọc khách qua **guard `sanctum`**. Token lấy từ `Authorization: Bearer`, không có thì từ phiên web cùng nguồn (`Sanctum::getAccessTokenFromRequestUsing`, giữ ADR-044). Token hợp lệ khi còn hạn và khách còn `active` (`Sanctum::authenticateAccessTokensUsing`). Bearer sai/hết hạn → `401 customer.unauthenticated` kể cả ở chế độ optional (như ADR-024).
- Không dùng xác thực SPA bằng cookie của Sanctum (`sanctum.guard` rỗng, không route `/sanctum/csrf-cookie`): storefront Blade lưu token trong phiên web như trước.
- `CustomerAccessToken` (model token của Sanctum) chỉ ghi `last_used_at` tối đa 5 phút một lần, để request đã đăng nhập không thành một lần UPDATE.
- Đăng xuất xoá token; đổi mật khẩu giữ token đang dùng, xoá token khác; đặt lại mật khẩu, gộp, ẩn danh hoá xoá mọi token. `sanctum:prune-expired --hours=24` chạy 04:25 hằng ngày.

## Alternatives

- Giữ token tự viết (ADR-024): chạy được, nhưng tự bảo trì phần Sanctum đã có và không có lệnh dọn.
- Guard phiên `customer` (session) cho storefront Blade, Sanctum SPA cho JS cùng nguồn: đúng mô hình Laravel hơn cho web, nhưng phải viết lại đăng nhập/đăng xuất Blade, thu hồi phiên khác (`logoutOtherDevices`), thêm `AuthenticateSession`. Để đợt sau nếu cần.

## Consequences

- (+) Bảng, sinh/băm/tra token, quan hệ `tokens()`, lệnh dọn là của Sanctum; tự viết còn hai hook cấu hình và model token.
- (−) Thêm dependency `laravel/sanctum` (first-party).
- (−) Đổi định dạng token và bảng: token cũ mất hiệu lực, khách đăng nhập lại. Giai đoạn dev chấp nhận (không cần tương thích ngược).

## Trade-offs

Giữ token trong phiên web thay vì chuyển hẳn Blade sang guard session, để đợt này chỉ thay phần lưu và xác thực token, không đổi luồng đăng nhập của storefront.
