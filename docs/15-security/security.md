# Security

> Trạng thái: **Partially Implemented**. Đã có: guard `staff`, đăng nhập Admin + rate limit, RBAC theo vai trò (toàn cửa hàng), audit log append-only và các kiểm soát ADR-020 (đường dẫn Admin cấu hình được, cookie phiên riêng, IP allowlist, noindex, chính sách mật khẩu, audit IP mới). Brand không phải phạm vi quyền và không có global scope `BelongsToBrand` ([ADR-028](../19-adr/ADR-028-single-store-brand-as-catalog.md)). Secret scan chạy trong CI (§9). Chưa có: SSO, maker-checker. **Không dùng 2FA** ([ADR-020](../19-adr/ADR-020-admin-path-no-2fa.md)).

## 1. Tách biệt người dùng

| Loại | Guard | Bảng | Ghi chú |
|---|---|---|---|
| Khách hàng | Web session hoặc Customer Bearer token | `customers` | Email + mật khẩu; phương thức khác qua `AuthProvider` (hiện không có) |
| Nhân viên | `staff` web session | `staff_users` | Mật khẩu + rate limit; **không dùng 2FA** ([ADR-020](../19-adr/ADR-020-admin-path-no-2fa.md)); SSO chưa triển khai |
| Hệ thống tích hợp | `integration` | `integration_clients` | API key + secret, HMAC, IP allowlist |

### Admin trên domain chung

Admin chạy cùng domain với storefront, dưới đường dẫn **cấu hình được** (Admin → Đường dẫn Admin, chỉ super admin; [ADR-020](../19-adr/ADR-020-admin-path-no-2fa.md)):

| Kiểm soát | Trạng thái |
|---|---|
| Đường dẫn Admin lưu trong DB, chỉ super admin đổi (từ chối giá trị sai định dạng, trùng đường dẫn dành riêng hoặc trùng route storefront/API đang có; giá trị lưu hỏng → dùng `admin`); cứu hộ bằng `php artisan vani:admin-path`; production dùng giá trị khó đoán; không link từ storefront; không khai trong `robots.txt`; header `X-Robots-Tag: noindex, nofollow` | Implemented |
| Rate limit đăng nhập (5 lần/phút theo email + IP) | Implemented |
| Đăng nhập bằng mã gửi tới số điện thoại: mặc định tắt, bật ở từng vai trò. Chỉ nhân viên đang hoạt động, đã xác minh số, **mọi** vai trò đều bật và không có quyền `*` hay `staff.manage`; điều kiện kiểm lại lúc nhập mã. Số không đủ điều kiện nhận cùng câu trả lời, không có tin nào được gửi. Giới hạn (`vanishop.admin.otp`): 5 mã mỗi số và 20 mã mỗi IP trong một giờ, mã sống 5 phút, sai 3 lần thì khoá mã; lần sai cộng chung vào mức 20 lần/10 phút mỗi IP của đăng nhập mật khẩu. Không có "Ghi nhớ đăng nhập". Audit `identity.staff.login` (`via` = `phone_code`), `login_code_sent`, `login_code_failed` | Implemented (`StaffPhoneLogin`, `StaffPhoneLoginTest`) |
| Chỉ nhân viên `active` đăng nhập được; bị khoá thì bị đăng xuất ở request kế tiếp | Implemented |
| Audit đăng nhập/đăng xuất, và lần đăng nhập sai (`identity.staff.login_failed`: email đã nhập, IP, nhân viên nếu email có thật; không ghi mật khẩu). Lần bị giới hạn số lần sai chặn thì không ghi thêm | Implemented (`RecordStaffLogin`) |
| Đổi hoặc đặt lại mật khẩu nhân viên thì mọi phiên Admin khác của người đó bị đăng xuất ở request kế tiếp (dấu vân tay HMAC của hash mật khẩu lưu trong phiên); phiên vừa đổi mật khẩu được giữ | Implemented (`ResolveStaffContext`) |
| Mật khẩu ≥ 12 ký tự (`Password::defaults()`); kiểm tra danh sách mật khẩu bị lộ (`uncompromised()`, bật mặc định ở production qua `VANI_ADMIN_CHECK_BREACHED_PASSWORDS`, chỉ gửi 5 ký tự đầu của hash SHA-1 ra ngoài) | Implemented |
| Cookie phiên Admin riêng `vanishop_admin_session`, path = đường dẫn Admin (kể cả `XSRF-TOKEN`), hết hạn sau `VANI_ADMIN_IDLE_MINUTES` (30) phút không hoạt động. Trang Tổng quan tự tải lại số đếm mỗi phút nhưng ngừng khi không ai chạm vào trang 5 phút hoặc tab bị ẩn, nên phiên vẫn tự hết hạn (chậm nhất thêm 5 phút) | Implemented (`ConfigureAdminSession`, `autoRefresh.ts`) |
| IP allowlist tuỳ chọn `VANI_ADMIN_IP_ALLOWLIST` (IP/CIDR), ngoài danh sách thì trả **404**, không lộ Admin. Khuyến nghị bật ở production. Sau CDN/proxy cần cấu hình trusted proxies để lấy đúng IP khách | Implemented (`AdminGate`) |
| Cảnh báo đăng nhập từ IP mới: audit `identity.staff.login_new_ip` + log warning; gửi email cho chính nhân viên đó, kèm giờ, IP và link đặt lại mật khẩu | Implemented (`RecordStaffLogin`) |

