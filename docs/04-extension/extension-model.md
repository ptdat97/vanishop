# Extension Model

> Trạng thái: **Partially Implemented**. Đã có: `Hook` (filter/validate/slot), registry `hooks.php`, strict mode, public/internal, cô lập lỗi ở slot, listener gắn với plugin và chỉ chạy khi plugin active, **kiểm tra kiểu trả về của filter** (strict: exception; production: bỏ kết quả sai + log), **đo thời gian listener theo hook × plugin** (`HookManager::timings()`, log cảnh báo khi > 50 ms), contract test suite. Theme `vani-base` dùng các slot storefront đã khai báo. Chưa có: xuất metric `hook_duration_ms` ra hệ thống giám sát. Quyết định: [ADR-004](../19-adr/ADR-004-extension-points.md). Chữ ký chính xác cho người viết plugin: [05-plugin/contracts](../05-plugin/contracts/README.md).

Extension Points là **API quan trọng nhất của VaniShop**: VaniShop là một microkernel thương mại ([ADR-029](../19-adr/ADR-029-commerce-microkernel.md)), nghiệp vụ — kể cả mặc định COD, phí ship, VAT — được xây ngoài Core qua extension point ([commerce-kernel](../02-architecture/commerce-kernel.md)). Danh mục cụ thể: [extension-point-catalog](extension-point-catalog.md); extension point còn thiếu theo plugin dự kiến: [§7 của catalog](extension-point-catalog.md); thiết kế mở rộng theo đợt: [ADR-030](../19-adr/ADR-030-extension-surface-v2.md).

| Ai cung cấp extension point | Ở đâu | Ai dùng |
|---|---|---|
| Microkernel (vòng 0) | `Extension`: registry tag, hook bus, `onEvent`, registry Admin/route/settings/schedule | Core, plugin |
| Commerce Core (vòng 1) | `modules/<Ctx>/Contracts`, `Events`, `hooks.php` | Plugin hệ thống, plugin nghiệp vụ |
| Plugin (vòng 2–3) | `Plugin\<Name>\Contracts`, `Events`, `custom/{plugin,plugin-base}/<Name>/hooks.php` (`publishHooks()`, tham chiếu `vani.bundles`) | Plugin khác, khai báo `requires.plugins` |

## 0. Tài liệu nào giữ gì

| Câu hỏi | Tài liệu gốc |
|---|---|
| Có những cơ chế nào, chọn cái nào, chạy theo luật gì, khi nào được đổi | Tài liệu này |
| Có sẵn hợp đồng, event, hook, slot, helper đăng ký nào | [extension-point-catalog](extension-point-catalog.md) |
| Viết listener, cổng thanh toán, hãng vận chuyển ra sao (ví dụ, lỗi thường gặp, checklist) | [05-plugin/contracts](../05-plugin/contracts/README.md) |
| Manifest, vòng đời, CLI, quy tắc viết plugin, đề xuất sửa Core | [plugin-system](../05-plugin/plugin-system.md) |
| Đã đổi gì | [CHANGELOG-extension](CHANGELOG-extension.md) |
| Thủ tục khi sửa hợp đồng | [contract-changes](../../.ai/workflows/contract-changes.md) |

Nơi khác chỉ dẫn link, không chép lại bảng.

## 1. Bốn cơ chế

