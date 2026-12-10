# Trạng thái triển khai

> **Mục tiêu hiện tại (2026-12-01): một cửa hàng, một người bán; ưu tiên trải nghiệm vận hành SME.** ERP connector vẫn đóng băng ([roadmap](../20-roadmap/roadmap.md)); hạng mục ngoài phạm vi: [ADR-033](../19-adr/ADR-033-out-of-scope.md).
>
> Đối chiếu source tại commit `1618fb64` (2026-11-30): Core `0.5.119`, Extension API `1.58.0` — vẫn ở giai đoạn `dev`, chưa cam kết tương thích ngược ([ADR-048](../19-adr/ADR-048-extension-api-version.md)). Đây là snapshot code, không phải xác nhận đã triển khai production. Chi tiết theo bản: [CHANGELOG-extension](../04-extension/CHANGELOG-extension.md); backlog: [reference-parity-refactor §6b](../20-roadmap/reference-parity-refactor.md).
>
> **Cập nhật 2026-12-03 (Core `0.5.134`, Extension API `1.65.0`)** — chỉ sửa các sự kiện lệch code đã phát hiện ([module-features](module-features.md#phát-hiện-khi-rà-soát)), không phải đối chiếu lại toàn bộ: 32 plugin (thêm `vani.recently-viewed`, tách từ Core ở `4cd9f835`); route `/inventory/locations`, `/inventory/transfers` thuộc plugin `vani.warehouse`; cập nhật trạng thái vận đơn hàng loạt (G1, [go-live-sme](../20-roadmap/go-live-sme.md)).
>
> **Cập nhật 2026-12-09 (Core `0.5.182`, Extension API `1.78.0`)** — [core-plugin-extraction](../20-roadmap/core-plugin-extraction.md) T0 (tài liệu kiến trúc theo code) và T1: một ngưỡng "sắp hết hàng" (`LowStockThresholds`, hook `vani.inventory.low_stock_threshold`) cho Admin, Storefront API và `vani.scarcity-signals` 2.0.0. T4 (bảng kê COD ra plugin) để sau go-live SME.
>
> **Cập nhật 2026-12-09 (Core `0.5.186`, Extension API `1.82.0`)** — N5 (Core): event cho plugin (`OrderDelivered` mới; mở `OrderCompleted`, `OrderCancelled`, `OrderLinesCancelled`, `ReturnResolved` kèm dòng trả), số liệu thuế trên `OrderLineData` — nền cho khung `vani.einvoice`.
>
> **Cập nhật 2026-12-10 (Core `0.5.199`, Extension API `1.93.0`)** — Decision trace cho khách: báo giá có `adjustments[].note`/`requested_amount`, giỏ và báo giá có `skipped_promotions` (theme hiện dưới dòng giảm giá); khuyến mãi tự động bị bỏ qua (kẹp về 0, hết ngân sách) được ghi vào trace đơn; số "đề xuất trước trần" tính lại theo số lượng khi huỷ một phần.
>
> **Cập nhật 2026-12-10 (Core `0.5.198`, Extension API `1.92.0`)** — Decision trace: dòng đơn chụp vì sao có giá (`PriceDecision`: lý do, bảng đã xét, bảng bị loại, plugin đổi/kẹp giá) và giảm giá bị chốt chặn cắt; khuyến mãi ghi số đề xuất trước trần và khuyến mãi bị thay thế. Hiện ở Admin → chi tiết đơn; lệnh `vani:pricing:explain`.
>
> **Cập nhật 2026-12-09 (Core `0.5.197`, Extension API `1.91.0`)** — Đăng ký: kết quả có `reason` (`existing_customer` | `setting`) khi phải xác minh; email/SĐT đã từng đặt hàng thì trang chờ xác minh giải thích vì sao vẫn phải xác minh dù cửa hàng chọn "không xác minh".
>
> **Cập nhật 2026-12-09 (Core `0.5.196`, Extension API `1.90.0`)** — Mã giảm giá ở giỏ, giỏ mini, checkout gọn thành một dòng (chip mã đang dùng) mở popup: mã đang dùng, ô nhập, lỗi, ví mã (slot mới `vani.storefront.voucher.picker`; `vani.coupon-code` 0.1.14 chuyển ví vào đây). Lỗi mã thì popup tự mở.
>
> **Cập nhật 2026-12-09 (Core `0.5.195`, Extension API `1.89.0`)** — Thanh thông báo một nguồn: bỏ dòng thông báo của theme `vani-base` (`settings.header`), chỉ còn thanh của `vani.store-contents` 1.2.0; `StorefrontEnricher` có resource `store` nên `GET /store` trả `extensions["vani.store-contents"].announcement` cho headless.
>
> **Cập nhật 2026-12-09 (Core `0.5.194`, Extension API `1.88.0`)** — Quy tắc kết hợp mã: tối đa một mã giảm giá sản phẩm + một mã giảm phí giao mỗi đơn (`duplicate_type`), "không dùng chung" chỉ chặn trong cùng loại, đặt hàng với mã hỏng bị từ chối `checkout.voucher_rejected`; ô mã Blade nhiều mã, ví mã "Đổi sang mã này"; `vani.coupon-code` 0.1.13 có mã giảm phí giao.
>
> **Cập nhật 2026-12-09 (Core `0.5.193`, Extension API `1.87.0`)** — Miễn phí giao theo ngưỡng là khuyến mãi tự động (`vani.shipping-flat-rate` 1.3.0 bỏ `free_over`); Core trả gợi ý khuyến mãi suýt đạt (`promotion_hints`, `shipping_discount` ở giỏ và báo giá); thanh tiến độ freeship chuyển sang `vani.promotion-rules` 0.5.5.
>
> **Cập nhật 2026-12-09 (Core `0.5.192`, Extension API `1.86.0`)** — Đơn tối thiểu tính sau giảm (mặc định) hoặc trước giảm theo từng khuyến mãi; `PromotionContext::priorDiscounts`.
>
> **Cập nhật 2026-12-09 (Core `0.5.191`, Extension API `1.85.0`)** — Mã không dùng chung giảm nhiều hơn khuyến mãi đang áp thì thay thế; lý do từ chối mới `not_combinable`.
>
> **Cập nhật 2026-12-09 (Core `0.5.190`, Extension API `1.85.0`)** — Guard của totals chạy trước thuế và kẹp theo trần giảm; giá đổi qua hook `pricing.prices` cũng bị kẹp — không còn đường nào giảm vượt trần.
>
> **Cập nhật 2026-12-09 (Core `0.5.189`, Extension API `1.84.0`)** — Chọn giá: giá thấp nhất trong các bảng giá khách được hưởng thắng, `priority` chỉ phân xử khi cùng giá (khách thành viên không còn trả cao hơn khách vãng lai).
>
> **Cập nhật 2026-12-09 (Core `0.5.188`, Extension API `1.84.0`)** — Banner trong theme `vani-base` chuyển ra `vani.store-contents` 1.1.0: slot mới `vani.storefront.categories.header` (trang tất cả danh mục); phần đầu mặc định của theme còn một partial `page-header` (h1 + mô tả).
>
> **Cập nhật 2026-12-09 (Core `0.5.187`, Extension API `1.83.0`)** — N5: plugin `vani.einvoice` 1.0.0 (khung hoá đơn điện tử, nhà cung cấp `manual`; plugin nhà cung cấp làm sau) — 36 plugin. `OrderLineData` thêm `#[PluginApi]`.
>
> **Cập nhật 2026-12-09 (Core `0.5.185`, Extension API `1.81.0`)** — N7 (EP): `FeeProvider` — phí dịch vụ (khắc tên, gói quà) cộng vào tổng đơn, lưu `order_fees`, giảm khi huỷ một phần, hoàn phí `refundable` khi trả hàng; hiện ở Storefront API, Integration API, Admin, theme. Plugin khắc tên / gói quà chưa làm.
>
> **Cập nhật 2026-12-09 (Core `0.5.184`, Extension API `1.80.0`)** — T3: khối `hero`, `rich_text` chuyển sang `vani.storefront-extras` 1.10.0, plugin thành plugin hệ thống (bundled); Core chỉ còn khối `product_grid`, `brand_grid` và thêm `StorefrontBlockConfig` cho kiểm tra/chuẩn hoá cấu hình khối.
>
> **Cập nhật 2026-12-09 (Core `0.5.183`, Extension API `1.79.0`)** — T2: thống kê lượt xem sản phẩm chuyển sang plugin `vani.product-views` (33 plugin); Core giữ beacon, lọc trùng và event `ProductViewed`.

## Kết luận review kiến trúc

- **Modular Monolith:** 18 module chạy trong một ứng dụng Laravel, theo thứ tự ở `config/modules.php`. Ranh giới namespace, chiều phụ thuộc và quyền sở hữu bảng được kiểm tra bởi `tests/Architecture/ModuleBoundaryTest.php`; bộ `tests/Architecture` hiện có 109 test pass / 611 assertions. Đây là bằng chứng tĩnh, không chứng minh mọi luồng runtime hay triển khai production.
- **DDD thực dụng:** bounded context và contract tách theo nghiệp vụ; `PlaceOrder` là điều phối đồng bộ qua nhiều module trên cùng database. Không có căn cứ từ bộ architecture test hiện tại để kết luận cần viết lại ranh giới module.
- **Microkernel và plugin:** 32 plugin trong `custom/plugin/` đăng ký implementation qua manifest, contract và extension point. Plugin chạy trong cùng process PHP và có quyền của ứng dụng; đây **không phải sandbox** hay hệ thống tải plugin của bên thứ ba an toàn. Extension API `1.58.0` còn ở giai đoạn `dev`.
- **API-first có giới hạn rõ:** Storefront API v1 được dùng chung với storefront native; Integration API v1 có một phần endpoint đọc/ghi; Admin API v1 còn ở mức Designed. Vì vậy không mô tả toàn bộ sản phẩm là API-first.
- **Database, transaction và concurrency:** MySQL/InnoDB là mục tiêu production; checkout và tồn kho dùng transaction/row locks, còn worker outbox dùng `FOR UPDATE SKIP LOCKED`. Cache và queue mặc định cấu hình là database; không có Redis counter cho flash sale. Các cơ chế này có test concurrency, nhưng tải production chưa được đo.
- **Ranh giới event/outbox:** event nghiệp vụ được dispatch sau commit; listener Integration sau đó ghi event feed và fan-out outbox trong transaction riêng. Đây không phải transactional outbox nguyên tử với transaction đặt đơn. Nếu process dừng giữa hai bước, reconciliation định kỳ bù các event thuộc phạm vi hỗ trợ; xem [consistency](../02-architecture/consistency.md) và [integration-platform](../11-integration/integration-platform.md).
- **Phân loại hoàn thiện:** `Completed` nghĩa là hoàn tất trong phạm vi một cửa hàng/VND đã chốt, không có nghĩa mọi tính năng thương mại đã có. Không có module nào được xếp `Needs Refactor` chỉ dựa trên bằng chứng hiện có; các giới hạn cụ thể và việc còn thiếu được ghi ở bảng module, backlog và P0/P1/P2 bên dưới.

## Đợt 0.5.x (2026-11-17 → 2026-11-20)

**Đã xong** (có test, chi tiết theo bản ở [CHANGELOG-extension](../04-extension/CHANGELOG-extension.md)):

| Mảng | Nội dung | Bản |
|---|---|---|
| Kiến trúc | Củng cố K1–K5, version API cho plugin tách khỏi Core (ADR-048, giai đoạn `dev`); API-first đủ cặp Blade ↔ API cùng FormRequest, cùng service, so khớp số liệu (L45, L46) | 0.5.0–0.5.8, 0.5.47–0.5.49 |
| Đa ngôn ngữ | Chuỗi dịch theo khoá ở mọi nơi, Admin chọn ngôn ngữ (ADR-049; L2, L9) — cửa hàng chạy chỉ `vi` | 0.5.37–0.5.46 |
| Backlog §6b | L5, L10, L13, L15, L16, L20, L22, L31, L32, L34, L40 (email), L44 xong; L37 phần giao trước + COD theo kiện | 0.5.22–0.5.36 |
| Storefront | Bỏ thiết kế cho trình duyệt tắt JS (giữ SSR vì SEO/tốc độ, ADR-025 sửa đổi) | 0.5.50 |
| Cài đặt | Admin → Cài đặt gồm "Cài đặt hệ thống" (8 nhóm), cấu hình plugin chỉ ở trang plugin; Email gửi đi (SMTP + gửi thử); 16 cấu hình nghiệp vụ Core; plugin COD, chuyển khoản, phí giao, VAT, VNPay, VietQR, Zalo ZNS cấu hình tại trang plugin (secret mã hoá), không đọc biến môi trường plugin; khối lượng mặc định; gợi ý mã sản phẩm | 0.5.51–0.5.53, 0.5.57, 0.5.59 |
| Phân quyền | Vai trò mẫu cho 4 team, quyền cài đặt theo nhóm/plugin, `orders.export`, `customers.pii` (che liên hệ khách); gỡ phạm vi `location` (quyền luôn toàn cửa hàng) | 0.5.54–0.5.55 |
| Catalog Admin | Dữ liệu thiếu thành icon + chi tiết ở trang sửa; form thêm sản phẩm tự sinh mã/slug/danh mục chính | 0.5.56, 0.5.58 |
| Thanh toán | Payment abstraction: `PaymentGateway` chỉ phần lõi, nhận IPN/tra cứu/hoàn tiền là interface tuỳ chọn; hoàn tiền ba kết quả + `vani:payment:refunds`; cổng nhận đủ ngữ cảnh, Return URL chung | 0.5.60–0.5.62 |
| Rà soát kiến trúc | Xuất file sản phẩm không N+1; nhập file lớn chạy nền (60.000 dòng); báo migration chưa chạy; gỡ extension point tìm kiếm (chỉ SQL); thu gọn API cho plugin (184 mục); version theo đợt việc + `PluginVersionTest`; publish asset an toàn khi chạy song song | 0.5.63–0.5.64 |

**Chưa xong** (backlog [§6b](../20-roadmap/reference-parity-refactor.md)): L1 (CMS đa ngôn ngữ), L4 (purge CDN), L11 (khối lượng gửi hãng), L24, L25, L27, L37, L40–L43, L47, L48, L51 (phần còn lại của rà soát kiến trúc). Kết nối ngoài (GHTK, OAuth, OTP, dịch máy, Admin API) đóng băng theo Owner.

## Thang trạng thái

| Trạng thái | Nghĩa |
|---|---|
| **Implemented** | Code đã có, có test pass, dùng được theo đúng tài liệu |
| **Partially Implemented** | Đã có code nhưng thiếu phần đã thiết kế (ghi rõ thiếu gì) |
| **Designed** | Có thiết kế chi tiết trong `docs/`, chưa có code |
| **Planned** | Mới có ý định hoặc phác thảo, chưa có thiết kế chi tiết |
| **Completed** | Hoàn tất trong phạm vi sản phẩm đã chốt; không hàm ý mọi tính năng tương tự thị trường |
| **Partial** | Đã có implementation nhưng còn giới hạn hoặc backlog |
| **Missing** | Chưa có implementation trong source |
| **Needs Refactor** | Có bằng chứng xác nhận về vấn đề cấu trúc cần refactor, không chỉ là thiếu tính năng |

## Tổng quan

Đã có code: nền tảng (slice 0), Catalog → Order → Payment → Fulfillment → Returns (slice 1–9b), plugin chứng minh kiến trúc (slice 10), Integration platform phần lõi (slice 11), một cửa hàng — brand là thuộc tính catalog ([ADR-028](../19-adr/ADR-028-single-store-brand-as-catalog.md), slice 12), microkernel với chính sách thương mại là plugin hệ thống ([ADR-029](../19-adr/ADR-029-commerce-microkernel.md), slice 12d), Customer, Notification; vận hành nhiều kho là plugin `vani.warehouse` ([ADR-042](../19-adr/ADR-042-inventory-warehouse-plugins.md)). Trạng thái từng phần ở bảng bên dưới; lịch sử theo slice ở [roadmap §2](../20-roadmap/roadmap.md) và git history.

## Nền tảng

| Hạng mục | Trạng thái | Bằng chứng / Ghi chú |
|---|---|---|
| Laravel 13, PHP 8.4 | Implemented | `laravel/framework 13.44`; `composer.json` yêu cầu `php ^8.4`, lock giải theo 8.4.28 |
| `modules/` + autoload `Modules\`, `ModuleServiceProvider`, `config/modules.php` | Implemented | `app/Providers/ModuleServiceProvider.php` |
| `custom/plugin/` + autoload `Plugin\`; theme `custom/theme/vani-base` | Implemented | |
| MySQL | Implemented (dev) | `.env` dùng database `vanishop`; mức cô lập `READ COMMITTED` (ADR-016). **Máy dev đang chạy MySQL 9.7.2** (DBngin); CI dùng MySQL 8.4 theo ADR-016 |
| Locale `vi` (chỉ tiếng Việt — `VANI_LOCALES=vi`; thêm `en` khi cần, test chạy `vi,en`), tiền `VND`, `APP_NAME=VaniShop` | Implemented | `.env`, `.env.example` |
| Inertia v3 + Vue 3 + TypeScript 5.9 (Admin) | Implemented | `resources/js/admin.ts`; build + `vue-tsc` pass |
| Bộ component Admin trên Reka UI ([ADR-039](../19-adr/ADR-039-admin-ui-reka.md)) | Implemented | `AdminButton`, `AdminPanel`, `ProgressBar`, `PageHeader`, bảng, phân trang, ô nhập và hộp thoại dùng chung. `AdminUiTest` kiểm tra quy ước của trang module và plugin. |
| CI | Implemented (chưa chạy trên GitHub) | `.github/workflows/ci.yml`: clean-room, license, Pint, vue-tsc, build, Pest (SQLite + MySQL 8.4), concurrency group trên MySQL 8.4 |
| Larastan | Implemented | Level 5 + baseline 16 mục (`phpstan-baseline.neon`), CI chặn lỗi mới; type coverage 100% (CI `--min=100` từ 2026-12-03); `composer audit` trong CI (ADR-032) |
| Redis, Horizon | Partially Implemented | Horizon đã cài + cấu hình (hàng đợi ưu tiên, dashboard dưới Admin, quyền `system.monitor`); dev vẫn dùng driver `database`, production đặt `QUEUE_CONNECTION=redis` (ADR-032) |
| Lưu trữ S3 tại VN, backup, metric | Partially Implemented | S3 (`VANI_MEDIA_DISK=s3`, disk `s3_backup`), backup hằng đêm + monitor, Pulse tự host, cảnh báo tự động qua email/plugin (0.3.30); chưa diễn tập restore (ADR-032) |

## Theo bounded context

| Context | Trạng thái | Đã có | Còn thiếu |
|---|---|---|---|
| **Shared** | Partial | `Money`, `Currency`, `MoneyFormatter`, `BusinessRuleViolation` (lỗi nghiệp vụ có mã → định dạng lỗi API), `IdempotencyStore` (`idempotency_keys`, `vani:idempotency:prune`), `NumberSequences` (`number_sequences`; khoá trước rồi mới chèn để tránh deadlock), `WebBusinessRuleRenderer` (lỗi nghiệp vụ trong Admin → lỗi form), `Money::includedTax`, `PhoneNumber`, `CurrentContext`/`ContextScope` (actor + locale)/`Actor`, middleware correlation id và `vani.storefront-context` (locale `X-Vani-Locale`, nguồn đơn `X-Vani-Source`), base `ModuleServiceProvider`; IP client chỉ qua proxy tin cậy `VANI_TRUSTED_PROXIES` + URL tuyệt đối luôn theo `APP_URL` ngoài `local` (R1-1, 2026-11-03, [security §5.2](../15-security/security.md)) | Địa giới hành chính VN, `MoneyCast` Eloquent |
| **Tenancy** | Partial | `legal_entities` + model/factory, contract `LegalEntityDirectory`; **cấu hình cửa hàng** (`settings` một cấp, contract `Settings`: `get`/`set`/`forget`/`explicit`, secret mã hoá, định nghĩa cho Admin form); Admin → Cài đặt (Extension) | Admin CRUD pháp nhân (cấu hình nghiệp vụ đã vào Admin → Cài đặt từ 0.5.53; `.env` chỉ còn là giá trị mặc định) |
| **Identity** | Partial | Guard `staff`, đăng nhập Admin, RBAC theo vai trò (vai trò mẫu cho từng team), vai trò + permission registry, audit append-only, mời/khóa/mở khóa nhân viên, quên/đặt lại mật khẩu, cookie phiên Admin riêng, IP allowlist và noindex (ADR-020). **Không dùng 2FA** theo quyết định. | SSO, giới hạn màn hình theo scope `location`, thông báo đăng nhập từ IP mới |
| **Extension** | Partial | Hook/registry, lifecycle và CLI/Admin plugin, dependency/capability checks, safe mode, plugin toàn cửa hàng, Admin extensions, storefront routes/pages và hook slots được theme `vani-base` sử dụng. EP v3 X1–X7 (0.4.59–0.4.65): cột/lọc/thao tác/công cụ cho màn vận đơn, đổi trả, thanh toán, tồn, bảng giá, khuyến mãi; `OrderActions`, guard ở bốn lệnh có người, `OrderRiskSignal`, `ConfirmationChannel`, `CarrierAssignment`, `PackingSlipTemplate`, `ReturnPickup`, `BulkPriceMode`, `PriceRounding`, `RefundPayout`, `Reconciliations`, `CustomerSegments`, `CustomerNotes`, `BackorderPolicy`, `IncomingStock`. Nâng Core làm plugin hết tương thích → plugin `failed` khi dựng cache, không được nạp (0.4.68) | Xuất metric `hook_duration_ms`; log `vani.deprecation`; API còn giai đoạn `dev`, không sandbox plugin |
| **Catalog** | Partial | Brand là thực thể catalog; danh mục, thuộc tính, sản phẩm/variant, media, bộ sưu tập, Storefront API và tìm kiếm đã có. Biến thể linh hoạt 1–3 trục từ danh mục loại tuỳ chọn dùng chung, ảnh theo SKU, ma trận biến thể trong popup (ADR-045, 0.4.25–0.4.31); sản phẩm đơn (một SKU không tuỳ chọn) và chuyển đổi hai chiều giữ id SKU — chiều về sản phẩm đơn chỉ khi SKU bị xoá chưa phát sinh (`VariantUsage`, 0.4.66–0.4.67). Danh sách sản phẩm: giá/tồn, lọc theo size và giá niêm yết, sửa tồn trong ô (0.4.3–0.4.5). Bộ sưu tập tự động theo category/brand đã có (`CollectionRules`, migration 2026-11-30). [Kích thước ảnh trong Admin](../03-domains/catalog-pricing.md#41-kích-thước-ảnh-trong-admin) có bề rộng ảnh sản phẩm riêng, kích thước tự tạo và thiết lập ghi đè cho plugin. | Một số cải tiến merchandising tại [L26](../20-roadmap/reference-parity-refactor.md) |
| **Pricing** | Completed | Bảng giá cấp cửa hàng (`base`/`sale`/`member`), bảng giá theo nhóm khách, campaign, lịch sử giá, snapshot giá/giảm giá vào đơn. Trang làm việc bảng giá: áp giá hàng loạt có xem trước, tạo nhanh, nhập/xuất file, đưa sản phẩm vào bảng giá từ danh sách (0.4.55–0.4.58); `BulkPriceMode`/`PriceRounding` cho plugin (X4); plugin có thể quản lý bảng giá/campaign, lịch tuần và suất quota (`ManagedPriceLists`, `WeeklySchedule`, `PriceQuotas`). Giá theo số lượng/wholesale ngoài phạm vi hiện tại ([ADR-033](../19-adr/ADR-033-out-of-scope.md)). | Mở rộng giá theo số lượng nếu Owner thay đổi phạm vi sản phẩm |
| **Inventory** | Partial | Core giữ engine tồn, Kho chính, reservation, ledger, ATS, điều chỉnh/kiểm kê và `vani:inventory:verify`. Sản phẩm không theo dõi tồn (0.4.48). Đặt trước có giới hạn + hàng đang về (`BackorderPolicy`, `IncomingStock`, ADR-047, 0.4.65). Plugin `vani.warehouse` quản lý nhiều kho, chuyển kho, authority ngoài và đối soát snapshot (ADR-042). | Import Excel, counter Redis cho flash sale, scope `location` trong RBAC; xem [inventory](../08-inventory/inventory.md) |
| **Cart** | Completed | `carts` (ULID + token hash, trạng thái `active/converted/merged`), `cart_lines` (unique variant, CHECK quantity > 0, giá chụp), contract `Carts` (tạo, xem, thêm cộng dồn, sửa, xoá, gộp; chọn dòng để thanh toán + mua ngay — 0.3.64), kiểm tra variant bán được + có giá + đủ ATS + giới hạn, cờ dòng `unavailable/insufficient_stock/price_changed`, hook `vani.cart.validate_line`, event `CartUpdated`, `vani:cart:prune`, khoá giỏ khi sửa (concurrency test); native cart page và guest/customer merge | Không có gap in-scope đã xác nhận |
| **Promotion** | Partial (slice 6) | Giảm số tiền hoặc phần trăm theo sản phẩm, bộ sưu tập hoặc đơn hàng. Plugin `vani.promotion-rules` thêm Mua X nhận Y và miễn phí giao; Extension API 1.58.0 bổ sung `ShippingPromotionAction`. Admin cấu hình rule, voucher và campaign. Engine kiểm trần giảm theo giá gốc của dòng, giới hạn lượt mỗi khách và ngân sách. | Báo cáo campaign chưa tính đơn chỉ hưởng giá bảng giá, xem [Promotion](../03-domains/promotion.md). |
| **Checkout** | Partial (slice 6) | Contract `Checkout` (`quote`, `placeOrder`), totals pipeline + `TotalsCalculator`, `ConfiguredTaxCalculator` (chọn theo `core.tax.calculator`, dự phòng `NoTax`), `CoreCheckoutValidator` (`no_payment_method` khi không cổng nào khả dụng), hook before/after_validate + payment_methods + shipping_options + `vani.order.after_create`, PlaceOrder một transaction + `Idempotency-Key` + `expected_total` (ADR-023). Phí giao cố định + VAT: plugin hệ thống; phí giao có thể được giảm bởi `ShippingPromotionAction`. | Đối chiếu địa giới hành chính, thuế trên phí ship |
| **Ordering** | Partial | Đơn và snapshot, state machine, lịch sử, Admin queue/chi tiết đơn; thao tác thanh toán/giao hàng tại trang đơn, đổi trạng thái có lý do và hàng loạt (0.3.96–0.99), xuất/nhập file với hãng vận chuyển và phiếu giao (0.3.97). Ba chốt có người (ADR-046): đơn COD chờ nhân viên xác nhận (0.4.53), vận đơn lên hãng khi nhân viên bấm (0.4.54); `OrderActions` + guard cho plugin (0.4.60). Hàng đợi sự cố giao hàng gồm vận đơn lỗi (0.4.2). | Hàng đợi sự cố vận đơn và mã vạch trên phiếu giao; xem [order](../09-order/order.md) |
| **Fulfillment** | Partial (slice 9) | `shipments`/`shipment_lines`/`shipment_events`, trạng thái chuẩn hoá chỉ đi tiến, `ShippingCarrier` + carrier `manual`, `SourcingStrategy` `reserved_locations`, tự tạo vận đơn khi xác nhận, job đặt vận đơn, carrier theo phương thức giao khách chọn (`shippingMethod.source`, rơi về mặc định), webhook chung, commit giữ hàng khi rời kho, nhập lại hàng hoàn, hoàn tất đơn sau hạn đổi trả, Admin vận đơn + panel đơn, contract test suite | `FulfillmentMethod` (pickup), chuyển giữ hàng giữa kho, chế độ external, hãng thật (plugin, chưa chốt hãng) |
| **Returns** | Partial | Yêu cầu đổi/trả, duyệt/nhận/hoàn tiền, đổi hàng và luồng native; Admin xử lý ngay trên trang đơn và hỗ trợ thao tác hàng loạt (0.3.102). | Store credit, nhãn trả hàng; xem [order](../09-order/order.md) |
| **Payment** | Partial (slice 7) | `payments`, `payment_transactions`, `refunds`; `PaymentGateway` + registry (cổng đều là plugin; `cod`, `manual_bank_transfer` là plugin hệ thống); IPN chung; hết hạn thanh toán; truy vấn giao dịch treo (gateway có `QueriesStatus`); hoàn tiền (tự động/thủ công); đối soát khoản đã thu với cổng (`vani:payment:verify`, chỉ ghi chênh lệch); ghi nhận đã thu COD từ Admin (0.4.50), thanh toán của đơn huỷ/hoàn tất còn COD chưa thu (0.4.52); hàng đợi "Đối soát lệch" + `RefundPayout` (X5, 0.4.63) — số tiền cổng/hãng báo lệch vào hàng đợi, chuyển trả giành khoản hoàn trước khi gọi kênh (0.4.68); Admin thanh toán; contract test suite | Phê duyệt hoàn tiền 2 bước, credential cổng theo settings, xác nhận sandbox/production cho cổng online (VietQR đã có implementation), hết hạn giữ tiền phía cổng |
| **Storefront** (tầng ghép, ADR-021) | Partial | Storefront API và native SSR qua theme `vani-base`; catalog, giá/tồn, cart/checkout, tài khoản khách, đa ngôn ngữ, SEO, menu, Builder Engine cho trang chủ/danh mục/sản phẩm/danh sách/giỏ/thương hiệu/plugin và page cache CDN. Cart mini và trang giỏ native dùng chung hành vi (0.3.93–0.94). | Purge CDN theo event; xem [storefront](../14-storefront/storefront.md) |
| **Customer** | Partial | Hồ sơ theo SĐT, đăng nhập email + mật khẩu (OTP SĐT: plugin), Customer Bearer token, địa chỉ, consent, merge/ẩn danh/xuất dữ liệu, nhóm/tag, giá thành viên, gộp giỏ, tự xoá có kiểm tra và tài khoản native. Có flow `AuthProvider` nhưng chưa có provider sản xuất đóng gói. | Tab hồ sơ plugin, `/me/returns`, dọn token/OTP hết hạn; xem [customer](../03-domains/customer.md) |
| **Notification** | Partial (2026-10-13) | `notification_templates` (loại × kênh × locale, mẫu email mặc định tiếng Việt), `notification_logs` (idempotency key unique, trạng thái, lượt thử), contract `Notifier` + extension point `NotificationChannel` (Core: `mail`), `SendNotificationJob` (queue `notifications`, retry), tin giao dịch `order_placed`/`order_cancelled`/`shipment_shipped`/`shipment_delivered`, consent cho tin marketing, Admin mẫu tin + nhật ký; email gửi đi qua SMTP của cửa hàng đặt ở Admin → Cài đặt → Email gửi đi, nút gửi thử (0.5.52) | Email HTML theo theme, chiến dịch marketing + huỷ đăng ký, kênh dự phòng cho tin giao dịch, gửi lại từ Admin ([notification §7](../03-domains/notification.md)) |
| **Reporting** | Partial (plugin) | Extension point `DashboardWidget` (Tổng quan) + `ReportProvider` (Admin → Báo cáo, chọn khoảng thời gian, CSV), service contract `OrderStatistics` (đọc); plugin `vani.reports`: 5 widget, 5 báo cáo (ngày, sản phẩm, thương hiệu, thanh toán, kênh) | So sánh kỳ trước, lợi nhuận/giá vốn, báo cáo tồn kho/khách hàng, `vani.advanced-reports` |
| **Content** | Partial (plugin) | Page builder trang chủ (Storefront); plugin `vani.cms`: trang + tin tức (Markdown an toàn, hẹn giờ, xem trước ký, SEO, link header/footer, khối trang chủ, sitemap, Storefront API); cache SSR theo tag trang/bài/chuyên mục và bộ sưu tập bài viết (ADR-051 L67) | Trình soạn thảo WYSIWYG (hoãn, cần duyệt dependency R25), thẻ bài viết, đa ngôn ngữ nội dung. URL `/trang/*`, `/tin-tuc/*` đã chốt cố định |
| Storefront native | Partial | Theme `vani-base`: trang SSR mua hàng, tài khoản/đơn, đổi trả; Builder Engine cho các loại trang công khai, menu có nháp/xuất bản/version, URL `/en` + canonical/hreflang, cache CDN và JS tăng cường giỏ. | Purge CDN theo event; xem [storefront](../14-storefront/storefront.md) |

## API

| API | Trạng thái |
|---|---|
| `/api/storefront/v1` | Partially Implemented: `GET /categories`, `GET /categories/{slug}`, `GET /brands`, `GET /brands/{slug}`, `GET /products` (q, category, collection, brand, color, attr[], sort, page; facet màu + thuộc tính + thương hiệu), `GET /products/{slug}` (PDP, có `variants[].price`, `variants[].available/low_stock`, `price` khoảng giá, `in_stock`; danh sách có `price.min/max/compare_at/discount_percent` + `in_stock`), `POST /carts`, `GET /carts/{id}`, `POST/PATCH/DELETE /carts/{id}/lines[/{lineId}]`, `PUT /carts/{id}/selection` (token `X-Vani-Cart-Token`, ADR-022), `POST /checkout/{cart}/quote`, `POST /checkout/{cart}/orders` (Idempotency-Key, ADR-023, kèm `payment.action`), `GET /payments/{id}`, `GET /orders/track`, `GET /orders/{id}`, `POST /orders/{id}/cancel`, `POST /orders/{id}/returns`, `POST /orders/{id}/returns/{returnId}/cancel` (token `X-Vani-Order-Token`); **Customer:** `POST /auth/register` (SĐT bắt buộc; xác minh theo cấu hình), `/auth/register/verify`, `/auth/register/verify-otp`, `/auth/login` (email + mật khẩu, kèm `cart_id` để gộp giỏ), `/auth/password/forgot|reset`, `GET /auth/social`, `POST /auth/social/{provider}/start|complete` (AuthProvider của plugin), `/auth/logout`, `GET/PATCH /me`, `PUT /me/password`, `GET/POST /me/addresses`, `PATCH/DELETE /me/addresses/{id}`, `GET/PUT /me/consents`, `GET /me/export`, `POST /me/delete` (mật khẩu hoặc mã một lần; mã qua `POST /me/delete/code`), `GET /me/cart`, `GET /me/orders`, `GET /me/orders/{id}`, `POST /me/orders/{id}/cancel` (Bearer, ADR-024); locale qua `X-Vani-Locale`, nguồn đơn qua `X-Vani-Source` (`web`/`app`/`zalo`), rate limit 240/phút/IP, định dạng lỗi chuẩn cho `/api/*` |
| `/api/payments/{gateway}/callback` | Implemented (IPN chung, rate limit 600/phút/IP) |
| `/api/shipping/{carrier}/webhook` | Implemented (webhook hãng vận chuyển chung) |
| `/api/integration/v1` | Partially Implemented: `GET /events?after=&limit=&type=`, `GET /orders?updated_since=&cursor=&limit=`, `GET /orders/{number}`, `POST /orders/{number}/acknowledgements` (Idempotency-Key), `PUT /inventory/levels`; xác thực `X-Vani-Key-Id` + `X-Vani-Signature` (HMAC trên METHOD.path?query.body), scope theo route, lỗi `integration.*`/`not_data_owner` |
| `/api/admin/v1` | Designed |
| Route Admin (web, Inertia) | Implemented dưới `/{đường dẫn Admin}` (mặc định `admin`): `/login`, `/logout`, `/plugins`, `/plugins/{slug}/…`, `/catalog/…` (gồm `/catalog/brands`), `/pricing/price-lists`, `/inventory/stock`, `/inventory/movements`, `/promotion/promotions` (+ voucher), `/payment/payments`, `/orders/orders`, `/fulfillment/shipments`, `/returns/returns`, `/settings`, `/customers` (+ `/{id}`, merge, anonymize), `/notifications/templates`, `/notifications/logs`, `/integration` (+ `/integration/replay`, `/integration/subscriptions/{id}/resume`), `/inventory/reconciliations` (+ `/{id}`); `/inventory/locations`, `/inventory/transfers` do plugin `vani.warehouse` thêm khi bật ([ADR-042](../19-adr/ADR-042-inventory-warehouse-plugins.md)) |

## Database (migration đã có)

`legal_entities`, `staff_users`, `roles`, `role_permissions`, `staff_role_assignments`, `audit_logs`, `audit_logs_archive`, `plugins`, `settings`, `brands`, `categories`, `category_translations`, `attributes`, `attribute_translations`, `attribute_values`, `attribute_value_translations`, `option_types`, `option_type_translations`, `option_values`, `option_value_translations`, `media`, `mediables`, `products`, `product_translations`, `product_options`, `product_option_values`, `category_product`, `product_attribute_values`, `collections`, `collection_translations`, `collection_product`, `variants`, `variant_option_values`, `product_listing`, `product_facet_values`, `price_lists`, `prices`, `price_history`, `locations`, `stock_levels`, `stock_grid_index`, `stock_grid_options`, `stock_reservations`, `stock_movements`, `stock_transfers`, `stock_transfer_lines`, `inventory_reconciliations`, `inventory_reconciliation_lines`, `carts`, `cart_lines`, `idempotency_keys`, `number_sequences`, `promotions`, `promotion_rules`, `vouchers`, `promotion_usages`, `orders`, `order_lines`, `order_adjustments`, `order_events`, `payments`, `payment_transactions`, `refunds`, `shipments`, `shipment_lines`, `shipment_events`, `return_requests`, `return_lines`, `return_events`, `integration_clients`, `integration_client_keys`, `integration_webhook_subscriptions`, `integration_events`, `integration_outbox`, `integration_inbox`, `external_references`, `integration_mappings`, `integration_reconciliations`, `customers`, `customer_addresses`, `customer_consents`, `customer_consent_events`, `customer_otps`, `customer_tokens`, `notification_templates`, `notification_logs` (+ bảng mặc định của Laravel). Dựng mới: `php artisan vani:install` (migrate + cài/bật 4 plugin hệ thống). Dữ liệu demo: `php artisan db:seed --class=DemoSeeder`. Các bảng khác trong [database](../07-database/database.md) vẫn ở mức Designed.

## Plugin

> Snapshot: 31 thư mục plugin trong `custom/plugin/`. Phân loại dưới đây đánh giá implementation trong source, không khẳng định plugin đã cấu hình hoặc kiểm thử với nhà cung cấp production. Danh mục extension point: [plugin-catalog](../05-plugin/plugin-catalog.md).

| Phân loại | Plugin |
|---|---|
| **Completed trong phạm vi đã chốt** (28) | `vani.abandoned-cart`, `vani.bank-statement`, `vani.bank-transfer`, `vani.bundles`, `vani.carrier-routing`, `vani.cms`, `vani.cod`, `vani.cod-risk-guard`, `vani.cost-price`, `vani.coupon-code`, `vani.lookbook`, `vani.media-webp`, `vani.phone-otp-login`, `vani.phone-vn`, `vani.preorder`, `vani.pricing-campaign`, `vani.promotion-rules`, `vani.provinces-vn`, `vani.reports`, `vani.scarcity-signals`, `vani.shipping-flat-rate`, `vani.size-chart`, `vani.storefront-extras`, `vani.tax-vn-vat`, `vani.tracking-pixels`, `vani.video-youtube`, `vani.warehouse`, `vani.wishlist` |
| **Partial — cần xác nhận nhà cung cấp / hoàn thiện luồng thật** (3) | `vani.vietqr`: [`VietQrGateway`](../../custom/plugin/VietQr/Infrastructure/VietQrGateway.php) chưa truy vấn giao dịch qua ngân hàng; hoàn tiền không gọi API ngân hàng, cần thao tác thủ công. `vani.vnpay`: contract và feature test có, nhưng sandbox TMN thật chưa được xác nhận. `vani.zalo-zns`: HTTP fake test có, OA thật và mã lỗi nhà cung cấp chưa được xác nhận. |

Tất cả 32 plugin có manifest, provider và test; snapshot có 58 file test trong plugin. Bảy plugin chưa có README dù [quy ước plugin](../05-plugin/plugin-system.md) yêu cầu: `Lookbook`, `PhoneOtpLogin`, `ScarcitySignals`, `SizeChart`, `StorefrontExtras`, `Warehouse`, `Wishlist`.

## Chất lượng

| Hạng mục | Trạng thái |
|---|---|
| Unit + feature test | Đang phát triển | Pest tests trong `modules/*/Tests` và `tests/`; snapshot commit `1618fb64`: 224 file test module, 58 file test plugin. Số lượng thay đổi theo commit; đây không phải coverage percentage. Chạy theo hướng dẫn tại [testing](../17-testing/testing.md). |
| Architecture test (R4, R5, R8, R9, R28, R29, strict types, không dùng hàm debug) | Implemented: `tests/Architecture/ArchitectureTest.php`, `MicrokernelTest.php` (R28: không implementation/mã/id plugin trong `modules/`), R29 vòng 0 không dùng module thương mại (0.3.39) |
| Test trình duyệt (Pest Browser + Playwright) cho Admin | Implemented (0.4.44): `tests/Browser`; cần cài Playwright để chạy (`npx playwright install`) |
| Concurrency test | Implemented: `tests/Concurrency/ReservationConcurrencyTest.php` (12 tiến trình, tồn 5 → đúng 5 thành công; nhiều SKU đảo thứ tự không deadlock), `CartConcurrencyTest.php` (8 tiến trình cùng thêm vào một giỏ → cộng dồn đủ, một dòng), `CheckoutConcurrencyTest.php` (8 khách/tồn 3 → 3 đơn, cùng SĐT → đúng một hồ sơ khách; voucher 2 lượt/6 khách → 2 đơn; một giỏ đặt 5 lần song song → 1 đơn), `PaymentCallbackConcurrencyTest.php` (6 IPN trùng cùng lúc → 1 lần ghi nhận), `ReturnConcurrencyTest.php` (4 yêu cầu trả toàn bộ cùng lúc → 1), `OutboxConcurrencyTest.php` (4 worker, 40 message/10 đơn → mỗi message gửi đúng một lần, đúng thứ tự trong từng đơn) |
| Observability | Partially: correlation id (header + `Context` + **ghi vào mọi dòng log** qua `App\Logging\ContextProcessor`); metric tối thiểu qua `Shared\Contracts\Metrics` → Pulse (counter nghiệp vụ/đối soát, gauge mỗi phút, thẻ "Thương mại"); `GET /health` tổng hợp (0.3.25); cảnh báo tự động `vani:alerts:check` (11 điều kiện, `alert_states`, kênh `mail` + `AlertChannel` cho plugin, ô Tổng quan — 0.3.30). Chưa có: tracing |

## Production readiness

**Chưa sẵn sàng mở bán.** Đã có catalog, giá, tồn kho, giỏ hàng, khuyến mãi, đặt hàng, vận đơn, đổi trả, huỷ một phần, storefront native, tài khoản khách, thông báo, nền tảng tích hợp có schema công bố, CMS và báo cáo. Còn cần kết quả sandbox cho các plugin được chọn, thử tải staging, diễn tập khôi phục từ bucket thực, pentest và xác nhận điều kiện pháp lý, hạ tầng. [Điều kiện go-live](../20-roadmap/roadmap.md#5-go-live-gate)

`vani:production:check` kiểm tra candidate trước khi chuyển traffic. Chế độ `--runtime` kiểm tra thêm scheduler, outbox và Horizon. `vani:backup:drill --fresh` khôi phục đúng bản vừa tạo để lưu bằng chứng diễn tập. Các kết quả cần được ghi nhận trên hạ tầng triển khai. [Runbook production](../18-operations/production.md#5-quy-trình-mỗi-lần-deploy)

## Ưu tiên trước production

| Mức | Phát hiện / công việc | Bằng chứng và hành động |
|---|---|---|
| **P0** | Không có P0 được xác nhận trong lần đối chiếu source này. | Đây không phải pentest hay xác nhận an toàn production; không suy rộng từ architecture test. |
| **P1** | Chưa có bằng chứng về load test staging, pentest/CSP, restore drill trên bucket/hạ tầng thật, pháp lý và hosting Việt Nam. | Go-live gates ở [roadmap §5](../20-roadmap/roadmap.md#5-go-live-gate); chỉ đánh dấu đạt sau khi lưu kết quả trên môi trường đích. |
| **P1** | Cổng và thông báo bên thứ ba chưa được xác nhận ngoài test doubles. VietQR chưa có query/refund qua cổng; hoàn tiền cần xử lý thủ công. Gateway từ chối khả dụng nếu thiếu tài khoản nhận tiền hoặc khoá ký. | `custom/plugin/VietQr/Infrastructure/VietQrGateway.php`, plugin `VnPay` và `ZaloZns`; chạy sandbox/OA thật cho plugin được chọn và thống nhất quy trình tiền thủ công. |
| **P2** | Bảy plugin thiếu README; API Admin chưa có implementation; một số endpoint ghi Integration API còn thiếu. | Hoàn thiện README theo quy ước plugin; chỉ xây Admin/Integration API khi có client và yêu cầu vận hành cụ thể. |
| **P2** | `schema.generated.md` chưa phản ánh migration Catalog 2026-11-30 thêm `collections.rules`. | Sinh lại bằng `vani:docs:schema` từ MySQL tạm đã migrate; không dùng database có dữ liệu cần giữ. |
| **P2 / giới hạn đã biết** | Bridge domain event → Integration outbox chạy sau commit trong transaction riêng; process có thể dừng giữa hai bước. Reconciliation bù các loại event hỗ trợ nhưng không tạo tính nguyên tử với transaction nghiệp vụ. | Theo dõi/chạy `vani:integration:reconcile-orders`; không đổi ranh giới transaction nếu chưa có quyết định/ADR mới. |
| **P2 / giới hạn đã biết** | Extension API còn `dev`; plugin không được sandbox; cache/queue mặc định là database, production cần cấu hình và kiểm thử Redis/Horizon nếu dùng; Redis counter flash sale chưa triển khai. | Không đưa code plugin không tin cậy vào cùng process. MySQL row lock là cơ chế correctness hiện tại; kiểm thử tải để quyết định nhu cầu tối ưu, không thêm Redis chỉ để thay thế invariant. |

Không có module nào được xếp **Needs Refactor** từ bằng chứng hiện có. Điều này không phủ nhận các backlog tính năng hoặc việc cần kiểm thử triển khai; không có bằng chứng đủ để khuyến nghị refactor module diện rộng.