> Đường dẫn bí mật chỉ giảm bị dò quét tự động, **không thay thế xác thực**. Thiếu 2FA thì an toàn của Admin phụ thuộc vào mật khẩu, nên các kiểm soát trên là bắt buộc trước go-live.

## 2. RBAC theo vai trò

- **Permission**: chuỗi `<resource>.<action>` — `orders.view`, `orders.cancel`, `prices.edit`, `stock.adjust`, `promotions.publish`, `customers.export`, `integration.replay`…
- **Role**: tập permission. **Vai trò mẫu cho từng team** (0.5.54 — Admin → Vai trò → Thêm → "Bắt đầu từ vai trò mẫu"; điền sẵn tên, mã, quyền, vẫn chỉnh được). Mỗi quyền tự khai mẫu khi đăng ký (`PermissionRegistry::register($code, $label, presets: [...])`, plugin: `permissions([...], presets)` / `settings([...], presets)`), nên quyền của plugin mới tự vào đúng mẫu:

| Mẫu | Quyền chính | Không có |
|---|---|---|
| Owner (`owner_admin`, hệ thống) | `*` | — |
| Vận hành đơn (`order_ops`) | Đơn (xem, xác nhận, huỷ, **xuất**), giao hàng, đổi trả, xác nhận thanh toán, điều chỉnh tồn, khách (xem, gộp), **xem liên hệ khách** (`customers.pii`), plugin định tuyến hãng/COD rủi ro | Hoàn tiền, đổi trạng thái ngoài trình tự, cài đặt hệ thống |
| Marketing (`marketing`) | Khuyến mãi, phân nhóm khách, mẫu tin, báo cáo, xem đơn/khách/sản phẩm/giá, cài đặt plugin Tracking Pixels/Wishlist/Khan hiếm/SMS | Xem liên hệ khách, xuất đơn |
| Nội dung (`content`) | Sản phẩm, danh mục, ảnh, giao diện cửa hàng, CMS/Lookbook/Bảng size, **Cài đặt: SEO, Giao diện** | Sửa giá, kho, cài đặt khác |
| Phân tích dữ liệu (`analyst`) | Chỉ `*.view` (đơn, khách, sản phẩm, tồn, giá, khuyến mãi, thanh toán, đổi trả, báo cáo) + xuất đơn | Mọi quyền sửa; liên hệ khách (file xuất bị che) |

