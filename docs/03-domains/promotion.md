# Promotion

> Trạng thái: **Partially Implemented**. Theo [ADR-028](../19-adr/ADR-028-single-store-brand-as-catalog.md), khuyến mãi thuộc phạm vi toàn cửa hàng; giới hạn theo brand (nếu có) là rule điều kiện, không phải data scope.
>
> **Đã có:** module `modules/Promotion`: `promotions` (phạm vi cửa hàng, priority, `exclusive`/`combinable`, cần voucher hay tự động, giới hạn lượt, ngân sách, khung giờ, `lock_version`), `promotion_rules` (rule của plugin), `vouchers` (mã chữ hoa duy nhất, giới hạn lượt, hết hạn, bật/tắt), `promotion_usages`; `PromotionEngine` (đánh giá chỉ đọc; `recordUsage` bằng UPDATE có điều kiện; `revertUsage` idempotent), action theo sản phẩm, đơn và phí giao (`ShippingPromotionAction`, Extension API 1.58.0), extension point `PromotionRule` / `PromotionAction`, giá sàn theo trần giảm của cửa hàng (mặc định 50%), Admin khuyến mãi/voucher cấp cửa hàng, concurrency test voucher.
>
> **Khác thiết kế:** mỗi khuyến mãi **một action** (cột `action_type` + `action_config`). **Cấu hình:** Admin nhập JSON cho rule và action do plugin cung cấp ([commerce-kernel](../02-architecture/commerce-kernel.md)).

## 1. Trách nhiệm

| Core (`modules/Promotion`) | Plugin (ví dụ `vani.promotion-rules`) |
|---|---|
| Mô hình promotion: phạm vi, thời gian, ưu tiên, stacking, ngân sách, giới hạn lượt | Điều kiện theo sản phẩm, **brand**, bộ sưu tập, danh mục, đơn đầu tiên hoặc nhóm khách |
| Voucher: mã, sinh hàng loạt, giới hạn lượt, gán khách | Hành động đặc thù: tặng quà, đồng giá combo |
| `PromotionEngine`: đánh giá rule, áp action, chống chồng, phân bổ | Admin UI cho rule của plugin |
| Action giảm số tiền hoặc phần trăm trên dòng hoặc đơn, contract giảm phí giao | `buy_x_get_y`, `free_shipping` |
| Ghi nhận sử dụng (usage) atomic, hoàn lượt khi huỷ đơn | |
| `PromotionCalculator` trong totals pipeline | |

Không viết từng loại khuyến mãi vào Order/Checkout service (rule R1).

## 2. Contract

- [`PromotionRule`](../../modules/Promotion/Contracts/PromotionRule.php) dùng tag `vani.promotion.rules`. `evaluate($context, $config, $candidates)` trả về tập dòng đủ điều kiện. Các rule được áp lần lượt lên kết quả của rule trước.
- [`PromotionAction`](../../modules/Promotion/Contracts/PromotionAction.php) dùng tag `vani.promotion.actions`. `apply($remaining, $config, $currencyCode)` đề xuất giảm giá dưới dạng `Money` dương theo khoá dòng. Action cần số lượng hoặc sản phẩm triển khai `ContextualPromotionAction`. Action giảm phí giao triển khai `ShippingPromotionAction`.
- Cả rule và action cung cấp `type()`, `label()` và `validateConfig()`. Action có thể triển khai `DescribesPromotionActionConfig` để hiển thị JSON mẫu trong Admin. Rule hoặc action có số tiền trong cấu hình phải triển khai [`MonetaryPromotionConfig`](../../modules/Promotion/Contracts/MonetaryPromotionConfig.php) (§3, Tiền tệ).
- [`PromotionContext`](../../modules/Promotion/Contracts/Data/PromotionContext.php) chứa khách, tiền tệ, các dòng đã chọn, mã voucher, thời điểm và thuộc tính do plugin bổ sung. Bước phí giao truyền thêm phương thức và phí đã được báo.

## 3. Dữ liệu (Core)

