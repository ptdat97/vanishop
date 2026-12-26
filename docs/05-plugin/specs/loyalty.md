# Đặc tả: Tích điểm thành viên (`vani.loyalty`)

> Trạng thái: **Implemented** — plugin `vani.loyalty` 1.0.1 (2026-12-10, [README](../../../custom/plugin/Loyalty/README.md)). Lập ngày 2026-12-10, thay bản yêu cầu đầu vào (Planned, đợt P3). Owner duyệt 2026-12-10: hai thay đổi Core K1, K2 (§9) và quyết định D1–D10 theo đề xuất (§10); làm ngay, Core K1, K2 commit riêng trước plugin. **K1, K2 đã làm ở Core 0.5.203** (Extension API 1.96.0); **K3, K4** phát hiện khi làm plugin, Owner duyệt, làm ở **0.5.204** (Extension API 1.97.0).
>
> Nguồn:
>
> - Yêu cầu đầu vào của bản trước (hạng theo chi tiêu 12 tháng, điểm chờ → khả dụng → hết hạn, sổ điểm append-only, đổi điểm trừ tiền có giới hạn).
> - Mục M3 `LoyaltyPoints` của [vanicommerce-plugin-migration](../vanicommerce-plugin-migration.md). Đặc tả này viết trong phiên làm code nên **không** mở mã nguồn plugin cũ ([clean-room](../../01-principles/clean-room-license.md)). Nếu Owner muốn đối chiếu danh sách tính năng plugin cũ, việc đó làm ở một phiên nghiên cứu riêng rồi bổ sung §2.
> - Extension point hiện có: [extension-point-catalog](../../04-extension/extension-point-catalog.md). Kiểm kê ở §8.

## 1. Mục tiêu và phạm vi

Khách mua hàng được tích điểm. Điểm dùng để **trừ tiền ở checkout**. Khách chi tiêu nhiều lên **hạng** và nhận quyền lợi theo hạng. Nhân viên xem và điều chỉnh điểm ngay trên trang khách hàng.

| Tình huống | Hệ thống làm |
|---|---|
| Khách đặt đơn 1.250.000đ (tiền hàng sau giảm giá), tỷ lệ 1 điểm / 10.000đ, hạng Silver ×1,2 | Đơn có **150 điểm chờ** (125 × 1,2) |
| Đơn hoàn tất (đã giao, qua hạn đổi trả) | 150 điểm chuyển **khả dụng**, hạn 12 tháng |
| Đơn bị huỷ trước khi hoàn tất | Huỷ 150 điểm chờ |
| Khách trả 1 trong 2 sản phẩm | Thu hồi phần điểm của sản phẩm đã trả |
| Khách đăng nhập, dùng 500 điểm ở checkout (1 điểm = 100đ) | Đơn giảm 50.000đ, dòng "Đổi 500 điểm" hiện trong tóm tắt đơn; điểm trừ ngay khi đặt |
| Chi tiêu 12 tháng vượt 10.000.000đ | Lên hạng Gold: hệ số tích ×1,5, vào nhóm khách "Thành viên Gold" (giá thành viên, khuyến mãi theo nhóm như miễn phí giao) |

**Mục tiêu thiết kế: SME dùng được ngay.**
- Một trang cấu hình: tỷ lệ tích, giá trị điểm, giới hạn đổi, hạn điểm, bảng hạng.
- Khách thấy điểm ở trang tài khoản, ở checkout và trong email đơn hàng.
- Nhân viên CSKH trả lời "tôi còn bao nhiêu điểm" và cộng/trừ điểm có lý do ngay trên trang khách.
- Mọi biến động điểm truy vết được tới đơn, đổi trả hoặc nhân viên.

**Ngoài phạm vi bản đầu (1.0):**

| Hạng mục | Lý do |
|---|---|
| Đổi điểm lấy mã giảm giá | Trừ tiền ở checkout đã đủ cho SME. Đổi lấy mã cần màn chọn quà; để 1.1 (D9) |
| Hệ số theo thương hiệu/danh mục, chiến dịch nhân điểm | Thêm cấu hình mà chưa có ca thật; để 1.1 (D9) |
| Tích điểm đơn tại cửa hàng (POS/ERP) | Core chưa có Integration API cho đơn tại cửa hàng; nhân viên cộng điểm tay có lý do (D10) |
| Mua sớm (early access) theo hạng | Cần giới hạn hiển thị sản phẩm theo nhóm khách; chưa có trong Core |
| Chuyển, tặng điểm giữa khách | Rủi ro gian lận, không có nhu cầu |

