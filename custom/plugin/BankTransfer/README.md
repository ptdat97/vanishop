# vani.bank-transfer

Plugin hệ thống ([ADR-029](../../../docs/19-adr/ADR-029-commerce-microkernel.md)): `"bundled": true` — `php artisan vani:install` tự cài + bật.

Chuyển khoản ngân hàng, nhân viên xác nhận đã nhận tiền (mã cổng `manual_bank_transfer`). Tài khoản nhận tiền và thời hạn thanh toán cấu hình tại Admin → Cài đặt → Plugin → `vani.bank-transfer`. Thiếu số tài khoản thì phương thức ẩn.

Chọn ngân hàng trong danh sách (`bank_code`, `Domain/Banks`) thì trang đơn có mã VietQR điền sẵn số tiền và mã đơn; ngân hàng không có trong danh sách thì gõ tên ở `bank`, không có mã QR. Mã đơn dài quá 25 ký tự hay số tài khoản không hợp chuẩn cũng không có mã.

Tắt được khi đã có plugin khác cùng extension point đang bật; Extension từ chối tắt implementation cuối cùng của extension point bắt buộc.