```
promotions(id, name, status, starts_at, ends_at, priority, stacking[exclusive|combinable],
           requires_voucher, action_type, action_config, currency_code NULL, usage_limit NULL, usage_count,
           budget_amount NULL, budget_used_amount, lock_version)
promotion_rules(promotion_id, rule_type, config json)          -- rule_type do plugin đăng ký
vouchers(id, promotion_id, code UNIQUE, usage_limit, used_count, expires_at, status)
promotion_usages(promotion_id, voucher_id NULL, order_id, customer_id NULL, discount_amount, status[applied|reverted])
```

### Tiền tệ ([ADR-061](../19-adr/ADR-061-cross-border-markets.md))

- `currency_code` null = áp cho mọi tiền tệ; có giá trị = chỉ áp cho đơn bằng tiền tệ đó. Số tiền không bao giờ tự quy đổi: muốn giảm 50.000 ₫ và $5 thì tạo hai khuyến mãi.
- Khuyến mãi có số tiền luôn có tiền tệ. "Có số tiền" gồm ngân sách, và action hoặc rule trả `true` ở `MonetaryPromotionConfig::usesMoney()`. Không chọn thì `PromotionService::save()` gắn tiền tệ cửa hàng.
- Khuyến mãi tự động khác tiền tệ bị bỏ qua; mã khác tiền tệ bị từ chối với lý do `currency_mismatch` và không giữ chỗ loại mã.
- Ngân sách chỉ tính đơn cùng tiền tệ, lượt dùng tính mọi đơn. Đổi tiền tệ của khuyến mãi thì ngân sách đã dùng tính lại từ `promotion_usages`.
- Form Admin hiện ô "Tiền tệ áp dụng" khi có thị trường dùng tiền tệ thứ hai.

Nếu rule hoặc action thuộc plugin đang tắt, engine bỏ qua khuyến mãi. Engine ghi log khi khuyến mãi dùng rule chưa đăng ký.

## 4. Flow đánh giá

```mermaid
flowchart LR
    A[PromotionContext] --> B[Lấy promotion đang hiệu lực<br/>của cửa hàng]
    B --> C[Lọc theo voucher, thời gian,<br/>giới hạn lượt, ngân sách]
    C --> D[Rule.evaluate]
    D --> E[Sắp theo priority;<br/>áp stacking]
    E --> F[Action đề xuất giảm theo dòng<br/>hoặc phí giao]
    F --> G[Kiểm tra giá sàn, phí còn lại<br/>và ngân sách]
    G --> H[Ghi nhận mức giảm trong kết quả]
```

Ba class trong `modules/Promotion/Application`, sau contract `PromotionEngine`:

| Class | Việc |
|---|---|
| `PromotionCandidates` | Chọn khuyến mãi được xét (B, C) và lý do từ chối mã. Khuyến mãi tự động lọc khoảng bắt đầu–kết thúc ngay ở SQL, nên khuyến mãi đã kết thúc không làm chậm giỏ và checkout |
| `PromotionEvaluator` | Áp rule, stacking, action, giá sàn (D–H); `recheck` khi huỷ một phần |
| `PromotionUsageLedger` | Ghi, trả và điều chỉnh lượt dùng, ngân sách (§5) |