## 2. Thành phần

| Thành phần | Thiết kế |
|---|---|
| **Tài khoản điểm** | Một tài khoản cho mỗi khách (khách của Core, nhận diện theo SĐT). Khách mua không đăng nhập vẫn tích điểm vào hồ sơ theo SĐT; muốn **đổi** điểm phải đăng nhập (D5) |
| **Sổ điểm** | `plg_loyalty_ledger` **append-only** ([R17](../../01-principles/architecture-rules.md)): `earn`, `redeem`, `release` (chờ → khả dụng), `revert` (thu hồi khi huỷ/trả), `refund` (trả lại điểm đã đổi), `expire`, `adjust` (nhân viên), `bonus` (sinh nhật). Số dư là bảng tóm tắt đọc nhanh, luôn tính lại được từ sổ |
| **Trạng thái điểm** | `pending` khi đặt đơn → `available` khi đơn hoàn tất → `expired` khi hết hạn. Điểm khả dụng theo **lô** (mỗi lô có hạn riêng); đổi và hết hạn trừ lô cũ trước (FIFO) |
| **Hạng** | 4 hạng mặc định Member → Silver → Gold → Diamond, xét theo chi tiêu 12 tháng **toàn cửa hàng** (D7). Owner sửa tên, ngưỡng, hệ số |
| **Quyền lợi hạng** | Hệ số tích điểm; nhóm khách của Core gắn với hạng (giá thành viên, khuyến mãi theo nhóm — miễn phí giao, giảm giá); điểm thưởng tháng sinh nhật (D8) |

## 3. Tích điểm

- **Tiền tệ**: chỉ đơn dùng tiền tệ của cửa hàng được tích và tiêu điểm ([ADR-061](../../19-adr/ADR-061-cross-border-markets.md) §9).
- **Cơ sở tính** (D2): tiền hàng khách thực trả = Σ dòng đơn sau mọi giảm giá (kể cả phần giảm bằng điểm), **không** tính phí giao, phí khác (`FeeProvider`), thuế đã gồm trong giá. Đọc qua `OrderReader::lines` / `priceBreakdown`.
- **Công thức**: `floor(cơ sở / đơn vị tích) × hệ số hạng`, làm tròn xuống. Hạng lấy tại thời điểm đặt đơn và ghi vào dòng sổ.
- **Khi đặt đơn** (`OrderPlacing`, trong transaction đặt hàng): ghi `earn` trạng thái chờ, khoá duy nhất `(order_id, earn, reference rỗng)`. Đơn và điểm cùng được ghi hoặc cùng rollback, nên không có đơn mất điểm vì tiến trình chết sau commit.
- **Khách mua thêm vào đơn** (`OrderAmountChanged`, `changesLines()`): ghi thêm dòng `earn` chờ cho phần tiền hàng tăng, cùng hệ số hạng lúc đặt (`reference = purchased:<tiền hàng đã mua>`). Đơn không có dòng `earn` lúc đặt thì không tích thêm.
- **Khách đổi sang mẫu khác** (cùng event, `OrderReader::replacements`): mẫu mới tích như mua thêm; phần đổi đi thu hồi điểm tích và trả lại điểm đã dùng (`reference = replacement:<mã lần đổi>`).
- **Khi hoàn tất** (`OrderCompleted` — đã giao hết và qua hạn đổi trả, hoặc khách xác nhận đã nhận và bỏ quyền đổi trả): ghi `release`, điểm thành khả dụng, hạn = ngày hoàn tất + N tháng (D4).
- **Huỷ đơn** (`OrderCancelled`): huỷ phần điểm chờ còn lại (`revert`).
- **Huỷ một phần** (`OrderLinesCancelled`) và **trả hàng** (`ReturnResolved` với tiền hoàn > 0): thu hồi theo tỷ lệ tiền của dòng bị huỷ/trả trên cơ sở tính. Đơn còn chờ → trừ điểm chờ. Đơn đã hoàn tất (hiếm: nhân viên hoàn tất tay rồi vẫn nhận trả) → trừ điểm khả dụng, **không để âm**: phần thiếu ghi vào nhật ký để nhân viên xử lý.
- Đơn không gắn khách: không tích. Đơn đổi hàng (đơn thay thế của đổi trả, `replacementOrderId`): không tích thêm.

