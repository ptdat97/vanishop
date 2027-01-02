# Ranh giới và cách đặt code

Tóm tắt thao tác được của [architecture-rules](../../docs/01-principles/architecture-rules.md) + test thi hành. Định nghĩa đầy đủ và lý do: đọc tài liệu gốc.

## 1. Đặt code vào đâu

| Bạn đang viết | Đặt ở | Ghi chú |
|---|---|---|
| Quy tắc thuần (tính toán, state machine, value object) | `modules/<M>/Domain/` | Không dùng framework (R8). Value object dùng chung: `modules/Shared/Domain` (`Money`, `Phone`, `Weight`, `BusinessRuleViolation`) |
| Use case ghi (mở transaction, phát event) | `modules/<M>/Application/*Service.php` hoặc class use case riêng (vd. `BulkShipmentStatus`) | Không có `Application/Commands` — xem [conventions/backend](../conventions/backend.md) |
| Truy vấn cho màn Admin | `modules/<M>/Application/AdminQueries.php` | Controller không tự query (R9/D4) |
| API cho module/plugin khác | `modules/<M>/Contracts/` (interface, `Data/` DTO, exception) + `#[PluginApi]` nếu plugin được dùng | Public — đổi là đổi hợp đồng |
| Thông báo việc đã xảy ra | `modules/<M>/Events/` | Phát **sau commit** (TransactionBoundaryTest) |
| Điểm chèn logic có thứ tự / lọc giá trị | `modules/<M>/hooks.php` (registry) | Chọn cơ chế: [extension-model §1](../../docs/04-extension/extension-model.md#1-bốn-cơ-chế) |
| Model, migration | `modules/<M>/Persistence/{Models,Database}` | Chỉ module sở hữu bảng được query bảng đó (R11); liệt kê bảng trong `modules/<M>/README.md` (D5) |
| Controller, FormRequest, route | `modules/<M>/Http/{Controllers,Requests,routes}` | Route file theo bề mặt: `admin-workspace.php`, `admin-home.php`, `admin.php`, `storefront-api.php`, `storefront-web.php`, `webhooks.php`, `integration-api.php` |
| Trang Admin | `modules/<M>/resources/js/Pages/` | `Inertia::render('<Module>::<Trang>')` |
| Bản dịch | `modules/<M>/resources/lang/{vi,en}/{admin,labels,messages,texts}.php` | [ADR-049](../../docs/19-adr/ADR-049-keyed-translations.md) |
| Bộ contract test cho extension point | `modules/<M>/Testing/*Contract.php` | R26 |
| Tính năng nghiệp vụ tuỳ chọn | `custom/plugin/<Name>/` ([ADR-063](../../docs/19-adr/ADR-063-optional-plugins-separate.md)) | Xem skill `plugin-development` |
| Giao diện storefront | `custom/theme/vani-base` | View không query DB (StorefrontTest) |

Thứ tự module (ai được dùng Contracts của ai): `config/modules.php` — module chỉ dùng Contracts của module **đứng trước** (M1); Events thì từ mọi module.

## 2. Ai được phụ thuộc vào gì

```text
plugin ──► Modules\*\Contracts|Events|Testing có #[PluginApi], PluginServiceProvider, Shared\Domain
module A ─► Contracts/Events của module B (B đứng trước A trong config/modules.php)
vòng 0 (Shared, Identity, Extension) ─✗─► module thương mại
modules/, app/ ─✗─► Plugin\
Domain ─✗─► Illuminate\Database, Illuminate\Support\Facades, Illuminate\Http (R8)
```

## 3. Luật → test thi hành

| Luật | Nội dung ngắn | Test (`tests/Architecture/`) |
|---|---|---|
| R4 | Core không biết plugin; không gắn id/mã plugin trong Core | `ArchitectureTest`, `MicrokernelTest` |
| R5, R35 | Plugin chỉ dùng API `#[PluginApi]`; không thay binding/route/middleware Core | `ArchitectureTest`, `MicrokernelTest`, `PluginApiSnapshotTest` |
| R7, M1, C1 | Liên module chỉ qua Contracts/Events, theo thứ tự nạp | `ModuleBoundaryTest` |
| R8 | Domain không phụ thuộc framework/hạ tầng | `ArchitectureTest` |
| R9/D4 | Controller Core và plugin không query, không ghi model, không mở transaction | `ModuleBoundaryTest` |
| [bounded-contexts §4](../../docs/02-architecture/bounded-contexts.md#4-cấu-trúc-một-module-pragmatic-ddd) | Trong một module/plugin: Http → Application → Domain, Persistence → Domain; Contracts/Events không dùng lớp trong (ngoại lệ: `INNER_LAYER_EXCEPTIONS`, chỉ được ngắn lại) | `ModuleBoundaryTest` |
| R11, ADR-042 | Chỉ chủ bảng query bảng; plugin không chạm bảng tồn | `ModuleBoundaryTest`, `MicrokernelTest` |
| R12 | Checkout không gọi HTTP; gọi ngoài sau `ExternalCalls::guard()` | `ArchitectureTest`, `TransactionBoundaryTest` |
| R7 | Interface nội bộ ở `Contracts/` phải có nơi dùng ngoài module (nợ cũ: `CONTRACTS_WITHOUT_OUTSIDE_USER`, chỉ được ngắn lại) | `ModuleBoundaryTest` |
| R26 | Extension point có TAG có contract test + cài đặt thật ngoài test (ngoại lệ có lý do: `unimplemented` ở `external-extension-points.php`, chỉ được ngắn lại); hook có listener trong repo (ngoại lệ: `HOOKS_WITHOUT_LISTENER`, chỉ được ngắn lại) | `ModuleBoundaryTest` |
| Quy ước backend | File class có `strict_types`; class cụ thể `final` (trừ lớp cha); action Admin kiểm tra quyền (trực tiếp, FormRequest/trait, helper, service phân quyền cài đặt); job quá 80 giây ở queue `bulk` (cả plugin) | `ModuleConventionsTest` |
| Quy ước plugin | Plugin có README (§10.5); implement contract Core có bộ kit `Modules\*\Testing\<Interface>Contract` thì gọi `define()` trong Tests (§10.4); `strict_types`/`final`; action route Admin kiểm tra quyền | `PluginConventionsTest` |
| [consistency §1, §4](../../docs/02-architecture/consistency.md#4-concurrency) | Giao dịch khoá dòng ở module giữ hàng/tiền khai `attempts` (chạy lại khi deadlock); listener không mở transaction | `TransactionBoundaryTest` |
| R16, R17 | Không cột FLOAT/DOUBLE/DECIMAL (migration module/plugin), không `float` trong chữ ký hàm về tiền; không UPDATE/DELETE hàng loạt trên bảng sổ (trừ chuyển sang `*_archive`) | `MoneyLedgerTest` |
| [Danh mục bất biến](../../docs/07-database/database.md#2-danh-mục-bất-biến) | Mỗi mã `BB` có module sở hữu, tên CHECK và file test có thật | `InvariantCatalogTest` |
| R40 | Tác vụ sau commit đụng tiền, hàng, điểm để lại bản ghi hoặc có lệnh quét; chỗ mới phân loại vào `AFTER_COMMIT_POINTS` | `AfterCommitRecoveryTest` |
| R29 | Vòng 0 không tham chiếu module thương mại | `ArchitectureTest` |
| R37, AF1, L45 | Storefront API-first, dùng chung FormRequest/service với Blade | `StorefrontApiFirstTest` |
| AF3 | Mỗi khoá dữ liệu trang Blade GET (Core) lấy từ nguồn dùng chung với Storefront API (class controller API cũng dùng, hoặc màn hình ghép ghi ở api.md) hoặc khai `view-only: lý do` — `STOREFRONT_VIEW_DATA` | `StorefrontApiFirstTest` |
| R38, ADR-048, ADR-055 | Đổi hợp đồng → snapshot + CHANGELOG; tăng `extension_api`, version plugin chỉ ở `contract_stage = stable` | `PluginApiSnapshotTest`, `PublicApiSnapshotTest`, `PluginVersionTest`, `PluginDependencyTest` |
| API contract | Bề mặt Storefront API khoá bằng snapshot | `StorefrontApiSnapshotTest` |
| ADR-049 | Khoá dịch `ns::nhóm.khoá`, đủ vi/en, không khoá thừa, không JSON, không tiếng Việt cứng | `TranslationKeysTest` |
| ADR-028 | Một cửa hàng; `brand_id` chỉ ở Catalog/Ordering | `SingleStoreTest` |
| ADR-033 | Không đưa hạng mục ngoài phạm vi vào code/docs | `ScopeTest` |
| ADR-046 | Ba chốt có người (vd. đẩy vận đơn chỉ qua `pushToCarrier`) | `StaffedCheckpointsTest` |
| commerce-kernel §3.2 | Chỉ bật `vani.shipping-flat-rate` + `vani.cod` vẫn đặt và xử lý được đơn | `MinimalPluginsTest`, `MinimalPluginsStoreTest` (trình duyệt) |
| Admin UI | Component chung, `useAdminForm`, toast, không ghi cứng ngôn ngữ/tiền | `AdminUiTest` |
| Theme UI | View / JS public của plugin không dùng lớp móc Basecoat (`navigation-menu`, `dropdown-menu`, `accordion`…, `data-popover`); lớp `vani-*` plugin dùng phải do theme vani-base định nghĩa (gỡ / đổi tên lớp → ghi CHANGELOG-extension) | `ThemeUiConventionsTest` |
| ADR-037 | Hàm toàn cục chỉ ở `modules/helpers.php`, danh sách đóng (`vani_route`, `vani_phone`, `vani_number`, `vani_date`), chỉ view Blade gọi; class PHP dùng class/contract | `ArchitectureTest` |

Luật không có test (vẫn bắt buộc): R13–R15, R18, R30–R31 idempotent/giữ hàng/snapshot đơn/truy vết; R33 lỗi concurrency thành regression test; R36 SME trước. Đọc trong [architecture-rules](../../docs/01-principles/architecture-rules.md) và [consistency](../../docs/02-architecture/consistency.md).

## 4. Khi thiếu điểm mở rộng

Không vòng qua. Đề xuất sửa Core theo mẫu ở [plugin-system §10a](../../docs/05-plugin/plugin-system.md#10a-thiếu-điểm-mở-rộng--đề-xuất-sửa-core), chờ Owner duyệt, làm Core trước (commit riêng), plugin sau.