- **Stacking**: `exclusive` có priority cao nhất thắng và dừng; `combinable` cộng dồn theo thứ tự priority, mỗi action tính trên giá **sau** action trước. Từ 0.5.194 `exclusive` chỉ chặn **trong cùng loại**: ưu đãi tiền hàng độc quyền không chặn ưu đãi phí giao và ngược lại.
- **Kết hợp mã** (0.5.194, Owner duyệt): chỉ hai loại mã — giảm giá sản phẩm (`VoucherRejection::TYPE_PRODUCT`, action thường) và giảm phí giao (`TYPE_SHIPPING`, action là `ShippingPromotionAction`). Mỗi loại tối đa **một** mã, mỗi đơn tối đa **hai** mã khác loại. Mã cùng loại thứ hai bị từ chối `duplicate_type` — mã đứng trước trong danh sách giữ chỗ (mã hỏng vì không tồn tại/hết hạn/hết lượt… không giữ chỗ), không tự thay; khách đổi mã có chủ đích (Blade: "Đổi sang mã này", `replace`; API: `PUT /vouchers` cả danh sách). Luật ở engine (`PromotionCandidates::accept()`) nên áp như nhau cho Storefront API, Blade, ví mã và đặt hàng. Giá tự động (flash sale, giá đặc biệt — Pricing) và khuyến mãi không cần mã **không** tính vào giới hạn mã; cộng dồn với chúng theo `stacking` và trần giảm. Báo giá xác thực lại mã mỗi lần giỏ, địa chỉ, phương thức giao đổi; đặt hàng với mã không còn dùng được → `422 checkout.voucher_rejected` (không tự bỏ mã).
- **Mã không dùng chung khách nhập** (0.5.191): khuyến mãi `exclusive` cần mã bị chặn vì đã có khuyến mãi khác được áp thì được tính riêng; giảm tiền hàng **nhiều hơn** tổng đang áp thì thay thế toàn bộ (có lợi cho khách), không thì bị từ chối với lý do `not_combinable` (câu riêng cho khách). Mã đủ điều kiện nhưng không xét vì khuyến mãi độc quyền đã dừng cũng nhận `not_combinable`. Chỉ ở bước tiền hàng. Mã thay thế ghi các khuyến mãi bị thay (`AppliedPromotion::$displaced` → `order_adjustments.meta.displaced`, 0.5.198).
- **Kẹp trần có giải thích** (0.5.198): khuyến mãi bị kẹp theo trần giảm/giá sàn ghi số action đề xuất (`AppliedPromotion::$requested` → `order_adjustments.meta.requested_amount`); Admin → chi tiết đơn hiện "đề xuất X, chỉ áp Y". Từ 0.5.199 số đề xuất lưu theo dòng (`order_lines.meta.promotions_requested`, cùng mốc số lượng với `meta.promotions`) nên huỷ một phần tính lại theo số lượng còn lại; khuyến mãi bị thu hồi trên dòng thì bỏ số đề xuất của dòng. Khách thấy câu giải thích ở báo giá (`adjustments[].note`).
- **Khuyến mãi tự động bị bỏ qua** (0.5.199): đủ điều kiện nhưng giảm 0 vì mọi dòng đã chạm trần (`discount_cap`) hoặc vượt ngân sách (`budget_exhausted`) → `PromotionResult::$skipped`, lưu `orders.meta.pricing_trace.skipped_promotions`. Khách chỉ thấy `discount_cap` (`skipped_promotions` ở giỏ/báo giá).
- **Ngưỡng đơn tối thiểu** (0.5.192): `PromotionContext::$priorDiscounts` mang phần đã giảm trên từng dòng **trước** khuyến mãi đang xét (khuyến mãi tiền hàng xét trước; ở bước phí giao là toàn bộ giảm tiền hàng); `PromotionLine::$subtotal` luôn là thành tiền theo giá bán, trước mọi giảm giá dòng. Rule `min_order_subtotal` mặc định tính **sau giảm** (đúng số khách trả), tuỳ chọn `basis: before_discount` theo từng khuyến mãi. Mã của `vani.coupon-code` (priority 0) xét sau cùng nên thấy đủ các khoản giảm tự động.
- **Gợi ý suýt đạt** (0.5.193): `PromotionResult::$hints` (`PromotionHint`: khuyến mãi, `target` `merchandise`/`shipping`, `shortfall`, câu cho khách) — khuyến mãi **tự động** chưa áp dụng vì rule báo thiếu tiền (`ExplainsIneligibility` có `shortfall`); `nearestHint($target)` lấy khoản thiếu nhỏ nhất. Storefront đưa ra `promotion_hints` + `shipping_discount` ở giỏ và báo giá. Miễn phí giao theo ngưỡng là khuyến mãi tự động `free_shipping` + `min_order_subtotal` (thay `free_over` của `vani.shipping-flat-rate`, 1.3.0); thanh tiến độ ở `vani.promotion-rules` (đặc tả `vanishop-plugins/PromotionRules/SPEC.md`).
- **Giá sàn**: tổng giảm của một dòng không vượt trần giảm của cửa hàng. Nguồn duy nhất: Admin → Cài đặt → Bán hàng & thuế → Mức giảm tối đa (%), đọc qua `DiscountCap::basisPoints()`; để trống = mặc định theo nước của cửa hàng (`SettingDefaults`, Việt Nam 50%), không có thì không giới hạn; 100 = không giới hạn. Áp cho cả hàng tặng: "Mua X tặng Y" 100% với trần 50% thì món tặng chỉ giảm nửa giá, form khuyến mãi cảnh báo khi mức giảm (`basis_points`) cao hơn trần ([vietnam-localization §6](vietnam-localization.md)).
- Kết quả lưu vào `order_adjustments` (snapshot: mã promotion, tên, số tiền, dòng áp dụng).

