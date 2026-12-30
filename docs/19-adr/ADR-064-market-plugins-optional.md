# ADR-064 — Plugin thị trường Việt Nam ở `custom/plugin`

- Trạng thái: **Accepted** · Ngày: 2026-12-30 · Người quyết định: Owner
- Code: **Implemented**
- Sửa đổi: [ADR-063](ADR-063-optional-plugins-separate.md) mục 1 (mọi plugin `bundled` ở `custom/plugin-base`). Bổ sung: [ADR-029](ADR-029-commerce-microkernel.md), [ADR-062](ADR-062-market-neutral-core.md).

## Context

ADR-062 đưa luật từng nước ra khỏi Core, nhưng bốn plugin của Việt Nam vẫn nằm trong repo Core: `vani.compliance-vn`, `vani.phone-vn`, `vani.provinces-vn`, `vani.tax-vn-vat`. 75 test Core dựa vào chúng.

## Decision

1. **Bốn plugin này chuyển sang `custom/plugin`** (repo `vanishop-plugins`). Id, namespace, cấu hình và dữ liệu giữ nguyên. `custom/plugin-base` còn sáu plugin: `vani.cod`, `vani.bank-transfer`, `vani.shipping-flat-rate`, `vani.cms`, `vani.storefront-extras`, `vani.tiptap-editor`.
2. **Chúng giữ `"bundled": true`.** `bundled` nghĩa là `vani:install` tự cài và bật khi có mã nguồn; không còn nói plugin nằm ở repo nào.
3. **Test Core dùng thị trường mẫu** ở `tests/Support/SampleMarket`: danh mục địa chỉ, thuế, luật số điện thoại và mặc định cài đặt thu gọn, đã chạy bộ contract test. Bản mẫu không nạp khi có plugin thật.

## Alternatives

- **Đổi thành `"bundled": false`:** cửa hàng mới phải tự ghi bốn id vào `VANI_INSTALL_PLUGINS`; quên thì đơn không có VAT mà không có cảnh báo. Loại.
- **Viết lại 75 test theo địa chỉ nhập tay, không thuế:** Core mất kiểm tra nhánh có danh mục và có thuế. Loại.

## Consequences

- (+) Repo Core không còn mã riêng của Việt Nam; nước khác thêm plugin theo cùng cách.
- (−) Cài Core một mình thì không có VAT, danh mục tỉnh/phường, kiểm đầu số, trần giảm 50% và giờ gửi tin 7–22. **Cửa hàng ở Việt Nam bắt buộc có `vanishop-plugins`.**
- (−) Cửa hàng đang chạy phải có mã plugin mới cùng lúc với Core mới. Thiếu thì `vani:install` dừng trước khi migrate.

## Trade-offs

Thêm một bộ dữ liệu mẫu phải giữ đúng hợp đồng, đổi lấy Core kiểm được mà không cần plugin của một nước cụ thể.