## 4. Đổi điểm ở checkout

```mermaid
sequenceDiagram
    participant K as Khách (đã đăng nhập)
    participant C as Checkout Core
    participant P as vani.loyalty
    K->>C: quote (extra[vani.loyalty][points]=500)
    C->>P: vani.checkout.context → attributes.loyalty_points
    C->>P: vani.service.checkout.totals → Adjustment "Đổi 500 điểm" −50.000đ, phân bổ vào dòng
    C-->>K: tóm tắt đơn có dòng đổi điểm
    K->>C: đặt hàng
    C->>P: vani.checkout.after_validate → khoá tài khoản điểm, kiểm số dư
    C->>P: vani.order.before_create → meta {points, amount}
    C->>P: event OrderPlacing → ghi redeem (UPDATE … WHERE available >= ?), ghi earn (chờ)
```

- Ô **"Dùng điểm"** là trường checkout của plugin (`checkoutFields`, kiểu `int`). Chỉ hiện với khách đã đăng nhập có điểm khả dụng ≥ mức tối thiểu, kèm dòng gợi ý "Bạn có 1.200 điểm (tối đa dùng 800 điểm cho đơn này)" (Core K2, §9). Mức tối đa chỉ nằm trong gợi ý, không đặt `max` cho trường — đặt `max` thì Core từ chối số nhập vượt, trái với dòng dưới.
- **Giới hạn** (D5): tối thiểu M điểm một lần; tối đa X% tiền hàng sau khuyến mãi; không vượt số dư; không vượt số tiền các dòng còn giảm được theo trần giảm của cửa hàng (contract `DiscountAllowance`, K5). Ví dụ trần 50%, món 200.000đ đã khuyến mãi 40%: chỉ còn giảm được 20.000đ, nên dùng tối đa 200 điểm. Phần còn dùng được dưới mức tối thiểu → ẩn ô, không trừ điểm. Nhập vượt → báo giá dùng mức tối đa được phép và báo lại cho khách (không lỗi).
- **Tiền**: giảm giá phân bổ vào các dòng (`TotalsLine::withDiscount`) theo tỷ lệ tiền dòng, mỗi dòng không quá phần còn giảm được (phần dư chia cho dòng khác), nên số điểm trừ luôn khớp số tiền khách được giảm; kèm `Adjustment('loyalty', 'vani.loyalty', …)` để truy vết. Không giảm phí giao, phí khác. Quote và đặt hàng dùng cùng một phép tính (hook `checkout.totals` chạy trước guard).
- **Đặt hàng an toàn khi đồng thời**: `after_validate` khoá dòng tài khoản điểm (`FOR UPDATE`) trong transaction đặt hàng và kiểm số dư; `after_create` trừ điểm bằng cập nhật có điều kiện rồi ghi `redeem` (khoá duy nhất `(order_id, redeem)`). Hai đơn cùng lúc của một khách không thể cùng tiêu một số điểm. Thiếu điểm → đơn không tạo, khách thấy lỗi rõ ràng.
- **Trả lại điểm đã đổi** (D6): huỷ cả đơn → trả lại toàn bộ. Huỷ một phần hoặc trả hàng → trả lại phần điểm đã phân bổ vào dòng bị huỷ/trả (tiền hoàn của Core đã trừ phần giảm này, nên khách không mất giá trị). Điểm trả lại là lô mới, hạn như điểm mới.

## 5. Hạng và quyền lợi

