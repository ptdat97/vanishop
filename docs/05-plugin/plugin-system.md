# Plugin System

> Trạng thái: **Partial** (slice 0). Vị trí trong mô hình microkernel (vòng 0 Extension nạp plugin vòng 2–3): [commerce-kernel](../02-architecture/commerce-kernel.md). Đã có: manifest, dependency resolver, lifecycle, loader, cache, safe mode, `PluginServiceProvider`, CLI chính và các plugin nội bộ ([plugin-catalog](plugin-catalog.md)). Không còn plugin mẫu HelloWorld; contract test fixture trong module không phải plugin production. Chi tiết từng phần ghi ngay trong các mục bên dưới. Quyết định: [ADR-003](../19-adr/ADR-003-plugin-architecture.md), [ADR-026](../19-adr/ADR-026-plugin-deploy-via-code.md) (chỉ triển khai qua mã nguồn), [ADR-027](../19-adr/ADR-027-plugin-data-no-core-columns.md) (dữ liệu plugin). **Viết plugin: đọc [contracts/](contracts/README.md)** (chữ ký chính xác, lỗi thường gặp, checklist).

> **Chỉ plugin nội bộ** (Owner, 2026-11-05 — [ADR-033 mục 5](../19-adr/ADR-033-out-of-scope.md)): hiện cấm phát triển plugin cho bên thứ ba, chưa làm plugin SDK. Mọi plugin do đội VaniShop viết, review, triển khai cùng mã nguồn.

## 1. Hướng phụ thuộc

```text
Plugin  ──►  Core Contracts / Events / Hooks / Registry  ──►  Core
Core    ──X  Plugin            (cấm — arch test, rule R4)
Plugin  ──►  Plugin khác        (chỉ qua Contracts/Events của plugin đó, khai báo trong requires)
```

## 2. Cấu trúc plugin