Phân quyền theo team ở **mức module** (Owner 2026-11-19): team không làm một mảng thì không có quyền nào của mảng đó (vd. Marketing, Nội dung không có quyền kho/giao hàng). Không giới hạn theo từng kho/cửa hàng: quyền luôn áp dụng toàn cửa hàng (phạm vi `location` đã gỡ ở 0.5.55).

- **Quyền dữ liệu khách** (0.5.54): `orders.export` tách khỏi `orders.view`; `customers.pii` — không có thì họ tên/SĐT/email/số nhà hiện dạng che (`ContactMask`: "N. T. Lan", "091****678", "l***@…", "***") trên danh sách/chi tiết đơn, file xuất, danh sách/chi tiết/sổ địa chỉ khách; phiếu giao (in) cần `customers.pii`. Tỉnh/phường và số liệu vẫn hiện; tìm theo SĐT vẫn được. Màn hình vận đơn/đổi trả là màn hình thao tác, hiện đủ người nhận cho ai có quyền giao hàng/đổi trả.
- **Quyền cài đặt** (0.5.54): `settings.manage` = toàn bộ; `settings.<nhóm>` (`settings.seo`, `settings.mail`…) chỉ nhóm đó của Cài đặt hệ thống; `settings.markets` chỉ thị trường và tỷ giá; `settings.cache` chỉ làm mới bộ nhớ đệm từng phần, xoá toàn bộ vẫn cần `settings.manage`; `settings.plugin.<plugin id>` (plugin tự đăng ký khi khai `settings()`) chỉ plugin đó; ô `secret` (mật khẩu SMTP, khoá API) chỉ `settings.manage` sửa được — người chỉ có quyền nhóm/plugin thấy ô bị khoá. Lưu một lượt có khoá ngoài quyền → 403, không lưu gì. Ô khai `SettingDefinition::$permission` cần thêm quyền đó, kể cả với người có `settings.manage`.
- **Mọi nhân viên xem được khách hàng** (`core.customer.staff_view_all`, mặc định tắt; Cài đặt → Bán hàng & thuế): bật thì mọi nhân viên có `admin.access` có thêm `customers.view`, cho cửa hàng một người làm nhiều việc (`SharedCustomerViewAuthorizer`). Không thêm quyền nào khác: liên hệ vẫn che khi thiếu `customers.pii`. Chỉ người có `staff.manage` đổi được, vì bật là cấp quyền.

- **Gán role**: `staff_role_assignments(staff_user_id, role_id)` — một nhân viên nhiều vai trò, quyền cộng dồn. Permission là mã chuỗi do module/plugin khai báo (`PermissionRegistry`), vai trò lưu trong `role_permissions`; `'*'` = mọi quyền. Brand **không** là phạm vi quyền: muốn giới hạn ai sửa sản phẩm brand nào thì dùng quy trình duyệt, không dùng RBAC.
- Kiểm tra (**Implemented**, `Authorizer` + `Gate::before`):
  - `Gate::allows('orders.cancel')`: một vai trò được gán có permission đó (hoặc `*`). Permission chưa đăng ký trong `PermissionRegistry` không cấp được qua vai trò.
  - Không có phạm vi `legal_entity`/`brand`/`location` hay global scope `BelongsToBrand`.
