# Customer

> Trạng thái: **Partially Implemented**. Đã có: tài khoản hợp nhất, **đăng nhập mặc định bằng email + mật khẩu**, cấu hình đăng ký xác minh `Không`/`Email`/`OTP` (0.5.114), profile ẩn cho khách vãng lai theo SĐT, đăng nhập OTP theo SĐT là plugin `vani.phone-otp-login`, Customer Bearer token, sổ địa chỉ, consent + ledger, thống kê mua trên hồ sơ khách, merge, ẩn danh hoá, xuất dữ liệu, gộp giỏ, nhóm khách + tag, Admin khách hàng và trang tài khoản native `/tai-khoan`. Có luồng đăng nhập mạng xã hội qua contract `AuthProvider`; hiện chưa có provider sản xuất được đóng gói. **Còn thiếu:** tab hồ sơ do plugin, `/me/returns`, lệnh dọn token/OTP hết hạn và ngày sinh/giới tính dùng cho phân khúc.
>
> Ghi chú triển khai: khách đăng nhập đặt hàng → đơn gắn khách (SĐT người nhận khác không tạo hồ sơ mới). Khách vãng lai → đơn gắn hồ sơ theo SĐT liên hệ, **kể cả khi SĐT đó đã là tài khoản** (đơn hiện trong lịch sử của chủ SĐT; người đặt không đọc được gì của tài khoản). Merge chuyển đơn (`OrderWriter::reassignCustomer`, mỗi đơn một dòng `order_events`), địa chỉ, consent; nguồn thành `merged` và giải phóng SĐT/email. Khách tự xoá tài khoản bằng mật khẩu hoặc mã một lần gửi tới liên hệ trên hồ sơ (`POST /me/delete/code`, 0.5.96); đơn giữ snapshot. Khách tự xoá (API `POST /me/delete`, native `/tai-khoan/xoa`) bị từ chối khi còn việc dở do hook `vani.customer.before_delete` báo — Core: đơn chưa hoàn tất/huỷ hoặc đổi trả đang mở (`customer.deletion_blocked`, liệt kê số đơn); kiểm tra việc dở trước bước xác nhận. Nhân viên ẩn danh hoá trong Admin không bị chặn. `/me/orders` dùng phạm vi toàn cửa hàng, không lọc theo brand/kênh. Khuyến mãi xem [promotion](promotion.md); loyalty là plugin ([spec](../05-plugin/specs/loyalty.md)).
>
> Theo [ADR-028](../19-adr/ADR-028-single-store-brand-as-catalog.md), khách hàng và consent thuộc phạm vi toàn cửa hàng; brand chỉ dùng để phân tích sản phẩm trong đơn, không phải phạm vi hồ sơ khách.

## 1. Trách nhiệm

| Core (`modules/Customer`) | Plugin |
|---|---|
| Tài khoản hợp nhất của cửa hàng, hồ sơ, sổ địa chỉ, nhóm khách, tag | Đăng nhập mạng xã hội (`vani.social-login`), đăng nhập OTP theo SĐT (`vani.phone-otp-login`) |
| Consent theo kênh gửi × mục đích | Gửi OTP qua ZNS (`vani.zalo-zns`) hoặc plugin SMS khi chốt nhà cung cấp |
| Xác thực: email + mật khẩu (mặc định), khung OTP (`OtpSender`, contract `PhoneOtpLogin` cho plugin) | Loyalty, wishlist, size advisor, phân khúc RFM |
| Hợp nhất trùng lặp (merge) có audit | |
| Quyền của chủ thể dữ liệu (xuất, rút consent, xoá/ẩn danh) | |

## 2. Invariant

| Invariant | Enforce |
|---|---|
| Một SĐT (E.164) ứng với tối đa một customer đang hoạt động | DB: `UNIQUE(phone)` trên bản ghi chưa merge/ẩn danh (cột `phone_active` generated = `IF(status='active', phone, NULL)` + unique) |
| Email (nếu có) duy nhất, không phân biệt hoa thường | DB: unique trên `email_normalized` |
| Consent marketing phải có nguồn và thời điểm; rút consent có hiệu lực ngay | App: `ConsentService`; ledger `customer_consent_events` append-only |
| Merge không mất đơn: đơn của khách bị merge được chuyển sang khách đích | App: transaction `AccountLifecycle::merge` + event `CustomerMerged`; mất event thì `vani:customers:replay` (04:05) phát lại |

## 3. Khách hàng hợp nhất

