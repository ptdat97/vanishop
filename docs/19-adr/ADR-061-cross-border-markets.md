# ADR-061 — Bán ra nước ngoài: thị trường, hai ngôn ngữ và hai tiền tệ cùng lúc

- Trạng thái: **Accepted** (2026-12-24) — tiến độ theo từng đợt ở §10 · Người quyết định: Owner
- Sửa đổi: [ADR-028](ADR-028-single-store-brand-as-catalog.md) (thêm chiều thị trường; vẫn một cửa hàng), [ADR-011](ADR-011-money-representation.md) và [money §4](../02-architecture/money.md) (đa tiền tệ), [ADR-038](ADR-038-localized-storefront-urls.md) (thị trường mặc định theo URL), [vision §4](../00-overview/vision.md#4-không-nằm-trong-phạm-vi-non-goals).
- Giữ nguyên: [ADR-033](ADR-033-out-of-scope.md) (phạm vi loại trừ), [ADR-046](ADR-046-staffed-operations-vietnam.md) (ba chốt có người), [ADR-060](ADR-060-launch-gates.md) (bốn cổng mở bán).

## Context

Owner muốn cửa hàng hiện tại bán thêm cho khách ở nước ngoài. Vẫn một pháp nhân, một website, một catalog và một bức tranh tồn kho. Tiếng Việt và tiếng Anh, VND và USD phải chạy **cùng lúc**, không phải đổi qua lại bằng cấu hình.

Hiện trạng trong mã:

| Phần | Đã có | Còn thiếu |
|---|---|---|
| Ngôn ngữ | URL `/en`, hreflang, slug theo ngôn ngữ, ngôn ngữ trên đơn và hồ sơ khách | `vani.cms` chỉ một ngôn ngữ (L1, xong ở đợt 4) |
| Tiền | `Money` có VND và USD; giỏ, đơn, thanh toán, vận đơn, đổi trả đều có `currency_code` | Cả cửa hàng dùng một `vanishop.currency` |
| Giá | Bảng giá có `currency_code` | `PriceListPriorityStrategy` không lọc theo tiền tệ; chỉ một bảng `base`; `product_listing` chỉ có một cột giá cho lọc và sắp xếp |
| Cache trang | Khoá có ngôn ngữ | Khoá chưa có tiền tệ |
| Địa chỉ | Tỉnh, phường Việt Nam | Quốc gia, bang/vùng, thành phố, mã bưu chính |
| Thanh toán | Cổng nhận `Money` để quyết định có khả dụng không | `vani.cod`, `vani.bank-transfer` không xét tiền tệ; `PaymentContext` không có quốc gia |
| Báo cáo | Cộng thẳng tổng tiền các đơn | Quy đổi về một tiền tệ |

## Problem

Làm sao để một cửa hàng bán cùng lúc bằng hai ngôn ngữ và hai tiền tệ mà không lấy nhầm giá, không cộng lẫn tiền, không làm chậm trang công khai và không đổi cách vận hành đơn trong nước?

## Decision

### 1. Thị trường là khái niệm của Core

Một **thị trường** gồm: mã, danh sách nước giao tới, tiền tệ, ngôn ngữ mặc định, trạng thái. Mỗi nước thuộc tối đa một thị trường. Bảng `markets` do `Shared` sở hữu, module khác đọc qua contract.

Ví dụ hai thị trường có sẵn khi cài; thêm, sửa, xoá ở Admin:

| | `vn` (mặc định) | `intl` |
|---|---|---|
| Nước giao tới | Việt Nam | Danh sách Owner chọn, bắt đầu bằng một nước |
| Tiền tệ | VND | USD |
| Ngôn ngữ mặc định | Tiếng Việt | Tiếng Anh |
| Thanh toán | Như hiện nay | Trả trước, không COD |

- Số thị trường không giới hạn (Owner 2026-12-24). Nhân viên thêm thị trường ở Admin → Cài đặt → Thị trường & tỷ giá bằng một tiền tệ ISO 4217 bất kỳ và một ngôn ngữ cửa hàng đang hỗ trợ. Các mục dưới viết `intl`, USD là nói thị trường nước ngoài và tiền tệ của nó.
- Tiền tệ của thị trường nước ngoài phải khác tiền tệ cửa hàng: thuế, hải quan, cổng thanh toán và phí giao nhận ra đơn quốc tế bằng tiền tệ. Nhiều thị trường được dùng chung một tiền tệ, khi đó chung bảng giá và tỷ giá.
- Chỉ đổi tiền tệ hoặc xoá được thị trường đang tắt. Xoá giữ nguyên đơn, bảng giá và tỷ giá đã có.
- Thị trường **không** tách catalog, khách hàng, tồn kho, khuyến mãi hay quyền nhân viên.
- Chỉ bật `vn` thì cửa hàng chạy đúng như hiện nay, không hiện ô chọn thị trường. Bật, tắt và cấu hình ở Admin, không ở `.env`.

### 2. Ngôn ngữ và tiền tệ độc lập

| Khách xem | Mặc định | Đổi "Giao đến" |
|---|---|---|
| `/…` (tiếng Việt) | VND | USD |
| `/en/…` (tiếng Anh) | USD | VND |

- Cả bốn kết hợp đều dùng được: người Việt ở nước ngoài đọc tiếng Việt và trả USD, người nước ngoài ở Việt Nam đọc tiếng Anh và trả VND.
- Ngôn ngữ bật, tắt ở Admin → Cài đặt → Cửa hàng, có hiệu lực ngay; ngôn ngữ đang tắt thì trang trả 404. Chỉ bật được ngôn ngữ đã có bản dịch giao diện.
- Ngôn ngữ nằm trong URL như ADR-038. Lựa chọn "Giao đến" lưu trong cookie. Không đoán theo IP, không tự chuyển hướng.
- Máy tìm kiếm không có cookie nên luôn thấy tiền tệ mặc định của URL; dữ liệu có cấu trúc dùng đúng giá đó.
- Khi `intl` chưa bật, `/en` hiển thị VND. Nhiều thị trường cùng ngôn ngữ thì nhân viên chọn một thị trường làm mặc định của ngôn ngữ đó; chưa chọn thì là thị trường thêm trước.
- Storefront API nhận thị trường qua header `X-Vani-Market`; thiếu thì theo ngôn ngữ như trên. Giỏ đã tạo giữ thị trường của nó.
- Khoá cache trang thêm mã thị trường. Khi dùng CDN, chỉ trang ở thị trường mặc định của URL được cache ở CDN; khách đã đổi thị trường phải đi vòng qua bản CDN.

### 3. Giá nhập theo từng tiền tệ, không tự quy đổi

- Mỗi tiền tệ có một bảng giá niêm yết riêng. `PricingContext` mang mã tiền tệ và engine giá **chỉ** xét bảng giá đúng tiền tệ đó.
- SKU chưa có giá USD thì không bán ở `intl`. Không lấy giá VND thay thế, không tự nhân tỷ giá.
- Admin có thao tác gợi ý giá USD từ giá VND, tỷ giá và cách làm tròn; nhân viên xem rồi mới lưu.
- Giá để lọc và sắp xếp danh sách lưu theo cặp sản phẩm và tiền tệ.

### 4. Một giỏ, một đơn, một tiền tệ

- Mọi số tiền của một đơn (dòng, phí, giảm giá, thuế, thanh toán, hoàn tiền) dùng cùng tiền tệ với đơn.
- Đổi thị trường khi giỏ có hàng thì tính lại giá cả giỏ và báo món không bán ở thị trường mới. Không giữ giá cũ.
- Nước giao hàng quyết định thị trường lúc đặt. Lệch với giỏ thì tính lại và khách phải xác nhận tổng mới.
- Khuyến mãi theo phần trăm dùng được ở mọi thị trường. Khuyến mãi có số tiền (mức giảm, ngưỡng đơn, trần giảm, ngân sách) phải ghi tiền tệ và chỉ áp cho đơn cùng tiền tệ.
- Hoàn tiền theo tiền tệ và số tiền khách đã trả, không tính lại theo tỷ giá mới.

### 5. Tỷ giá chỉ dùng cho báo cáo và gợi ý giá

- Bảng `exchange_rates` theo thiết kế ở [money §4](../02-architecture/money.md). Đợt đầu nhân viên nhập tay trong Admin, tối đa 6 chữ số lẻ (1 won bằng 18,9 đồng).
- Đơn chụp tỷ giá lúc đặt; sửa tỷ giá sau đó không đổi đơn cũ. Chưa có tỷ giá thì không bật được `intl`.
- Báo cáo hiện số theo từng tiền tệ và tổng quy đổi VND. Không cộng thẳng hai tiền tệ.
- Chênh lệch tỷ giá thật khi tiền về ngân hàng do kế toán xử lý, ngoài VaniShop.

### 6. Địa chỉ, số điện thoại, định dạng

- Địa chỉ có mã nước ISO 3166-1. Mọi nước dùng một khuôn: vùng, thành phố, mã bưu chính, dòng địa chỉ. Việt Nam chọn tỉnh và phường từ `vani.provinces-vn` ([ADR-062](ADR-062-market-neutral-core.md) mục 8). Trường bắt buộc theo từng nước.
- Địa chỉ và đơn đã có được gán `VN`.
- Luật số điện thoại chọn theo nước giao; nước không có luật riêng nhận số dạng `+…`.
- Định dạng số và ngày trên storefront theo ngôn ngữ. Admin giữ định dạng Việt Nam nhưng luôn hiện ký hiệu tiền tệ.

### 7. Thanh toán

- `PaymentContext` thêm nước giao. Mỗi cổng khai báo tiền tệ hỗ trợ và Core loại cổng không khớp, không trông vào từng plugin tự kiểm tra.
- `vani.cod`, `vani.bank-transfer` chỉ nhận VND.
- Đơn `intl` phải trả trước. Cần một plugin cổng quốc tế nhận USD, chọn sau khi biết nước đầu tiên và cổng nào cho pháp nhân của Owner mở tài khoản.

### 8. Giao hàng, thuế, hải quan

- Hàng gửi từ kho hiện tại và dùng chung tồn với đơn trong nước. Kho ở nước ngoài không thuộc ADR này.
- Phí giao theo nước và khối lượng qua `ShippingRateProvider`: plugin `vani.shipping-international` (`vanishop-plugins/ShippingInternational/README.md`), phí do nhân viên nhập bằng tiền tệ của nước đó. Lúc đầu nhân viên nhập mã vận đơn tay như hiện nay; API của hãng làm sau.
- Sản phẩm thêm mã HS, nước xuất xứ và mô tả hải quan tiếng Anh. SKU thiếu các trường này hoặc thiếu khối lượng thì không bán ở `intl`. Chốt chặn đặt một chỗ ở bộ giải giá: SKU thiếu dữ liệu coi như chưa có giá ở tiền tệ khác tiền tệ cửa hàng, nên trang, giỏ, API và đặt hàng cùng một luật. Bộ giải giá đọc dữ liệu này bằng một truy vấn mỗi lô SKU, chỉ ở tiền tệ khác; trang của thị trường mặc định không thêm truy vấn.
- Đơn chụp dữ liệu hải quan lúc đặt và in được hoá đơn thương mại. Chứng từ dùng ngôn ngữ mặc định của thị trường. Từ 2026-12-30 phần in và ô người gửi ở plugin `vani.commercial-invoice` ([T6](../20-roadmap/core-plugin-extraction.md)); Core giữ dữ liệu hải quan.
- **Người nhận trả thuế nhập khẩu (Owner chốt 2026-12-24), điều kiện giao hàng DAP.** Mỹ dừng vô thời hạn việc miễn thuế hàng dưới 800 USD ([đường bưu chính](https://www.federalregister.gov/documents/2026/06/24/2026-12669/indefinite-suspension-of-the-de-minimis-exemption-for-mail-shipments-and-new-postal-informal-entry), [các đường khác](https://www.federalregister.gov/documents/2026/06/24/2026-12670/indefinite-suspension-of-the-de-minimis-exemption-for-merchandise-arriving-through-all-modes-other)) nên kiện nào cũng có thể bị thu thuế. Trước khi bật bán phải xác nhận bằng văn bản với hãng giao rằng hãng thu thuế của người nhận ở Mỹ; đường bưu chính có thể đòi thu trước ở nơi gửi. Hãng không nhận thì phải chốt lại điểm này.
- Đơn ở tiền tệ cửa hàng giữ cách tính VAT hiện nay. Đơn ở tiền tệ khác dùng cài đặt riêng "Cách tính thuế đơn quốc tế" (`core.tax.international_calculator`), mặc định `none`; không bao giờ rơi về VAT trong nước.
- Trang thanh toán, trang đơn, email đặt đơn, email đang giao và Storefront API (`import_duties_excluded`) ghi rõ tổng tiền chưa gồm thuế nhập khẩu và phí hải quan ở nước nhận.
- Đơn `intl` chỉ hỗ trợ trả hàng hoàn tiền, chưa hỗ trợ đổi hàng.

### 9. Core và plugin

| Core | Plugin |
|---|---|
| Thị trường, giá theo tiền tệ, địa chỉ có quốc gia, tỷ giá trên đơn, dữ liệu hải quan, lọc cổng theo tiền tệ | Cổng thanh toán quốc tế, hãng giao, bảng phí, bộ tính thuế, luật địa chỉ và số điện thoại từng nước |

Các plugin có số tiền phải được rà trước khi bật `intl`: `vani.promotion-rules`, `vani.coupon-code`, `vani.pricing-campaign`, `vani.bundles`, `vani.loyalty`, `vani.reports`, `vani.cost-price`, `vani.shipping-flat-rate`, `vani.einvoice`, `vani.tracking-pixels`. `vani.loyalty` chỉ tích và tiêu điểm ở đơn VND trong đợt đầu.

### 10. Thứ tự triển khai

| Đợt | Nội dung | Xong khi |
|---|---|---|
| 1. Chặn sai tiền ✅ 2026-12-24 | Engine giá lọc theo tiền tệ; cổng khai báo tiền tệ; báo cáo không cộng lẫn | Có bảng giá USD mà giá, giỏ và đơn VND không đổi |
| 2. Nền thị trường ✅ 2026-12-24 | Bảng `markets`, địa chỉ có nước, giá danh sách theo tiền tệ, tỷ giá, khoá cache | Bốn kết hợp ngôn ngữ và tiền tệ hiển thị đúng; chỉ bật `vn` thì test cũ vẫn đạt |
| 3. Mua hàng ✅ 2026-12-24 | Đổi thị trường, tính lại giỏ, checkout quốc tế, khuyến mãi theo tiền tệ, hoàn tiền | Đơn USD thử đi hết vòng đặt, trả tiền, giao, hoàn; sổ khớp |
| 4. Giao và nội dung ✅ 2026-12-24 | Hải quan, thuế, phí giao, CMS tiếng Anh, email tiếng Anh | Nhân viên xử lý được đơn thử, in đủ giấy tờ |
| 5. Bán thử một nước | Bật `intl` cho một nước | Đạt điều kiện dưới đây |

**Điều kiện bật `intl`:** qua cổng B và C của ADR-060; cổng quốc tế đã thử sandbox và pentest; có ý kiến chuyên gia về thuế, hải quan, dữ liệu cá nhân, đổi trả và nhận ngoại tệ; Owner mở lại việc kết nối dịch vụ ngoài cho cổng và hãng cần dùng.

Đợt 1 đến 4 không chặn việc mở bán trong nước.

### 11. Bất biến phải có test

1. Báo giá chỉ dùng bảng giá đúng tiền tệ, kể cả khi bảng giá khác có ưu tiên cao hơn.
2. Đơn không chứa hai tiền tệ; tiền thanh toán và hoàn cùng tiền tệ với đơn.
3. Trang cache của thị trường này không phục vụ cho thị trường kia.
4. Cổng không hỗ trợ tiền tệ của đơn thì không hiện và bị từ chối khi đặt.
5. Đổi tỷ giá không làm đổi đơn cũ.
6. Hai thị trường cùng mua món cuối cùng thì chỉ một đơn thành công.
7. Trang và API nóng không tăng số truy vấn khi bật thị trường thứ hai.

## Alternatives

| Phương án | Vì sao không chọn |
|---|---|
| Gắn cứng tiếng Anh với USD | Đơn giản nhất, nhưng khách Việt ở nước ngoài và khách nước ngoài ở Việt Nam bị sai tiền tệ |
| Hiện USD quy đổi, vẫn thu VND | Ít việc hơn, nhưng khách trả số khác với số đã xem và giá nhảy theo tỷ giá |
| Tự quy đổi mọi giá theo tỷ giá | Giá lẻ, lệch giữa lúc xem và lúc trả, không kiểm soát được biên lợi nhuận |
| Cài bản VaniShop thứ hai | Không phải sửa Core, nhưng tách tồn kho, khách hàng và catalog, dễ bán quá số hàng |
| Tiền tệ trong URL cho mọi kết hợp | Rõ với CDN, nhưng gấp đôi số URL trùng nội dung |

## Consequences

- (+) Bán được ở nước ngoài mà vẫn chung tồn, khách và nhân viên.
- (+) Đợt 1 sửa sẵn các lỗi tiềm ẩn, có ích cả khi dừng ở đó.
- (−) Đổi nhiều hợp đồng: `PricingContext`, `PaymentContext`, địa chỉ, Storefront API, payload tích hợp. Mỗi đợt làm theo [quy trình đổi hợp đồng](../../.ai/workflows/contract-changes.md).
- (−) Nhân viên duy trì thêm bảng giá, bản dịch và dữ liệu hải quan cho mỗi sản phẩm bán ra nước ngoài.
- (−) Số bản cache trang có thể tăng tới gấp đôi mỗi ngôn ngữ; phải đo lại tải.
- (−) Khách đã đổi thị trường không được CDN phục vụ nên trang chậm hơn.

## Trade-offs

Thêm một chiều dữ liệu vào Core và việc nhập liệu cho nhân viên, đổi lấy giá đúng, tồn chung và đường mở thêm nước mà không phải cài hệ thống thứ hai.

## Owner đã chốt (2026-12-24)

| Câu hỏi | Trả lời |
|---|---|
| Tiền tệ thứ hai | USD |
| Nước đầu tiên | Mỹ |
| Hàng gửi từ đâu | Việt Nam |
| Thuế nhập khẩu | Khách trả (§8) |