## 5. Transaction và concurrency

- Đánh giá khi xem giỏ/checkout: **không** ghi gì.
- Trong `PlaceOrder`: đánh giá lại → `promotion_usages` insert + `vouchers.used_count` tăng bằng `UPDATE … SET used_count = used_count + 1 WHERE id = ? AND (usage_limit IS NULL OR used_count < usage_limit)`; không có dòng nào được cập nhật thì báo lỗi `promotion.voucher_exhausted` và rollback.
- Ngân sách: tương tự, `budget_used_amount + x <= budget_amount` trong câu `UPDATE` có điều kiện.
- Flash sale đông khách: **Redis counter chưa triển khai**. Tính đúng hiện dựa vào transaction MySQL và cập nhật quota/lượt có điều kiện; chưa có số đo tải staging để kết luận về năng lực throughput.
- Cùng transaction huỷ toàn bộ đơn, Ordering chuyển usage sang `reverted` và trả lượt voucher qua `PromotionEngine` (idempotent theo `order_id`).
- **Huỷ một phần (0.3.31)**: `adjustUsage` đưa `promotion_usages.discount_amount` + ngân sách về giảm giá còn trên đơn. Khách bớt hàng → `recheck` (chỉ rule đánh dấu `CartContentRule`, áp lại action theo thứ tự đã áp, không xét trạng thái/lượt/ngân sách hiện tại; từ 0.5.238 action và rule lấy từ `promotion_usages.recheck_config` lưu lúc đặt cho mọi khuyến mãi tiền hàng, nên Admin sửa khuyến mãi không đổi đơn đã đặt — đơn đặt trước 0.5.238 chưa có dữ liệu này thì dùng cấu hình hiện tại; từ 0.5.242 trần giảm giá lúc đặt lưu cùng chỗ, `max_discount_bp`, đơn đặt trước đó dùng trần hiện tại) để Ordering thu hồi phần không còn đủ điều kiện ([order §2.1](../09-order/order.md)). Rule plugin chỉ phụ thuộc dòng hàng nên `implements CartContentRule`; rule phụ thuộc lịch sử khách/thời điểm/nguồn thì không.

## 5.0 Action theo ngữ cảnh và khuyến mãi do plugin quản lý (Implemented)

- `ContextualPromotionAction` (mở rộng `PromotionAction`): `applyInContext(PromotionContext, $remaining, $config)` nhận số lượng, đơn giá và sản phẩm của từng dòng. Evaluator và `recheck()` gọi hàm này thay cho `apply()`; kết quả vẫn bị kẹp theo số tiền còn lại và giá sàn.
- `ManagedPromotions`: plugin tạo/cập nhật khuyến mãi qua `sync(owner, key, ManagedPromotion)`, cùng validate rule/action, audit, lock version như Admin. Cột `promotions.managed_by`, `managed_key`, `managed_route`. Admin → Khuyến mãi hiện nhãn "Plugin", form chỉ xem, không xoá được; `remove()` xoá khi chưa có lượt dùng, đã dùng thì chuyển sang tắt để giữ lịch sử đơn.
- Tham chiếu: `vani.bundles` — mỗi combo là một khuyến mãi cộng dồn với rule `bundle_complete` (`CartContentRule`) và action `bundle_percent` (giảm cho số bộ đủ món, SKU rẻ nhất trước).

### Loại ưu đãi trong Admin

| Loại | Phạm vi | Cách tính |
|---|---|---|
| `amount_off_product` | Sản phẩm / bộ sưu tập | `amount` trên mỗi đơn vị đủ điều kiện |
| `amount_off_order` | Đơn | `amount` một lần, phân bổ trên toàn bộ tiền hàng |
| `percent_off_product` | Sản phẩm / bộ sưu tập | `basis_points` trên số tiền còn lại của từng dòng đủ điều kiện, có thể giới hạn bằng `max_amount` |
| `percent_off_order` | Đơn | `basis_points` trên tổng tiền hàng còn lại, có thể giới hạn bằng `max_amount`; làm tròn một lần rồi phân bổ |
| `buy_x_get_y` | Sản phẩm / giỏ | Plugin chọn các đơn vị Y rẻ nhất có thể nhận sau khi dành đủ đơn vị X |
| `free_shipping` | Giao hàng | Plugin giảm hết phí của phương thức đủ điều kiện đã được chọn |