| Cơ chế | Bản chất | Dùng khi | Ví dụ |
|---|---|---|---|
| **Contract** (hợp đồng) | Interface + DTO trong `Contracts/`. Hai chiều: **extension contract** do plugin cài đặt, Core gọi; **service contract** do Core cài đặt, plugin gọi | Thay hoặc thêm một cách làm; đọc hay ghi dữ liệu của module khác | `PaymentGateway`, `TaxCalculator` (plugin cài); `OrderReader`, `Carts` (plugin gọi) |
| **Domain Event** | DTO bất biến trong `Events/`, báo việc **đã xảy ra**, phát sau commit (trừ `InTransactionEvent`) | Phản ứng phụ, không đổi kết quả của luồng đang chạy | `OrderPlaced` → cộng điểm, gửi tin |
| **Hook** | Điểm có tên trong luồng, khai ở `hooks.php`: `filter`, `validate`, `slot` | Sửa dữ liệu, chặn thao tác hoặc thêm giao diện **trong lúc** luồng chạy | `vani.checkout.before_validate`, `vani.storefront.pdp.after_price` |
| **Registry** (đăng ký) | Khai báo lúc boot qua helper của `PluginServiceProvider` | Thêm thứ để Core hiển thị hoặc nạp: menu, trang, quyền, cấu hình, route, lịch | `adminMenu()`, `settings()` |

Plugin đăng ký cả bốn qua `PluginServiceProvider`, nhờ đó phần mở rộng gắn với plugin id và tắt theo plugin.

### Chọn cơ chế

```mermaid
flowchart TD
    A{Plugin muốn gì?} --> B[Cung cấp một cách làm khác<br/>cho một capability]
    A --> C[Biết khi có việc xảy ra]
    A --> D[Sửa dữ liệu/hành vi<br/>trong lúc flow chạy]
    A --> E[Thêm màn hình, menu,<br/>cấu hình, route]
    B --> B1[Contract]
    C --> C1[Domain Event]
    D --> D1{Có đổi invariant?}
    D1 -- không --> D2[Hook]
    D1 -- có --> X[Không cho phép.<br/>Đề xuất contract/invariant mới vào Core]
    E --> E1[Registry]
```