Thư mục quyết định loại plugin ([ADR-064](../19-adr/ADR-064-market-plugins-optional.md)): `custom/plugin-base/<Name>/` là plugin hệ thống, `vani:install` tự cài và bật; `custom/plugin/<Name>/` là plugin bổ sung, gồm cả plugin thị trường từng nước, cài theo `VANI_INSTALL_PLUGINS`. Ngoài điểm đó hai loại giống nhau, cùng namespace `Plugin\<Name>\`. `custom/plugin` là repo riêng `vanishop-plugins`: commit và chạy test ở đó, theo `README.md` của repo. Cấu trúc giống một module, nhưng có thể mỏng hơn tuỳ độ phức tạp:

```
custom/plugin/SamplePay/
├── vanishop.json                 # manifest
├── SamplePayServiceProvider.php     # extends Modules\Extension\PluginServiceProvider
├── Contracts/  Events/           # (tuỳ chọn) API công khai cho plugin khác
├── Domain/                       # quy tắc của plugin (thuần PHP)
├── Application/                  # use case của plugin
├── Infrastructure/               # client HTTP gọi dịch vụ ngoài, adapter
│   └── SamplePayGateway.php         # implements PaymentGateway
├── Http/
│   ├── Controllers/WebhookController.php
│   └── routes/{webhooks,admin-api}.php
├── Config/sample-pay.php
├── Database/{migrations,factories}/   # bảng plg_sample_pay_*
├── Database/Seeders/             # (0.3.53) dữ liệu ban đầu, tự chạy khi cài/nâng cấp — namespace Plugin\SamplePay\Database\Seeders
├── Resources/{views,lang,js/Pages}/
├── README.md                     # đặc tả + hướng dẫn cấu hình
├── SPEC.md                       # đặc tả chi tiết (plugin tuỳ chọn; plugin hệ thống: docs/05-plugin/specs/)
└── Tests/{Unit,Feature,Browser,Concurrency}/   # kèm version.snapshot; architecture.php khi cần (testing.md §1)
```

## 3. Manifest `vanishop.json`

```json
{
  "id": "vani.sample-pay",
  "name": { "vi": "Cổng thanh toán mẫu", "en": "Sample payment" },
  "version": "1.0.0",
  "kind": "payment_gateway",
  "provider": "Plugin\\SamplePay\\SamplePayServiceProvider",
  "requires": {
    "extension_api": "^1.0",
    "plugins": {}
  },
  "conflicts": [],
  "permissions": ["payments.write"],
  "author": "VaniShop Team",
  "data": {
    "owned": ["plg_sample_pay_transfers"],
    "references": { "plg_sample_pay_transfers.payment_public_id": "payments.public_id" },
    "retained": ["plg_sample_pay_transfers"]
  }
}
```

| Trường | Bắt buộc | Ý nghĩa |
|---|---|---|
| `id` | ✔ | `vendor.name`, duy nhất, không đổi |
| `version` | ✔ | SemVer |
| `provider` | ✔ | ServiceProvider |
| `requires.extension_api` | ✔ | Ràng buộc version **API cho plugin** (`vanishop.extension_api`, Composer semver — [ADR-048](../19-adr/ADR-048-extension-api-version.md)); không thoả → `incompatible_extension_api` |
| `requires.vanishop` | | Chỉ khi plugin cần một bản sửa lỗi cụ thể của Core (ghi lý do trong README); plugin trong repo không khai |
| `requires.plugins` | | `{ "vani.einvoice": "^1.0" }` |
| `requires.capabilities` | | `["vani.payment.gateways"]` (0.3.33): tag extension point cần **ít nhất một** implementation đang bật — của Core hoặc plugin bất kỳ. Thiếu → không bật được (`missing_capability`); plugin là nguồn cuối cùng → không tắt được; doctor `capability_missing`. Dùng khi cần "có cổng thanh toán nào đó" thay vì phụ thuộc đúng một plugin |
| `conflicts` | | Danh sách plugin id không được bật cùng lúc |
| `storefront` | (khi plugin có dữ liệu, route hoặc trường ở storefront) | `{"feature": "back_in_stock", "refreshes": ["products"]}`: tên tính năng trung tính mà client thấy thay cho plugin id ([§10b](#10b-storefront-api-first-cho-plugin-adr-044)) |
| `permissions` | | Quyền plugin cần; hiển thị khi cài |
| `data` | (bắt buộc khi có migration) | **0.3.24.** `owned`: bảng `plg_*` do migration của plugin tạo (`--purge` xoá). `references`: cột của plugin trỏ sang dữ liệu khác, `"plg_bang.cot": "bang.cot"`. `retained`: bảng phải lưu giữ (chứng từ/pháp lý), ⊆ `owned`. Doctor: `data_undeclared` (có migration, chưa khai `owned`), `data_owned_missing`, `data_reference_invalid` |
| `kind` | ✔ | Loại plugin, thuộc `PluginManifest::KINDS` (`payment_gateway`, `shipping_carrier`, `shipping_rate`, `tax`, `promotion`, `notification_channel`, `search`, `integration`, `marketing`, `analytics`, `customer_service`, `content`, `theme_extension`, `language`, `feature`). Loại gắn với extension point → doctor cảnh báo nếu không đóng góp |
| `description` | | (0.3.52) Mô tả ngắn cho Admin → Plugin; chuỗi hoặc `{ "vi": "…", "en": "…" }` |
| `author` | | Tác giả, hiện trong Admin → Plugin |
| `assets` | | (0.3.69) Thư mục tài nguyên tĩnh tương đối trong plugin (vd. `"public"`). Bật/nâng plugin và `php artisan vani:plugin:cache` (trong `optimize`, khi deploy) publish sang `public/plugins/<id>/` với tên file có hash nội dung (chỉ css/js/ảnh/font/json/map — không PHP); gỡ plugin thì xoá. URL: `$this->asset('css/a.css')` trong provider, `Extension\Contracts\PluginDirectory::asset()` ở nơi khác (0.5.244) |
| `icon` | | (0.3.52) Đường dẫn tương đối tới file `svg`/`png`/`webp`/`jpg` trong thư mục plugin, ≤ 256 KB. Có `..` → manifest không hợp lệ. Phục vụ qua Admin với CSP chặn script (SVG) |

## 4. Vòng đời

```mermaid
stateDiagram-v2
    [*] --> discovered: quét custom/{plugin,plugin-base}/*/vanishop.json
    discovered --> installed: vani:plugin:install
    installed --> enabled: vani:plugin:enable
    enabled --> disabled: vani:plugin:disable
    enabled --> draining: vani:plugin:disable --drain (còn việc dở dang)
    draining --> disabled: hết việc dở dang (vani:plugin:finish-draining, 5 phút)
    draining --> enabled: vani:plugin:enable (huỷ ngừng)
    disabled --> enabled
    disabled --> uninstalled: vani:plugin:uninstall [--purge]
    uninstalled --> [*]
    installed --> failed: migration/boot lỗi
    enabled --> failed: boot lỗi
    failed --> installed: sửa lỗi + vani:plugin:install --retry
```

| Trạng thái | ServiceProvider được `register()`? | Tham gia flow? |
|---|---|---|
| discovered | Không | Không |
| installed | Có (để route webhook/Admin cấu hình chạy được) | Không |
| enabled | Có | Có trên toàn cửa hàng |
| draining (0.3.23) | Có | Có cho giao dịch đang dở (IPN, webhook, tra cứu, hoàn tiền, hook, slot); **không** được chọn cho giao dịch mới (`Extensions::acceptsNewTransactions` = false: phương thức thanh toán ở checkout, phương thức giao, hãng cho vận đơn mới) |
| disabled | Có | Không |
| failed | **Không** | Không |

Lưu trữ trạng thái: `plugins(id, version, status, installed_at, last_error)`. Danh sách provider cần nạp (theo thứ tự phụ thuộc) được cache vào `bootstrap/cache/vanishop-plugins.php` (cấu hình `VANI_PLUGINS_CACHE`) mỗi khi trạng thái plugin thay đổi.

Plugin hiện được **bật/tắt ở phạm vi toàn cửa hàng**. Không có scope `brand`/`channel`, bảng `plugin_scopes` hay tham số `--scope` ([ADR-028](../19-adr/ADR-028-single-store-brand-as-catalog.md)).

Danh sách plugin đang bật được cache trong **cache store dùng chung** (`vani:plugins:state`, kèm phiên bản đổi mỗi khi install/enable/disable/failed), nên request/job không truy vấn bảng `plugins`. Production nhiều server phải dùng store dùng chung (`database`/`redis`), không dùng `file`/`array`. Trong một request/job, danh sách implementation của mỗi tag được ghi nhớ.

## 5. CLI

`list`, `install`, `enable`, `disable`, `uninstall`, `hooks`, `upgrade`, `doctor`, `seed` (0.3.53): **Implemented**. Kiểm tra extension point bắt buộc trong `disable`/`doctor`: **Implemented** ([commerce-kernel §5](../02-architecture/commerce-kernel.md)).

**Chặn tắt khi còn việc dở dang** (0.3.16): module sở hữu dữ liệu đăng ký `Extensions::guardDisable($tag, $check)`; `disable` từ chối khi implementation của plugin còn việc chưa xong, nêu lý do:

| Tag | Chặn khi | Vì sao |
|---|---|---|
| `vani.payment.gateways` | Cổng còn khoản thanh toán `pending`/`authorized` | IPN về cổng đã tắt trả 404 → tiền khách đã trả không được ghi nhận, khoản hết hạn và đơn bị huỷ |
| `vani.shipping.carriers` | Hãng còn vận đơn chưa `delivered`/`returned`/`cancelled` | Webhook trả 404 → không cập nhật giao hàng, thu COD, nhập lại hàng hoàn |

**Ngừng an toàn** (0.3.23): `--drain` chuyển plugin sang `draining`. Cổng/hãng của plugin không còn hiện cho giao dịch mới, nhưng giao dịch đang dở vẫn được xử lý; lệnh `vani:plugin:finish-draining` (5 phút) tắt hẳn khi `disableBlockers()` rỗng. Không có việc dở dang thì tắt ngay. Bật lại (`enable`) huỷ ngừng. Không ngừng được implementation bắt buộc cuối cùng: plugin draining không tính là implementation thay thế. Audit: `extension.plugin.draining` → `extension.plugin.drained`.

`--force` tắt ngay dù còn việc dở dang (khẩn cấp: plugin lỗi). Lệnh liệt kê việc dở dang và **hỏi xác nhận**; chạy không tương tác phải kèm `--yes`. Audit ghi `forced` + lý do; việc dở dang phải xử lý tay.

```bash
php artisan vani:plugin:list                      # id, version, trạng thái, tương thích
php artisan vani:plugin:install vani.lookbook       # kiểm tra deps → chạy migration → installed
php artisan vani:plugin:enable vani.lookbook
php artisan vani:plugin:disable vani.lookbook [--drain | --force [--yes]]   # còn thanh toán chờ / vận đơn đang giao: --drain ngừng an toàn, --force tắt ngay (xác nhận)
php artisan vani:plugin:finish-draining           # (lịch 5 phút) tắt plugin draining đã hết việc dở dang
php artisan vani:plugin:uninstall vani.lookbook [--purge [--drop-retained [--yes]]]   # --purge: rollback migration, xoá bảng owned (chặn khi còn tham chiếu/khoá ngoại/dữ liệu lưu giữ)
php artisan vani:plugin:hooks [vani.lookbook]       # hook đã khai báo & listener (Core/plugin); có id: kèm phần plugin đóng góp (implementation theo tag, phần mở rộng Admin, event nghe bằng onEvent — 0.5.148)
php artisan vani:plugin:seed vani.lookbook [--rerun]  # (0.3.53) chạy seeder chưa chạy (sau khi sửa seeder lỗi); --rerun chạy lại tất cả
php artisan vani:plugin:upgrade vani.lookbook       # chỉ tiến version: kiểm tra tương thích Core/deps → chạy migration chưa chạy, cả khi version không đổi; failed → installed khi thành công; audit; không còn gì để chạy → mã 0
php artisan vani:plugin:doctor [--json]           # nâng/hạ version chờ, migration chờ, plugin failed, thiếu manifest/provider, không tương thích, cache không dùng chung ở production; exit 1 khi có lỗi
```

## 5b. Admin → Plugin (0.3.52)

Đặc tả do Owner mô tả (2026-11-03), không tham khảo mã lõi VaniCommerce (clean-room).

| Màn hình | Hành vi | Quyền |
|---|---|---|
| Danh sách `/{admin}/plugins` | Icon (hoặc chữ cái đầu), tên + mô tả theo ngôn ngữ, id, tác giả, loại, phiên bản (báo bản mới khi manifest > bản đã cài, báo số migration chưa chạy khi cùng version), trạng thái, lỗi, sức khoẻ. Tìm theo tên/id/mô tả/tác giả, lọc theo loại và trạng thái. Link "Cấu hình" khi plugin có cấu hình | `extension.plugins.view`; chỉ có `settings.plugin.<id>` → menu Plugin vẫn hiện, danh sách chỉ gồm các plugin đó, không thao tác vòng đời |
| Chi tiết `/{admin}/plugins/{id}` | Thông tin manifest, thư mục, yêu cầu Core; seeder và thời điểm đã chạy (0.3.53); plugin cần (kèm trạng thái), capability cần, plugin phụ thuộc ngược, xung đột, lý do chưa cài được; quyền khai báo, hook đang nghe (khi đang bật), phần đóng góp ngoài hook (extension point theo tag → implementation, phần mở rộng màn hình Admin, domain event đang nghe — 0.5.148), bảng dữ liệu (đánh dấu lưu giữ), màn hình Admin của plugin; việc dở dang | `extension.plugins.view` hoặc `settings.plugin.<id>` của plugin đó |
| Thao tác (trên trang chi tiết) | Chỉ hiện nút hợp lệ theo trạng thái: `discovered` → Cài; `installed`/`disabled` → Bật, Gỡ; `enabled` → Tắt; `draining` → Bật lại, Tắt ngay; `failed` → Gỡ; có bản mới, hoặc cùng version mà còn migration chưa chạy → Nâng cấp. Tắt khi còn việc dở dang: "Ngừng an toàn" (drain) hoặc "Tắt ngay" (phải tick xác nhận, = `--force`). Gỡ mặc định giữ dữ liệu; "Xoá cả dữ liệu" (= `--purge`, tuỳ chọn xoá bảng lưu giữ = `--drop-retained`) phải gõ lại id. Lỗi của `PluginManager` (phụ thuộc, extension point bắt buộc, việc dở dang, dữ liệu còn tham chiếu) hiện nguyên văn | `extension.plugins.manage` |
| Thao tác hàng loạt (trên danh sách) | Chọn tối đa 50 plugin: Cài, Bật, Tắt, Gỡ (giữ dữ liệu), Nâng cấp. Cài/bật/nâng cấp xử lý plugin phụ thuộc trước, tắt/gỡ theo chiều ngược lại; plugin không hợp lệ cho thao tác (sai trạng thái, đã ở bản mới nhất và hết migration chờ) bị bỏ qua, lỗi báo riêng từng plugin, các plugin còn lại vẫn chạy. Nút "Chọn N plugin cần nâng cấp" chọn nhanh các plugin cần nâng cấp | `extension.plugins.manage` |
| Cấu hình `/{admin}/plugins/{id}/settings` | Form sinh từ `SettingDefinition` của namespace plugin; 404 khi plugin không khai báo cấu hình. Nơi duy nhất sửa cấu hình plugin: Admin → Cài đặt chỉ còn Cài đặt hệ thống | `settings.manage` hoặc `settings.plugin.<id>` |

Mọi thao tác đi qua `PluginManager` — cùng kiểm tra, cache nạp plugin và audit `extension.plugin.*` như CLI. Cài/nâng cấp chạy migration của plugin ngay trong request (cửa hàng một người bán, migration plugin nhỏ); migration lớn nên chạy bằng CLI. Không có: upload plugin `.zip`, chợ plugin, cập nhật từ xa (Owner bỏ qua, 2026-11-03).

## 6. Dependency resolution và tương thích

1. Đọc mọi manifest, kiểm tra `requires.extension_api` với `config('vanishop.extension_api')` và `requires.vanishop` (nếu khai) với `config('vanishop.version')`, dùng `composer/semver`.
2. Dựng đồ thị `requires.plugins`; **topological sort** để xác định thứ tự install/boot; phát hiện vòng thì báo lỗi, không cài.
3. Kiểm tra `conflicts` hai chiều, và trùng `storefront.feature` với plugin đã cài (`feature_conflict`).
4. `enable` plugin A khi dependency B chưa enable → từ chối (hoặc `--with-deps`).
5. `disable`/`uninstall` B khi còn plugin phụ thuộc đang enable → từ chối.
6. Nâng Core làm plugin không còn tương thích → khi dựng cache nạp plugin (`vani:plugin:cache`, chạy trong `php artisan optimize` lúc deploy, và sau mọi thao tác vòng đời) plugin chuyển `failed` với `last_error = incompatible_core: …`, plugin phụ thuộc nó chuyển `failed` với `dependency_unavailable: …`, audit `extension.plugin.failed`; không plugin nào trong số đó được nạp, Core vẫn chạy. Sửa: nâng plugin (`vani:plugin:upgrade`) rồi `enable`. **Implemented** 0.4.68 (trước đó chỉ `doctor` báo, plugin vẫn được nạp).
7. `disable`/`--drain` plugin cung cấp implementation **cuối cùng** của extension point bắt buộc (thanh toán, phí giao, thuế, carrier, kênh thông báo) → từ chối (**Implemented**). Plugin phụ thuộc đang `draining` vẫn tính là đang chạy.

### 6.1 Rà soát hợp đồng plugin (2026-11-16, Core 0.4.68)

> Kế hoạch xử lý các mục "Thiếu"/"chưa có code" dưới đây (ADR-048 version API mở rộng, tách API plugin khỏi API giữa module, mức ổn định, deprecation log, circuit breaker): [architecture-rules](../01-principles/architecture-rules.md).

| Hạng mục | Hiện trạng | Đánh giá |
|---|---|---|
| Tương thích version Core | `requires.vanishop` (semver) kiểm ở install/enable/upgrade; dựng cache loại plugin không tương thích (mục 6) | ✅ 0.5.1: thay bằng `requires.extension_api` ([ADR-048](../19-adr/ADR-048-extension-api-version.md)); `requires.vanishop` tuỳ chọn |
| Version hợp đồng tách khỏi version Core | ✅ 0.5.1 — `vanishop.extension_api` (1.0.0), `#[PluginApi]` + `plugin-api.snapshot`, mức `stable`/`experimental`, test tự xếp loại major/minor ([ADR-048](../19-adr/ADR-048-extension-api-version.md)) | Đủ |
| Deprecation policy | `@deprecated` + giữ ≥ 1 minor (đang có 2 chỗ: `AdminScreen`, `ReportPeriod`) | ✅ 0.5.2: `#[\Deprecated]`/`#[PluginApi(deprecated)]`/hook `deprecated`, log `vani.deprecation`, doctor `deprecated_usage`. Trước đó: log `vani.deprecation` khi plugin dùng điểm deprecated **chưa có code** |
| Migration khi nâng plugin | Chỉ tiến, chạy migration/seeder chưa chạy, expand/contract; lỗi → `failed` + `last_error` | Đủ. MySQL không rollback DDL → migration phải idempotent (mục 7) |
| Dependency resolution | semver, topo sort, vòng, `conflicts`, capability, chặn tắt nguồn cuối | Đủ |
| Rollback khi plugin lỗi | Lỗi `register()`/`boot()` → bỏ qua plugin, Core chạy; safe mode; `draining`; không hạ version | Không có hạ version tự động (cố ý: dữ liệu đã migrate). Rollback = deploy lại code cũ của plugin **cùng** version đã cài, hoặc `disable`. Circuit breaker theo plugin vẫn Designed (§8) |


### Editor rich text trong Admin

Form Catalog, CMS, Lookbook và khối văn bản Builder dùng chung `@admin/Components/RichTextField.vue`. Giá trị `v-model` là chuỗi HTML hoặc `null`. Server áp dụng `Modules\Shared\Contracts\RichText` để validate và sanitize trước khi lưu. Ảnh từ Thư viện ảnh có định danh `data-media-id` để ghi nhận nơi sử dụng.

Plugin đăng ký một implementation của `RichTextEditor` bằng `contribute(RichTextEditor::TAG, ...)`. `component()` trả khóa `PluginFolder/Component` tương ứng với `<thư mục plugin>/PluginFolder/Resources/js/AdminEditors/Component.vue`. Component nhận `modelValue`, `label`, `disabled`, `images` và phát `update:modelValue`. Inertia gửi khóa editor đã chọn. Vite chỉ tải chunk editor khi field cần dùng. Có nhiều editor đang bật thì dùng editor đăng ký đầu tiên; không có editor nào thì dùng textarea.

Trường số tiền (giá, phí, ngưỡng đơn…) khai `FieldDefinition::money()` hoặc kiểu `money` của `SettingDefinition`, không dùng `int`: giá trị là số nguyên minor unit (VND: đồng), không âm; Admin nhập bằng ô tiền có nhóm nghìn và ký hiệu tiền (`MoneyInput`). Giá bán cho khách khai `FieldDefinition::sellingPrice()` (trang Vue dùng `PriceInput`): nhân viên nhập theo cài đặt giá đã hoặc chưa gồm thuế, giá trị gửi lên luôn đã gồm thuế. Cột giá của ma trận biến thể (`VariantPriceFields`) dùng kiểu này.

Form cấu hình và khối Builder khai `FieldDefinition::richText()` cho nội dung có định dạng. Đặt `legacyMarkdown: true` cho trường Builder trước đây lưu Markdown để mở lại đúng định dạng. Với cấu hình plugin, dùng kiểu `rich_text` của `SettingDefinition`. Trường do plugin tự lưu dùng `RichText::sanitize()` hoặc `RichText::storeMarkdown()` nếu đã hỗ trợ Markdown.

`vani.tiptap-editor` là plugin bật mặc định qua `vani:install`. Khi tắt plugin, người dùng có thể sửa HTML trong textarea. Nội dung đã lưu vẫn render qua server. CMS và Lookbook tiếp tục đọc Markdown cũ. Builder tiếp tục đọc JSON cũ và chuyển sang HTML khi lưu lại.

## 7. Migration, upgrade, rollback

| Hành động | Hành vi |
|---|---|
| install | Chạy migration trong `Database/migrations` của plugin (bảng `plg_<plugin>_*`), **rồi seeder** trong `Database/Seeders/` (0.3.53), ghi version |
| seed (0.3.53) | Seeder = class kế thừa `Illuminate\Database\Seeder` trong `Database/Seeders/`, namespace theo provider (`Plugin\Lookbook\LookbookServiceProvider` → `Plugin\Lookbook\Database\Seeders\*`), chạy theo thứ tự tên file (cần thứ tự khác: một seeder gọi `$this->call([...])`). Mỗi seeder chạy **một lần cho mỗi lần cài**, trong transaction riêng, ghi `plugin_seeders(plugin_id, seeder, ran_at)`; audit ghi `seeded`. Seeder chạy khi provider của plugin **chưa** nạp trong request đó → chỉ dùng DB/model, không dùng binding của plugin. Phải idempotent (upsert/`insertOrIgnore`) vì `vani:plugin:seed --rerun` chạy lại. Seeder lỗi → plugin `failed`; sửa xong chạy `vani:plugin:seed {id}` → về `installed`. Doctor: `seeders_pending` |
| demo | Không chạy khi cài. Dữ liệu demo (chỉ `db:seed --class=DemoSeeder`, ngoài production) là class `Database/<Tên>DemoContent.php` cài `Extension\Contracts\DemoContent`, đăng ký `contribute(DemoContent::TAG, …)` khi `runningInConsole() && ! isProduction()`. `seed(DemoStore $store)` lấy sản phẩm, ảnh, danh mục, khách từ `DemoStore`, chạy lại chỉ thêm phần thiếu; `DemoSeeder` gọi hai lượt (trước khi có khách, đơn và sau đó) nên thiếu dữ liệu thì bỏ qua, không báo lỗi; `links()` cho menu, `homeBlocks()` cho bố cục trang chủ demo (0.5.248); test dùng `Extension\Testing\FakeDemoStore` (0.5.247) |
| upgrade | So version manifest với version đã cài → chạy migration chưa chạy rồi seeder chưa chạy (seeder mới của bản mới); migration **phải tương thích ngược** (expand/contract) từ giai đoạn `stable`; giai đoạn dev theo [R39](../01-principles/architecture-rules.md) |
| disable | Không đụng dữ liệu |
| uninstall | Giữ bảng (mặc định). Từ chối khi implementation của plugin còn việc dở dang (gỡ xong provider không nạp nữa → IPN/webhook 404) |
| uninstall `--purge` | Chạy `down()` của mọi batch migration thuộc plugin theo thứ tự ngược, xoá ghi nhận seeder (cài lại seed lại từ đầu; gỡ không `--purge` giữ ghi nhận vì dữ liệu còn). **Từ chối** (0.3.24) khi: plugin khác đang cài khai `data.references` trỏ vào bảng `owned`; có khoá ngoại thật từ bảng ngoài plugin trỏ vào bảng `owned`; có `data.retained` mà chưa `--drop-retained` (CLI hỏi xác nhận, không tương tác cần `--yes`). Audit ghi `dropped_retained` |
| Lỗi migration | MySQL không rollback được DDL → plugin chuyển `failed` + `last_error`; migration phải idempotent (`if (! Schema::hasTable(...))`) để chạy lại an toàn |

- `migrate` mặc định chỉ chạy migration Core. Plugin áp dụng migration theo thứ tự tên tệp khi cài hoặc nâng cấp, sau khi Core và các plugin phụ thuộc đã được cài.
- `migrate:rollback` và `migrate:reset` tìm lại migration đã áp dụng trong mọi thư mục `Database/migrations` của plugin. Việc tra tệp độc lập với trạng thái plugin, provider và cache. Laravel rollback theo batch mới nhất trước. Không rollback một batch cũ hoặc chỉ chọn migration Core khi vẫn còn migration plugin phụ thuộc chạy sau nó.
- Nếu lịch sử có migration mà mã nguồn không còn tệp tương ứng, lệnh dừng trước khi chạy bất kỳ `down()` nào. Khôi phục tệp gốc từ phiên bản đã deploy rồi thử lại. Giữ nguyên lịch sử migration và khóa ngoại.
- Trên DB thử nghiệm, `migrate:refresh` rollback toàn bộ rồi dựng lại Core. `migrate:fresh` xoá lược đồ và dựng lại Core. Hai lệnh đặt lại dữ liệu và registry plugin. Chạy `vani:install` để cài plugin hệ thống, sau đó cài plugin cần dùng hoặc chạy seed demo. `migrate:refresh --step=N` chạy lại các migration plugin vừa rollback theo thứ tự đã áp dụng nếu registry plugin vẫn còn.

## 8. Xử lý lỗi và cô lập

| Tình huống | Hành vi |
|---|---|
| Exception trong `register()`/`boot()` (kể cả khi nghe hook chưa khai báo/hook internal) | Loader bắt lỗi, ghi log, đánh dấu plugin `failed` (không nạp ở request sau), **tiếp tục boot Core**: Implemented |
| Plugin làm hỏng request liên tục | **Implemented** 0.5.2 (`PluginBreaker`; trước đó chỉ `Extensions::call`): circuit breaker theo plugin, doctor báo `breaker_open`: quá N lỗi/phút ở slot/filter không giao dịch thì tạm bỏ qua plugin đó 5 phút |
| Sự cố nghiêm trọng | **Safe mode**: `VANI_PLUGINS_SAFE_MODE=true` → không nạp plugin nào: Implemented |
| Cổng thanh toán plugin lỗi | `PaymentGateway::isAvailable()` trả false khi health check fail → ẩn phương thức |

## 9. `PluginServiceProvider`

Mọi thứ plugin thêm vào hệ thống đi qua helper của lớp này (**Implemented**, `modules/Extension/PluginServiceProvider.php`): hook, event, hợp đồng, menu, quyền, cấu hình, route, lịch. Danh sách đầy đủ kèm tham số: [extension-point-catalog §5](../04-extension/extension-point-catalog.md#5-registry-qua-pluginserviceprovider). Chọn cơ chế: [extension-model §1](../04-extension/extension-model.md#1-bốn-cơ-chế).

- Provider **chỉ đăng ký**, không chứa logic. `pluginId()` trùng `id` trong manifest.
- Phần đăng ký qua helper gắn với plugin id nên chỉ có hiệu lực khi plugin bật. **Không** gọi thẳng `Hook::onFilter()`, `Event::listen()` hay `app()->tag()`: phần đó vẫn chạy khi plugin đã tắt.
- Trang storefront (`storefrontPages()`, `accountRoutes()`) phải đi kèm `storefrontRoutes()` cho cùng dữ liệu ([§10b](#10b-storefront-api-first-cho-plugin-adr-044)).

`{slug}` là plugin id với dấu `.` đổi thành `-` (ví dụ `vani.promotion-rules` → `vani-promotion-rules`). Plugin mẫu `HelloWorld` đã bị xoá; không dùng nó làm implementation tham chiếu. Xem plugin đang được duy trì tại `vanishop-plugins/PromotionRules/README.md` và contract test mẫu trong `modules/*/Tests`.

## 9b. Plugin công bố extension point cho plugin khác

Implemented ([commerce-kernel §7](../02-architecture/commerce-kernel.md)), tham chiếu `vani.bundles`. Plugin đặt contract/event trong `Plugin\<Name>\Contracts`/`Events` và khai báo hook trong `custom/plugin/<Name>/hooks.php` (tên bắt đầu bằng `<plugin-id>.`), đăng ký bằng `$this->publishHooks($this->pluginPath('hooks.php'))` trong provider — tên sai tiền tố bị từ chối. Plugin dùng khai báo `requires.plugins`. Cùng compatibility policy, theo SemVer của plugin cung cấp.

## 10. Quy tắc cho người viết plugin

1. Chỉ dùng extension point public ([catalog](../04-extension/extension-point-catalog.md)).
2. Bảng riêng `plg_<plugin>_*`; không sửa bảng hay migration của Core.
3. Gọi HTTP ra ngoài phải có timeout, retry, circuit breaker, log qua `integration_logs`, và mang correlation id.
4. Có test: unit + feature + **contract test của contract mình implement**. Test nằm trong `Tests/` của plugin: CI của Core chạy plugin hệ thống, CI của `vanishop-plugins` chạy plugin tuỳ chọn ([testing §1](../17-testing/testing.md)).
5. Có README đặc tả (phạm vi, cấu hình, bảng dữ liệu, event nghe/phát).
6. Tuân thủ [clean-room](../01-principles/clean-room-license.md) và [architecture rules](../01-principles/architecture-rules.md).
7. **Thiếu extension point thì đề xuất sửa Core** và chờ duyệt, không vòng qua hay vá Core từ trong plugin (rule R1, [§10a](#10a-thiếu-điểm-mở-rộng--đề-xuất-sửa-core)).
8. Plugin vào hệ thống qua repo + CI, không upload qua Admin ([ADR-026](../19-adr/ADR-026-plugin-deploy-via-code.md)).
9. Checklist theo loại plugin: [contracts/](contracts/README.md).
10. Không ghi đè binding, class, route hay middleware của Core (rule R35); thay capability bằng implementation của Contract.
11. Chữ hiển thị (view storefront, flash, nhãn `accountPage()`) dùng khoá `__('vani-<plugin>::<nhóm>.<khoá>')` ([ADR-049](../19-adr/ADR-049-keyed-translations.md)) — namespace = id plugin đổi `.` thành `-`; bản dịch ở `Resources/lang/{vi,en}/<nhóm>.php` đăng ký trong `boot()` bằng `$this->translations($this->pluginPath('Resources/lang'), 'vani-<plugin>')`. Không dùng câu làm khoá, không dùng `lang/*.json` (`TranslationKeysTest`). Trang Admin (Vue) của plugin dùng `t('vani-<plugin>::admin.<trang>.<khoá>')` với `Resources/lang/{vi,en}/admin.php`; chuỗi server (nhãn cấu hình, quyền, thông báo, lỗi) ở nhóm `texts`. Nhãn đăng ký lúc boot (`settings()`, `permissions()`, `adminMenu()`, `adminColumn()`…) truyền **khoá**, Core dịch lúc hiển thị. URL storefront: trong view `vani_route()`, trong class PHP `LocalizedUrls::route()` ([storefront §3a](../14-storefront/storefront.md)).

12. Tính năng storefront đi qua Storefront API trước, trang Blade sau ([§10b](#10b-storefront-api-first-cho-plugin-adr-044)).
13. View không có script inline chạy được, `on…=` hay link `javascript:` (CSP, `InlineScriptTest`): JS để ở `public/` (manifest `assets`), dữ liệu truyền qua thuộc tính `data-*` hoặc `<script type="application/json">`.

Các rule trên là **ranh giới kiến trúc, không phải sandbox bảo mật**: plugin chạy cùng process PHP với Core nên về kỹ thuật vẫn đọc/ghi được mọi bảng và mọi binding trong container. Arch test chỉ chặn vi phạm viết rõ trong mã nguồn. An toàn dựa vào việc chỉ cài plugin có mã nguồn đã review và đi qua CI ([ADR-026](../19-adr/ADR-026-plugin-deploy-via-code.md)); không cài plugin không rõ nguồn gốc.

## 10a. Thiếu điểm mở rộng → đề xuất sửa Core

> **Nguyên tắc bắt buộc khi tạo plugin mới:** nếu extension point hiện có không đủ để làm đúng nghiệp vụ, **dừng lại và đề xuất sửa Core**. Không vòng qua, không làm "gần đúng" trong plugin. Core được sửa trước, plugin dùng điểm mở rộng mới sau.

**Dấu hiệu thiếu điểm mở rộng** (gặp một trong các trường hợp sau là phải đề xuất):

- Contract không nhận đủ dữ liệu để tính đúng. Ví dụ: action khuyến mãi không biết số lượng dòng nên không giảm được "theo số bộ đủ món".
- Plugin cần ghi vào bảng của Core, hoặc cần tạo/sửa dữ liệu mà Core sở hữu, nhưng không có service contract.
- Plugin cần truy cập trạng thái của phiên/request (giỏ hiện tại, khách đang đăng nhập) mà Core chưa công bố.
- Nghiệp vụ chỉ làm được nếu chấp nhận sai lệch (giảm cả phần mua dư, giỏ dở dang khi một món hết hàng) hoặc trải nghiệm kém (Admin phải nhập JSON, phải tạo dữ liệu bằng tay ở hai nơi).

**Không được vòng qua bằng cách:**

- Ghi thẳng bảng của Core (`DB::table('promotions')…`), ghi đè binding/route/middleware (rule R35), sửa file Core từ trong plugin.
- Chuyển trạng thái giữa hai implementation qua biến tĩnh hoặc singleton (vd. rule "nhắn" kết quả cho action).
- Chép lại logic của Core vào plugin, hoặc thêm nhánh `if (plugin X)` vào Core.
- Âm thầm làm phiên bản kém hơn mà không báo người duyệt.

**Quy trình:**

1. Tra [extension-point-catalog](../04-extension/extension-point-catalog.md) và `modules/*/Contracts/` để chắc chắn điểm mở rộng thật sự chưa có.
2. Viết đề xuất trước khi viết code (mẫu bên dưới) và **chờ Owner duyệt**. Có thể đề xuất nhiều mục; Owner duyệt từng mục.
3. Thiết kế điểm mở rộng **tổng quát**, dùng được cho plugin khác (rule R1), không đặt tên hay hành vi theo riêng plugin đang làm. Ưu tiên mở rộng tương thích: interface tuỳ chọn kế thừa contract cũ, tham số tuỳ chọn, contract mới.
4. Làm Core trước, commit ở repo Core: contract `#[PluginApi]`, implementation của Core, bộ contract test trong `Modules\<Ctx>\Testing` nếu là extension point có TAG (rule R26), test, cập nhật snapshot (giai đoạn `stable`: tăng `vanishop.extension_api` đúng mức — [ADR-055](../19-adr/ADR-055-laravel-first-simplification.md)), ghi [CHANGELOG-extension](../04-extension/CHANGELOG-extension.md) và [extension-point-catalog](../04-extension/extension-point-catalog.md).
5. Sau đó làm plugin trên điểm mở rộng mới; plugin khai báo `requires.extension_api` tương ứng. Plugin tuỳ chọn commit ở `vanishop-plugins`, cùng `CORE_REF` trỏ tới commit Core ở bước 4. Điểm mở rộng mà Core và plugin hệ thống không dùng thì thêm vào `tests/Architecture/external-extension-points.php`.

