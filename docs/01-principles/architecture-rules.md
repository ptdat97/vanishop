# Architecture Rules

> Trạng thái: **Partially Implemented**. Các rule được kiểm tra tự động (architecture test/CI) sẽ ghi rõ; phần còn lại kiểm tra khi review PR.

Đây là **luật bắt buộc**. PR vi phạm rule chỉ được merge khi có ADR cho phép ngoại lệ.

**Tính đúng của tiền, hàng và lịch sử giao dịch đứng trên sự tiện lợi và tốc độ phát triển.** Thay đổi đụng tới chúng phải nêu mã bất biến bị ảnh hưởng trong [danh mục bất biến](../07-database/database.md#2-danh-mục-bất-biến) (nơi duy nhất liệt kê), và khi review trả lời được: hai người làm cùng lúc, gửi lại, hoặc tiến trình dừng giữa chừng thì có mất tiền, mất hàng hay ghi trùng không?

## A. Core và Plugin

| # | Rule | Kiểm tra |
|---|---|---|
| R1 | **Không sửa Core để phục vụ một business capability duy nhất.** Nếu plugin cần, bổ sung **extension point tổng quát** vào Core ([04-extension](../04-extension/extension-model.md)). Khi tạo plugin mới mà thiếu điểm mở rộng: **đề xuất sửa Core trước** theo [plugin-system §10a](../05-plugin/plugin-system.md#10a-thiếu-điểm-mở-rộng--đề-xuất-sửa-core), không vòng qua trong plugin. | Review |
| R2 | Capability có thể thay đổi độc lập mà **không đổi Commerce invariant** thì làm thành **Plugin** ([commerce-kernel](../02-architecture/commerce-kernel.md)). | Review |
| R3 | Core chỉ chứa commerce primitives, business invariants và extension points. | Review |
| R4 | Phụ thuộc chỉ đi một chiều **Plugin → Core Contracts → Core**. Core **không bao giờ** import `Plugin\`. | Arch test: `arch()->expect('Modules')->not->toUse('Plugin')` |
| R5 | Plugin chỉ dùng **API cho plugin** của Core: class có `#[PluginApi]` ([ADR-048](../19-adr/ADR-048-extension-api-version.md); phần còn lại của `Contracts`/`Events` là API giữa module), `Testing`, `Shared\Domain`, `PluginServiceProvider`, hook trong registry và class hỗ trợ đã chốt trong `public-api.snapshot` (`Shared\Support\{StoreLocale, StoreClock, MoneyFormatter, LocalizedUrls}`, `Extension\Facades\Hook`); view Blade dùng thêm `vani_route()`, `vani_phone()`, `vani_number()`, `vani_date()` ([ADR-037](../19-adr/ADR-037-vani-helpers.md)). Không dùng class nào khác của module. | Arch test (danh sách cho phép) |
| R6 | Plugin không được phá invariant: trạng thái đơn chỉ đổi qua state machine; tồn chỉ đổi qua reservation/movement; tiền luôn là `Money`; thao tác luôn qua kiểm tra quyền của Core. | Contract test + review |
| R26 | Mỗi extension point **public** phải có ít nhất **một implementation tham chiếu** (mặc định của Core, plugin hệ thống hoặc plugin trong `vanishop-plugins`) và, với extension contract, **bộ contract test** trong `Modules\<Ctx>\Testing`. Extension point chưa ai dùng được coi là chưa kiểm chứng. Hook `filter`/`validate`/slot Admin phải có listener trong Core hoặc plugin; ngoại lệ là danh sách đóng của [ADR-055](../19-adr/ADR-055-laravel-first-simplification.md). Điểm mở rộng chỉ plugin ngoài dùng ghi ở `tests/Architecture/external-extension-points.php`; repo plugin kiểm mỗi mục có nơi dùng ([ADR-063](../19-adr/ADR-063-optional-plugins-separate.md)). | `ModuleBoundaryTest` (contract gắn TAG, hook), `StorefrontTest` (slot storefront) |
| R27 | **Plugin-first**: capability nghiệp vụ mới mặc định là plugin. Đưa vào Core chỉ khi thoả tiêu chí [commerce-kernel §2](../02-architecture/commerce-kernel.md) và có ADR. | Review + ADR |
| R28 | Core (`modules/`) không chứa **tích hợp nhà cung cấp** (HTTP tới cổng, hãng, SaaS) và không chứa **chính sách kinh doanh/đặc thù thị trường** (COD, chuyển khoản, phí ship, thuế suất quốc gia); những thứ đó là plugin hệ thống hoặc plugin nghiệp vụ ([ADR-029](../19-adr/ADR-029-commerce-microkernel.md)). Core không gắn mã implementation hay id của plugin: chọn theo capability/cấu hình. | Arch test `MicrokernelTest` + review |
| R29 | Vòng 0 (Shared, Identity, Extension) không phụ thuộc module thương mại nào; tên tài nguyên thương mại (vd. tài nguyên Admin) do module sở hữu khai báo vào registry của vòng 0; hàm toàn cục chỉ ở `modules/helpers.php`, chỉ cho view Blade (ADR-037, sửa đổi 0.5.245). | Arch test `ArchitectureTest` (R29: class và mọi file `.php` của vòng 0) |
| R35 | Plugin **không thay thế Core từ bên trong**: không `bind`/`singleton`/`scoped`/`instance`/`extend` một abstract thuộc `Modules\`; không kế thừa class Core ngoài `PluginServiceProvider` và class trong `Contracts`; không chèn middleware toàn cục hay theo nhóm (chạy cả trên route Core). Muốn thay một capability thì đăng ký implementation của Contract qua tag; route và middleware của plugin chỉ gắn vào route của plugin. | Arch test `MicrokernelTest` (R35) |
| R38 | **Giai đoạn dev: nâng cấp Core là ưu tiên số một — KHÔNG cần giữ tương thích ngược với plugin hiện có; plugin cập nhật sau** (Owner 2026-11-18, nhấn mạnh 2026-11-20, [ADR-048 — sửa đổi](../19-adr/ADR-048-extension-api-version.md), thủ tục version theo [ADR-055](../19-adr/ADR-055-laravel-first-simplification.md)). Khi Core cần, đổi API cho plugin theo cách **gọn và đúng nhất cho Core** — kể cả phần `stable`: thêm/đổi tham số constructor DTO, đổi/xoá method, tách interface, đổi kiểu (chuỗi → enum…). **Không né** bằng workaround (thêm method/lớp phụ chỉ để tránh đổi DTO, giữ API cũ song song, adapter cho plugin cũ, `@deprecated` trước). Thiết kế Core **không bị trói** bởi cách plugin hiện có đang dùng API. Mỗi lần đổi: ghi vào mục "Chưa phát hành" của CHANGELOG-extension (nêu rõ phá vỡ + mục **"Plugin cần cập nhật"**) và cập nhật snapshot; giai đoạn `dev` không tăng version (ADR-055). Commit Core giữ xanh bộ test Core (`modules/`, `tests/`, plugin hệ thống); plugin tuỳ chọn **cập nhật sau, bằng commit ở repo `vanishop-plugins`** kèm `CORE_REF` mới — `custom/plugin/pest` được phép đỏ trong lúc chờ. Ngoại lệ duy nhất: plugin mà bộ test Core phụ thuộc (plugin hệ thống bắt buộc: `vani.cod`, `vani.bank-transfer`, `vani.shipping-flat-rate`) phải còn nạp/chạy được — ưu tiên thiết kế để chúng không vỡ, không được thì sửa tối thiểu trong cùng commit. Khi phát hành: đặt `contract_stage = stable`, tăng version và áp lại quy tắc major của ADR-048 §5. | `vanishop.contract_stage = dev`; `PluginApiSnapshotTest`, `StorefrontApiSnapshotTest`, `PluginVersionTest` (bắt tăng version chỉ ở `stable`); CI của `vanishop-plugins`, gồm lượt hằng đêm với Core `main` |

## B. Module và DDD

| # | Rule | Kiểm tra |
|---|---|---|
| R7 | Module chỉ gọi module khác qua `Contracts/` hoặc lắng nghe `Events/`. Không dùng Model, Repository, bảng của module khác. | Arch test |
| R8 | `Domain/` không phụ thuộc framework/hạ tầng (Eloquent, Facade, HTTP, Queue). | Arch test: `expect('Modules\*\Domain')->not->toUse(['Illuminate\Database', 'Illuminate\Support\Facades', 'Illuminate\Http'])` |
| R9 | **Không đặt business logic trong Controller.** Controller chỉ làm ba việc: validate (Form Request), gọi Application service/Action, trả Resource/View. | Arch test `ModuleBoundaryTest` R9/D4 (0.5.7): controller Core và plugin không `::query()`, `DB::`, gọi truy vấn tĩnh trên model — truy vấn đọc ở `Application/AdminQueries` hoặc lớp đọc của plugin; type-hint model cho route binding được phép. Controller Core và plugin không ghi model, không mở transaction |
| R10 | **Không đặt business logic trong Theme/Storefront/Vue/Blade/CSS.** Giao diện chỉ hiển thị dữ liệu do Application/API trả về. | Review |
| R11 | Mỗi module sở hữu các bảng của mình, và chỉ module đó được ghi vào các bảng này. | Arch test `ModuleBoundaryTest` M5/R11 + [database](../07-database/database.md) |

## C. Dữ liệu và nhất quán

| # | Rule | Kiểm tra |
|---|---|---|
| R12 | **Không gọi ERP/dịch vụ ngoài đồng bộ trong transaction checkout.** Mọi tác vụ ra ngoài đi qua Outbox, sau commit. Ngoại lệ duy nhất: khởi tạo thanh toán (redirect/QR) chạy **sau** khi transaction đặt hàng đã commit. | Review + arch test (Checkout không dùng `Http` client) |
| R13 | Mọi tích hợp ngoài phải **idempotent** (Idempotency-Key, unique event id). | Contract test |
| R14 | **Giữ hàng (reservation) phải atomic**: khoá dòng tồn, kiểm tra ATS và ghi reservation trong một transaction. | Concurrency test |
| R15 | **Order phải giữ snapshot**: tên, SKU, giá, thuế, giảm giá, địa chỉ, thông tin khách, vận chuyển. Không join ngược catalog để hiển thị đơn. | Review + test |
| R16 | **Không dùng FLOAT/DOUBLE/DECIMAL cho tiền.** Tiền là số nguyên minor unit (`BIGINT`) + currency. | Arch test `MoneyLedgerTest` |
| R17 | Ledger (stock movement, loyalty, audit, order events, price history) là **append-only**: không UPDATE, không DELETE. Lưu trữ — chuyển nguyên vẹn (giữ id, nội dung) sang bảng `*_archive` theo lô, như `vani:audit:archive` (db-refactor G3, Owner 2026-11-26) — không tính là xoá. | Model chặn `updating`/`deleting` + arch test `MoneyLedgerTest` (lệnh hàng loạt) |
| R18 | Mỗi Job/Listener phải **idempotent** và chịu được chạy lại. | Review |
| R30 | **Trạng thái thương mại quan trọng** (tồn, hàng giữ, trạng thái/tiền của đơn, thanh toán, hoàn tiền, đổi trả, vận đơn) chỉ được đổi qua Application/Domain service của module sở hữu — không `UPDATE` trực tiếp từ controller, listener module khác, command hay plugin. Sửa dữ liệu vận hành cũng đi qua service (vd. `vani:inventory:verify --repair-reserved` ghi movement `reconcile`). | Arch test (controller/plugin không dùng `Persistence` của module khác) + review |
| R31 | **Mọi thao tác đổi trạng thái có đường truy vết**: ledger/event của module (`stock_movements`, `order_events`, `return_events`, `shipment_events`, `payment_transactions`) hoặc `audit_logs` (thao tác nhân viên/operator, `--force`). | Review + feature test kiểm tra bản ghi truy vết |
| R40 | **Tác vụ sau commit ảnh hưởng tiền, hàng hoặc điểm phải để lại bản ghi hoặc có lệnh quét thấy được phần bị mất** (`DB::afterCommit`, job `->afterCommit()`, listener của event phát sau commit): tiến trình dừng ngay sau commit thì tác vụ mất, không ai báo. Việc bắt buộc đi cùng thao tác thì làm trong transaction (`InTransactionEvent`). Chỗ mới phải được phân loại; chỗ chưa có cơ chế phải có mục backlog. | `AfterCommitRecoveryTest` (danh sách đóng `AFTER_COMMIT_POINTS`) |

## D. Kiến trúc hệ thống

| # | Rule | Kiểm tra |
|---|---|---|
| R19 | **Không biến Modular Monolith thành distributed monolith.** Không tách service chỉ vì "đẹp"; muốn tách phải có ADR kèm số liệu vận hành. Module trong cùng process không gọi nhau bằng HTTP. | ADR |
| R20 | API công khai (Storefront/Admin/Integration) có version; không thay đổi phá vỡ trong cùng version. | Contract test |
| R32 | **Schema event tích hợp là API công khai** ([docs/api/schemas](../api/schemas/README.md)): thêm trường tuỳ chọn → giữ v1; xoá/đổi kiểu/đổi nghĩa → v2 + `schema_version` mới, phát song song v1 trong thời gian chuyển đổi. Payload không lộ id tự tăng nội bộ. | `PayloadSchemaTest` (luồng thật khớp schema) |
| R21 | Không để secret/API key trong source code hay trong log. | CI secret scan (`scripts/ci/secret-scan.sh`) cho source; log do review |
| R22 | Mọi request, command, event, message tích hợp đều mang **correlation id**. | Test middleware + review |
| R23 | Mã VaniShop không được chứa mã BeikeShop ([clean-room](clean-room-license.md)). | CI grep + audit |

## E. Quy trình

| # | Rule |
|---|---|
| R24 | Tài liệu phản ánh implementation. Cập nhật [status.md](../00-overview/status.md) khi trạng thái thay đổi. |
| R25 | Không thêm dependency khi chưa được phê duyệt (theo AGENTS.md); dependency đã phê duyệt được ghi trong ADR. |
| R33 | **Mỗi lỗi concurrency/nhất quán đã gặp phải thành regression test** (concurrency test trên MySQL, hoặc đường đi trong bộ bất biến `tests/Feature/Invariants`). Lỗi chỉ lộ trên MySQL (CHECK, thứ tự JSON, id trùng trên SQLite) phải có test chạy được trên MySQL. |
| R36 | **SME trước, vận hành trước** ([vision §2.1](../00-overview/vision.md#21-định-hướng-giai-đoạn-bắt-đầu-từ-sme-mở-rộng-khi-doanh-nghiệp-lớn-lên)): tính năng mới có luồng mặc định cho cửa hàng nhỏ chạy được ngay, không bắt cấu hình trước; màn hình Admin thiết kế theo công việc (hàng đợi việc, thao tác tại chỗ và hàng loạt, nhãn tiếng Việt thay mã kỹ thuật); phần dành cho doanh nghiệp lớn đi sau cấu hình hoặc plugin và ẩn khi chưa bật; chỉ thêm điểm mở rộng khi có nhu cầu tăng trưởng rõ ràng. Kiểm tra khi review. |
| R37 | **Storefront API-first** ([ADR-044](../19-adr/ADR-044-storefront-api-first.md)): mọi tính năng storefront có endpoint `/api/storefront/v1` trước hoặc cùng lúc với trang Blade (ngoại lệ: sitemap, robots, JSON-LD, mã theo dõi, trang trả về của cổng thanh toán); hành vi nằm ở use-case của `Storefront\Application`, controller Web/API chỉ chuyển đổi đầu vào/đầu ra và dùng chung FormRequest; JS của theme chỉ gọi `/api/storefront/v1`. Dữ liệu màn hình (giá trị trang Blade nhận) cũng một nguồn: presenter/service dùng chung với API hoặc ghi rõ chỉ để trình bày (AF3, 0.5.168). Kiểm tra: arch test theo [ADR-044](../19-adr/ADR-044-storefront-api-first.md) + review. |
| R34 | **Phạm vi**: hạng mục ngoài mục tiêu dự án ([ADR-033](../19-adr/ADR-033-out-of-scope.md)) không có tài liệu, plugin, extension point, cột, nguồn đơn hay ví dụ; tên chúng chỉ xuất hiện trong ADR-033. Kiểm tra: `tests/Architecture/ScopeTest.php`. |
| R39 | **Bản nội bộ: không giữ fallback cho dữ liệu, cấu hình hay hành vi của phiên bản cũ** (Owner 2026-12-04). Đổi cách lưu hay cách hiển thị thì chuyển hẳn sang cách mới: không giữ nhánh đọc cột/file/URL/khoá cấu hình cũ, không hiển thị song song dữ liệu kiểu cũ, không giữ alias hay route cũ "cho bản cũ còn chạy". Dữ liệu cũ cần giữ thì chuyển bằng migration/lệnh một lần; không chuyển được thì bỏ và ghi rõ trong CHANGELOG. Ví dụ 0.5.144: bỏ hiển thị `brands.logo_path` và ảnh bìa CMS 1.0 `cover_path` thay vì giữ nhánh đọc file ngoài Thư viện ảnh. **Chỉ giữ fallback nghiệp vụ và hạ tầng lúc chạy**: cấu hình Admin chưa đặt → giá trị mặc định `.env`/config, xử lý ảnh lỗi → file tải lên, kênh thông báo lỗi → kênh kế tiếp, plugin lỗi → bỏ qua phần đóng góp (circuit breaker). Redis không có dự phòng ([ADR-056](../19-adr/ADR-056-redis-without-fallback.md)). Áp cùng R38 (API plugin). |