- **Xét hạng** (D7): chi tiêu 12 tháng = tổng cơ sở tính điểm (§3) của đơn **đã hoàn tất** trong 12 tháng gần nhất. Lên hạng ngay khi `OrderCompleted` đẩy chi tiêu qua ngưỡng. Hạng giữ ít nhất 12 tháng từ ngày đạt; lệnh hằng đêm xét lại hạng đã quá 12 tháng (có thể xuống hạng).
- **Nhóm khách theo hạng** (D8): mỗi hạng chọn được một nhóm khách của Core (`CustomerSegments::assignGroup`, source `system:vani.loyalty`). Nhờ vậy giá thành viên (bảng giá `member` theo nhóm) và khuyến mãi theo nhóm (miễn phí giao, giảm %) dùng thẳng engine của Core, plugin không tự tính giá. Plugin **chỉ đổi nhóm khi khách đang ở nhóm của một hạng hoặc chưa có nhóm**; nhóm nhân viên gán tay (vd. "Khách sỉ") được giữ, Admin cảnh báo.
- **Sinh nhật** (D8): tháng sinh nhật (`birth_date` của Core) cộng điểm thưởng theo hạng, một lần mỗi năm (`bonus`, khoá `(account, bonus, năm)`), lệnh hằng ngày. Khách chưa khai ngày sinh thì không có.
- Lên/xuống hạng ghi audit và gửi tin cho khách (loại tin giao dịch).

## 6. Cách chạy

- **Listener** (sau commit, trừ tích và dùng điểm chạy trong transaction đặt hàng) chỉ ghi sổ trong transaction, khoá duy nhất theo `(order_id, entry_type)` hoặc `(return_id, revert)`, `(cancellation_id, revert)`. Event phát lại không ghi lần hai.
- **Lệnh hằng đêm** `vani:loyalty:expire` (03:30): hết hạn lô quá hạn (`expire`), gửi nhắc "điểm sắp hết hạn" trước 14 ngày (tin tiếp thị, cần consent). `vani:loyalty:tiers` (03:40): xét lại hạng quá 12 tháng, thưởng sinh nhật.
- **Số dư**: bảng tóm tắt (`available`, `pending`, hạng) cập nhật cùng transaction với dòng sổ. Lệnh `vani:loyalty:verify` (hằng đêm 03:55) tính lại từ sổ và báo chênh lệch (không tự sửa).
- **Bù điểm bị sót** `vani:loyalty:replay` (03:15): listener chạy sau commit nên tiến trình chết đúng lúc đó thì mất. Lệnh so đơn huỷ, huỷ một phần, hoàn tất (`OrderReader`) và trả hàng (`ReturnStatistics::resolvedByOrders`) với sổ, rồi chạy lại đúng thao tác của listener với cùng khoá chống trùng. Chỉ xét đơn đã có dòng `earn`/`redeem` (đơn không có là đặt khi plugin tắt); bỏ qua việc vừa xong trong 10 phút.
- **Gộp hồ sơ** (`CustomerMerged`): chuyển sổ và số dư sang hồ sơ được giữ, xét lại hạng. **Ẩn danh / xoá tài khoản** (`CustomerAnonymized`): điểm về 0 bằng dòng `expire` lý do `anonymized`; giữ sổ (không dữ liệu cá nhân) để đối soát. Hook `vani.customer.before_delete` chỉ **chặn** (Core không có bước cảnh báo rồi xác nhận — Owner chốt 2026-12-10): còn điểm chờ (đơn chưa hoàn tất) thì chặn, thông báo kèm số điểm khả dụng sẽ mất; không còn điểm chờ thì xoá được, điểm khả dụng mất.
- **Bản sao dữ liệu cá nhân** (`PersonalDataProvider`): số dư, hạng và mọi dòng sổ điểm; lý do điều chỉnh do nhân viên ghi không đưa vào.
- **Tắt plugin**: điểm giữ nguyên, checkout không còn ô dùng điểm. Bật lại thì lệnh hằng đêm xử lý phần hết hạn bị lỡ.

## 7. Giao diện

### 7.1 Admin

- Menu **Marketing → Tích điểm** (nhóm Khách hàng của Admin không nhận mục từ plugin — Owner chốt 2026-12-10): cấu hình (tỷ lệ, giá trị điểm, giới hạn, hạn điểm), bảng hạng (tên, ngưỡng, hệ số, nhóm khách, điểm sinh nhật), danh sách biến động điểm (lọc theo khách, loại, ngày; ghi chú có phần điểm thu hồi bị thiếu). Quyền `loyalty.view`, `loyalty.manage`, `loyalty.adjust`.
- **Trang khách hàng của Core**: tab "Tích điểm" (`adminTab`) + nút "Cộng/trừ điểm" có ô nhập (`adminAction`, K1) — hạng, điểm khả dụng/chờ, điểm sắp hết hạn, 10 biến động gần nhất, thao tác **Cộng/trừ điểm** (bắt buộc lý do, audit). **Cần Core K1** (§9).
- **Trang đơn của Core**: panel qua `vani.admin.order.sidebar` — điểm tích của đơn (chờ/khả dụng/đã thu hồi), điểm đã đổi.