| Muốn | Dùng | Plugin viết | Chạy trong transaction | Khi phần của plugin lỗi |
|---|---|---|---|---|
| Cung cấp cách làm khác (cổng, hãng, rule, kênh) | Extension contract | `contribute(X::TAG, Impl::class)` | Theo từng contract | Theo từng contract ([catalog §1](extension-point-catalog.md#1-contract-capability-thay-thế-được)) |
| Đọc dữ liệu hay ra lệnh cho Core | Service contract | Inject interface | Theo nơi gọi | Ném lỗi cho nơi gọi |
| Phản ứng sau khi việc đã xảy ra | Domain event | `onEvent(OrderPlaced::class, …)` | Không | Ghi log, luồng gốc không hỏng |
| Ghi dữ liệu của mình **cùng** thao tác của Core | `InTransactionEvent` | `onEvent(OrderPlacing::class, …)` | Có | Thao tác rollback |
| Sửa dữ liệu trong luồng | Hook `filter` | `onFilter(…)` | Khi khai `transaction: true` | Luồng thất bại; `on_error: skip` thì bỏ kết quả |
| Chặn một thao tác kèm lý do | Hook `validate` | `onValidate(…)` | Khi khai `transaction: true` | Luồng thất bại |
| Thêm nội dung vào trang có sẵn | Hook `slot` | `onSlot(…)` | Không | Bỏ phần tử đó, trang vẫn hiện |
| Thêm cột, bộ lọc, nút, phần form vào màn hình Admin của Core | Registry | `adminColumn()`, `adminFilter()`, `adminAction()`, `adminFormSection()`… | `save` của `adminFormSection`: có | Xem [catalog §5](extension-point-catalog.md#5-registry-qua-pluginserviceprovider) |
| Thêm trang, menu, quyền, cấu hình, route, lịch | Registry | `adminPages()`, `adminMenu()`, `settings()`, `storefrontRoutes()`, `schedule()`… | Không | Lỗi lúc boot: plugin `failed`, Core chạy tiếp |
| Thêm dữ liệu vào sản phẩm, giỏ, đơn trên storefront (cả theme lẫn API) | Extension contract | `StorefrontEnricher` | Không | Theo contract |

**Module Core** dùng cùng bốn cơ chế nhưng đăng ký trong `<M>ServiceProvider`: implementation mặc định bằng `Extensions::tag()`, event bằng `Event::listen()`, hook bằng `Hook::on…()`, menu bằng `AdminNavigation`, cột và thao tác trên màn hình module khác bằng `AdminScreen::module…()`. Phần của Core luôn bật. Plugin không dùng các lối này.

Không cơ chế nào ở trên đủ để làm đúng nghiệp vụ → **đề xuất sửa Core** (extension point tổng quát) trước khi viết plugin, theo [plugin-system §10a](../05-plugin/plugin-system.md#10a-thiếu-điểm-mở-rộng--đề-xuất-sửa-core). Không vòng qua trong plugin.

## 2. Khi nào KHÔNG được mở rộng

Các điểm sau **không có** extension point, và sẽ không bao giờ có:

- Bảng chuyển trạng thái đơn, thanh toán, fulfillment. Plugin chỉ **yêu cầu** chuyển qua `OrderTransitions`.
- Công thức ATS và logic khoá reservation. Plugin chỉ điều chỉnh qua `InventoryStrategy`, và kết quả luôn ≤ công thức gốc. Ngoại lệ duy nhất có kiểm soát: hạn mức đặt trước `BackorderPolicy` ([ADR-047](../19-adr/ADR-047-backorder-incoming-stock.md)) — Core tự áp ở kho bù tồn, plugin chỉ trả con số hạn mức.
- Kiểu `Money`, làm tròn cuối cùng của tổng đơn.
- Kiểm tra quyền, xác thực, chữ ký webhook.
- Nội dung snapshot đơn sau khi tạo.
- Ghi ledger (movement, audit, order events) theo kiểu append-only.

## 3. Public và Internal

| Loại | Nhận diện | Ai dùng | Cam kết |
|---|---|---|---|
| **API cho plugin** | Class có `#[PluginApi]` trong `Contracts`/`Events`; hook có `visibility: public`; helper của `PluginServiceProvider`; `Modules\*\Testing`, `Shared\Domain` | Plugin, module Core | Theo §5. `#[PluginApi(PluginApi::EXPERIMENTAL)]` và hook `stability: experimental` có thể đổi ở bản minor |
| **API giữa module** | Phần còn lại của `Contracts`/`Events` (không có `#[PluginApi]`) | Chỉ module Core, theo thứ tự `config/modules.php` | Đổi được; khoá bằng `public-api.snapshot` |
| **Internal** | `Domain`, `Application`, `Persistence`, `Http`, hook `visibility: internal` | Chỉ module sở hữu | Đổi bất kỳ lúc nào |

Nằm trong `Contracts/` hay `Events/` **chưa đủ** để plugin được dùng: phải có `#[PluginApi]`. Arch test chặn plugin dùng ngoài phạm vi này (R5).

## 4. Hook

### 4.1 Quy ước tên

```
vani.<context>.<subject?>.<moment>
moment ∈ before_<verb> | after_<verb> | <noun> (filter dữ liệu) | vị trí trên trang (slot)
```

Mỗi hook khai báo đúng tên (không có khai báo theo mẫu — bỏ 0.5.150, [ADR-031 sửa đổi](../19-adr/ADR-031-short-hook-syntax-auto-points.md)). Các khoá khai báo: §4.3. Không có loại `action`: việc "đã xảy ra" là Laravel Event, plugin nghe bằng `onEvent()`; event cần chạy trong transaction mang `InTransactionEvent` ([ADR-055](../19-adr/ADR-055-laravel-first-simplification.md)).

| Loại | Core phát | Listener nhận → trả | Core nhận |
|---|---|---|---|
| `filter` | `Hook::filter($name, $value, ...$args)` | `($value, ...$args)` → giá trị **cùng kiểu** | Giá trị sau mọi listener |
| `validate` | `Hook::collect($name, ...$args)` | `(...$args)` → danh sách lỗi của mình (rỗng = hợp lệ); thường là chuỗi, hook cần dạng khác ghi rõ ở catalog | Lỗi gộp của mọi listener |
| `slot` | `Hook::slot($name, ...$args)` | `(...$args)` → **một** phần tử: mảng có cấu trúc (Admin) hoặc `SlotView`/`Htmlable` (storefront, [ADR-025](../19-adr/ADR-025-native-storefront-ssr-slots.md)) | Danh sách phần tử theo priority |

Listener `validate` và `slot` không nhận danh sách tích luỹ nên không xoá được phần của plugin khác.

### 4.2 API

```php
use Modules\Extension\Facades\Hook;

// Core phát
$query   = Hook::filter('vani.catalog.listing.query', $query, $context);
$issues  = Hook::collect('vani.checkout.before_validate', $checkout);   // gộp lỗi từ mọi listener
$tasks   = Hook::slot('vani.admin.dashboard.tasks');                  // listener lỗi bị bỏ qua, có log
event(new OrderPlacing($placed));                                  // "đã xảy ra": Laravel Event, không phải hook

// Plugin đăng ký trong boot() qua helper của PluginServiceProvider (gắn plugin id → chỉ chạy khi plugin active)
$this->onFilter('vani.integration.order_payload',
    fn (array $payload, OrderData $order): array => $payload + ['gift_wrap' => true],
    priority: 110);   // > 100 (mặc định) → chạy sau listener mặc định
// Tương tự: onValidate() (trả list lỗi), onSlot() (trả một phần tử UI); event: onEvent(OrderPlacing::class, …)
```

Core phát filter tại kết quả service bằng facade `Hook` ([ADR-036](../19-adr/ADR-036-service-result-hooks.md)), vẫn đi qua HookManager:

```php
$context = Hook::filter('vani.service.checkout.totals', $context);
```

Plugin **chỉ** đăng ký bằng `$this->on…()` ở trên; priority mặc định `HookManager::DEFAULT_PRIORITY` = **100**. Không có hàm toàn cục cho hook; bốn hàm `vani_route()`, `vani_phone()`, `vani_number()`, `vani_date()` chỉ dành cho view Blade ([ADR-037](../19-adr/ADR-037-vani-helpers.md)).

**Dò luồng hook** (0.3.54): `VANI_HOOKS_TRACE=true` (mặc định theo `APP_DEBUG`) ghi log debug mỗi lần gọi hook — `Hook <loại>: <tên>` kèm danh sách plugin đang nghe (`core` = Core). Nhiều dòng; tắt khi không cần. Production (`APP_DEBUG=false`) mặc định tắt.

### 4.2a Không có điểm mở rộng tự động

Từ 0.5.150 không còn hook tự động trên mọi trang Admin, view theme hay phản hồi Storefront API ([ADR-031 sửa đổi](../19-adr/ADR-031-short-hook-syntax-auto-points.md)). Màn hình Admin mở rộng qua registry `AdminScreen` (`adminFormSection`, `adminColumn`…); storefront qua slot (hiển thị) và `StorefrontEnricher` (dữ liệu sản phẩm/giỏ/đơn, cả theme lẫn API).

```blade
<x-vani::hook-slot name="vani.storefront.pdp.after_price" :product="$product" />
```

### 4.3 Khai báo (registry hook)

```php
// modules/Checkout/hooks.php
return [
    'vani.checkout.before_validate' => [
        'type' => 'validate', 'visibility' => 'public', 'since' => '0.1',
        'transaction' => true,   // chạy trong transaction đặt hàng
        'args' => ['request' => CheckoutRequest::class],
    ],
    'vani.checkout.payment_methods' => [
        'type' => 'filter', 'visibility' => 'public', 'since' => '0.1',
        'transaction' => true,
        'args' => ['methods' => 'list<array{code: string, label: string}>', 'totals' => Totals::class],
    ],
];
```

| Khoá | Mặc định | Ý nghĩa |
|---|---|---|
| `type` | bắt buộc | `filter`, `validate`, `slot` |
| `visibility` | `public` | `internal`: plugin nghe thì lỗi lúc boot |
| `since` | `0.1` | Bản Core có hook |
| `args`, `description` | rỗng | Tham số và mục đích, hiện ở `vani:plugin:hooks` |
| `stability` | `stable` | `experimental`: đổi được ở bản minor |
| `on_error` | `fail` | `skip`: bỏ kết quả của listener lỗi (chỉ có tác dụng với `filter`) |
| `transaction` | `false` | `true`: có thể chạy trong transaction DB |
| `deprecated` | — | Thông điệp; plugin nghe thì ghi log `vani.deprecation` |

| Sai | Strict (local/test) | Production |
|---|---|---|
| Phát hoặc nghe hook chưa khai báo | `HookNotDeclared` | Cho chạy |
| Plugin nghe hook `internal` | `HookNotPublic`, plugin `failed` khi boot | Như strict |
| Filter trả sai kiểu | `HookReturnTypeMismatch` | Ghi log, **bỏ kết quả** của listener đó |
| Chạy trong transaction mà chưa khai `transaction: true` | `HookTransactionUndeclared` | Cho chạy |

- Plugin công bố hook của mình cho plugin khác bằng `publishHooks()`, cùng định dạng ([plugin-system §9b](../05-plugin/plugin-system.md)).
- `php artisan vani:plugin:hooks` liệt kê hook công khai, cột Transaction và plugin nào đang nghe.
- `php artisan vani:flows [checkout.place_order]` (0.5.65, học từ step list của Lunar 2.x): các bước của luồng theo thứ tự chạy thật — bước Core, calculator/validator (Core hay plugin nào, priority), hook kèm listener, domain event sau commit kèm plugin nghe bằng `onEvent()` (0.5.146), bước nào trong transaction. Module mô tả luồng qua `Extension\Contracts\Flows`; thứ tự hook được test đối chiếu với lần chạy thật. Hiện có `checkout.quote`, `checkout.place_order` và ba chốt vận hành ADR-046 (0.5.147): `ordering.confirm` (xác nhận đơn), `fulfillment.push` (đẩy vận đơn lên hãng, kèm hãng tự đặt được), `returns.approve` (duyệt đổi/trả); mỗi luồng có test đối chiếu với lần chạy thật (`Modules\Extension\Tests\Feature\FlowTestHelpers`).

### 4.4 Quy tắc chạy hook

| Quy tắc | Lý do |
|---|---|
| Hook chạy **trong transaction** (khai `transaction: true`, ví dụ `vani.order.before_create`) và listener của event `InTransactionEvent` (`OrderPlacing`) chỉ được ghi DB của plugin, không I/O mạng, thời gian < 50 ms. Gọi HTTP qua HTTP client của Laravel trong transaction chưa commit bị `ExternalCalls` chặn (dev/test ném `ExternalCallInTransaction`, production ghi cảnh báo) — việc cần gọi mạng đẩy sang domain event (`onEvent()`, sau commit) hoặc queue | Không kéo dài lock, không làm hỏng checkout; rollback không thu hồi được việc đã làm ở phía ngoài |
| Exception trong hook `validate`, hoặc `filter` không khai `on_error: skip` → **luồng thất bại** (rollback nếu đang trong transaction) | Rõ ràng hơn là bỏ qua lỗi âm thầm |
| Exception trong `filter` khai `on_error: skip` → bỏ kết quả của listener đó, ghi log | Điểm đọc/hiển thị không được hỏng vì một plugin |
| Exception trong **slot** → bỏ phần tử đó, ghi log, trang vẫn hiển thị | Plugin lỗi không được làm sập trang |
| Plugin lỗi liên tục ở slot hoặc filter `skip` → `PluginBreaker` tạm bỏ qua plugin đó ở các điểm này ([plugin-system §8](../05-plugin/plugin-system.md)) | Không để một plugin làm chậm mọi trang |
| Chỉ thêm hoặc sửa **khoá của mình** (khoá theo plugin id, vd. `meta['vani.einvoice']`), không thay cả payload | Không phá dữ liệu của plugin khác |
| Thứ tự chạy theo `priority` (nhỏ chạy trước), cùng priority thì theo thứ tự nạp plugin | Có thể dự đoán |
| Mỗi lần gọi hook được đo thời gian theo hook × plugin; quá 50 ms thì log cảnh báo kèm plugin id (**Implemented**; xuất metric `hook_duration_ms{hook,plugin}`: chưa) | Phát hiện plugin chậm |
| Priority mặc định **100** cho mọi loại hook và mọi cách đăng ký (`HookManager::DEFAULT_PRIORITY`, 0.3.54; trước đó 10) | Cần chạy trước listener mặc định: < 100; chạy sau: > 100. Ghi tường minh khi thứ tự quan trọng |

## 5. Compatibility policy

"Public" ở đây là public **cho plugin nội bộ**: hiện không có plugin bên thứ ba và chưa làm plugin SDK ([ADR-033 mục 5](../19-adr/ADR-033-out-of-scope.md)). Policy dưới đây giữ để plugin nội bộ không vỡ khi Core đổi.

Extension point public được đánh version theo **SemVer của API cho plugin** — `vanishop.extension_api`, tách khỏi version Core từ 0.5.1 ([ADR-048](../19-adr/ADR-048-extension-api-version.md)). Chỉ class có `#[PluginApi]` (cùng hook, `PluginServiceProvider`, helper) tính là API cho plugin; phần còn lại của `Contracts`/`Events` là API giữa module:

| Thay đổi | Cho phép ở |
|---|---|
| Thêm contract/event/hook mới; thêm field **tuỳ chọn** vào DTO | Minor (1.x) |
| Thêm method vào **service contract** (Core implement, plugin chỉ gọi: `OrderReader`, `Carts`…) | Minor |
| Mở rộng **extension contract** (plugin implement: `PaymentGateway`, `NotificationChannel`…) bằng field tuỳ chọn trên DTO/capabilities, hoặc interface bổ sung tuỳ chọn mà Core kiểm tra bằng `instanceof` | Minor |
| Đổi tên, xoá, đổi kiểu tham số, **thêm method vào extension contract**, đổi ngữ nghĩa — phần `stable` | **Major**, sau khi đã `@deprecated` ít nhất 1 minor |
| Mọi thay đổi của phần `experimental` (`#[PluginApi(PluginApi::EXPERIMENTAL)]`, hook `stability: experimental`); `experimental` → `stable` | Minor |
| Sửa internal | Bất kỳ lúc nào |

- Module sở hữu extension contract khai báo mức bắt buộc bằng `Extensions::requires()` (`Requirement::AtLeastOne`/`ExactlyOne`): Core từ chối tắt implementation cuối cùng (**Implemented**, [commerce-kernel §5](../02-architecture/commerce-kernel.md)).
- Plugin khai báo `requires.extension_api: "^1.0"`. Loader từ chối bật plugin không tương thích (`incompatible_extension_api`) ([plugin-system](../05-plugin/plugin-system.md)). **Implemented** 0.5.1.
- Deprecation: class `#[PluginApi(deprecated: '…')]`, hằng/method `#[\Deprecated]` (PHP), hook khoá `deprecated` trong `hooks.php`. Plugin nghe hook deprecated → log `vani.deprecation`; `vani:plugin:doctor` cảnh báo `deprecated_usage` (quét tĩnh, kèm file:dòng). **Implemented** 0.5.2.
- Thực tế 0.4.x: một số thay đổi phá vỡ đã ra ở bản vá (0.4.21–0.4.27). Từ 0.5.1, mức tăng do `PluginApiSnapshotTest` kiểm tự động trên `extension_api`.
- **Giai đoạn dev — nâng cấp Core trước, plugin cập nhật sau (Owner 2026-11-18, nhấn mạnh 2026-11-20, [architecture-rules R38](../01-principles/architecture-rules.md), [ADR-048 — sửa đổi](../19-adr/ADR-048-extension-api-version.md)):**

  > **Khi phát triển, ưu tiên nâng cấp Core. Không cần giữ tương thích ngược với plugin hiện có. Plugin cập nhật sau.**

  Bảng trên chỉ áp khi `vanishop.contract_stage = stable`; hiện là `dev` ([ADR-055](../19-adr/ADR-055-laravel-first-simplification.md)):
  - Thay đổi phá vỡ phần `stable` (đổi constructor DTO, đổi/xoá method, tách interface, đổi kiểu) không cần tăng version: ghi vào mục "Chưa phát hành" của CHANGELOG-extension (mục phá vỡ + mục **"Plugin cần cập nhật"**) và cập nhật snapshot. Không `@deprecated` trước, không giữ API cũ song song, không adapter cho plugin cũ.
  - Commit Core giữ xanh bộ test Core; plugin tuỳ chọn cập nhật sau ở repo `vanishop-plugins`, kèm `CORE_REF` mới (`custom/plugin/pest` được phép đỏ trong lúc chờ). Plugin hệ thống mà test Core phụ thuộc (`vani.cod`, `vani.bank-transfer`, `vani.shipping-flat-rate`) phải còn chạy được.
  - Khi cập nhật plugin: xoá mục tương ứng khỏi "Plugin cần cập nhật"; version plugin chỉ tăng khi phát hành.
  - Ví dụ: Payment abstraction 0.5.60–0.5.62 (Core trước) → plugin cổng thanh toán cập nhật ở commit sau.
- [`CHANGELOG-extension.md`](CHANGELOG-extension.md) ghi mọi thay đổi extension point. **Implemented** (0.2.0).
- **Version theo giai đoạn** ([ADR-055](../19-adr/ADR-055-laravel-first-simplification.md), thay "version theo đợt việc" 2026-11-20): ở `dev`, `vanishop.version`, `extension_api` và version plugin giữ nguyên; CHANGELOG-extension ghi vào mục "Chưa phát hành". Khi phát hành (`stable`): tăng version Core và `extension_api` đúng mức, gom mục "Chưa phát hành", plugin đổi code (trừ `Tests/`, `*.md`) tăng `version` trong `vanishop.json` — `tests/Architecture/PluginVersionTest.php` so dấu vân tay code với `Tests/version.snapshot` của plugin (chỉ chạy ở `stable`).
- `tests/Architecture/PluginApiSnapshotTest.php` chụp API cho plugin vào `plugin-api.snapshot` (header `Extension API x.y.z`): bề mặt đổi mà chưa cập nhật snapshot thì CI đỏ; ở `stable` còn bắt tăng `extension_api` đúng mức (xoá/đổi phần stable → major) + ghi "Extension API x.y.z" trong changelog. `PublicApiSnapshotTest` vẫn chụp toàn bộ `Contracts`, `Events`, `PluginServiceProvider` vào `public-api.snapshot` theo version Core. Không dùng abstract base cho contract — mở rộng extension contract theo hai cách ở bảng trên.

## 6. Kiểm thử

- **Contract test suite** do Core cung cấp: mỗi contract có một bộ test trừu tượng (ví dụ `Modules\Payment\Testing\PaymentGatewayContract`) mà plugin implement phải chạy và pass ([testing §6](../17-testing/testing.md)).
- Test hook: plugin giả lập trong `modules/Extension/Tests/Fixtures` (`FixturePlugins`) đăng ký hook và kiểm tra Core gọi đúng thời điểm, đúng kiểu.
- Arch test: plugin không dùng namespace internal của Core.
- Mỗi extension point public có implementation tham chiếu + contract test (rule R26).
