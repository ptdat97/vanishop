# Customer

> Trạng thái: **Implemented**. Đã có: tài khoản hợp nhất, **đăng nhập mặc định bằng email + mật khẩu**, cấu hình đăng ký xác minh `Không`/`Email`/`OTP` (0.5.114), profile ẩn cho khách vãng lai theo SĐT, Customer Bearer token, sổ địa chỉ, consent + ledger, thống kê mua trên hồ sơ khách, merge, ẩn danh hoá, xuất dữ liệu, gộp giỏ, nhóm khách + tag, Admin khách hàng và trang tài khoản native `/tai-khoan`. Có luồng đăng nhập mạng xã hội qua contract `AuthProvider`; hiện chưa có provider sản xuất được đóng gói. Lọc khách theo ngày sinh, giới tính: [không làm khi chưa có nhu cầu thật](../20-roadmap/reference-parity-refactor.md#không-làm-chỉ-xét-lại-khi-cửa-hàng-gặp-nhu-cầu-thật).
>
> Ghi chú triển khai: khách đăng nhập đặt hàng → đơn gắn khách (SĐT người nhận khác không tạo hồ sơ mới). Khách vãng lai → đơn gắn hồ sơ theo SĐT liên hệ, **kể cả khi SĐT đó đã là tài khoản** (đơn hiện trong lịch sử của chủ SĐT; người đặt không đọc được gì của tài khoản). Merge chuyển đơn (`OrderWriter::reassignCustomer`, mỗi đơn một dòng `order_events`), địa chỉ, consent; nguồn thành `merged` và giải phóng SĐT/email. Khách tự xoá tài khoản bằng mật khẩu hoặc mã một lần gửi tới liên hệ trên hồ sơ (`POST /me/delete/code`, 0.5.96); đơn giữ snapshot. Khách tự xoá (API `POST /me/delete`, native `/tai-khoan/xoa`) bị từ chối khi còn việc dở do hook `vani.customer.before_delete` báo — Core: đơn chưa hoàn tất/huỷ hoặc đổi trả đang mở (`customer.deletion_blocked`, liệt kê số đơn); kiểm tra việc dở trước bước xác nhận. Nhân viên ẩn danh hoá trong Admin không bị chặn. `/me/orders` và `/me/returns` dùng phạm vi toàn cửa hàng, không lọc theo brand/kênh. Khuyến mãi xem [promotion](promotion.md); loyalty là plugin (spec `vanishop-plugins/Loyalty/SPEC.md`).
>
> Theo [ADR-028](../19-adr/ADR-028-single-store-brand-as-catalog.md), khách hàng và consent thuộc phạm vi toàn cửa hàng; brand chỉ dùng để phân tích sản phẩm trong đơn, không phải phạm vi hồ sơ khách.

## 1. Trách nhiệm

| Core (`modules/Customer`) | Plugin |
|---|---|
| Tài khoản hợp nhất của cửa hàng, hồ sơ, sổ địa chỉ, nhóm khách, tag | Loyalty, wishlist, size advisor, phân khúc RFM |
| Consent theo kênh gửi × mục đích | Kênh gửi mã tới SĐT (`OtpSender`): `vani.zalo-zns` (`vanishop-plugins/ZaloZns/README.md`) |
| Xác thực: email + mật khẩu (mặc định), mã gửi tới SĐT (tuỳ chọn), xác minh đăng ký, xác minh SĐT | Phương thức đăng nhập khác (`AuthProvider`): chưa có; dự kiến Google, Facebook, Zalo |
| Hợp nhất trùng lặp (merge) có audit | |
| Quyền của chủ thể dữ liệu (xuất, rút consent, xoá/ẩn danh) | |

## 2. Bất biến

BB25–BB27 trong [danh mục bất biến](../07-database/database.md#2-danh-mục-bất-biến).

## 3. Khách hàng hợp nhất

- **Một tài khoản cho cả cửa hàng** (một website). Trang tài khoản ở `/tai-khoan`; lịch sử đơn gồm sản phẩm mọi brand.
- **Đăng nhập mặc định bằng email + mật khẩu** (0.5.12). Hành vi đăng ký tuỳ cấu hình ở đoạn dưới; khi cần xác minh, thông tin chờ nằm trong cache, chưa ghi tài khoản. Hoàn tất xác minh mới tạo tài khoản — hoặc biến hồ sơ khách vãng lai đã đặt hàng thành tài khoản — nên không ai nhận lịch sử đơn khi chưa chứng minh email/SĐT tương ứng. `customers.email_verified_at`: đổi email trong hồ sơ thì bỏ dấu xác minh (link đặt lại mật khẩu xác minh lại).
- **Ghi nhớ đăng nhập:** form email + mật khẩu của website có ô "Ghi nhớ đăng nhập", không tích sẵn. Tích → giữ đăng nhập 30 ngày kể từ lần đăng nhập đó; không tích → hết phiên web (mặc định 2 giờ không thao tác) phải đăng nhập lại. Đăng xuất, đặt lại mật khẩu, khoá hoặc xoá tài khoản là hết hiệu lực; đổi mật khẩu thì thiết bị khác bị đăng xuất. Đăng ký, OTP và mạng xã hội chưa có ô này. Cơ chế: [security §5](../15-security/security.md#5-bảo-mật-ứng-dụng).
- **Xác minh khi đăng ký (0.5.114)** — Admin → Cài đặt → Bán hàng & thuế → "Xác minh khi khách đăng ký" (`core.customer.registration_verification`): form đăng ký gồm họ tên, email, **SĐT** (bắt buộc), mật khẩu.
  - **Không** — tạo tài khoản và đăng nhập ngay khi điền đủ thông tin (email, SĐT chưa xác minh; khách xác minh email sau ở Hồ sơ).
  - **Email** (mặc định) — link xác minh như trên.
  - **OTP** — mã gửi tới SĐT qua kênh của plugin tới được SĐT (mã qua email không tính vì không chứng minh SĐT), nhập ở `/tai-khoan/dang-ky/nhap-ma` hoặc `POST /auth/register/verify-otp`. Không có kênh tới SĐT → dùng link email; kênh hiện có là `vani.zalo-zns` (`vanishop-plugins/ZaloZns/README.md`), chỉ dùng được khi đã kết nối Zalo và bật gửi mã.
  - **An toàn lịch sử đơn:** email hoặc SĐT trùng hồ sơ khách vãng lai (đã đặt hàng) thì luôn phải chứng minh trước khi nhận hồ sơ — email trùng → link email; chỉ SĐT trùng → OTP (không có kênh → link email). Chỉ hồ sơ khớp thứ đã chứng minh được nhận; hồ sơ nhận lại giữ SĐT đặt hàng của nó, email thành email người đăng ký nhập (email người đặt hàng gõ trên hồ sơ bị thay, chưa xác minh nếu chỉ chứng minh SĐT); SĐT đang thuộc hồ sơ khác chưa chứng minh thì tài khoản chưa có SĐT. Email/SĐT đã là tài khoản → `customer.email_taken` / `customer.phone_taken`. Lý do xác minh trả về cho khách (0.5.197): `reason` = `existing_customer` (trùng hồ sơ đã có — kể cả khi cài đặt là Không) hoặc `setting`; Blade hiện câu giải thích riêng, Storefront API `data.reason` của `POST /auth/register` (202).
- SĐT (chuẩn hoá E.164 `+84…`) vẫn duy nhất trên khách đang hoạt động và là khoá của hồ sơ khách vãng lai: khách vãng lai đặt hàng → tạo **profile ẩn** theo SĐT. SĐT chưa có hồ sơ mà email liên hệ là email **đã xác minh** của một tài khoản → đơn vào lịch sử tài khoản đó (không ghi SĐT vào tài khoản). Đơn vãng lai chỉ bổ sung tên/email cho **hồ sơ ẩn**, không ghi vào tài khoản đã đăng ký (kể cả tài khoản chưa có email): email lạ trên tài khoản cho phép "quên mật khẩu" chiếm tài khoản.
- Dữ liệu khách từ POS (nếu có SĐT) đổ về qua [Integration](../11-integration/integration-platform.md), vào cùng hồ sơ.

| Nhóm dữ liệu | Trường |
|---|---|
| Định danh | phone, email, full_name, ngày sinh, giới tính |
| Địa chỉ | Sổ địa chỉ theo địa giới 2 cấp ([vietnam-localization](vietnam-localization.md)) |
| Thống kê mua | Trên hồ sơ khách: ngày mua đầu, tổng chi tiêu, số đơn (tính lại khi đặt/huỷ/merge). Mua theo brand: báo cáo từ dòng đơn |
| Consent | `customer_consents(channel[email|sms|…], purpose, granted_at, revoked_at, source)`; đồng ý điều khoản là `account` + `terms` |
| Lọc theo hành vi mua | **Implemented** (chưa phát hành): danh sách khách lọc và sắp xếp theo số đơn, tổng chi tiêu (tiền tệ của cửa hàng) và lần mua gần nhất. Đọc số liệu lưu ở `customers` (`orders_count`, `total_spent`, `last_order_at`), tính lại khi đơn được đặt, huỷ hoặc đổi tiền: không tính đơn huỷ; đơn thay thế khi đổi hàng không phải một lần mua; **hoàn tiền không trừ** khỏi tổng chi tiêu. Lần mua gần nhất tính lùi từ hôm nay (vd. quá 90 ngày chưa mua lại), nên bộ lọc đã lưu là nhóm khách tự cập nhật. Khách chưa mua lần nào: số đơn đến 0. Code: `PurchaseFilter` |
| Phân khúc | **Implemented (0.3.35):** nhóm khách `customer_groups` — mỗi khách **tối đa một nhóm** (`customers.customer_group_id`, quyết định bảng giá thành viên) — và tag tự do `customer_tags` (slug, tối đa 20/khách). Admin: Khách hàng → Nhóm khách; gán nhóm/tag ở trang khách; lọc danh sách theo nhóm/tag. Quyền `customers.segment`. Contract `CustomerSegments` (nhóm + tag); rule khuyến mãi `in_customer_groups`, `customer_has_tags` (plugin `vani.promotion-rules` 0.3.0) |
| Mở rộng | Tab trên trang khách ở Admin do plugin thêm qua `adminTab('customer', …)`; dữ liệu nhỏ trong `customers.meta.<plugin>` |

## 4. Xác thực khách

Mã một lần dùng khung chung `Shared\Contracts\OneTimeCodes` (cùng khung với nhân viên): Core sinh, băm và kiểm mã, plugin chỉ gửi qua `OtpSender`.
- Email + mật khẩu: sai 5 lần/phút theo email + IP → `customer.too_many_attempts`; link xác minh hiệu lực 24 giờ (`vanishop.customer.email_auth.verify_ttl_hours`), tối đa 3 email mỗi địa chỉ trong 10 phút. Quên mật khẩu dùng Password broker `customers` của Laravel (`config/auth.php`, bảng `customer_password_reset_tokens`, link 60 phút, gửi lại cách nhau ≥ 60 giây, `auth:clear-resets customers` 04:25 hằng ngày); link mang `token` + `email`, đặt mật khẩu cần cả hai. Xác minh email sau khi đổi/thêm email trong hồ sơ cũng vậy: broker `customer_email_verifications` (bảng `customer_email_verification_tokens`, link 24 giờ, dùng một lần, link mới thay link cũ). Đăng ký chờ xác minh giữ cách riêng (thông tin đăng ký chờ trong `DurableCache`, tài khoản chỉ tạo khi bấm link) — Laravel không có bước này. Quên mật khẩu không báo email có phải tài khoản. Đặt lại mật khẩu bằng link thu hồi mọi phiên; khách tự đổi/đặt mật khẩu (`PUT /me/password`, `/tai-khoan/mat-khau`) thì thu hồi mọi phiên khác, giữ phiên đang thao tác. Frontend headless đặt `VANI_CUSTOMER_VERIFY_URL` (có `{token}`) / `VANI_CUSTOMER_RESET_URL`, `VANI_CUSTOMER_VERIFY_EMAIL_URL` (có `{token}` và `{email}`) để link trong email trỏ về app riêng. Link huỷ nhận tin marketing cũng vậy: `VANI_CUSTOMER_UNSUBSCRIBE_URL` (có `{token}`, client gọi `POST /auth/unsubscribe`; 0.5.163). Trống → trang Blade có chữ ký.
- Mã một lần (OTP): 6 số, hiệu lực 5 phút, tối đa 5 lần nhập sai, đợi 60 giây giữa hai lần xin, giới hạn theo SĐT và IP (`vanishop.customer.otp`); mã mới làm mã cũ hết dùng. Mỗi mã gắn với nhóm tài khoản, việc, số và lần xác thực nên không dùng chéo được. Bảng `otp_challenges` chỉ giữ băm của mã, xoá mỗi đêm khi hết hạn (`model:prune`).
- **Đăng nhập bằng mã gửi tới SĐT:** cài đặt `core.customer.phone_login` (Bán hàng & thuế), mặc định tắt; chỉ hiện khi có kênh tới SĐT. Trang `/tai-khoan/dang-nhap/so-dien-thoai`, API `POST /auth/phone/code` rồi `POST /auth/phone/login`; `GET /store` báo `phone_login`.
  - Xin mã không tra tài khoản: số có hay chưa có tài khoản nhận cùng câu trả lời.
  - Đúng mã: chưa có hồ sơ → tạo tài khoản; hồ sơ khách vãng lai cùng số → thành tài khoản, giữ lịch sử đơn, bỏ email chưa xác minh trên hồ sơ (người đặt hàng gõ, giữ lại thì họ lấy được tài khoản qua "quên mật khẩu").
  - Số thuộc tài khoản đã đăng ký mà **chưa xác minh số** → `customer.phone_not_verified`: người khác có thể đã đăng ký trước bằng số này. Khách đăng nhập email rồi xác minh số ở Hồ sơ (`POST /me/phone/code`, `POST /me/phone/verify`); không vào được email thì cửa hàng kiểm tra và xử lý ở Admin.
- Web storefront dùng session cookie; Storefront API dùng Bearer token là personal access token của Sanctum (`personal_access_tokens`, `<id>|…`, hạn 90 ngày, [ADR-057](../19-adr/ADR-057-customer-sessions-sanctum.md)).

## 5. Giao tiếp khách hàng

- Kênh: **Email (Core)**; kênh khác là plugin qua `NotificationChannel` (hiện không có).
- Template của cửa hàng (logo, màu theo theme), đa ngôn ngữ, gắn với domain event.
- Tin giao dịch (xác nhận đơn, thanh toán, giao hàng, đổi trả, OTP) không cần consent marketing.
- Tin marketing chỉ gửi khi có consent theo kênh gửi; mỗi tin có link huỷ đăng ký.
- **Nơi khách đồng ý (0.5.85):** ô "Nhận ưu đãi và tin mới qua email" (mặc định không chọn) ở form đăng ký (ghi khi tài khoản được tạo — ngay hoặc sau xác minh, nguồn `storefront:register`) và checkout (ghi sau khi đặt hàng thành công, nguồn `storefront:checkout`); bật/tắt ở **Tài khoản → Hồ sơ** và `PUT /me/consents` (cùng `ConsentRequest`, nguồn `storefront:account`). Checkout không tích thì giữ nguyên đồng ý cũ.
- **Đồng ý điều khoản khi mở tài khoản** (khoản 4 Điều 11 Luật Thương mại điện tử 2025): bắt buộc, không tích sẵn, kèm link của menu vị trí `checkout`. Ghi `account` + `terms` cùng IP lúc tài khoản được tạo; không thuộc phần Nhận tin nên khách không bật/tắt ở `/me/consents`, nhưng có trong file dữ liệu cá nhân.
  - Đăng ký: `accept_terms` bắt buộc (`RegisterRequest`), nguồn `storefront:register`.
  - Mã gửi tới SĐT, mạng xã hội: chỉ hỏi khi phải mở tài khoản mới. Thiếu `accept_terms` → `customer.terms_required`, chưa tạo gì; client hỏi khách rồi gọi lại trong 10 phút với cùng mã (`challenge_id` + `code`) hoặc cùng `state` + `params`. Nguồn `storefront:phone_login`, `social:{mã nhà cung cấp}`.
- **Điều khoản khi mở tài khoản:** plugin khai tài liệu khách phải đồng ý qua `RegistrationConsent` ([ADR-062](../19-adr/ADR-062-market-neutral-core.md)); không plugin nào yêu cầu thì form không hỏi và không ghi gì. Core hiện ô chưa tích sẵn, từ chối khi thiếu (`customer.terms_required`), Storefront API báo ở `GET /store` → `registration_consent`.
  - Mỗi lần đồng ý ghi `customer_consent_events.policy_version`: mã bản đang áp dụng lúc khách gửi form, kể cả khi bấm link xác minh sau đó. Null = đồng ý khi chưa có phiên bản. Trang khách trong Admin mở lại đúng nội dung từng bản qua link của plugin.
  - `vani.cms` cung cấp phần này: đánh dấu trang ở Admin → Nội dung → Trang, công bố bản chụp mọi ngôn ngữ ở tab Chính sách (`plg_cms_policy_versions`, chỉ insert). Đã công bố thì link ở form mở tài khoản mở đúng nguyên văn bản đó (`/trang/{slug}/v{số}`), nên nội dung khách đọc luôn khớp phiên bản được ghi; sửa trang chỉ có hiệu lực với khách mới sau khi công bố.
  - Công bố phiên bản mới không hỏi lại khách đã có tài khoản; bản mới áp dụng cho lần đồng ý sau.
- **Bản sao dữ liệu cá nhân:** `AccountLifecycle::export()` là nguồn chung của file Excel (khách tự tải, nhân viên xuất) và `GET /me/export`. Hồ sơ, địa chỉ, đồng ý, tài khoản liên kết, đơn do Customer đọc; phần còn lại do module và plugin đang bật góp qua `PersonalDataProvider`: đổi trả, tài khoản nhận hoàn tiền (chỉ bốn số cuối), tin đã gửi (loại tin, kênh, thời gian, không có nội dung vì tin có thể chứa link riêng), ghi chú CSKH (nội dung và ngày, không kèm người ghi; màn nhập có dòng nhắc). Phần rỗng thì bỏ; một phần lỗi thì cả lần xuất lỗi, không trả bản thiếu. Plugin đang tắt không góp dữ liệu.
- **Link huỷ nhận tin:** `CustomerAccounts::unsubscribeUrl()` — `/tai-khoan/huy-nhan-tin/{mã khách}/{kênh}` có chữ ký, không hết hạn, không cần đăng nhập. Mở link chỉ hỏi lại; bấm nút mới huỷ (nguồn `unsubscribe_link`), để trình quét link của hộp thư không vô tình huỷ.

## 6. Kiểm thử

- Unit: chuẩn hoá SĐT (các dạng `09…`, `849…`, `+84 9…`).
- Feature: khách vãng lai → đăng ký cùng email, bấm link → lịch sử đơn được gộp; merge chuyển đơn và phát `CustomerMerged`; rút consent chặn gửi marketing.
- Security: brute-force mật khẩu và OTP bị chặn; link xác minh/đặt lại dùng một lần.