**Mẫu đề xuất** (một dòng cho mỗi chỗ thiếu):

| # | Chỗ thiếu | Đề xuất sửa Core (tổng quát) | Nếu không sửa thì sao |
|---|---|---|---|
| 1 | Contract/dữ liệu nào thiếu, vì sao không làm đúng được | Interface/contract/hook mới, ai gọi, lúc nào, plugin khác dùng lại thế nào | Phương án không sửa Core và hạn chế cụ thể của nó |

**Ví dụ thật — `vani.bundles` (combo sản phẩm, 2026-11):**

| # | Chỗ thiếu | Đã sửa Core |
|---|---|---|
| 1 | `PromotionAction::apply()` chỉ nhận số tiền còn lại từng dòng, không biết số lượng → không giảm được cho số bộ đủ món | `ContextualPromotionAction::applyInContext(PromotionContext, …)`; evaluator và `recheck()` dùng khi action implement (dùng lại cho mua X tặng Y, giảm theo bậc) |
| 2 | Plugin không có cách tạo/đồng bộ khuyến mãi | `ManagedPromotions` (`sync`/`remove`/`ids` theo plugin + khoá); Admin Khuyến mãi chỉ xem, có liên kết sang plugin |
| 3 | Không thêm được nhiều món vào giỏ một lần, plugin không truy cập được giỏ của phiên | `Carts::addLines()` (tất cả hoặc không món nào), `POST /gio-hang` nhận `items[]`, `window.vani.cart.addItems()` |