Với giảm theo sản phẩm, dùng các rule `in_products` hoặc `in_collections` của plugin để giới hạn dòng nhận ưu đãi. Với giảm trên đơn, các rule quyết định đơn có đủ điều kiện. Engine phân bổ giảm trên toàn bộ tiền hàng và dồn phần vượt giá sàn của một dòng sang các dòng còn đủ dư địa. `amount_off` chia một khoản `amount` cho các dòng đủ điều kiện (`vani.coupon-code` dùng).

Phí giao được báo sau khi tính giảm tiền hàng, nên ưu đãi tiền hàng có thứ tự trước ưu đãi giao hàng. Trong mỗi bước dùng priority như thường lệ. Độc quyền chỉ chặn trong cùng loại (§4): ưu đãi tiền hàng độc quyền không chặn ưu đãi phí giao, ưu đãi phí giao độc quyền chỉ xét với ưu đãi phí giao khác. Mức giảm phí giao dùng chung quy trình kiểm voucher, giới hạn lượt và ngân sách. Có thể gắn voucher phí giao vào giỏ trước khi chọn phương thức hoặc nhập địa chỉ. Checkout kiểm tra lại theo cước thực tế. Đơn lưu phí giao sau giảm và một dòng điều chỉnh có `meta.target = shipping`. Huỷ một phần giữ phí giao đã chốt. Huỷ toàn đơn hoàn lượt và ngân sách.

## 5.1 Campaign (Implemented, 0.3.36)

Campaign gói **khuyến mãi + bảng giá sale/thành viên** chạy chung một lịch (vd. "Sale 11.11"). Admin → Khuyến mãi → Campaign.

- `campaigns` (mã, tên, `starts_at`/`ends_at`, `status` `draft`/`active`/`stopped`); `promotions.campaign_id`; `campaign_price_lists` (bảng giá thuộc tối đa một campaign).
- **Campaign sở hữu lịch:** khi lưu/kích hoạt/dừng, lịch và trạng thái được ghi xuống từng thành viên — khuyến mãi trực tiếp, bảng giá qua `Pricing\Contracts\PriceListSchedule` (không gắn được bảng giá `base`). Thành viên tự kiểm tra khung giờ khi tính giá/khuyến mãi, không có job định kỳ.
- Nháp → thành viên tắt. Kích hoạt → bật theo lịch (trạng thái hiển thị: Sắp chạy / Đang chạy / Đã kết thúc). **Dừng ngay** → mọi thành viên tắt tức thì, campaign không sửa/bật lại được. Chỉ xoá được campaign nháp (thành viên được tách ra).
- Gắn bảng giá cần thêm quyền `pricing.manage`; người chỉ có `promotion.manage` sửa campaign không đụng danh sách bảng giá.
- **Báo cáo** ở tab Kết quả của trang campaign, do plugin `vani.reports` góp vào: số đơn dùng khuyến mãi **hoặc** mua theo bảng giá của campaign (`OrderStatistics::orderIdsWithPriceLists`, mỗi đơn đếm một lần), doanh thu, tổng giảm khuyến mãi, số khách, đơn huỷ. Không cài plugin thì trang campaign không có tab này.
- Tách thành viên khỏi campaign không đổi trạng thái của thành viên đó.
- Khuyến mãi do plugin quản lý (`ManagedPromotions`) không gắn được vào campaign của Admin: campaign ghi lịch và trạng thái xuống thành viên, sẽ vòng qua chặn "chỉ plugin sửa".

## 5.2 Lượt mỗi khách, mã riêng, giảm tối đa, trần theo giá gốc (Implemented, 0.5.109)

