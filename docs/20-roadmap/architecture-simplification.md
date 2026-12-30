# Đánh giá kiến trúc và đề xuất tinh gọn (2026-12)

> Trạng thái: **Partially Implemented** — Owner chốt 2026-12-13 nguyên tắc "Laravel trước", đợt A, C, E ([ADR-055](../19-adr/ADR-055-laravel-first-simplification.md)) — cả ba đã xong; tiến độ ở [§6](#6-lộ-trình). **Rà soát lần 2 ngày 2026-12-30** tại `9d258b7c8` ở [§10](#10-rà-soát-lần-2-2026-12-30): đề xuất bỏ đợt D dạng hàng loạt, thay bằng bốn việc nhỏ. Đợt B, D và luật R7 còn chờ quyết ([§8](#8-cần-owner-quyết-định)). §2 đến §5 giữ nguyên như lúc đánh giá lần 1.

## 1. Kết luận ngắn

Nền móng đúng hướng và nên giữ: modular monolith, bất biến tiền/tồn/đơn có test, plugin bật/tắt lúc chạy, hiệu năng khoá bằng test. Chỗ chưa khớp với vision "SME trước, đơn giản" ([vision §2.1](../00-overview/vision.md#21-định-hướng-giai-đoạn-bắt-đầu-từ-sme-mở-rộng-khi-doanh-nghiệp-lớn-lên)) là **chi phí nghi thức**: mỗi ranh giới đều có interface, có ba cơ chế mở rộng song song, và mỗi thay đổi nhỏ kéo theo tăng version, snapshot, CHANGELOG — dù toàn bộ Core và 38 plugin nằm chung một repo, một chủ.

Đề xuất một nguyên tắc: **dùng cách của Laravel trước; chỉ thêm trừu tượng khi đã có hai cách cài đặt thật hoặc khi plugin cần cài đặt nó.** Áp dụng qua 5 đợt nhỏ ([§6](#6-lộ-trình)), đợt nào cũng hoàn tác được và không đổi hành vi.

## 2. Hiện trạng bằng số

Số lúc lập đánh giá, trước đợt C và E. Số ngày 2026-12-30: [§10.1](#101-số-đo-lại).

| Hạng mục | Số | Lệnh đếm lại |
|---|---|---|
| Module Core | 18 | `ls -d modules/*/ \| wc -l` |
| Dòng PHP Core / plugin (không tính test) | ~104.000 / ~31.000 | `find modules -name '*.php' -not -path '*/Tests/*' -print0 \| xargs -0 cat \| wc -l` (thay `modules` bằng `custom/plugin`) |
| Plugin trong repo | 38 | `ls custom/plugin \| wc -l` |
| File trong `Contracts/` (interface + DTO) | 350 | `find modules -path '*/Contracts/*' -name '*.php' \| wc -l` |
| Class `#[PluginApi]` | 241 | `grep -rl '#\[PluginApi\]' modules \| wc -l` |
| Interface ở `Contracts/` / trong đó ≤ 1 cài đặt | 165 / **137** | script ở [§9](#9-cách-đếm-interface-một-cài-đặt) |
| Event / tag điểm mở rộng / hook khai báo | 41 / 49 / 101 | `find modules -path '*/Events/*' -name '*.php' \| wc -l`; `grep -rh 'const string TAG' modules \| wc -l`; `cat modules/*/hooks.php \| grep -cE "^\s*'vani\.[a-z_.]+'\s*=>"` |
| Hook chưa có ai đăng ký (plugin, theme, module khác) | 25 / 101 (63 slot, 27 filter, 9 validate, 2 action) | script ở [§9](#9-cách-đếm-interface-một-cài-đặt); danh sách ở [§4.2](#42-ba-cơ-chế-mở-rộng-song-song) |
| Commit 30 ngày qua / commit tăng Extension API | 584 / 50 (API đang ở 1.110.0) | `git log --since=2026-11-13 --oneline \| wc -l`; thêm `\| grep -c 'Extension API'` |
| Dòng snapshot hợp đồng | ~9.100 | `cat tests/Architecture/*.snapshot \| wc -l` |
| File test / thời gian bộ đầy đủ | 425 / ~3,6 phút | `find modules custom/plugin tests -name '*Test.php' \| wc -l` |
| Tài liệu | 129 file, ~17.100 dòng, 54 ADR, 39 luật | `find docs -name '*.md' \| wc -l` |

## 3. Điểm mạnh — giữ nguyên

| Điểm mạnh | Vì sao giữ |
|---|---|
| Modular monolith, một lần deploy ([ADR-001](../19-adr/ADR-001-modular-monolith.md), R19) | Transaction cục bộ cho checkout và giữ hàng; đúng quy mô SME |
| Bất biến có test: `Money`, giữ hàng atomic, snapshot đơn, ledger append-only, state machine (R14–R17, R30) | Đây là giá trị cốt lõi của Core; lỗi ở đây là mất tiền, mất hàng |
| Ranh giới dữ liệu: module không đọc bảng/Model của module khác (R7, R11) + arch test | Rẻ, bắt lỗi tự động, giúp sửa một module không vỡ module khác |
| Plugin bật/tắt lúc chạy, `#[PluginApi]` cho plugin | Chủ shop tự bật tính năng; plugin không đụng nội bộ Core |
| Outbox, idempotency cho tích hợp (R12, R13) | Kết nối ngoài đang đóng băng nhưng khung đã đúng, không tốn chi phí khi chưa dùng |
| Hiệu năng khoá bằng test số truy vấn, page cache theo tag ([ADR-051](../19-adr/ADR-051-tagged-page-cache.md)) | Đo được, không phụ thuộc cảm nhận |
| Phần đã dùng đúng Laravel: Eloquent, Form Request, `Gate::authorize`, queue, Inertia, Pest arch | Tiếp tục mở rộng theo hướng này |

## 4. Vấn đề

### 4.1 Hai lớp hợp đồng cho cùng một ranh giới

Module gọi nhau qua interface ở `Contracts/` (R7); plugin dùng tập con có `#[PluginApi]` (R5). **137/165 interface chỉ có một cài đặt** — chính [reuse.md](../../.ai/conventions/reuse.md) cấm "interface cho một implementation duy nhất" trừ điểm mở rộng đã duyệt. Mỗi tính năng chạm hai module phải sửa interface + cài đặt + binding + DTO; đọc code phải nhảy qua interface mới tới logic.

Laravel tự resolve class cụ thể qua container, nên interface không cần cho DI. Ranh giới thật đến từ arch test cấm dùng `Persistence/` của module khác, không đến từ interface.

### 4.2 Ba cơ chế mở rộng song song

| Cơ chế | Số | Dùng cho |
|---|---|---|
| Laravel Event (`Events/`) | 41 | "Đã xảy ra" giữa module |
| Hook kiểu WordPress (`hooks.php`, `Hook::filter/action/collect`, `onAction/onFilter/onSlot`) | 101 khai báo, 25 chưa ai đăng ký | Sửa giá trị, chặn thao tác, slot giao diện |
| Tag + `Extensions::tagged()` | 49 | Plugin cung cấp cài đặt (cổng thanh toán, hãng, khối…) |

`action` hook trùng vai với Laravel Event. 25 hook chưa ai đăng ký nhưng vẫn là hợp đồng có snapshot; Core đều có gọi và có test:

| Nhóm | Hook | Dùng cho | Đề xuất |
|---|---|---|---|
| Chặn thao tác (validate) | `vani.cart.validate_line`, `vani.product.before_save`, `vani.payment.before_refund`, `vani.returns.before_approve` | Giới hạn mua mỗi khách, quy tắc riêng khi lưu sản phẩm, hoàn tiền vượt mức cần quản lý duyệt, chặn duyệt đổi trả | Giữ — bảo vệ bất biến, nhu cầu thật khi cửa hàng lớn lên |
| Lựa chọn ở checkout | `vani.checkout.payment_methods`, `vani.checkout.shipping_options` | Ẩn COD cho đơn lớn, lọc/đổi phí phương thức giao | Giữ — đúng rủi ro COD ở Việt Nam |
| Ghi DB khi lưu sản phẩm | `vani.product.after_save` (action) | Plugin lưu dữ liệu riêng cùng transaction | Giữ hoặc đổi thành Event chạy trong transaction |
| Bổ sung dữ liệu hiển thị (`vani.service.*`, ADR-036) | `catalog.search`, `catalog.suggestions`, `catalog.product_detail`, `catalog.products_by_ids`, `catalog.brands`, `catalog.brand`, `catalog.category_tree`, `checkout.quote`, `ordering.order_detail`, `payment.view`, `returns.view`, `fulfillment.shipment_data` | Plugin gắn thêm khoá vào kết quả trả về storefront/Admin/hãng | Gỡ — chưa plugin nào cần sau 6 tuần; plugin hiện gắn dữ liệu bằng slot hoặc `StorefrontEnricher`. Thêm lại từng cái khi có plugin thật |
| Sửa dữ liệu khác | `vani.catalog.listing.query`, `vani.service.pricing.prices`, `vani.service.customer.profile_attributes`, `vani.integration.order_payload` | Merchandising danh sách, chiến lược giá, trường hồ sơ riêng, payload gửi đối tác | Gỡ `pricing.prices` (giá đã mở rộng qua bảng giá, chiến dịch), `integration.order_payload` (Integration đóng băng); hai cái còn lại giữ chờ nhu cầu |
| Danh mục mở rộng | `vani.order.cancellation_reasons`, `vani.admin.rich_text.editor` | Thêm lý do huỷ đơn; chọn trình soạn thảo khi có nhiều | Gỡ `rich_text.editor` (tag `RichTextEditor` đã đủ); lý do huỷ đã quản lý ở Admin → gỡ | Mỗi tag bắt buộc có bộ `Testing/*Contract` (R26) — hợp lý cho cổng thanh toán, nặng cho điểm mở rộng nhỏ.

### 4.3 Nghi thức version ở giai đoạn dev

R38 đã nói giai đoạn dev không giữ tương thích ngược, nhưng quy trình vẫn như đã phát hành: đổi chữ ký → tăng Core + `extension_api` + CHANGELOG + cập nhật snapshot; đổi code plugin → tăng version plugin (`PluginVersionTest`). 50/584 commit trong 30 ngày tăng Extension API — version không còn báo hiệu gì cho người dùng plugin, vì người dùng plugin duy nhất là chính repo này.

### 4.4 Module dư so với một cửa hàng

- `Tenancy` (18 file) còn lại sau khi chốt một cửa hàng ([ADR-028](../19-adr/ADR-028-single-store-brand-as-catalog.md)): thực chất là Settings + pháp nhân + múi giờ.
- `Integration` đang đóng băng (không lỗi, nhưng vẫn tính vào chi phí bảo trì hợp đồng và snapshot).

### 4.5 Tự xây phần Laravel đã có

Đáng xem lại khi chạm tới, không cần làm ngay: `Hook::action` so với Event; `Extensions::tagged()` so với `$app->tagged()` (bản tự xây còn lọc theo plugin đang bật — phần này đáng giữ); `CurrentContext`/`ContextScope` so với Auth + `Context` facade (đã dùng `Context` cho correlation id).

### 4.6 Tài liệu

- Lệch code: [coding-conventions](../01-principles/coding-conventions.md) ở trạng thái *Designed* và tự ghi "lệch với code"; agent được dặn không theo nó ([CLAUDE.md](../../CLAUDE.md)). Số đo ở [overview §7](../02-architecture/overview.md) còn từ thời 4 sản phẩm.
- Trùng chủ đề: điểm mở rộng mô tả ở ba nơi — [extension-model](../04-extension/extension-model.md), [extension-point-catalog](../04-extension/extension-point-catalog.md), [plugin-system](../05-plugin/plugin-system.md) (~840 dòng).
- [vision §1–2](../00-overview/vision.md) mở đầu bằng đa kênh, ERP/ODO; hướng hiện tại (SME, đóng băng kết nối ngoài) nằm ở §2.1. Người mới đọc dễ hiểu sai ưu tiên.
- 54 ADR, chỉ 4 đánh dấu *Superseded*; nhiều ADR đã bị sửa đổi bằng ADR sau nhưng không ghi.

## 5. Kiến trúc đề xuất

### 5.1 Nguyên tắc

1. **Laravel trước.** Event cho "đã xảy ra", container cho DI, tagged binding cho "plugin cung cấp", Policy/Gate cho quyền, Form Request cho validate.
2. **Interface khi có lý do:** plugin cài đặt nó (điểm mở rộng) hoặc đã có ≥ 2 cài đặt. Còn lại dùng class cụ thể.
3. **Ranh giới bằng arch test, không bằng số tầng.** Giữ R7, R11 (không dùng Model/bảng của module khác); bỏ yêu cầu mọi lời gọi phải qua interface.
4. **Nghi thức theo giai đoạn.** Dev: snapshot vẫn chạy để thấy hợp đồng đổi, không bắt tăng version. Phát hành (`contract_stage = stable`): bật lại đầy đủ quy trình version + CHANGELOG.

### 5.2 Ánh xạ cơ chế

| Nhu cầu | Hiện tại | Đề xuất |
|---|---|---|
| Module A dùng dịch vụ module B | Interface `B\Contracts\X` + cài đặt + binding | Class `final` công khai của B (vd. `B\Api\X` hoặc giữ ở `Contracts/` nhưng là class), arch test chỉ cho gọi `Api`/`Contracts`/`Events` của module khác |
| Báo "đã xảy ra" | Event + một số `action` hook | Chỉ Laravel Event; plugin nghe Event (thêm Event vào `#[PluginApi]` khi plugin cần) |
| Plugin cung cấp cài đặt | Tag + interface + bộ `Testing/*Contract` | Giữ. Bộ contract test chỉ bắt buộc cho điểm mở rộng đụng tiền/tồn/đơn (cổng thanh toán, hãng, khuyến mãi, thuế); điểm nhỏ (khối giao diện, demo) chỉ cần một test của cài đặt |
| Sửa giá trị / chặn thao tác | 101 hook (63 slot, 27 filter, 9 validate, 2 action) | Giữ hook đang có người đăng ký và hook chặn thao tác; gỡ các hook "bổ sung dữ liệu" chưa ai dùng ([§4.2](#42-ba-cơ-chế-mở-rộng-song-song)), thêm lại khi có plugin thật |
| Slot giao diện | `onSlot` | Giữ (Blade stack không đủ: cần bật/tắt theo plugin) |
| Plugin dùng Core | `#[PluginApi]` + snapshot | Giữ — đây là ranh giới cần thiết cho plugin độc lập |
| Version | Mỗi đổi hợp đồng: Core + API + CHANGELOG + plugin | Dev: một version Core tăng theo đợt; snapshot cập nhật kèm commit, không cần tăng API. Stable: như hiện tại |

### 5.3 Module

| Đề xuất | Lý do |
|---|---|
| Gộp `Tenancy` vào `Shared` (Settings, pháp nhân, múi giờ) | Một cửa hàng; bớt một module vòng 0 |
| Giữ `Integration` nhưng không mở rộng hợp đồng khi còn đóng băng | Đã có code, gỡ ra tốn hơn giữ |
| Không gộp Cart/Checkout, Ordering/Fulfillment/Returns lúc này | Ranh giới dữ liệu rõ, gộp tốn công mà lợi ít |
| `Domain/` không bắt buộc cho mọi module | Giữ cho state machine, tính tiền, quy tắc thuần; module mỏng chỉ cần `Application/` |

### 5.4 Tài liệu

| Đề xuất | Kết quả |
|---|---|
| Thay [coding-conventions](../01-principles/coding-conventions.md) bằng trang ngắn dẫn sang `.ai/conventions/` | Một nguồn quy ước, khớp code |
| Gộp extension-model + extension-point-catalog thành một trang; plugin-system chỉ giữ vòng đời plugin | Mỗi chủ đề một tài liệu gốc |
| Đưa §2.1 (SME, vận hành trước) lên đầu vision; phần đa kênh thành "khi lớn lên" | Đúng ưu tiên hiện tại |
| Rà 54 ADR: đánh dấu *Superseded* đủ, README ADR nhóm theo chủ đề | Đọc ADR không gặp quyết định đã bỏ |
| Xoá số đo cũ ở overview, dẫn sang [ADR-052](../19-adr/ADR-052-sme-load-targets.md) | Không còn số liệu sai |

## 6. Lộ trình

Mỗi đợt: không đổi hành vi, toàn bộ test xanh, commit riêng, hoàn tác được.

| Đợt | Việc | Công sức | Rủi ro | Tiến độ |
|---|---|---|---|---|
| A — Nghi thức version | `contract_stage = dev`: bỏ bắt buộc tăng version Core/API/plugin; snapshot vẫn kiểm; CHANGELOG ghi vào "Chưa phát hành" | Nhỏ (test kiến trúc + docs) | Thấp | Xong (ADR-055 §3) |
| B — Tài liệu | [§5.4](#54-tài-liệu) | Nhỏ–vừa | Thấp | Chờ quyết; lần 2 đề xuất làm bản rút gọn ([§10.3](#103-đề-xuất)) |
| C — Hook chưa dùng | Gỡ 15 hook ([ADR-055 §4](../19-adr/ADR-055-laravel-first-simplification.md)); `vani.order.after_create` thành Event, bỏ loại `action` hook | Vừa | Thấp — chỉ Loyalty dùng `after_create` | Xong: còn 85 hook (63 slot, 13 filter, 9 validate) |
| D — Interface một cài đặt | Theo từng module, đổi interface nội bộ (không `#[PluginApi]`) thành class cụ thể; sửa arch test R7 cho phép gọi class công khai | Lớn, chia theo module | Vừa — nhiều file, nhưng máy móc | Chờ quyết; lần 2 đề xuất **không làm hàng loạt** ([§10.3](#103-đề-xuất)) |
| E — Gộp Tenancy vào Shared | Đổi namespace, binding, docs | Vừa | Thấp | Xong: 17 module; `ModuleBoundaryTest` C1 chặn module thương mại dùng `Shared\Persistence\Models` |

Thứ tự đề xuất: A → B → C → E → D (D làm dần khi chạm module).

## 7. Không đổi

Modular monolith; plugin bật/tắt lúc chạy; `#[PluginApi]` và snapshot của nó; `Money`, giữ hàng, ledger, state machine; outbox; test hiệu năng; arch test ranh giới dữ liệu; Storefront API-first (R37); phạm vi D2C/B2C (ADR-033).

## 8. Cần Owner quyết định

Đã chốt 2026-12-13 ([ADR-055](../19-adr/ADR-055-laravel-first-simplification.md)): nguyên tắc 1 của [§5.1](#51-nguyên-tắc), đợt A, đợt C (gỡ 15 hook), đợt E. Còn chờ:

1. Giữ R7 và bỏ đợt D dạng hàng loạt, như đề xuất ở [§10.3](#103-đề-xuất).
2. Làm việc 1 (gỡ hợp đồng không ai gọi), việc 2 (ghi rõ điểm mở rộng chưa có bản cài đặt thật) và việc 3 (đợt B rút gọn).

## 9. Cách đếm interface một cài đặt

```bash
# Interface ở Contracts/ có ≤ 1 class cài đặt (không tính test)
n=0; s=0; for f in $(grep -rln '^interface' modules/*/Contracts/*.php); do
  i=$(basename "$f" .php)
  c=$(grep -rlE "implements[^{]*\b$i\b" modules custom --include='*.php' | grep -v /Tests/ | wc -l)
  [ "$c" -le 1 ] && s=$((s+1)); n=$((n+1))
done; echo "interface=$n một_cài_đặt=$s"

# Hook chưa ai đăng ký: không xuất hiện ở plugin/theme (kể cả Blade) và module khác ngoài nơi phát
cat modules/*/hooks.php | grep -oE "^\s*'vani\.[a-z_.]+'" | tr -d " '" | sort -u | while read -r h; do
  grep -rqF "$h" custom --exclude-dir=Tests || echo "$h"
done   # rồi loại hook `internal` mà module Core khác đăng ký (vd. vani.admin.order.payment_methods)
```

## 10. Rà soát lần 2 (2026-12-30)

**Kết luận:** kiến trúc vẫn đúng hướng, ba đợt đã làm có tác dụng và không bị lùi lại. Chi phí nay không nằm ở nghi thức nữa mà ở **bề mặt hợp đồng tăng nhanh hơn số nơi dùng**. Không cần đợt refactor lớn trước mở bán; nên dọn phần thừa đã xác định và chặn phần thừa mới.

### 10.1 Số đo lại

Mốc so sánh là commit `3bb62bc4e` (2026-12-14, ngay sau đợt A, C, E). Số dòng đếm bằng lệnh ở [§2](#2-hiện-trạng-bằng-số), gồm cả file dịch.

| Hạng mục | 2026-12-14 | 2026-12-30 | Nhận xét |
|---|---|---|---|
| Module Core | 17 | 17 | Giữ |
| Dòng PHP Core | ~103.900 | ~132.000 | +27%; tăng nhiều nhất: Catalog +4.100, Ordering +3.500, Extension +3.200, Notification +2.700 |
| Dòng PHP plugin (`custom/`) | ~35.000 | ~44.200 | +26% |
| File trong `Contracts/` | 352 | 408 | +16% |
| Interface / ≤ 1 cài đặt | 167 / 138 | 198 / 161 | Tỷ lệ gần như cũ (83% → 81%) |
| Class `#[PluginApi]` | 226 | 255 | +13% |
| Hook | 85 | 88 | +3 slot storefront; 10 filter/validate chưa có người đăng ký, đúng danh sách Owner cho giữ |
| Dòng snapshot | ~9.100 | ~10.700 | |
| Commit tăng Extension API | 50 trong 30 ngày | 0 | Đợt A đạt mục đích |

Luật vẫn được test giữ: 0 controller tự truy vấn, `Domain/` không dùng framework, chiều phụ thuộc giữa module theo `ModuleBoundaryTest`. Module phụ thuộc nhiều nhất: Storefront (14), Returns (11), Checkout (10), Notification (10).

Cũng đã lệch so với lần 1: Core và plugin tuỳ chọn nay ở **hai repo** ([ADR-063](../19-adr/ADR-063-optional-plugins-separate.md)), ghim nhau bằng `CORE_REF`. Vẫn một chủ nên lý do của ADR-055 §3 còn đúng.

### 10.2 Phát hiện

**a. Hợp đồng không ai gọi trong code chạy thật**

| Hợp đồng | Tình trạng |
|---|---|
| `Catalog\Contracts\CatalogImporter` (kèm `ProductImporter`, `Data\ProductImport`, ~200 dòng) | Không nơi nào gọi, kể cả test. Nhập sản phẩm đi qua `ProductFile` |
| `Integration\Contracts\Mappings` và bảng `integration_mappings` | Không nơi nào đọc hay ghi |
| `Pricing\Contracts\PriceImporter`, `Inventory\Contracts\StockImporter` | Chỉ seeder demo (và một test) gọi |
| `Fulfillment\Contracts\ShipmentBooking` | Chỉ test gọi qua interface; code dùng thẳng `FulfillmentService` |

Hai event `ProductCreated` và `ConsentChanged` được phát nhưng không ai nghe, và không có `#[PluginApi]` nên plugin cũng không nghe được. ADR-055 §4 lại nêu `ProductCreated` là cách thay cho hook `vani.product.after_save`: muốn đúng thì phải mở event này cho plugin.

**b. R26 có lỗ hổng.** Luật yêu cầu mỗi điểm mở rộng có một cài đặt tham chiếu thật. `ModuleBoundaryTest` chỉ kiểm bộ contract test *có được chạy*, nên bản giả trong test cũng qua. Mười một điểm mở rộng hiện **không có cài đặt nào ngoài test**, ở cả hai repo:

- Đơn và tiền: `ConfirmationChannel`, `OrderStatusAction`, `PackingSlipTemplate`, `RefundPayout`, `FeeProvider`, `CartLineOption`.
- Giao hàng, đăng nhập, cảnh báo: `CarrierAssignment`, `AuthProvider`, `AlertChannel`.
- Kết nối ngoài: `Connector`, `InboundHandler` (kèm `Inbox`, chạy lệnh xử lý mỗi phút dù không có message).

Nhóm interface năng lực của cổng online (`ReceivesCallbacks`, `QueriesStatus`, `RefundsPayments`, `TracksRefunds`, `CapturesLater`, `HandlesReturn`, `CallbackResponder`) cũng chưa có plugin dùng, nhưng cần cho cổng C ([modernization-roadmap §2](modernization-roadmap.md#2-bốn-cổng)): giữ.

**c. Interface nội bộ tốn ít hơn dự đoán.** 77 interface một cài đặt không thuộc API plugin và không phải điểm mở rộng. Từ 2026-12-14, 43 trong 294 commit chạm `modules/` có sửa một interface nội bộ (15%), phần lớn là thêm method cho tính năng mới, việc vẫn phải làm nếu dùng class. Đổi cả 77 sẽ sửa hàng trăm file, đúng lúc cần ổn định để mở bán.

**d. Điểm nóng về kích thước.** 16 file trên 500 dòng. Năm controller Admin trên 400 dòng: `ProductController` (706), `OrderController` (612), `PriceListController` (510), `ShipmentController` (481), `ReturnController` (429). Hàm nghiệp vụ dài nhất: `PromotionEvaluator::evaluateRules` (154 dòng), `ProductFile::planProduct` (151), `ReservationService::hold` (140). Ba hàm này có test dày và đụng tiền, tồn: không tách chỉ vì dài.

**e. Tài liệu (đợt B).**

| Mục ở [§5.4](#54-tài-liệu) | Hiện nay |
|---|---|
| coding-conventions | Vẫn *Designed*, vẫn tự ghi lệch code |
| Số đo cũ ở overview §7 | Vẫn còn số đo của 4 và 29 sản phẩm |
| Vision mở đầu bằng đa kênh, ERP | Đã thêm định nghĩa một cửa hàng ở §2; §1 vẫn mở đầu bằng nhiều website, ERP/ODO |
| Đánh dấu ADR | Phần lớn đã xong: 63 ADR, 4 *Superseded*, 1 *Rejected*, các ADR bị sửa đều có ghi chú |
| Gộp tài liệu extension | Chưa. Ba trang đã khác vai (cơ chế, danh mục, vòng đời plugin): không cần gộp nữa |

### 10.3 Đề xuất

| # | Việc | Công sức | Rủi ro | Khi nào |
|---|---|---|---|---|
| 1 | Gỡ `CatalogImporter` và phần kèm theo, `Mappings` cùng bảng của nó. Seeder và test gọi thẳng class cho `PriceImporter`, `StockImporter`, `ShipmentBooking`. Quyết định `ProductCreated`: mở cho plugin hoặc gỡ | Nhỏ | Thấp; một migration xoá bảng, kiểm bảng trống trước khi xoá | Trước mở bán |
| 2 | Sửa test R26 để đòi cài đặt ngoài test; điểm nào chưa có thì phải nằm trong danh sách ghi rõ lý do, danh sách chỉ được ngắn lại. Chưa gỡ điểm mở rộng nào ở bước này | Nhỏ | Không đổi hành vi | Trước mở bán |
| 3 | Đợt B rút gọn: thay coding-conventions bằng trang dẫn sang `.ai/conventions/`; bỏ số đo cũ ở overview; viết lại vision §1 theo SME | Nhỏ | Không | Bất kỳ lúc nào |
| 4 | Thêm arch test: `Contracts/` không nhận interface mới mà chỉ chính module đó dùng | Nhỏ | Thấp | Cùng việc 2 |
| — | **Đợt D hàng loạt: không làm.** Giữ R7. Interface nội bộ chỉ đổi thành class khi đang sửa module đó và có lợi rõ | — | — | — |
| — | Tách controller lớn | Vừa | Vừa | Khi có tính năng chạm tới, không mở đợt riêng |

Danh sách ở việc 2 xem lại sau khi mở bán chính thức: điểm mở rộng nào vẫn không có người dùng thì gỡ khi còn ở giai đoạn `dev`, vì sau `stable` việc gỡ là thay đổi phá vỡ.

### 10.4 Cách đo

- Interface: script ở [§9](#9-cách-đếm-interface-một-cài-đặt). Số "≤ 1 cài đặt" chỉ tính khai báo `implements` trên cùng dòng, nên đọc như xấp xỉ.
- Hợp đồng không ai gọi: với mỗi interface ở `Contracts/`, tìm nơi nhắc tên đầy đủ, rồi loại provider, chính class cài đặt, `Tests/`, `Testing/` và `database/`. Từng dòng ở bảng (a) đã đọc lại bằng tay.
- Cách này không thấy lời gọi qua chuỗi ghép động, nên việc 1 phải chạy đủ bộ test của cả hai repo.