## 10b. Storefront API-first cho plugin (ADR-044)

Storefront API là hợp đồng; trang Blade của theme chỉ là một cách dùng nó ([ADR-044](../19-adr/ADR-044-storefront-api-first.md), rule R37). Plugin làm tính năng cho khách theo cùng thứ tự:

1. **Dữ liệu và thao tác ghi → `storefrontRoutes()`** (`/api/storefront/v1/<tính năng>/…`). App, Zalo Mini App, headless và JS của theme cùng dùng. Phản hồi theo phong bì `{data, meta}` và lỗi `error.v1` như API của Core; plugin tự mô tả OpenAPI của mình nếu công bố cho bên ngoài.
2. **Trang Blade → `storefrontPages()` / `accountRoutes()`** dựng từ cùng service mà API dùng; form Blade dùng chung FormRequest với endpoint API (luật đầu vào viết một lần). Dữ liệu màn hình (tóm tắt giảm giá, lý do để chọn, SEO…) tính trong presenter dùng chung rồi trả qua API — không tính riêng trong controller Blade (Core làm vậy từ 0.5.166: `discount_summary`, `cancellation_reasons`, `seo`).
3. **JS của plugin gọi API** bằng phiên web cùng nguồn (cookie + `X-CSRF-TOKEN`, `vani.first-party-session`), không tạo endpoint JSON riêng dưới `/p/{slug}`.
4. **Nhãn và câu thông báo → `StorefrontDisplay`** (bên dưới). Blade và mọi client tự hiện, không phải sửa giao diện.
5. **Slot HTML** (`onSlot` vào `vani.storefront.*`) chỉ để trình bày thứ cần bố cục riêng. Dữ liệu cho khách mà client khác cũng cần (bảng size, tín hiệu khan hàng…) đi qua enricher của sản phẩm (`extensions.<tính năng>` trong JSON) hoặc endpoint API.

