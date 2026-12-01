# vani.zalo-zns

Tin giao dịch và OTP qua **Zalo Notification Service (ZNS)**:

- Kênh `zns` của Notification. ZNS chỉ gửi theo **template đã được Zalo duyệt**, nên mẫu tin kênh `zns` trong
  Admin → Thông báo khai báo tham số thay cho nội dung:
  `{"template_id": "231234", "params": {"customer_name": "{{ customer_name }}", "order_code": "{{ order_number }}"}}`.
- `OtpSender` kênh `zns` (priority 60, cao hơn SMS vì rẻ hơn). SĐT không dùng Zalo → lỗi → Core tự chuyển sang
  kênh kế tiếp (vd. email trên hồ sơ).

## Cấu hình

Cấu hình ở Admin → Cài đặt → Plugin → `vani.zalo-zns`. Secret được mã hoá trong Settings. Endpoint Admin chỉ chấp nhận host HTTPS chính thức của Zalo.

| Khoá Admin | Ý nghĩa |
|---|---|
| `api_base`, `oauth_base` | URL gốc API/OAuth; mặc định là endpoint chính thức của Zalo |
| `app_id`, `app_secret` | Ứng dụng Zalo liên kết OA |
| `refresh_token` | Refresh token ban đầu. Zalo trả token mới mỗi lần làm mới; plugin lưu token mới nhất trong cache |
| `cache_store` | Cache token; nên chọn store bền như `database`/`redis` |
| `mode` | `development` = chỉ gửi tới tester của OA |
| `otp_template_id`, `otp_param` | Mẫu ZNS OTP và tên tham số chứa mã |

`tracking_id` = id nhật ký gửi (`vani-<id>`), giữ nguyên giữa các lần thử lại.

Phân loại lỗi: `0` = thành công; lỗi token (`-124`, `-216`) → làm mới token và gửi lại một lần; `-32`, HTTP 5xx/429, timeout → thử lại; mã khác (SĐT không có Zalo, template sai…) → lỗi vĩnh viễn.
