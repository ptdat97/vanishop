---
name: vani-code-review
description: "Review a VaniShop change (diff, branch, commit or PR) against the project's architecture rules, contracts and conventions: module boundaries, plugin API, money/stock/order invariants, transactions and events, permissions, translations, API contracts, tests and docs. Use when asked to review VaniShop code or before committing a non-trivial change. Complements the generic code-review skill with project-specific checks."
---

# Review theo luật dự án

Đọc diff (`git diff`, `git show`, hoặc PR), rồi đọc file liên quan đủ ngữ cảnh — không review chỉ trên diff. Báo **lỗi thật có kịch bản cụ thể**, xếp theo mức nghiêm trọng; không báo lại thứ Pint/arch test đã bắt.

## 1. Đúng nghiệp vụ (nặng nhất)

- Tiền: `Money`, không float; tổng/hoàn không vượt số đã thu; làm tròn theo money.md.
- Tồn: không oversell; giữ/nhả/trừ đúng thời điểm; sổ biến động chỉ ghi thêm.
- Đơn/vận đơn/thanh toán: chuyển trạng thái qua service (state machine), không gán thẳng cột trạng thái.
- Idempotency: thao tác lặp (bấm lại, retry, callback trùng, hàng loạt) không làm hai lần.
- Concurrency: đọc-rồi-ghi trên dữ liệu tranh chấp có khoá/điều kiện; lỗi đã gặp có regression test (R33).
- Transaction: gọi HTTP ngoài không nằm trong transaction; event phát sau commit.

## 2. Ranh giới và hợp đồng

- Import chéo module chỉ `Contracts/`/`Events/` theo thứ tự `config/modules.php`; Domain không framework; controller không query.
- Core không biết plugin (id, `if plugin`); plugin chỉ `#[PluginApi]`, không thay binding/route.
- Hợp đồng đổi có đủ thủ tục: version, CHANGELOG-extension, snapshot có chủ ý, OpenAPI/schema, version plugin (`.ai/workflows/contract-changes.md`).
- Storefront: có API tương ứng, dùng chung FormRequest/service.

## 3. An toàn

- Mọi action có `Gate::authorize`; dữ liệu khách che theo quyền (`ContactMask`); không lộ ID tự tăng ở API công khai.
- Validate đầu vào (giới hạn kích thước mảng/chuỗi cho thao tác hàng loạt và nội dung dán).
- Không SQL thô từ input; không `{!! !!}` với dữ liệu người dùng.

## 4. Chất lượng và tái sử dụng

- Có dùng lại service/helper/component sẵn có không (`.ai/conventions/reuse.md`)? Có luồng song song trùng logic không?
- Có abstraction/config thừa không? Có đổi hành vi ngoài phạm vi không?
- Chữ hiển thị là khoá dịch đủ vi/en; Admin UI dùng component `@admin`.

## 5. Test và docs

- Test bao nhánh mới: thành công, validation, 403, nhánh bỏ qua/lỗi; assert trạng thái DB, không chỉ status. Test có thật sự fail nếu bỏ code mới không?
- Docs gốc cập nhật cùng commit; không ghi `Implemented` khi chưa có code.

## Định dạng báo cáo

Mỗi phát hiện: `file:dòng` — vấn đề — kịch bản gây lỗi cụ thể — đề xuất sửa. Cuối: những gì đã kiểm mà không thấy vấn đề, và test đã chạy (nếu có). Không tự sửa khi chỉ được yêu cầu review.