- **Lượt mỗi khách.** Báo giá checkout của khách vãng lai tra SĐT để kiểm lượt đã dùng. Vượt giới hạn trả `customer_limit`. Khi đặt đơn, `recordUsage` tăng bộ đếm có điều kiện trong transaction để xử lý hai đơn đồng thời. Huỷ đơn hoàn lượt. Điều kiện theo khách (đơn đầu tiên, nhóm khách, tag, mã riêng) chỉ xét khách **đã đăng nhập**, giống nhau ở báo giá và lúc đặt; khách vãng lai không đủ điều kiện dù SĐT đã có hồ sơ. Gộp hồ sơ chuyển voucher riêng và cộng bộ đếm của hai hồ sơ.
- **Mã riêng:** `vouchers.customer_id` — chỉ khách đó dùng được; khách khác/chưa đăng nhập nhận `not_owner`. Contract `Vouchers` cho plugin phát mã (mã chào mừng, ví voucher). Admin hiện cột "Khách" (id; tên do plugin hiện).
- **Giảm tối đa:** `percent_off_product.max_amount` kẹp tổng giảm của khuyến mãi, chia lại theo tỷ trọng dòng.
- **Trần theo giá gốc:** `PromotionLine::$compareAt` (giá gạch khi dòng có giá từ bảng giá sale/thành viên hoặc giá gốc nhập tay). Trần của dòng = `max_bp × giá gốc × số lượng`, trừ phần đã giảm bằng giá (giá gốc − giá bán) — flash sale −50% thì không giảm thêm khi trần 50%. Dòng không có giá gạch: như cũ.
- **Giải thích:** rule implement `ExplainsIneligibility` trả `Ineligibility` (câu, số tiền thiếu); voucher bị từ chối vì rule đó mang `hint`/`shortfall`. Storefront trả `message` = gợi ý hoặc câu theo lý do.
- **Xem trước mã:** `Checkout\Contracts\VoucherPreview::forCart()` chạy totals pipeline cho từng mã (tối đa 50), cùng khuyến mãi tự động; dùng cho ví voucher của `vani.coupon-code`.

## 5.3 Lịch lặp theo tuần (Implemented, 0.5.116)

Khuyến mãi, bảng giá sale/thành viên và campaign có thêm **lịch lặp** (`WeeklySchedule`): tối đa 3 khung, mỗi khung là các ngày trong tuần + giờ bắt đầu/kết thúc theo giờ cửa hàng, luôn nằm trong khoảng bắt đầu–kết thúc của đối tượng. Ví dụ "Sale cuối tuần tháng 12" = 01/12–31/12 + khung T7, CN 00:00–00:00; "Giờ vàng" = khung mọi ngày 12:00–14:00. Campaign ghi lịch lặp xuống thành viên. Cache trang hết hạn ở mốc mở/đóng kế tiếp.

## 5.4 Campaign do plugin quản lý (Implemented, 0.5.118)

`Campaigns::sync(owner, key, ManagedCampaign)`: plugin (vd. `vani.pricing-campaign`) tạo campaign của mình, thành viên gồm bảng giá do plugin quản lý (`ManagedPriceLists`) và khuyến mãi của Admin hoặc của chính plugin; bảng giá, khuyến mãi của plugin khác bị từ chối. Admin → Campaign hiện chỉ xem, liên kết sang plugin; báo cáo campaign dùng chung.

## 6. Ví dụ plugin rule

Rule tham chiếu: InBrandsRule (`vanishop-plugins/PromotionRules/Domain/Rules/InBrandsRule.php`) (`in_brands`). `evaluate()` nhận `PromotionContext`, cấu hình dạng mảng và tập dòng còn đủ điều kiện; trả tập đó hoặc `Eligibility::none()`.

### 6.1 Rule "thuộc brand"

Rule `in_brands` (plugin `vani.promotion-rules`, Implemented) nhận danh sách id thương hiệu (`brand_ids`; slug đổi được nên không dùng), trả `Eligibility` gồm các dòng thuộc thương hiệu được chọn. Ví dụ "giảm 20% toàn bộ Urbanx" = promotion tự động + rule `in_brands` + action `percent_off_product`. Không cần phạm vi brand trong Core.

## 7. Kiểm thử

- Unit: engine với rule/action giả, stacking, giá sàn, phân bổ (bảo toàn tổng).
- Contract test cho `PromotionRule`/`PromotionAction` (plugin phải pass).
- Concurrency: 100 request dùng voucher `usage_limit = 10` → đúng 10 đơn thành công.
- Feature: huỷ đơn hoàn lượt voucher đúng một lần.
