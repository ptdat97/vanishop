# Cart & Checkout

> Trạng thái: **Cart Completed trong phạm vi hiện tại**, **Checkout Partial** — xem [status](../00-overview/status.md) và [go-live gate](../20-roadmap/roadmap.md#5-go-live-gate).
>
> **Cart đã có:** module `modules/Cart` (`carts`, `cart_lines`), contract `Carts` (create, view, addLine cộng dồn, updateLine, removeLine, merge), lỗi công khai `CartRejected` (mã `cart.*`), giới hạn số lượng/dòng (`vanishop.cart.*`), giá chụp khi thêm + cờ `price_changed`, cờ `insufficient_stock`/`unavailable` trên dòng, `subtotal` theo giá hiện tại, hook `vani.cart.validate_line`, event `CartUpdated`, dọn giỏ bỏ quên bằng `model:prune` (`Cart` là `MassPrunable`, hằng ngày), Storefront API `/carts`. Định danh giỏ: [ADR-022](../19-adr/ADR-022-guest-cart-token.md).
>
> **Đã có (Cart):** gắn với khách hàng và gộp giỏ khi đăng nhập, `CartAbandoned`, trang giỏ native cùng giỏ mini. Chi tiết hành vi ở §1.
>
> **Checkout đã có:** module `modules/Checkout`, contract `Checkout` (`quote`, `placeOrder`), totals pipeline, `CoreCheckoutValidator`, hook checkout, `PlaceOrder` một transaction + `Idempotency-Key` + `expected_total` ([ADR-023](../19-adr/ADR-023-stateless-checkout.md)). Thuế, phí giao hàng và phương thức thanh toán được cung cấp qua extension points/plugin hệ thống; giỏ nhiều brand vẫn tạo một đơn.
>
> **Giới hạn hiện tại:** chưa có cổng thanh toán online; hãng vận chuyển nhập tay hoặc bằng file ([ADR-033](../19-adr/ADR-033-out-of-scope.md) mục 8). Các giới hạn go-live được theo dõi trong [roadmap](../20-roadmap/roadmap.md).

## 1. Cart

| Mục | Thiết kế |
|---|---|
| Phạm vi | Một giỏ cho cửa hàng, chứa sản phẩm **mọi brand**, đặt thành **một đơn** ([ADR-028](../19-adr/ADR-028-single-store-brand-as-catalog.md)); không gắn giỏ với channel |
| Định danh | `public_id` (ULID) + token bí mật (header `X-Vani-Cart-Token`; native: cookie HttpOnly), server chỉ lưu `sha256` ([ADR-022](../19-adr/ADR-022-guest-cart-token.md)) |
| Dòng giỏ | `variant_id`, `quantity`, `selected`, `unit_price_snapshot` (giá lúc thêm, để cảnh báo "giá đã đổi"), `meta` |
| Chọn dòng (0.3.64) | `selected` mặc định true; `select`/`deselect`/`selectOnly` dưới cùng khoá giỏ. Checkout chỉ lấy dòng đã chọn (khuyến mãi, phí, thuế tính trên phần đó); dòng `unavailable` không tính là đã chọn; dòng chưa chọn không chặn thanh toán. Sau khi đặt, `markOrdered` xoá dòng đã vào đơn — giỏ chỉ `converted` khi hết dòng; dòng còn lại được chọn lại và mã giảm giá của giỏ bị gỡ (đã dùng cho đơn vừa đặt). Thêm lại dòng đã bỏ chọn → chọn lại |
| Mua ngay | `buyNow` = thêm dòng + chỉ chọn riêng dòng đó, cùng một lần khoá; dòng khác ở lại giỏ (bỏ chọn) |
| Gộp giỏ | Khi đăng nhập: cộng dồn số lượng, kẹp theo giới hạn dòng và ATS — ATS tính trên tổng của variant ở mọi dòng (khác tuỳ chọn), như khi thêm vào giỏ (không giảm dòng sẵn có của giỏ đích); dòng nhận thêm hàng qua hook `vani.cart.validate_line`, bị plugin chặn thì giữ nguyên, bỏ dòng không còn bán, giỏ nguồn → `merged`, phát `CartUpdated` |
| Tiền tệ | Một giỏ một tiền tệ ([ADR-061 §4](../19-adr/ADR-061-cross-border-markets.md)). Đổi thị trường: `Carts::useCurrency()` khoá giỏ, tính lại mọi dòng; dòng chưa có giá ở tiền tệ mới ở lại giỏ với `not_in_market`, không được chọn. Mã giảm giá giữ nguyên, kiểm lại lúc đặt. Gộp hai giỏ khác tiền tệ: theo giỏ đích |
| Giới hạn | Tối đa 20/variant, 50 dòng/giỏ (Admin → Cài đặt → Bán hàng & thuế) |
| Đồng thời | Mọi thay đổi khoá dòng `carts` (`FOR UPDATE`) → nhiều tab cùng sửa không mất cập nhật (concurrency test) |
| Không giữ hàng | Giỏ **không** reserve tồn (tránh khoá hàng ảo); reserve chỉ xảy ra trong `PlaceOrder` |
| Hết hạn | 30 ngày không hoạt động; job dọn dẹp |
| Giữ giỏ khách vãng lai | Khoá giỏ ở phiên web, kèm cookie mã hoá `vani_cart` (HttpOnly, `SameSite=Lax`) sống bằng `cart.ttl_days` (Admin → Cài đặt, mặc định 30 ngày) và gia hạn khi khách thêm hàng. Phiên hết hạn (`SESSION_LIFETIME`, 120 phút) thì giỏ lấy lại từ cookie; đăng nhập hoặc đặt hàng xong thì xoá cookie |
| Giỏ bỏ quên | Event `CartAbandoned` (ngưỡng ở Admin → Cài đặt → Bán hàng, mặc định 60 phút; một lần mỗi đợt không hoạt động), plugin `vani.abandoned-cart` gửi email nhắc; ngay trước khi gửi hỏi lại `AbandonedCarts::isStillAbandoned()`: khách đã sửa giỏ, bỏ hết hàng hoặc đặt đơn thì không nhắc |

### Link giỏ dựng sẵn

> Trạng thái: **Implemented** (chưa phát hành). Code: `Storefront\Application\CartLink`.

Nhân viên chọn món, số lượng, một mã giảm giá ở Admin → **Khách hàng → Link giỏ hàng**, rồi gửi link cho khách. Khách xem, tự bấm thêm vào giỏ và tự đặt đơn ([ADR-033](../19-adr/ADR-033-out-of-scope.md) mục 6).

| Mục | Quy tắc |
|---|---|
| Dạng link | `/gio-hang/link?items=<variant_id>:<số lượng>,…&voucher=<mã>`, tối đa 10 món. Danh sách nằm trọn trong link, server không lưu: không có danh sách link để quản lý hay thu hồi |
| Mở link | Chỉ hiện món với giá và tồn hiện tại; không tạo, không đổi giỏ, không giữ hàng, không cho lập chỉ mục |
| Thêm vào giỏ | Giỏ có **ít nhất** số lượng trong link: món đã có đủ thì giữ nguyên, thiếu thì thêm phần thiếu, nên bấm hai lần không nhân đôi |
| Món không thêm được | Hết hàng, ngừng bán hoặc chưa bán ở thị trường của khách: bỏ qua, nêu tên và lý do; các món khác vẫn vào giỏ |
| Giá và mã | Link không mang giá. Mã được kiểm như khi khách tự nhập; Admin báo trước nếu mã chưa dùng được cho khách vãng lai với các món đã chọn |
| Quyền | `storefront.cart_links`, có sẵn trong vai trò mẫu Vận hành đơn và Marketing |

Bất biến: [BB08](../07-database/database.md#2-danh-mục-bất-biến). Chỉ thêm được biến thể đang bán.

## 2. Totals pipeline

Tổng tiền là kết quả của chuỗi **calculator** có thứ tự. Mỗi calculator sinh **adjustment** truy vết được.

```mermaid
flowchart LR
    A[Subtotal · 100] --> B[Giảm tiền hàng · 200]
    B --> C[Calculator plugin · 300–399]
    C --> D[Chọn cước và áp ưu đãi phí giao · 500]
    D --> P[Phí dịch vụ · 600]
    P --> F[Hook totals]
    F --> G[Guard · 790]
    G --> E[Tách thuế · 800]
```

- [`TotalsCalculator`](../../modules/Checkout/Contracts/TotalsCalculator.php) trả về `TotalsContext` mới. [`TaxCalculator`](../../modules/Checkout/Contracts/TaxCalculator.php) trả thuế suất và số tiền thuế theo khoá dòng sau khi tính giảm giá.
- Ưu đãi tiền hàng cấp đơn được phân bổ xuống dòng. Ở bước giao hàng, Checkout chọn phương thức từ danh sách báo cước rồi áp `ShippingPromotionAction` nếu đủ điều kiện. Báo giá hiển thị phí sau giảm trên phương thức đã chọn. [Promotion](promotion.md)
- **Phí dịch vụ** (0.5.185): bước `fees` gom phí từ [`FeeProvider`](../../modules/Checkout/Contracts/FeeProvider.php) (tag `vani.checkout.fees`) — phụ thu theo tuỳ chọn dòng (khắc tên × số lượng) hoặc phí cả đơn (gói quà). Phí ≤ 0, khác tiền tệ, gắn dòng không có, trùng mã trên cùng dòng, hoặc provider lỗi → bỏ và ghi log. Khuyến mãi không giảm vào phí; ngưỡng miễn phí giao vẫn theo tiền hàng. Thuế đã gồm trong phí: phí gắn dòng theo thuế suất của dòng, phí cả đơn theo thuế suất `TaxCalculator` trả cho một dòng ảo mang số tiền phí (VAT một mức → thuế suất chung).
- **Thuế của phí giao** (Owner, 2027-01-02, thay quyết định 2026-12-30): phí giao và hàng hoá là hai khoản chịu thuế riêng. `TaxCalculator::shippingRateBp()` trả thuế suất của phí giao; phí đã gồm thuế nên tổng khách trả không đổi, `tax_amount` gồm cả phần thuế này. Đơn chụp thuế suất ở `orders.shipping_tax_rate_bp`; sửa phí giao thì thuế tính lại theo thuế suất đó. `vani.tax-vn-vat` đặt thuế suất riêng cho hàng và phí giao, mặc định đều 10%.
- Guard (0.5.190: chạy trước thuế) kẹp giảm giá dòng trong khoảng 0 đến thành tiền dòng **và** trong trần giảm của cửa hàng (`DiscountCap`, tính như engine khuyến mãi: trần × giá gốc − phần đã giảm bằng giá), đưa phí giao âm về 0 — áp cho cả calculator plugin và hook `vani.service.checkout.totals`, vốn không qua engine khuyến mãi. Plugin tự giảm giá đọc trước số còn giảm được của dòng qua contract `DiscountAllowance::remaining()` (chốt chặn dùng cùng phép tính). `grandTotal` bằng tổng thành tiền các dòng sau giảm cộng phí giao sau ưu đãi cộng phí dịch vụ. `Adjustment` lưu chi tiết để truy vết mức giảm. Dòng bị guard cắt giữ số đề xuất (`TotalsLine::$requestedDiscount`, 0.5.198) → `order_lines.meta.pricing_trace.guard` = `{requested, allowed}`; cùng `pricing_trace.price` (vì sao có giá bán, `PriceDecision`) là decision trace của dòng đơn.
- Đơn lưu phí ở `order_fees` (gắn `order_line_id` hoặc cả đơn) và tổng ở `orders.fee_amount`. Huỷ một phần dòng → phí gắn dòng giảm theo tỷ lệ số lượng huỷ (`cancelled_amount`), phí cả đơn giữ nguyên. Trả hàng chỉ hoàn phí `refundable` của dòng, theo tỷ lệ số lượng trả (mặc định không hoàn). Đơn thay thế của đổi hàng không có phí.

Báo giá và đặt đơn dùng chung `TotalsPipeline`. Xem thứ tự từ mã đang chạy bằng `php artisan vani:flows checkout.quote` hoặc `php artisan vani:flows checkout.place_order`. `vani:plugin:doctor` cảnh báo nếu calculator của plugin trùng mã hoặc có priority ngoài dải 300–399.

## 3. Checkout flow

1. **Liên hệ**: SĐT (bắt buộc), email (tuỳ chọn), họ tên.
2. **Nhận hàng**: địa chỉ 2 cấp ([vietnam-localization](vietnam-localization.md)) (nhận tại cửa hàng: [không làm khi chưa có nhu cầu thật](../20-roadmap/reference-parity-refactor.md#không-làm-chỉ-xét-lại-khi-cửa-hàng-gặp-nhu-cầu-thật)).
3. **Vận chuyển**: lựa chọn từ carrier đang bật + filter `vani.checkout.shipping_options`.
4. **Thanh toán**: danh sách `PaymentGateway` có `isAvailable()` + filter `vani.checkout.payment_methods`.
5. **Trường bổ sung** từ `checkoutFields()` (ví dụ xuất hoá đơn công ty).
6. **Voucher** (mã lưu trên giỏ): tối đa một mã giảm giá sản phẩm (`product_discount`) và một mã giảm phí giao (`shipping_discount`) — mã cùng loại thứ hai bị từ chối `duplicate_type`, không tự thay (khách chủ động "Đổi sang mã này"). Báo giá xác thực lại mã mỗi lần giỏ, địa chỉ, phương thức giao đổi; đặt hàng với mã không còn dùng được → `422 checkout.voucher_rejected` (0.5.194). Giá tự động (flash sale, giá đặc biệt, khuyến mãi không cần mã) không tính vào giới hạn mã.
7. Đặt hàng → `PlaceOrder`.

Validation: `CheckoutValidator` (core: giá, tồn, địa chỉ) + hook `vani.checkout.before_validate` / `vani.checkout.after_validate` (plugin: chống bom hàng, quy tắc riêng của cửa hàng).

## 4. `PlaceOrder`: transaction boundary

> Code thật: `CheckoutService::place()`; danh sách bước và ranh giới transaction cập nhật theo code ở `php artisan vani:flows checkout.place_order` (thứ tự hook được `CheckoutFlowsTest` đối chiếu với lần đặt hàng thật). Đoạn dưới là tóm tắt luồng, không phải implementation thay thế.

```php
final class PlaceOrder
{
    public function handle(PlaceOrderCommand $cmd): PlaceOrderResult
    {
        return $this->idempotency->remember($cmd->idempotencyKey, $cmd->hash(), function () use ($cmd) {
            // Ngoài transaction: tính trước để fail sớm, không giữ lock
            $checkout = $this->checkouts->build($cmd);
            $this->validators->validateOrFail($checkout);

            $result = DB::transaction(function () use ($checkout, $cmd) {
                $cart   = $this->carts->lockForCheckout($cmd->cartId);            // FOR UPDATE, chống đặt 2 lần
                $totals = $this->totals->calculate($checkout->refreshFrom($cart)); // tính lại bên trong
                $this->validators->validateOrFail($checkout->withTotals($totals));

                $reservation = $this->inventory->reserve(ReservationRequest::fromCheckout($checkout)); // atomic
                $order = $this->orders->create(OrderDraft::from($checkout, $totals, $reservation));  // snapshot
                $payment = $this->payments->createIntent($order, $checkout->paymentMethod);
                $this->promotions->recordUsage($order, $totals);                  // UPDATE có điều kiện
                event(new OrderPlacing($order));                                  // InTransactionEvent: plugin ghi DB, không I/O; lỗi → rollback
                $this->carts->markOrdered($cart, $order, $cart->selectedLines()); // chỉ dòng đã chọn rời giỏ

                return new PlaceOrderResult($order, $payment);
            }, attempts: 3);

            // OrderFactory dispatches OrderPlaced inside the transaction;
            // ShouldDispatchAfterCommit defers its listeners until commit.
            return $result->withInitiation($this->payments->initiate($result->payment)); // sau commit: URL/QR
        });
    }
}
```

`OrderPlaced` không ghi Integration outbox trong transaction này. Listener `PublishDomainEvents` ghi event feed/outbox sau commit trong transaction riêng; xem [consistency](../02-architecture/consistency.md) về khe hở và reconciliation.

| Lỗi | Kết quả |
|---|---|
| Giỏ có dòng thiếu hàng/ngừng bán (thấy ngay khi tính) | `422 checkout.invalid`, issue `cart_not_ready` |
| Hết hàng do tranh chấp lúc giữ hàng | Rollback, `409 inventory.insufficient_stock` kèm `variant_id` |
| Mã của giỏ không áp được (hết lượt, hết hạn, đổi địa chỉ/phương thức giao, trùng loại…) lúc tính lại | Rollback, `422 checkout.voucher_rejected`, `details.vouchers[{code, reason, hint}]`; không tự bỏ mã — khách bỏ mã rồi đặt lại (0.5.194) |
| Giá/KM thay đổi so với lúc xem | Rollback, `409 checkout.totals_changed` kèm tổng mới để khách xác nhận lại |
| Voucher hết lượt do tranh chấp lúc ghi nhận | Rollback, `409 promotion.voucher_exhausted` (`promotion.limit_reached` nếu hết lượt/ngân sách khuyến mãi) |
| Cổng thanh toán lỗi khi `initiate` (sau commit) | Đơn vẫn tồn tại ở `pending`/`unpaid`; khách thử lại hoặc chọn phương thức khác; reservation hết hạn theo TTL |
| Request trùng | Trả kết quả đã lưu (idempotency) |

## 5. Kiểm thử

- Unit: pipeline (thứ tự, guard, phân bổ), `TaxCalculator` mặc định (VAT gồm thuế).
- Feature: `PlaceOrder` thành công, hết hàng, totals thay đổi, voucher hết lượt, request trùng.
- Concurrency: 2 request đặt cùng một giỏ → một đơn.
- Contract test cho `TotalsCalculator`, `CheckoutValidator`, `TaxCalculator`.