- **Một tài khoản cho cả cửa hàng** (một website). Trang tài khoản ở `/tai-khoan`; lịch sử đơn gồm sản phẩm mọi brand.
- **Đăng nhập mặc định bằng email + mật khẩu** (0.5.12). Hành vi đăng ký tuỳ cấu hình ở đoạn dưới; khi cần xác minh, thông tin chờ nằm trong cache, chưa ghi tài khoản. Hoàn tất xác minh mới tạo tài khoản — hoặc biến hồ sơ khách vãng lai đã đặt hàng thành tài khoản — nên không ai nhận lịch sử đơn khi chưa chứng minh email/SĐT tương ứng. `customers.email_verified_at`: đổi email trong hồ sơ thì bỏ dấu xác minh (link đặt lại mật khẩu xác minh lại).
- **Ghi nhớ đăng nhập:** form email + mật khẩu của website có ô "Ghi nhớ đăng nhập", không tích sẵn. Tích → giữ đăng nhập 30 ngày kể từ lần đăng nhập đó; không tích → hết phiên web (mặc định 2 giờ không thao tác) phải đăng nhập lại. Đăng xuất, đặt lại mật khẩu, khoá hoặc xoá tài khoản là hết hiệu lực; đổi mật khẩu thì thiết bị khác bị đăng xuất. Đăng ký, OTP và mạng xã hội chưa có ô này. Cơ chế: [security §5](../15-security/security.md#5-bảo-mật-ứng-dụng).
- **Xác minh khi đăng ký (0.5.114)** — Admin → Cài đặt → Bán hàng & thuế → "Xác minh khi khách đăng ký" (`core.customer.registration_verification`): form đăng ký gồm họ tên, email, **SĐT** (bắt buộc), mật khẩu.
  - **Không** — tạo tài khoản và đăng nhập ngay khi điền đủ thông tin (email, SĐT chưa xác minh; khách xác minh email sau ở Hồ sơ).
  - **Email** (mặc định) — link xác minh như trên.
  - **OTP** — mã gửi tới SĐT qua kênh của plugin tới được SĐT (SMS/Zalo ZNS; mã qua email không tính vì không chứng minh SĐT), nhập ở `/tai-khoan/dang-ky/nhap-ma` hoặc `POST /auth/register/verify-otp`. Không có kênh tới SĐT → dùng link email.
  - **An toàn lịch sử đơn:** email hoặc SĐT trùng hồ sơ khách vãng lai (đã đặt hàng) thì luôn phải chứng minh trước khi nhận hồ sơ — email trùng → link email; chỉ SĐT trùng → OTP (không có kênh → link email). Chỉ hồ sơ khớp thứ đã chứng minh được nhận; hồ sơ nhận lại giữ SĐT đặt hàng của nó, email thành email người đăng ký nhập (email người đặt hàng gõ trên hồ sơ bị thay, chưa xác minh nếu chỉ chứng minh SĐT); SĐT đang thuộc hồ sơ khác chưa chứng minh thì tài khoản chưa có SĐT. Email/SĐT đã là tài khoản → `customer.email_taken` / `customer.phone_taken`. Lý do xác minh trả về cho khách (0.5.197): `reason` = `existing_customer` (trùng hồ sơ đã có — kể cả khi cài đặt là Không) hoặc `setting`; Blade hiện câu giải thích riêng, Storefront API `data.reason` của `POST /auth/register` (202).
- SĐT (chuẩn hoá E.164 `+84…`) vẫn duy nhất trên khách đang hoạt động và là khoá của hồ sơ khách vãng lai: khách vãng lai đặt hàng → tạo **profile ẩn** theo SĐT. SĐT chưa có hồ sơ mà email liên hệ là email **đã xác minh** của một tài khoản → đơn vào lịch sử tài khoản đó (không ghi SĐT vào tài khoản). Đơn vãng lai chỉ bổ sung tên/email cho **hồ sơ ẩn**, không ghi vào tài khoản đã đăng ký (kể cả tài khoản chưa có email, vd. đăng nhập OTP): email lạ trên tài khoản cho phép "quên mật khẩu" chiếm tài khoản.
- Plugin `vani.phone-otp-login` thêm đăng nhập bằng mã OTP qua SĐT: SĐT chưa có hồ sơ → tạo tài khoản (không email); hồ sơ khách vãng lai cùng SĐT → thành tài khoản, giữ lịch sử đơn.
- Dữ liệu khách từ POS (nếu có SĐT) đổ về qua [Integration](../11-integration/integration-platform.md), vào cùng hồ sơ.

| Nhóm dữ liệu | Trường |
|---|---|
| Định danh | phone, email, full_name, ngày sinh, giới tính |
| Địa chỉ | Sổ địa chỉ theo địa giới 2 cấp ([vietnam-localization](vietnam-localization.md)) |
| Thống kê mua | Trên hồ sơ khách: ngày mua đầu, tổng chi tiêu, số đơn (tính lại khi đặt/huỷ/merge). Mua theo brand: báo cáo từ dòng đơn |
| Consent | `customer_consents(channel[email|sms|zns|…], purpose, granted_at, revoked_at, source)` |
| Phân khúc | **Implemented (0.3.35):** nhóm khách `customer_groups` — mỗi khách **tối đa một nhóm** (`customers.customer_group_id`, quyết định bảng giá thành viên) — và tag tự do `customer_tags` (slug, tối đa 20/khách). Admin: Khách hàng → Nhóm khách; gán nhóm/tag ở trang khách; lọc danh sách theo nhóm/tag. Quyền `customers.segment`. Contract `CustomerSegments` (nhóm + tag); rule khuyến mãi `in_customer_groups`, `customer_has_tags` (plugin `vani.promotion-rules` 0.3.0) |
| Mở rộng | Tab hồ sơ do plugin thêm qua `customerProfileTabs()`; dữ liệu nhỏ trong `customers.meta.<plugin>` |

## 4. Xác thực khách

```php
interface OtpSender
{
    public function channel(): string;                          // 'email', 'sms', 'zns'
    public function isAvailable(CustomerContactData $contact): bool;
    public function send(CustomerContactData $contact, string $code, OtpPurpose $purpose): void;
}
```

- Email + mật khẩu: sai 5 lần/phút theo email + IP → `customer.too_many_attempts`; link xác minh hiệu lực 24 giờ (`vanishop.customer.email_auth.verify_ttl_hours`), tối đa 3 email mỗi địa chỉ trong 10 phút. Quên mật khẩu dùng Password broker `customers` của Laravel (`config/auth.php`, bảng `customer_password_reset_tokens`, link 60 phút, gửi lại cách nhau ≥ 60 giây, `auth:clear-resets customers` 04:25 hằng ngày); link mang `token` + `email`, đặt mật khẩu cần cả hai. Xác minh email sau khi đổi/thêm email trong hồ sơ cũng vậy: broker `customer_email_verifications` (bảng `customer_email_verification_tokens`, link 24 giờ, dùng một lần, link mới thay link cũ). Đăng ký chờ xác minh giữ cách riêng (thông tin đăng ký chờ trong `DurableCache`, tài khoản chỉ tạo khi bấm link) — Laravel không có bước này. Quên mật khẩu không báo email có phải tài khoản. Đặt lại mật khẩu bằng link thu hồi mọi phiên; khách tự đổi/đặt mật khẩu (`PUT /me/password`, `/tai-khoan/mat-khau`) thì thu hồi mọi phiên khác, giữ phiên đang thao tác. Frontend headless đặt `VANI_CUSTOMER_VERIFY_URL` (có `{token}`) / `VANI_CUSTOMER_RESET_URL`, `VANI_CUSTOMER_VERIFY_EMAIL_URL` (có `{token}` và `{email}`) để link trong email trỏ về app riêng. Link huỷ nhận tin marketing cũng vậy: `VANI_CUSTOMER_UNSUBSCRIBE_URL` (có `{token}`, client gọi `POST /auth/unsubscribe`; 0.5.163). Trống → trang Blade có chữ ký.
- OTP (plugin `vani.phone-otp-login`): 6 số, TTL 5 phút, tối đa 5 lần thử (cấu hình `vanishop.customer.otp.ttl|max_attempts`); giới hạn tần suất theo SĐT + IP (chống SMS pumping, [security](../15-security/security.md)).
- Web storefront dùng session cookie; Storefront API dùng Bearer token là personal access token của Sanctum (`personal_access_tokens`, `<id>|…`, hạn 90 ngày, [ADR-057](../19-adr/ADR-057-customer-sessions-sanctum.md)).

## 5. Giao tiếp khách hàng

- Kênh: **Email (Core)**; SMS brandname, Zalo ZNS, Web push là plugin qua `NotificationChannel`.
- Template của cửa hàng (logo, màu theo theme), đa ngôn ngữ, gắn với domain event.
- Tin giao dịch (xác nhận đơn, thanh toán, giao hàng, đổi trả, OTP) không cần consent marketing.
- Tin marketing chỉ gửi khi có consent theo kênh gửi; mỗi tin có link huỷ đăng ký.
- **Nơi khách đồng ý (0.5.85):** ô "Nhận ưu đãi và tin mới qua email" (mặc định không chọn) ở form đăng ký (ghi khi tài khoản được tạo — ngay hoặc sau xác minh, nguồn `storefront:register`) và checkout (ghi sau khi đặt hàng thành công, nguồn `storefront:checkout`); bật/tắt ở **Tài khoản → Hồ sơ** và `PUT /me/consents` (cùng `ConsentRequest`, nguồn `storefront:account`). Checkout không tích thì giữ nguyên đồng ý cũ.
- **Link huỷ nhận tin:** `CustomerAccounts::unsubscribeUrl()` — `/tai-khoan/huy-nhan-tin/{mã khách}/{kênh}` có chữ ký, không hết hạn, không cần đăng nhập. Mở link chỉ hỏi lại; bấm nút mới huỷ (nguồn `unsubscribe_link`), để trình quét link của hộp thư không vô tình huỷ.

## 6. Kiểm thử

- Unit: chuẩn hoá SĐT (các dạng `09…`, `849…`, `+84 9…`).
- Feature: khách vãng lai → đăng ký cùng email, bấm link → lịch sử đơn được gộp (OTP cùng SĐT: test của plugin); merge chuyển đơn và phát `CustomerMerged`; rút consent chặn gửi marketing.
- Security: brute-force mật khẩu và OTP bị chặn; link xác minh/đặt lại dùng một lần.