**Hợp đồng API của plugin (0.4.16).** Plugin có `storefrontRoutes()` đặt `openapi.json` (OpenAPI 3.1) ở thư mục plugin, schema response trong `schemas/` (tập từ khoá của `Tests\Support\JsonSchemaSubset`, `$ref` tương đối — dùng lại được schema của Core như `docs/api/schemas/storefront/product-card.v1.json`). Lỗi không cần schema riêng: luôn theo `error.v1` của Core — mỗi mã 4xx/5xx khai `content.application/json.schema.$ref: ../../../docs/api/schemas/integration/error.v1.json` (0.5.161, `assertRoutesDocumented` kiểm). Mọi thao tác khai `429` (route luôn qua `throttle:storefront-api`, 0.5.162). Plugin có đường đăng nhập qua API nhận `cart_id`, gọi `Modules\Customer\Contracts\CustomerApiSignIn::assertCart()` trước khi tạo phiên (0.5.162) và trả `signIn()` để gộp giỏ vãng lai như `/auth/login` (0.5.161). Thời điểm theo ISO-8601 giờ cửa hàng (`StoreClock::iso()`). Trong test của plugin:

```php
use Modules\Extension\Testing\StorefrontApiContract as Api;

Api::assertRoutesDocumented(dirname(__DIR__, 2));                       // route x/<slug> ↔ openapi.json, mọi {tham số} path được khai báo (0.5.152), mã lỗi khai thân error.v1 (0.5.161), mọi thao tác khai 429 (0.5.162)
Api::assertResponse($this->getJson('/api/storefront/v1/lookbooks'), dirname(__DIR__, 2), '/lookbooks', 'GET')->assertOk();
```

