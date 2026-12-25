# vani.zalo-zns

Gửi tin đơn hàng và mã xác thực qua Zalo theo mẫu đã được Zalo duyệt (ZBS Template Message). Chưa chạy với Official Account thật: mọi test dùng câu trả lời giả lập theo tài liệu Zalo đọc ngày 2026-12-25.

| Phần | Việc | Bật tắt |
|---|---|---|
| `Connection/` | Kết nối Official Account (OAuth v4 + PKCE), giữ token, gọi API | Kết nối ở Admin → Hệ thống → Zalo |
| `Messaging/` | Kênh `zns` của Notification, sổ tin, mẫu tin, webhook | Bật từng mẫu tin kênh `zns` ở Admin → Thông báo |
| `Authentication/` | `OtpSender` kênh `zns`: đăng nhập, xác minh số điện thoại, đăng ký, xoá tài khoản | Cấu hình `otp_enabled` |

Hai phần sau độc lập: tắt mã xác thực không ảnh hưởng tin đơn hàng và ngược lại.

## Thiết lập

1. Ở Zalo: Official Account đã xác thực, ứng dụng liên kết OA, tài khoản ZBS có số dư, mẫu tin đã duyệt.
2. Admin → Plugin → Zalo: nhập App ID, khoá bí mật ứng dụng, khoá bí mật webhook của OA.
3. Admin → Hệ thống → Zalo: chép địa chỉ callback và webhook sang ứng dụng Zalo, bấm **Kết nối Zalo**.
4. Tin đơn hàng: tạo mẫu kênh `zns` ở Admin → Thông báo với tham số thay cho nội dung, ví dụ `{"template_id": "231234", "params": {"order_code": "{{ order_number }}"}}`.
5. Mã xác thực: nhập ID mẫu loại OTP rồi bật. Muốn khách xác minh số điện thoại khi đăng ký thì chọn cách xác minh OTP trong cài đặt khách hàng; muốn khách đăng nhập bằng mã thì bật "Đăng nhập bằng mã gửi tới số điện thoại" cùng chỗ. Nhân viên: bật ở từng vai trò (Admin → Vai trò), rồi mỗi người tự xác minh số ở Hồ sơ của tôi.

## Quy ước

- **Token** lưu mã hoá ở `plg_zalo_zns_connections`. Refresh token chỉ dùng một lần, nên làm mới có khoá và lưu ngay. Lệnh `vani:zalo-zns:sync` chạy hằng ngày để quyền không quá hạn 3 tháng.
- **Mã xác thực** do Core sinh, băm và kiểm; Zalo chỉ đưa tin và không có API xác minh. Mã không ghi vào sổ tin, nhật ký hay thông báo lỗi. Gửi lỗi thì Core chuyển sang kênh kế tiếp nếu luồng đó cho phép.
- **Chống gửi trùng** theo `tracking_id` (`vani<id nhật ký gửi>`): tin đã gửi thì không gửi lại. Mất kết nối khi chờ trả lời thì gửi lại, khách có thể nhận hai tin.
- **Lỗi**: `-124` làm mới token rồi gọi lại một lần; `-100`, `-133` (ngoài giờ gửi), HTTP 5xx/429 và mất kết nối thử lại theo lịch của Notification; mã khác là lỗi vĩnh viễn.
- **Webhook** `POST /api/integrations/vani-zalo-zns/webhook` kiểm chữ ký `X-ZEvent-Signature`; nhận tin đã tới máy khách, mẫu đổi trạng thái, hạn mức thay đổi.

## Bảng

| Bảng | Nội dung |
|---|---|
| `plg_zalo_zns_connections` | Token (mã hoá), hạn mức, lỗi gần nhất |
| `plg_zalo_zns_templates` | Bản sao mẫu tin ở Zalo |
| `plg_zalo_zns_messages` | Sổ tin, giữ 6 tháng; không có số điện thoại hay nội dung |

## Cần kiểm khi có Official Account thật

Chữ ký webhook (tài liệu không ghi rõ định dạng), địa chỉ cấp quyền (lấy từ SDK PHP chính thức của Zalo), giờ cấm gửi có áp cho mã xác thực hay không.

Nguồn: [gửi tin](https://docs.zaloplatforms.com/docs/ZBS/gui-tin-template-qua-sdt/api-gui-tin-qua-sdt/api-gui-tin) · [mã lỗi](https://docs.zaloplatforms.com/docs/ZBS/bang-ma-loi) · [uỷ quyền](https://docs.zaloplatforms.com/docs/OA/bat-dau/xac-thuc-va-uy-quyen-cho-ung-dung-new) · [webhook](https://docs.zaloplatforms.com/docs/OA/webhook/tong-quan) · [mẫu xác thực](https://zalo.solutions/business-message/guidelines/en/cach-su-dung-va-ung-dung-cua-mau-xac-thuc).