- **Quản trị nhân viên/vai trò (Implemented, R1-4, Core 0.3.51 — [reference-parity §3.3](../20-roadmap/reference-parity-refactor.md))**: Admin → Hệ thống → Nhân viên / Vai trò, quyền `staff.manage`.
  - Tạo nhân viên = **mời qua email** (link đặt mật khẩu một lần, 24 giờ, bảng `staff_invite_tokens`); Admin không đặt mật khẩu hộ. Trạng thái `invited` → `active` khi đặt mật khẩu; `locked` khi bị khoá (đăng xuất ngay, xoay `remember_token`, huỷ link còn hạn). Không xoá cứng nhân viên.
  - Chặn: tự khoá/tự đổi vai trò của mình; khoá hoặc hạ quyền **Owner cuối cùng** (nhân viên `active` có vai trò `*` — kiểm tra trong transaction có khoá dòng); **cấp quyền mình không có** (gán vai trò hoặc thêm quyền vào vai trò; vai trò `*` chỉ Owner cấp được). **Thao tác nhân viên có quyền mình không có** (đổi vai trò, khoá, mở khoá — `identity.staff_outranks`): quản lý không phải Owner không động được Owner hay người có quyền ngoài quyền của mình. Không cấp `*` qua giao diện — chỉ vai trò hệ thống `owner_admin` (tạo bởi `vani:staff:create-owner`). Vai trò hệ thống không sửa/xoá; vai trò đang gán không xoá.
  - Hồ sơ của tôi (0.3.72): nhân viên tự đổi tên, ngôn ngữ Admin, mật khẩu (bắt buộc mật khẩu hiện tại, chính sách mật khẩu, rate limit 10/phút; đổi remember token). Số điện thoại: nhân viên tự khai, cần mật khẩu hiện tại, chỉ được lưu sau khi nhập đúng mã và không trùng người khác; khoá nhân viên thì số được trả lại. Email/vai trò chỉ đổi ở Admin → Nhân viên. Mất quyền truy cập email: `php artisan vani:staff:reset-password {email}` in link một lần (không in/đặt mật khẩu; nhân viên bị khoá phải mở khoá trước; audit `identity.staff.password_link_issued`).
  - **Quên mật khẩu Admin**: `/{admin}/quen-mat-khau` → link một lần 60 phút (`staff_password_reset_tokens`), chỉ nhân viên `active`; thông báo giống nhau dù email có hay không; giới hạn 3 lần/10 phút theo email + IP và 10 lần/10 phút theo IP; link sinh từ `APP_URL` (§5.2). Mọi thao tác ghi audit `identity.staff.*`, `identity.role.*`.