Thao tác `PATCH`/`PUT` nhận ảnh: khai thêm `post` cùng path, multipart, `_method` bắt buộc với `const` là method thật (vd. `vani.product-reviews`). PHP chỉ đọc multipart của `POST`; không cần route riêng, và client sinh từ OpenAPI gọi được có kiểu.

**Tên tính năng ([ADR-065](../19-adr/ADR-065-unified-storefront-api.md) §2).** Client không thấy plugin id. Plugin khai `storefront.feature` trong manifest: chữ thường, nối bằng gạch dưới, gọi tên việc khách làm được, không gọi tên plugin.

| Nơi dùng | Với `back_in_stock` |
|---|---|
| Đường dẫn | `/api/storefront/v1/back-in-stock/…` |
| Dữ liệu thêm vào tài nguyên của Core | `extensions.back_in_stock` |
| Cài đặt công khai | `GET /store` → `features.back_in_stock` |
| Trang tài khoản | `account_pages[].feature`, kèm `url` |
| Trường ở checkout | `extra.back_in_stock.<khoá>`, lỗi `extra.back_in_stock.<khoá>` |
| Tuỳ chọn dòng giỏ (`CartLineOption`) | `options.back_in_stock.<khoá>` khi gửi và khi nhận; lỗi có `details.feature` |
| Phí (`FeeProvider`) | `quote.fees[].feature` |
| Dữ liệu cá nhân (`PersonalDataProvider`, `code()` là plugin id) | `sections[].code` của `GET /me/export` |
| Webhook làm mới cache | `back-in-stock` trong `resources` |

