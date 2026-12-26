# Customer

> Vòng 1 · Mức domain: **CRUD + Rich (hợp nhất tài khoản)** · Tài liệu: [customer.md](../../docs/03-domains/customer.md)

## Trách nhiệm

Tài khoản khách hợp nhất (email là cách đăng nhập mặc định: đăng ký qua link xác minh, email + mật khẩu, quên mật khẩu; hồ sơ khách vãng lai theo SĐT), đăng nhập bằng mã gửi tới SĐT khi cửa hàng bật (mã do `OneTimeCodes` của Shared phát), sổ địa chỉ, consent, nhóm/nhãn, ghi chú CSKH.

## Bất biến

Bất biến thương mại: [danh mục](../../docs/07-database/database.md#2-danh-mục-bất-biến), cột *Sở hữu* = Customer. Dưới đây chỉ ghi luật riêng của module.

- Tài khoản email chỉ tạo khi bấm link xác minh; chỉ email đã xác minh mới dùng để gộp đơn khách vãng lai.
- Tin marketing chỉ gửi khi có consent đúng kênh × mục đích.
- Nhãn/nhóm/ghi chú do plugin ghi luôn kèm nguồn (`system:<plugin>`) và audit.

## Bảng sở hữu

- `customers`
- `customer_addresses`
- `customer_consents`
- `customer_consent_events`
- `personal_access_tokens` (token phiên Sanctum, ADR-057; thay `customer_tokens` — migration cũ còn tạo, migration `move_customer_tokens_to_sanctum` gỡ)
- `customer_password_reset_tokens`
- `customer_email_verification_tokens`
- `customer_identities`
- `customer_groups`
- `customer_tags`
- `customer_notes`

Bảng đã xoá (migration cũ vẫn tạo, migration sau xoá): `customer_otps`, thay bằng `otp_challenges` của Shared; `customer_policy_versions`, phiên bản chính sách do plugin giữ (ADR-062).

## Contract công bố

| Contract | Loại | Ghi chú |
|---|---|---|
| `AuthProvider` | interface | tag `vani.customer.auth_providers`, plugin |
| `AuthProviderFailed` | class | plugin |
| `CustomerAccounts` | interface | giữa module |
| `CustomerApiSignIn` | interface | plugin (experimental) — phản hồi đăng nhập API + gộp giỏ (0.5.161) |
| `CustomerDirectory` | interface | plugin (0.5.110) |
| `CustomerNotes` | interface | plugin (experimental) |
| `CustomerRejected` | class | giữa module |
| `CustomerSegments` | interface | plugin |
| `CustomerSessions` | interface | giữa module |
| `Customers` | interface | plugin |
| `PersonalDataProvider` | interface | tag `vani.customer.personal_data`, plugin |
| `RegistrationConsent` | interface | tag `vani.customer.registration_consent`, plugin |

## Event

`ConsentChanged`, `CustomerAnonymized`, `CustomerMerged`, `CustomerRegistered`

---

Bảng sở hữu và contract lấy từ code (migration `Schema::create`, `Contracts/`, `#[PluginApi]`); arch test D5 kiểm README liệt kê đủ bảng sở hữu. "plugin" = API cho plugin (ADR-048); "giữa module" = chỉ module khác của Core dùng.