### 7.2 Storefront (Blade và Next.js)

- **Tài khoản**: trang "Điểm thưởng" (`accountPage` + `accountRoutes`): hạng, tiến độ lên hạng, số dư, lô sắp hết hạn, lịch sử. Storefront API `GET /api/storefront/v1/x/vani-loyalty/me` và `/me/ledger` cho storefront ngoài.
- **Checkout**: ô "Dùng điểm" (§4) và dòng giảm giá trong tóm tắt (đã có trong quote: `adjustments`).
- **Trang sản phẩm**: "Mua sản phẩm này được ~N điểm" qua slot `vani.storefront.pdp.after_price` và trường trong Storefront API sản phẩm của plugin. Dùng tỷ lệ của khách vãng lai (hạng Member) để trang vẫn cache được.
- **Email đơn hàng**: biến điểm tích/điểm đã dùng của đơn cho mẫu thông báo.

## 8. Kiểm kê extension point

| Nhu cầu | Extension point | Có chưa |
|---|---|---|
| Ô nhập số điểm ở checkout | `checkoutFields` (closure theo ngữ cảnh) + `extra[vani.loyalty]` (Blade và Next.js đều dựng) | ✅ từ 0.5.203 (**K2**) |
| Đưa số điểm vào phép tính tổng | `vani.checkout.context` (attributes) | ✅ |
| Giảm tiền + truy vết | `vani.service.checkout.totals` (`Adjustment`, `withLines`) | ✅ |
| Khoá và kiểm số dư trong transaction đặt hàng | `vani.checkout.after_validate` | ✅ |
| Ghi điểm đổi gắn với đơn | `vani.order.before_create` (meta), event `OrderPlacing` (trong transaction) | ✅ |
| Tích, hoàn tất, huỷ, huỷ một phần, trả hàng | `OrderPlacing`, `OrderCompleted`, `OrderCancelled`, `OrderLinesCancelled`, `ReturnResolved` (đều `#[PluginApi]`) | ✅ |
| Dòng đơn, phân bổ giảm giá, chi tiêu | `OrderReader::lines`, `priceBreakdown`, `customerStats` | ✅ |
| Nhóm khách theo hạng | `CustomerSegments::assignGroup`, `segmentOf`, `groups` | ✅ |
| Ngày sinh | `CustomerDirectory` (`CustomerData::$birthDate`) | ✅ |
| Gộp hồ sơ, ẩn danh, xoá tài khoản | `CustomerMerged`, `CustomerAnonymized`, `vani.customer.before_delete` | ✅ |
| Gửi tin | `Notifier`, `NotificationCatalog::define` | ✅ |
| Trang tài khoản, API khách | `accountPage`, `accountRoutes`, `storefrontRoutes` | ✅ |
| Panel trang đơn Admin | `vani.admin.order.sidebar` | ✅ |
| Panel trang **khách hàng** Admin | `adminTab` + `adminAction` có ô nhập | ✅ từ 0.5.203 (**K1**) |

## 9. Sửa Core (Owner duyệt 2026-12-10 — commit riêng, trước plugin)

