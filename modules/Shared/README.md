# Shared

> Vòng 0 · Mức domain: **Shared kernel** · Tài liệu: [money.md](../../docs/02-architecture/money.md)

## Trách nhiệm

Kiểu tiền, ngữ cảnh request/actor, idempotency, số thứ tự, tiện ích giờ/ngôn ngữ/tiền của cửa hàng; cấu hình theo namespace (core + plugin) và múi giờ của cửa hàng (gộp từ module Tenancy, [ADR-055](../../docs/19-adr/ADR-055-laravel-first-simplification.md)); thị trường và tỷ giá ([ADR-061](../../docs/19-adr/ADR-061-cross-border-markets.md)); điểm mở rộng trung lập thị trường (số điện thoại, địa giới, kênh cảnh báo); mã một lần dùng chung cho khách và nhân viên (phát, giới hạn, kiểm).

## Bất biến

- Tiền là số nguyên minor unit + tiền tệ (`Money`), không float (R16).
- Mỗi lệnh có idempotency key chỉ chạy một lần (`IdempotencyStore`).
- Không biết khái niệm thương mại nào (R29).
- Mã một lần: chỉ lưu băm, gắn với đúng nhóm tài khoản, việc, số và lần xác thực; dùng một lần (`OneTimeCodesTest`).
- Một cửa hàng, một người bán ([ADR-028](../../docs/19-adr/ADR-028-single-store-brand-as-catalog.md)). Cấu hình đọc qua `Settings`; giá trị mặc định ở `config/vanishop.php`. Module khác không dùng Model `SettingRecord` (`ModuleBoundaryTest` C1).

## Bảng sở hữu

- `exchange_rates`
- `idempotency_keys`
- `market_countries`
- `markets`
- `number_sequences`
- `otp_challenges`
- `settings`

Bảng đã xoá (migration cũ vẫn tạo, migration sau xoá): `legal_entities` — L146, không chức năng nào dùng.

## Contract công bố

| Contract | Loại | Ghi chú |
|---|---|---|
| `AddressDirectory` | interface | tag `vani.address.directories`, plugin |
| `AlertChannel` | interface | tag `vani.alert-channels`, plugin |
| `ExchangeRates` | interface | giữa module |
| `InTransactionEvent` | interface | plugin |
| `Markets` | interface | giữa module |
| `MarketSetup` | interface | giữa module (Extension: màn hình cài đặt) |
| `Metrics` | interface | giữa module |
| `OneTimeCodes` | interface | giữa module |
| `OperationTasks` | interface | giữa module (plugin khai qua `PluginServiceProvider::operationTasks()`) |
| `OtpDeliveryFailed` | class | plugin |
| `OtpRejected` | class | giữa module |
| `OtpSender` | interface | tag `vani.otp.senders`, plugin |
| `OtpSenders` | interface | giữa module (Extension hiện thực) |
| `PageCacheInvalidator` | interface | plugin (experimental) |
| `PageCacheTags` | interface | plugin (experimental) |
| `PhoneNumberPolicy` | interface | tag `vani.phone.policies`, plugin |
| `PluginApi` | class | giữa module |
| `RichText` | class | plugin |
| `Settings` | interface | plugin |
| `ShippingAddresses` | interface | giữa module |
| `StoreCountries` | interface | plugin (experimental) |
| `StoreCurrencies` | interface | plugin (experimental) |

## Event

`PageCacheTagsInvalidated`, `SettingChanged`

---

Bảng sở hữu và contract lấy từ code (migration `Schema::create`, `Contracts/`, `#[PluginApi]`); arch test D5 kiểm README liệt kê đủ bảng sở hữu. "plugin" = API cho plugin (ADR-048); "giữa module" = chỉ module khác của Core dùng.
