---
paths:
  - 'docs/**'
---

# Documentation

## Một chủ đề một tài liệu gốc
Sửa tài liệu gốc, nơi khác chỉ dẫn link. Không tạo tài liệu mới khi đã có tài liệu cho chủ đề; chỉ tạo khi người dùng yêu cầu.

## Theo code
Dòng **Trạng thái** đầu mỗi tài liệu (`Implemented` · `Partially Implemented` · `Designed` · `Planned`); không ghi `Implemented` khi chưa có code. Số liệu kèm lệnh đếm lại; chữ ký chép từ `Contracts/`. Cập nhật `docs/00-overview/status.md` khi trạng thái đổi.

## Quyết định
Quyết định kiến trúc ghi bằng ADR mới (`docs/19-adr/`), cập nhật `docs/19-adr/README.md`; ADR cũ đánh dấu *Superseded*, không sửa nội dung.

## Không đưa
Hạng mục ngoài phạm vi ADR-033 (`ScopeTest`); tham chiếu mã nguồn bên thứ ba (clean-room).