| # | Chỗ thiếu | Đề xuất sửa Core (tổng quát) | Nếu không sửa thì sao |
|---|---|---|---|
| K1 | Trang khách hàng Admin không có chỗ cho plugin hiển thị và thao tác. Trang đơn đã có `vani.admin.order.sidebar` | **Đã làm ở 0.5.203, theo cách nhỏ hơn đề xuất ban đầu** (slot `vani.admin.customer.sidebar`): trang khách đã có tab của plugin (`adminTab`, dòng nhãn/giá trị, lọc theo quyền) và nút thao tác (`adminAction`); chỉ thiếu ô nhập. Nay `adminAction(..., fields: [...])` hỏi giá trị (số điểm, lý do) trước khi chạy, Core kiểm và truyền `handle(id, values)`, audit ghi giá trị; nút chỉ hiện với nhân viên có quyền. Dùng chung cho mọi tài nguyên chi tiết (khách, đơn), không thêm slot song song | Nhân viên phải rời trang khách, sang trang plugin, tìm lại khách theo SĐT để xem/cộng điểm. CSKH trả lời chậm, dễ cộng nhầm khách |
| K2 (0.5.203) | `checkoutFields` khai báo tĩnh: mọi khách thấy cùng ô, cùng gợi ý; không ẩn được với khách chưa đăng nhập hay không có điểm, không ghi được số dư hay mức tối đa | **Đã làm ở 0.5.203**: `checkoutFields()` nhận closure với `CheckoutFieldContext` (khách đang đăng nhập, `Totals`) — mỗi plugin chỉ quyết định trường của mình (an toàn hơn filter toàn cục đề xuất ban đầu), trả `[]` để ẩn, đặt `help` và giới hạn `int` (`FieldDefinition::int(..., min, max)`) theo từng lần. Quote `extra_fields`, trang checkout Blade, Storefront API và `ExtraFieldsValidator` dùng **cùng** danh sách đã lọc; giá trị của trường bị ẩn bị bỏ qua | Khách vãng lai thấy ô "Dùng điểm" vô nghĩa; khách không biết mình được dùng tối đa bao nhiêu. Cách vòng qua bằng slot Blade thì storefront Next.js không có (headless không có Blade) |
| K3 (0.5.204, phát hiện khi làm plugin) | Hook `vani.service.checkout.totals` đưa dòng cho plugin và catalog bắt phân bổ giảm giá về dòng, nhưng class `TotalsLine` chưa `#[PluginApi]` | **Đã làm ở 0.5.204**: `TotalsLine` là `#[PluginApi]`, không đổi hành vi | Không giảm tiền được: `Adjustment` chỉ để truy vết, tổng đơn tính từ dòng |
| K4 (0.5.204, phát hiện khi làm plugin) | Plugin không có lỗi nghiệp vụ mang thông điệp riêng (`BusinessRuleViolation` trừu tượng, plugin không được kế thừa class Core) | **Đã làm ở 0.5.204**: `Modules\Shared\Domain\RuleViolation::of(code, message, status, details)` — Core hiển thị như lỗi nghiệp vụ của Core ở API, form, thao tác Admin | Nút "Cộng/trừ điểm" chỉ báo "Thao tác không thành công" thay vì "Không đủ điểm (hiện có 10 điểm)" |
| K5 (2026-12-26) | Plugin không biết trần giảm của cửa hàng: chốt chặn của Core cắt bớt tiền giảm sau khi plugin đã tính số điểm trừ | **Đã làm**: contract `DiscountAllowance::remaining(TotalsLine)` | Khách bị trừ 600 điểm nhưng chỉ được giảm bằng 200 điểm khi món hàng đang khuyến mãi sâu |

Extension API tăng số giữa (chỉ thêm). Cập nhật snapshot `tests/Architecture`, [CHANGELOG-extension](../../04-extension/CHANGELOG-extension.md), [extension-point-catalog](../../04-extension/extension-point-catalog.md). `vanishop-nextjs` cập nhật kiểu sinh từ OpenAPI cho `extra_fields` (help/min/max theo khách).

## 10. Quyết định của Owner (2026-12-10 — duyệt cả D1–D10 theo đề xuất)