- **Phê duyệt 2 bước** (maker–checker): hoàn tiền **Implemented**, mặc định tắt ([payment §5.1](../10-payment/payment.md#51-hoàn-tiền-hai-bước)). Chỉnh tồn, khuyến mãi và xuất dữ liệu khách: kiểm bằng quyền và nhật ký thao tác; duyệt hai bước [không làm khi chưa có nhu cầu thật](../20-roadmap/reference-parity-refactor.md#không-làm-chỉ-xét-lại-khi-cửa-hàng-gặp-nhu-cầu-thật).

## 3. Audit log

- Ghi `audit_logs` (append-only): actor, IP, user agent, hành động, đối tượng, giá trị trước/sau (đã che trường nhạy cảm), `trace_id`.
- Bắt buộc audit: đăng nhập Admin, thay đổi giá/KM, trạng thái đơn, hoàn tiền, điều chỉnh tồn, phân quyền, export dữ liệu, xem hồ sơ khách đầy đủ (truy cập PII), cấu hình thanh toán.
- Lưu tối thiểu 2 năm (hoặc theo chính sách pháp chế).
- **Màn xem (L155):** Admin → Hệ thống → Nhật ký thao tác (`/{admin}/audit`), chỉ đọc, quyền `audit.view` không nằm trong vai trò mẫu nào. Lọc theo người, hành động, đối tượng (loại, và mã như số đơn, mã sản phẩm hoặc id) và ngày theo giờ cửa hàng; mặc định hiện thao tác của nhân viên và các lần đăng nhập Admin sai (người làm ghi "Chưa đăng nhập"). Không hiện dòng đã chuyển sang `audit_logs_archive`.
- Màn này luôn che số điện thoại, email, địa chỉ, tên người nhận và số tài khoản, kể cả số điện thoại và email nằm trong ghi chú, vì `audit.view` không kèm `customers.pii`. Tên khách gõ trong ghi chú tự do không nhận ra được nên không che. Giá trị trong DB giữ nguyên như lúc ghi.
- Ghi một hành động mới thì khai tên của nó, loại đối tượng và khoá mới trong nhóm dịch `<namespace>::audit` (`actions`, `subjects`, `fields`) của module hoặc plugin ghi (`AuditTextsTest`). Đối tượng có trang xem trong Admin thì module khai `Identity\Contracts\AuditSubjects` để hiện mã và link.

## 4. Bảo vệ dữ liệu cá nhân (Luật BVDLCN 91/2025/QH15, NĐ 356/2025)

| Yêu cầu | Thực hiện |
|---|---|
| Consent theo mục đích | `customer_consents` theo kênh gửi/mục đích, có nguồn & thời điểm; checkbox **không tick sẵn** |
| Thông báo xử lý | Chính sách bảo mật của cửa hàng (pháp nhân vận hành), liên kết tại mọi form thu thập |
| Quyền của chủ thể | Trang hồ sơ: tải dữ liệu của tôi (file Excel), rút consent, xoá tài khoản (ẩn danh hoá, giữ đơn hàng theo nghĩa vụ kế toán/thuế). Khách vãng lai hoặc khách nhờ cửa hàng: Admin → Khách hàng → trang khách → **Xuất dữ liệu cá nhân**, cần cả `customers.export` (không thuộc vai trò mẫu nào) và `customers.pii`, mỗi lần xuất ghi nhật ký `customer.data_exported`. File có hồ sơ, địa chỉ, consent, đơn, đổi trả, tài khoản nhận hoàn tiền (chỉ bốn số cuối), tin đã gửi (loại tin, kênh, thời gian), ghi chú CSKH (không kèm người ghi) và phần của plugin đang bật; một phần lỗi thì cả lần xuất lỗi ([customer](../03-domains/customer.md)). Thời hạn trả lời theo NĐ 356/2025 cần tư vấn pháp lý xác nhận trước khi mở bán |
| Thời hạn lưu | Ảnh khách gửi kèm yêu cầu đổi trả: xoá 90 ngày sau khi yêu cầu đóng (`core.returns.attachments_retention_days`, đặt ở Admin → Cài đặt; lệnh hằng đêm) và xoá ngay khi khách bị ẩn danh hoá (0.5.30). Nhật ký gửi tin: 6 tháng, xoá người nhận và nội dung ngay khi ẩn danh ([notification §5](../03-domains/notification.md#5-dữ-liệu)) |
| Tối thiểu hoá | Không thu dữ liệu không cần; không lưu số thẻ (tokenize ở cổng TT) |
| Mã hoá | TLS 1.2+; mã hoá cột nhạy cảm (số tài khoản ngân hàng hoàn tiền, secret tích hợp) bằng Laravel encrypted cast; key quản lý tách biệt |
| Che dữ liệu | SĐT/địa chỉ che một phần trong danh sách Admin, log, payload tích hợp lưu trữ |
| Lưu trữ | **Toàn bộ dữ liệu lưu tại Việt Nam** ([ADR-018](../19-adr/ADR-018-infrastructure-vietnam.md)); dịch vụ SaaS nước ngoài chỉ nhận dữ liệu đã che PII, nếu không → hồ sơ đánh giá chuyển dữ liệu ra nước ngoài |
| Vi phạm | Quy trình thông báo sự cố cho cơ quan chức năng trong thời hạn quy định; runbook ở [operations](../18-operations/operations.md) |
| Hồ sơ đánh giá tác động | Lập và cập nhật khi thêm mục đích xử lý mới |

## 5. Bảo mật ứng dụng

- Chuẩn tham chiếu: **OWASP ASVS Level 2**, OWASP Top 10.
- Validation bằng Form Request; không `$request->all()` vào mass assignment.
- CSRF cho web, CORS chặt cho API; header bảo mật (CSP, HSTS, X-Frame-Options).
- "Ghi nhớ đăng nhập" của khách: cookie `vani_remember` (mã hoá, HttpOnly, `SameSite=Lax`, `Secure` theo `SESSION_SECURE_COOKIE`, 30 ngày) chứa token khách; chỉ đặt khi khách tích ô. `Customer\Http\RememberedSignIn` kiểm token trong DB rồi mới mở lại phiên và cấp ID phiên mới; token đã thu hồi thì cookie bị xoá. Test: `RememberSignInTest`.
- Rate limit: đăng nhập, OTP (theo SĐT + IP, chống SMS pumping), áp voucher (chống dò mã), tra cứu đơn.
- Upload: kiểm tra MIME, giới hạn dung lượng, lưu S3 private, quét virus cho file import.
- Secret: `.env`/secret manager, không commit; xoay vòng key tích hợp định kỳ.
- Phụ thuộc: `composer audit`, `npm audit` trong CI; Dependabot/Renovate.
- Bot/scraping, flash sale: WAF/CDN (Cloudflare hoặc tương đương), captcha (Turnstile) khi nghi ngờ.
- Pentest trước go-live và hằng năm.

### 5.1 Rà soát trước go-live (2026-10-08)

| Hạng mục | Kết quả |
|---|---|
| Secret trong lịch sử git (key AWS, private key, token/password dạng chuỗi dài) | Không phát hiện; `.env*` không được track |
| `composer audit`, `npm audit --omit=dev` | 0 lỗ hổng (1 gói dev abandoned: `symplify/rule-doc-generator-contracts`, không chạy ở production) |
| Output không escape trong Blade (`{!! !!}`) | Chỉ còn: `nl2br(e(...))`, HTML Markdown đã bỏ HTML thô + chặn link `javascript:` (CMS), JSON-LD `JSON_HEX_TAG` — an toàn |
| SQL thô ghép biến | Chỉ số nguyên đã ép kiểu hoặc giá trị enum cố định — không có injection |
| Đăng nhập Admin | Khoá tạm sau 5 lần sai mỗi email, 20 lần sai mỗi IP trong 10 phút (2026-12-23), allowlist IP, cookie phiên riêng giới hạn đường dẫn, idle timeout, chặn mật khẩu bị lộ (ADR-020) |
| Header bảo mật | **Đã thêm** `App\Http\Middleware\SecurityHeaders`: `X-Content-Type-Options: nosniff`, `X-Frame-Options` (Admin `DENY`, storefront `SAMEORIGIN`), `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy`, `Strict-Transport-Security` khi HTTPS + production (`VANI_HSTS_MAX_AGE`). Không ghi đè header đã có (CDN/plugin) |
| Cấu hình production | **Đã thêm** `php artisan vani:security:check` — lỗi (mã thoát 1): `APP_ENV`, `APP_DEBUG`, `APP_KEY`, `APP_URL` https, `SESSION_SECURE_COOKIE`, đường dẫn Admin mặc định, mailer log/array, safe mode, OTP ghi log; cảnh báo: allowlist Admin, token health, trusted proxies, queue/cache/session driver theo `VANI_WEB_NODES` (một node: chỉ `sync`/`array`; nhiều node: khuyên Redis — ADR-052), đích backup, email cảnh báo, hook strict |
| CSP | **Chỉ báo cáo** (2026-12-22): `App\Http\ContentSecurityPolicy` gửi `Content-Security-Policy-Report-Only` trên trang HTML (trừ Pulse/Livewire và khi Vite dev server chạy). Script chỉ từ file cùng nguồn (và `ASSET_URL`), **không dùng nonce** vì HTML công khai nằm trong cache trang (ADR-051); style inline được phép. Plugin khai nguồn ngoài bằng `contentSources()`, chỉ áp cho storefront. Trình duyệt gửi vi phạm về `POST /_vani/csp-report`, ghi log `csp.violation` (directive, origin bị chặn, tên route, file script; không ghi URL đầy đủ; mỗi vi phạm một lần mỗi giờ). View không được có script inline chạy được (`InlineScriptTest`). Còn trước khi chuyển sang chặn: rà thẻ GTM của cửa hàng (L130), theo dõi log trên staging |
| Rà trên staging Docker (2026-12-23, `90cdfe6e`) | Nhân viên chỉ có `admin.access` gọi 398 route Admin: 354 lượt trả 403, không lượt nào ghi được dữ liệu. Bốn vai trò mẫu đọc đúng phạm vi (Marketing, Nội dung không vào được kho). Khách lạ không mở được đơn người khác; tra cứu đơn bị giới hạn sau 10 lượt; `.env`, `.git`, log, Horizon, Pulse không lộ |
| Pentest bên thứ ba | Chưa — cần trước go-live (go-live gate) |
| Rà lại 2026-11-12 (stabilization R5) | Storefront API nhận phiên web cùng nguồn (ADR-044): khác nguồn/`same-site` không mở phiên; có `Authorization` thì bỏ qua phiên; ghi qua kiểm CSRF của Laravel — `Sec-Fetch-Site: same-origin` là đủ, trình duyệt cũ (chỉ có `Origin`) phải kèm token. Trước đây chưa có test vì Laravel tắt CSRF khi chạy test — nay `FirstPartySessionTest` bật lại CSRF thật. **Thêm** giới hạn riêng `vani-voucher` (10/phút/IP, dùng chung API + form) chống dò mã giảm giá — trước chỉ có giới hạn chung 240/phút. `composer audit` sạch sau bản vá symfony/livewire; CI thêm `npm audit --omit=dev`. Gọi dịch vụ ngoài trong transaction bị chặn ở dev/test (`ExternalCalls`). Pentest vẫn chưa |

### 5.2 IP client và host an toàn (R1-1, 2026-11-03)

| Kiểm soát | Thực hiện |
|---|---|
| **IP client** | Mọi nơi cần IP (rate limit, audit, OTP, allowlist Admin, cảnh báo đăng nhập IP mới, allowlist Integration client, log webhook) chỉ dùng `$request->ip()`. Không đọc trực tiếp `CF-Connecting-IP`, `X-Forwarded-For`, `X-Real-IP`, `True-Client-IP` hay `$_SERVER` — khách tự đặt được. |
| Proxy tin cậy | `VANI_TRUSTED_PROXIES` (IP/CIDR phân tách dấu phẩy, hoặc `*` khi app chỉ nhận traffic qua LB) → `TrustProxies::at()` trong `AppServiceProvider`. **Trống = không tin proxy nào**: `X-Forwarded-*` bị bỏ qua, IP là IP kết nối. Chỉ header chuẩn `X-Forwarded-*` được dùng; CDN (Cloudflare…) phải chuyển IP khách vào `X-Forwarded-For` và IP của CDN/LB phải nằm trong danh sách. `vani:security:check` cảnh báo khi biến trống. |
| **Host an toàn** | Ngoài môi trường `local`, `AppServiceProvider::useAppUrlOrigin()` gọi `URL::useOrigin(APP_URL)` + `URL::forceScheme()` cho **mọi** request: link trong email/thông báo, `robots.txt`, `sitemap.xml` (có cache), return URL gửi cổng thanh toán, link xem trước có chữ ký, canonical/JSON-LD và HTML cache đều sinh từ `APP_URL`, không từ header `Host`/`X-Forwarded-Host` — chặn host header injection và đầu độc cache. |
| Vì sao không dùng `TrustHosts` | Chặn request sai `Host` bằng lỗi 400 cũng làm hỏng health check của LB gọi theo IP và cần danh sách host riêng; ép origin cho URL sinh ra đã đủ cho mục tiêu (không link nào mang host lạ) và đơn giản hơn. Có thể bật thêm ở tầng web server/LB nếu cần. |
| Dev | Ở `local` không ép origin để truy cập bằng host khác `APP_URL` (artisan serve, Herd, laragon) không vỡ asset. Staging/production phải đặt `APP_URL` đúng domain công khai (link ký chỉ hợp lệ khi request đến đúng host đó). |

Test: `tests/Feature/Security/SafeHostAndClientIpTest.php`, `tests/Feature/TrustedProxiesTest.php`.

## 6. Thanh toán

- **Không** lưu/không đi qua server dữ liệu thẻ → phạm vi PCI-DSS SAQ-A (redirect/hosted fields của cổng).
- Xác minh chữ ký IPN, so khớp số tiền & mã đơn, idempotent.
- Hoàn tiền: phân quyền riêng + ngưỡng phê duyệt.

## 7. Một cửa hàng, không multi-tenant

- Một bản cài đặt = một Owner = một cửa hàng (không multi-tenant SaaS, không cô lập theo brand — [ADR-028](../19-adr/ADR-028-single-store-brand-as-catalog.md)).
- **ABAC** ở mức vừa đủ: quyền = permission (RBAC) **và**, khi cần, thuộc tính bản ghi khớp với người dùng (vd. location của nhân viên cửa hàng). Hiện thực trong Policy, không dùng engine ABAC riêng.

## 8. Integration credentials

| Yêu cầu | Thiết kế |
|---|---|
| Danh tính | Mỗi hệ thống ngoài là một Integration Client ([integration-platform §3](../11-integration/integration-platform.md)) |
| Scope | Theo tài nguyên + hành động (`orders:read`, `inventory:write`…) |
| Data scope | Location (khi đối tác chỉ quản một kho/cửa hàng) |
| Ownership | Chỉ authority của loại dữ liệu mới được ghi |
| Ký request | HMAC-SHA256 trên `timestamp + "." + body`, lệch thời gian ≤ 5 phút, chống replay bằng nonce/`Idempotency-Key` |
| Webhook đi | Ký cùng cơ chế bằng secret của subscription |
| Webhook vào (cổng TT, hãng VC) | Xác thực theo chuẩn của từng dịch vụ trong plugin; sai chữ ký → 401 + log `security` |
| IP allowlist, rate limit | Theo client |
| Xoay vòng key | Hai key hoạt động song song; tạo key mới → đối tác chuyển → thu hồi key cũ; key hết hạn mặc định 12 tháng; có cảnh báo trước 30 ngày |
| Lưu trữ | Secret chỉ lưu hash (key của client) hoặc mã hoá (credential gọi ra ngoài, trong `settings` với `is_encrypted`) |

## 9. Secret

- Không để secret trong source code, fixture hay log (rule R21). CI quét toàn bộ lịch sử git bằng gitleaks ở mỗi lần push và PR (job `secret scan`, `scripts/ci/secret-scan.sh`); xoá khoá ở commit sau vẫn bị báo.
- Khi bị báo: khoá thật thì **thu hồi và cấp lại trước**, rồi mới sửa code; repo công khai nên coi như đã lộ. Giá trị giả thì thêm đúng giá trị đó vào `.gitleaks.toml` (`regexes`), và file chứa nó phải khớp `paths`, không bỏ qua cả thư mục.
- Giới hạn: gitleaks nhận theo dạng khoá và tên biến, nên khoá không có dạng riêng vẫn có thể lọt. Việc quét không thay cho rà soát khi review.
- Secret hạ tầng nằm trong `.env`/secret manager của môi trường; credential của plugin nằm trong settings đã mã hoá, key mã hoá tách khỏi DB.
- Xoay vòng `APP_KEY` theo quy trình có `APP_PREVIOUS_KEYS` (Laravel hỗ trợ), không làm mất dữ liệu đã mã hoá.
