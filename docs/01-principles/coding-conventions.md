# Coding Conventions

> Trạng thái: **Implemented** — trang dẫn. Quy ước theo code thật, kèm ví dụ và lệnh đếm lại, nằm ở `.ai/conventions/`; người và AI agent dùng chung.

| Cần biết | Đọc |
|---|---|
| Backend: service, controller, transaction, event, dịch, lệnh | [backend](../../.ai/conventions/backend.md) |
| Admin (Inertia, Vue) và storefront (Blade) | [frontend](../../.ai/conventions/frontend.md) |
| Có sẵn gì để dùng lại, khi nào không thêm lớp | [reuse](../../.ai/conventions/reuse.md) |
| Đặt code vào đâu, luật nào có test giữ | [boundaries](../../.ai/architecture/boundaries.md), luật gốc: [architecture-rules](architecture-rules.md) |
| Cấu trúc module / plugin | [bounded-contexts §4](../02-architecture/bounded-contexts.md), [plugin-system §2](../05-plugin/plugin-system.md) |
| Kiểm thử | [testing](../17-testing/testing.md) |

Dùng đúng thuật ngữ trong [glossary](../00-overview/glossary.md) cho tên class và bảng (`Product`, `Variant`, `Location`, `Reservation`…), không lẫn từ đồng nghĩa.

Package mới cần được duyệt trước, license MIT/BSD/Apache-2.0/ISC ([clean-room-license](clean-room-license.md)).

## Git

- Commit thẳng `main`, theo Conventional Commits (`feat(inventory): …`), phần thân nói lý do. Chỉ deploy commit có CI xanh ([production §5](../18-operations/production.md#5-quy-trình-mỗi-lần-deploy)).
- Đổi hành vi thì cập nhật `docs/` trong cùng commit.
- Việc đụng cả hai repo: commit và push Core trước, rồi plugin với `CORE_REF` mới.

## Xong nghĩa là

- [ ] Test, Pint, Larastan sạch.
- [ ] Action Admin có kiểm quyền; thao tác nhạy cảm có audit.
- [ ] Chữ hiển thị đủ `vi` và `en`.
- [ ] Tài liệu gốc cập nhật; hợp đồng đổi thì theo [contract-changes](../../.ai/workflows/contract-changes.md).
