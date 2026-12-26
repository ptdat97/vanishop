# Money

> Trạng thái: **Implemented** (`modules/Shared/Domain/Money`: `Money`, `Currency`; đa tiền tệ §4 Partially Implemented). Quyết định: [ADR-011](../19-adr/ADR-011-money-representation.md).

## 1. Biểu diễn

- Tiền = **số nguyên theo minor unit** + **mã tiền tệ ISO 4217**. **Không dùng FLOAT/DOUBLE/DECIMAL** (rule R16).
- Cột DB: `<tên>_amount BIGINT NOT NULL` (có dấu, để biểu diễn adjustment âm) + `currency_code CHAR(3)` ở cấp bản ghi (đơn, bảng giá, payment).
- VND có **minor unit = 0** (không có hào/xu): `159000` nghĩa là 159.000 ₫.

| Tiền tệ | Exponent | 159.000 ₫ / 12,50 $ lưu thành |
|---|---|---|
| VND | 0 | `159000` |
| USD | 2 | `1250` |

`Currency` nhận mọi mã ISO 4217 đang lưu hành (0, 2 hoặc 3 chữ số lẻ). Cửa hàng bán bằng tiền tệ nào do thị trường ở Admin quyết định ([ADR-061](../19-adr/ADR-061-cross-border-markets.md) §1). Ký hiệu khai ở `vanishop.locale.money.symbols`, chưa khai thì in mã.

## 2. Value object

```php
namespace Modules\Shared\Domain\Money;

final readonly class Money
{
    private function __construct(public int $amount, public Currency $currency) {}

    public static function of(int $amount, Currency $currency): self;
    public static function vnd(int $amount): self;

    public function add(Money $other): self;          // ném CurrencyMismatch nếu khác tiền tệ
    public function subtract(Money $other): self;
    public function multiply(int $quantity): self;     // chỉ nhân số nguyên
    public function percentage(int $basisPoints, RoundingMode $mode): self; // 1050 = 10,50%
    /** @return list<Money> chia theo trọng số, tổng các phần bằng đúng số gốc */
    public function allocate(array $weights): array;
    public function isNegative(): bool;
    public function isZero(): bool;
}
```

- Tỷ lệ phần trăm biểu diễn bằng **basis points** (số nguyên), không dùng float.
- Model lưu số nguyên `x_amount` + `currency_code`; Application dựng `Money::of(...)` khi đọc (không có Eloquent cast riêng).
- API trả về: `{ "amount": 159000, "currency": "VND", "formatted": "159.000 ₫" }`.

## 3. Làm tròn

| Tình huống | Quy tắc |
|---|---|
| Giảm theo % trên một dòng | Tính trên tổng dòng, làm tròn **half-up** đến đơn vị nhỏ nhất của tiền tệ (VND: 1 ₫). Bước 1.000 ₫ chỉ có khi nhân viên áp giá hàng loạt cho bảng giá |
| Giảm cấp đơn phân bổ xuống dòng | `Money::allocate()` theo **largest remainder**: tổng phân bổ **luôn bằng** số giảm cấp đơn |
| Thuế VAT (giá đã gồm thuế) | Tách thuế theo từng dòng: `tax = round_half_up(gross × rate / (10000 + rate))` với `rate` tính bằng basis points; tổng thuế đơn bằng tổng thuế các dòng |
| Tổng đơn | Tổng các dòng + adjustment; không làm tròn lại lần hai |
| Hoàn tiền một phần | Dựa trên `line_total` sau phân bổ của dòng trả; không tính lại từ giá niêm yết |

Ví dụ phân bổ voucher 50.000 ₫ cho 3 dòng có giá 100.000 / 200.000 / 100.000:

```text
tỷ trọng 1:2:1 → 12.500 / 25.000 / 12.500 (chia hết)
voucher 10.001 ₫ → 2.500,25 / 5.000,5 / 2.500,25 → sàn 2.500 / 5.000 / 2.500 = 10.000,
dư 1 ₫ cho phần có phần thập phân lớn nhất (dòng 2) → 2.500 / 5.001 / 2.500
```

## 4. Đa tiền tệ (Partially Implemented)

Quyết định và thứ tự làm: [ADR-061](../19-adr/ADR-061-cross-border-markets.md).

Nguyên tắc:

- Bảng giá theo từng tiền tệ, không quy đổi động khi hiển thị giá bán.
- Tỷ giá chỉ dùng cho báo cáo và gợi ý giá; đơn chụp tỷ giá tại thời điểm đặt.
- Thuế, giảm giá, làm tròn luôn tính theo tiền tệ của đơn; chỉ quy đổi khi báo cáo.

Đã có (ADR-061 đợt 1):

- `PricingContext::$currencyCode`: engine giá chỉ xét bảng giá đúng tiền tệ; không nêu thì theo ngữ cảnh (xem đợt 2). Giỏ hỏi giá theo tiền tệ của giỏ.
- Báo cáo gộp nhiều đơn chỉ cộng tiền của đơn dùng tiền tệ cửa hàng (`Shared\Support\StoreCurrency::amountSql()`); số đơn và số lượng đếm mọi đơn. Quy đổi làm ở đợt sau.

Đã có (ADR-061 đợt 2):

- Bảng `exchange_rates(base_code, quote_code, rate_micros BIGINT, effective_at)`: 1 đơn vị `base` = `rate_micros` / 1.000.000 đơn vị `quote`. Chỉ thêm dòng, nhập tay ở Admin → Cài đặt → Thị trường & tỷ giá. `quote` luôn là tiền tệ cửa hàng.
- `ExchangeRate::convert()` quy đổi hai chiều, làm tròn nửa lên, tính bằng số nguyên lớn để không tràn 64 bit.
- Mỗi tiền tệ một bảng giá niêm yết: `base` cho tiền tệ cửa hàng, `base-usd`… cho tiền tệ khác. Trang bảng giá ngoại tệ gợi ý giá từ giá niêm yết và tỷ giá (cộng phần trăm, làm tròn đuôi lẻ hoặc số chẵn; tiền tệ không có phần lẻ làm tròn theo hàng trăm); nhân viên xem trước rồi mới áp.
- `product_listing_prices`: giá bán thấp nhất theo cặp sản phẩm–tiền tệ cho lọc và sắp xếp.
- Trên storefront, nơi hỏi giá không nêu tiền tệ thì dùng tiền tệ của thị trường khách đang xem (`CurrentContext::currencyCode()`); Admin, job và lệnh dùng tiền tệ cửa hàng. Cách chọn thị trường: [storefront §3b](../14-storefront/storefront.md#3b-thị-trường-và-giao-đến).
- Storefront định dạng số, tiền, ngày theo ngôn ngữ (`vanishop.locale.display`): "19,99 $" ở tiếng Việt, "$19.99" ở tiếng Anh. Admin giữ định dạng cửa hàng.
- `orders.fx_rate_micros`: tỷ giá lúc đặt; trống khi đơn dùng tiền tệ cửa hàng.

## 5. Kiểm thử

- Unit test `Money`: cộng/trừ khác tiền tệ ném lỗi, `allocate` luôn bảo toàn tổng (property-based với dữ liệu ngẫu nhiên), `percentage` làm tròn đúng.
- `MoneyLedgerTest`: cấm `float` trong chữ ký hàm có tên hoặc tham số chứa `price|amount|total`; cấm cột `decimal`/`float`/`double` trong migration của module và plugin.
