# Đánh giá kiến trúc và đề xuất tinh gọn (2026-12)

> Trạng thái: **Partially Implemented** — Owner chốt 2026-12-13 nguyên tắc "Laravel trước", đợt A, C, E ([ADR-055](../19-adr/ADR-055-laravel-first-simplification.md)) — cả ba đã xong; tiến độ ở [§6](#6-lộ-trình). Đợt B, D và luật R7 còn chờ quyết ([§8](#8-cần-owner-quyết-định)).

## 1. Kết luận ngắn

Nền móng đúng hướng và nên giữ: modular monolith, bất biến tiền/tồn/đơn có test, plugin bật/tắt lúc chạy, hiệu năng khoá bằng test. Chỗ chưa khớp với vision "SME trước, đơn giản" ([vision §2.1](../00-overview/vision.md#21-định-hướng-giai-đoạn-bắt-đầu-từ-sme-mở-rộng-khi-doanh-nghiệp-lớn-lên)) là **chi phí nghi thức**: mỗi ranh giới đều có interface, có ba cơ chế mở rộng song song, và mỗi thay đổi nhỏ kéo theo tăng version, snapshot, CHANGELOG — dù toàn bộ Core và 38 plugin nằm chung một repo, một chủ.

Đề xuất một nguyên tắc: **dùng cách của Laravel trước; chỉ thêm trừu tượng khi đã có hai cách cài đặt thật hoặc khi plugin cần cài đặt nó.** Áp dụng qua 5 đợt nhỏ ([§6](#6-lộ-trình)), đợt nào cũng hoàn tác được và không đổi hành vi.

## 2. Hiện trạng bằng số

Số lúc lập đánh giá, trước đợt C và E. Số hiện tại: [status](../00-overview/status.md).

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
| B — Tài liệu | [§5.4](#54-tài-liệu) | Nhỏ–vừa | Thấp | Chờ quyết |
| C — Hook chưa dùng | Gỡ 15 hook ([ADR-055 §4](../19-adr/ADR-055-laravel-first-simplification.md)); `vani.order.after_create` thành Event, bỏ loại `action` hook | Vừa | Thấp — chỉ Loyalty dùng `after_create` | Xong: còn 85 hook (63 slot, 13 filter, 9 validate) |
| D — Interface một cài đặt | Theo từng module, đổi interface nội bộ (không `#[PluginApi]`) thành class cụ thể; sửa arch test R7 cho phép gọi class công khai | Lớn, chia theo module | Vừa — nhiều file, nhưng máy móc | Chờ quyết |
| E — Gộp Tenancy vào Shared | Đổi namespace, binding, docs | Vừa | Thấp | Xong: 17 module; `ModuleBoundaryTest` C1 chặn module thương mại dùng `Shared\Persistence\Models` |

Thứ tự đề xuất: A → B → C → E → D (D làm dần khi chạm module).

## 7. Không đổi

Modular monolith; plugin bật/tắt lúc chạy; `#[PluginApi]` và snapshot của nó; `Money`, giữ hàng, ledger, state machine; outbox; test hiệu năng; arch test ranh giới dữ liệu; Storefront API-first (R37); phạm vi D2C/B2C (ADR-033).

## 8. Cần Owner quyết định

Đã chốt 2026-12-13 ([ADR-055](../19-adr/ADR-055-laravel-first-simplification.md)): nguyên tắc 1 của [§5.1](#51-nguyên-tắc), đợt A, đợt C (gỡ 15 hook), đợt E. Còn chờ:

1. Nguyên tắc 2–3 của [§5.1](#51-nguyên-tắc) ("interface khi có lý do", ranh giới bằng arch test) có thay luật R7 hiện tại không.
2. Đợt B và D: làm ngay hay để sau đợt go-live ([go-live-sme](go-live-sme.md)).

## 9. Cách đếm interface một cài đặt

```bash
# Interface ở Contracts/ có ≤ 1 class cài đặt (không tính test)
n=0; s=0; for f in $(grep -rln '^interface' modules/*/Contracts/*.php); do
  i=$(basename "$f" .php)
  c=$(grep -rlE "implements[^{]*\b$i\b" modules custom/plugin --include='*.php' | grep -v /Tests/ | wc -l)
  [ "$c" -le 1 ] && s=$((s+1)); n=$((n+1))
done; echo "interface=$n một_cài_đặt=$s"

# Hook chưa ai đăng ký: không xuất hiện ở plugin/theme (kể cả Blade) và module khác ngoài nơi phát
cat modules/*/hooks.php | grep -oE "^\s*'vani\.[a-z_.]+'" | tr -d " '" | sort -u | while read -r h; do
  grep -rqF "$h" custom --exclude-dir=Tests || echo "$h"
done   # rồi loại hook `internal` mà module Core khác đăng ký (vd. vani.admin.order.payment_methods)
```