- PHP của plugin lấy tên bằng `$this->feature()` trong provider. Hook, cài đặt, khoá dịch, tên route và dữ liệu đã lưu vẫn theo plugin id; Core đổi tên ở ranh giới HTTP.
- `refreshes` liệt kê tài nguyên của Core hiện dữ liệu của plugin (`products`, `pages`, `store`…). Dữ liệu plugin đổi thì webhook báo các tài nguyên này cùng tài nguyên của tính năng. Không khai là làm mới tất cả; `[]` là chỉ tài nguyên của tính năng.
- Trùng tên với plugin đã cài thì không cài hay bật được (`feature_conflict`). Tên trùng đường dẫn của Core thì manifest không hợp lệ.
- Plugin chưa khai vẫn chạy với plugin id và đường dẫn `/x/<slug>/…`. Plugin trong repo đều phải khai.

**Schema khối trang chủ (0.5.172, G15).** Plugin có `StorefrontBlock` công bố hình dạng `data` của khối trong `GET /pages/home`: `openapi.json` của plugin khai `components.schemas["block.<type>"]` với `$ref` tới file trong `schemas/` (vd. `schemas/blocks/<type>.json`); plugin không có route API vẫn đặt `openapi.json` với `paths: {}` (vd. `vani.storefront-extras`). `Modules\Storefront\Testing\StorefrontBlockContract::define()` kiểm dữ liệu `resolve()` (đã chuyển như API) khớp schema đó ở chế độ đóng.