| # | Câu hỏi | Đã chốt |
|---|---|---|
| D1 | Tỷ lệ tích và giá trị điểm | 1 điểm / 10.000đ tiền hàng; 1 điểm = 100đ khi đổi (hoàn 1%). Cấu hình được |
| D2 | Cơ sở tính điểm | Tiền hàng khách thực trả sau mọi giảm giá; không tính phí giao, phí khác. Đơn COD và trả trước như nhau |
| D3 | Khi nào điểm dùng được | Khi đơn hoàn tất (qua hạn đổi trả). Không cho dùng điểm chờ |
| D4 | Hạn điểm | 12 tháng từ khi khả dụng, theo lô; nhắc trước 14 ngày |
| D5 | Giới hạn đổi | Chỉ khách đăng nhập; tối thiểu 100 điểm; tối đa 50% tiền hàng sau khuyến mãi |
| D6 | Điểm đã đổi khi huỷ/trả | Huỷ cả đơn: trả lại hết. Huỷ một phần, trả hàng: trả lại phần phân bổ vào dòng đó, thành lô mới |
| D7 | Hạng và ngưỡng | Member 0đ (×1) · Silver 3.000.000đ (×1,2) · Gold 10.000.000đ (×1,5) · Diamond 30.000.000đ (×2), chi tiêu 12 tháng; giữ hạng tối thiểu 12 tháng |
| D8 | Quyền lợi hạng | Hệ số tích; nhóm khách của Core cho từng hạng (không ghi đè nhóm gán tay); điểm sinh nhật Silver 100 · Gold 200 · Diamond 500 |
| D9 | Đổi điểm lấy mã, hệ số theo thương hiệu/danh mục, chiến dịch nhân điểm | Để 1.1, sau khi 1.0 chạy thật |
| D10 | Đơn tại cửa hàng | Ngoài phạm vi; nhân viên cộng điểm tay có lý do. Mở lại khi có Integration API đơn tại cửa hàng |

## 11. Dữ liệu (plugin sở hữu)

```text
plg_loyalty_tiers(id, code, name, threshold_amount, earn_multiplier, customer_group_id NULL,
                  birthday_points, sort, lock_version, timestamps)
plg_loyalty_accounts(customer_id PK, tier_id, tier_since, available, pending, spend_12m,
                     lock_version, timestamps)                      -- bảng tóm tắt, tính lại được từ sổ
plg_loyalty_ledger(id, customer_id, type, points, status, order_id NULL, reference NULL,
                   tier_code NULL, actor NULL, reason NULL, meta json, created_at)
  unique(type, order_id, reference)                                 -- append-only (R17), chống ghi trùng theo event
plg_loyalty_lots(id, customer_id, source_entry_id, points, remaining, expires_at, timestamps)
                                                                    -- lô khả dụng: release, refund, adjust dương, bonus
```

- Sổ không bao giờ sửa hay xoá (R17, model chặn `updating`/`deleting`). Đổi điểm và hết hạn trừ `remaining` của lô (cũ trước) trong cùng transaction với dòng sổ; dòng trừ ghi các lô đã trừ trong `meta.lots` ([{lot, points}]) — một dòng sổ cho mỗi lần đổi/hết hạn, đúng khoá chống trùng. `vani:loyalty:verify` kiểm Σ lô = số dư khả dụng = Σ sổ.
- Không lưu dữ liệu cá nhân; chỉ `customer_id`. Khai báo `data.references` tới `customers.id`, `orders.id` trong `vanishop.json`.

## 12. Tiêu chí chấp nhận (khi làm)

1. Đơn 1.250.000đ hạng Silver tích 150 điểm chờ; hoàn tất → khả dụng, hạn 12 tháng. Event phát lại không ghi lần hai.
2. Huỷ cả đơn huỷ điểm chờ và trả lại điểm đã đổi. Huỷ một phần / trả một dòng thu hồi đúng tỷ lệ; số dư không bao giờ âm.
3. Quote và đặt hàng cùng số tiền giảm; giảm không vượt X% tiền hàng, không đụng phí giao; nhập vượt thì dùng mức tối đa.
4. Hai đơn đặt đồng thời của một khách không cùng tiêu một số điểm (concurrency test MySQL).
5. Khách vãng lai không thấy ô dùng điểm; khách đăng nhập thấy số dư và mức tối đa (K2) — cả Blade và Storefront API.
6. Lên hạng gán nhóm khách của hạng; khách đang ở nhóm gán tay giữ nhóm. Giá thành viên áp dụng qua bảng giá của Core.
7. Lô quá hạn hết hạn theo FIFO; nhắc trước 14 ngày chỉ gửi khách đồng ý nhận tin.
8. Gộp hồ sơ chuyển điểm; ẩn danh đưa điểm về 0 và giữ sổ.
9. Nhân viên cộng/trừ điểm từ trang khách (K1), bắt buộc lý do, có audit; không quyền `loyalty.adjust` thì không thấy thao tác.
10. `vani:loyalty:verify` khớp sổ và số dư sau toàn bộ kịch bản trên. Contract test cho K1, K2; snapshot cập nhật.