**Schema dữ liệu `extensions` (G47).** Plugin có `StorefrontEnricher` công bố hình dạng `extensions.<tính năng>` của từng tài nguyên: `openapi.json` khai `components.schemas["extension.<resource>"]` (`product`, `product_card`, `cart`, `order`, `brand`, `category`, `collection`, `store`) với `$ref` tới file trong `schemas/extensions/`; plugin không có route API đặt `paths: {}`. `StorefrontEnricherContract::define()` đối chiếu dữ liệu thật với schema ở chế độ đóng, nên phần tử mẫu phải làm enricher trả dữ liệu (tạo cài đặt, bản ghi trong closure `items`). Map theo id (vd. `low_stock`) khai bằng `additionalProperties`. Arch test `StorefrontApiFirstTest` đỏ khi enricher thiếu schema, schema thừa, hoặc enricher chưa chạy bộ contract test.

**Nhãn và thông báo chung ([ADR-065](../19-adr/ADR-065-unified-storefront-api.md) §4, thử nghiệm).** Plugin chỉ thêm chữ thì đăng ký một `Modules\Storefront\Contracts\StorefrontDisplay`:

```php
$this->contribute(StorefrontDisplay::TAG, StockDisplay::class);

// StockDisplay::display(): id sản phẩm → các phần tử cần hiện
return [$product['id'] => [
    new Badge('low_stock', __('vani-x::storefront.low_stock'), 'accent'),
    new Notice('low_stock', __('vani-x::storefront.only_left', ['count' => 2]), 'accent', variantIds: [$variantId]),
]];
```

| Kiểu | Ở đâu | API |
|---|---|---|
| `Badge` | Thẻ và trang sản phẩm | `badges[] {code, label, suffix, tone, color}` |
| `Notice` | Trang sản phẩm (dưới bộ chọn phân loại), đầu trang giỏ | `notices[] {code, text, tone, variant_ids}` |

- Chạy sau enricher của mọi plugin, nên đọc `extensions.<tính năng>` của chính mình thay vì truy vấn lại.
- `code` ra API là `<tính năng>.<mã>`. `tone` là sắc thái, giao diện tự chọn màu. `order` nhỏ đứng trước.
- Chữ thuần, đã dịch. Trang được cache chung nên không dùng dữ liệu riêng của khách ở sản phẩm.
- Test: `StorefrontDisplayContract::define()`.
- Cần nút, đếm ngược hay thanh tiến độ thì dùng slot kèm dữ liệu API.

**Ghép vào tài liệu chung ([ADR-065](../19-adr/ADR-065-unified-storefront-api.md)).** `php artisan vani:api:spec <file>` ghép `openapi.json` của plugin vào OpenAPI của Core:

- Đường dẫn của plugin vào `paths`; schema có tên `<tính năng>.<đường dẫn trong schemas/>`, ví dụ `wishlist.items`; thao tác có `x-vani-feature`.
- `block.<type>` và `extension.<resource>` vào đúng chỗ Core đánh dấu `x-vani-slot` trong schema. Tài nguyên mới nhận dữ liệu plugin thì thêm dấu này ở schema của Core.
- Lệnh báo lỗi khi trùng đường dẫn, trùng tên tính năng, trùng loại khối, tài nguyên không có chỗ nhận, hoặc `$ref` hỏng.

Đổi `openapi.json` hoặc `schemas/` của Core hay plugin thì chạy `php artisan vani:api:spec custom/plugin/api/storefront-v1.json` rồi commit ở repo plugin. `custom/plugin/tests/Architecture/StorefrontApiSpecTest.php` đỏ khi file cũ và liệt kê phần phá vỡ.

- `summary`, `description` và ví dụ viết cho client: nói về tính năng, không nhắc tới plugin, plugin id hay `/_vani/*` (`StorefrontApiSourcesTest`).
- Thao tác GET mới phải được gọi trong `custom/plugin/tests/Feature/DemoStoreApiTest.php` trên cửa hàng demo, hoặc ghi lý do ở `DEMO_API_SKIPPED`.

**Client chỉ dùng HTTP phải làm được như Blade (ADR-065 §5).** `tests/Architecture/StorefrontApiSourcesTest.php` kiểm ba khai báo, đối chiếu từng nguồn với tài liệu đã ghép:

| Khai ở | Nội dung |
|---|---|
| `x-vani-source` trong `openapi.json`, cạnh mỗi tham số trên đường dẫn và trường `*_id`, `token`, `code`… | Response nào cho giá trị đó, hoặc `external: <lý do>` khi khách tự có |
| `storefront_slots` trong `Tests/architecture.php` | Slot `vani.storefront.*` → danh sách nguồn API của dữ liệu nó hiện; `presentation: <lý do>` khi không có dữ liệu client cần; `gap: <việc>` khi API còn thiếu |
| `private_settings` trong `Tests/architecture.php` | Cài đặt không có trong `storefrontSettings()` → trường API cho thấy kết quả của nó, hoặc lý do client không cần |

Nguồn viết `GET /carts/{cart}#/data/lines/*/product/id`: thao tác, rồi đường dẫn trong thân phản hồi, `*` thay chỉ số mảng hoặc khoá của map. Cài đặt công bố viết `GET /store#/data/features/<tính năng>/<khoá>`. Test luồng dùng `Tests\Support\ApiOnlyShopper`: lớp này chặn mọi định danh chưa từng có trong response trước.

Arch test `tests/Architecture/StorefrontApiFirstTest.php` đỏ khi plugin có `storefrontRoutes()` mà thiếu `openapi.json` hoặc test không gọi hai hàm trên, và đỏ khi plugin khai báo `storefrontPages()`/`accountRoutes()` mà không có `storefrontRoutes()`. Ngoại lệ ghi kèm lý do trong `PLUGIN_PAGES_WITHOUT_API`; hiện không có mục nào. Plugin không có trang (vd. `vani.tracking-pixels` chỉ chèn script) không thuộc diện này.
