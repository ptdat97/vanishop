# Bố cục storefront kiểu bán lẻ (tham khảo coolmate.me)

- Ngày: 2026-12-24 · Yêu cầu: "xem coolmate.me, lên plan dựng một layout tương tự; cho phép đề xuất sửa core, theme, plugin"
- Trạng thái: Xong 2026-12-25. Owner duyệt 2026-12-24: phong cách A, Core C1 và C2

Học bố cục và cách trưng bày. Không chép mã, ảnh, chữ, font hay logo của Coolmate.

## Phân tích

Đã xem trang chủ (1440 và 390 px) và đầu trang danh mục Nam ngày 2026-12-24. Chưa xem được mega-menu, trang sản phẩm và giỏ của họ.

| # | Coolmate | VaniShop hiện có | Việc cần làm | Nơi sửa |
|---|---|---|---|---|
| 1 | Thanh phụ trên cùng: link giới thiệu, cửa hàng, ngôn ngữ | Chưa có | Vị trí menu `topbar`; chuyển nút ngôn ngữ của bản máy tính lên đây | Theme, một dòng ở `LayoutComposer` |
| 2 | Logo trái, menu giữa chữ đậm, biểu tượng phải | Đã có, chữ 12 px giãn rộng | Tăng cỡ chữ, gạch chân mục đang mở | Theme |
| 3 | Ảnh lớn hết chiều ngang, chữ và nút đè lên ảnh | `extras_slideshow`: ảnh bên trái, chữ trong ô bên phải | Thêm lựa chọn bố cục "chữ trên ảnh, hết chiều ngang"; giữ bố cục cũ | StorefrontExtras, theme |
| 4 | Dải ảnh tròn "Cảm hứng lên đồ" | `lookbook_latest`: thẻ lớn | Thêm kiểu "ảnh tròn" | Lookbook |
| 5 | "Ưu đãi trong 24h": băng màu, đồng hồ đếm ngược dạng ô, dải hàng trượt | `pricing_campaign`: tiêu đề, đếm ngược chữ nhỏ, lưới | Đổi giao diện khối; giá, giờ, số lượng giữ nguyên | PricingCampaign |
| 6 | Khung màu theo mùa có dải hàng | `product_grid`, `extras_featured_collection` | Khối mới "Dải sản phẩm": nguồn hàng, tông nền, nhãn nhỏ, tối đa 2 nút | StorefrontExtras |
| 7 | "Mới về", "Bán chạy": dải trượt, 2 nút Nam/Nữ | `extras_product_tabs`, `extras_bestsellers` dạng lưới | Dùng khối ở dòng 6, thêm nguồn "bán chạy" | StorefrontExtras |
| 8 | Hai ô ảnh lớn Nam/Nữ kèm nút danh mục con | `extras_banner_grid`: chỉ ảnh và nhãn | Khối mới "Ô danh mục lớn": chọn danh mục, danh mục con tự lấy từ cây | StorefrontExtras |
| 9 | Dải bộ sưu tập, chữ trên ảnh | Chỉ có khối cho một bộ sưu tập | Khối mới "Dải bộ sưu tập" | StorefrontExtras, **Core C2** |
| 10 | Nền tối: một ô lớn và sáu ô nhỏ giới thiệu công nghệ vải | Chưa có | Khối mới "Lưới câu chuyện": nền, tiêu đề, nút, tối đa 7 ô | StorefrontExtras |
| 11 | Mix & Match, Cộng đồng | Lookbook, `cms_latest_posts` | Dùng "Lưới câu chuyện" kiểu dải ngang, không thêm khối | – |
| 12 | Hộp sản phẩm đặc biệt | `extras_hero` | Để sau | – |
| 13 | Cam kết: biểu tượng, chữ, link | `extras_features` chưa có link | Thêm link cho từng ô | StorefrontExtras |
| 14 | Chân trang tối, hàng liên hệ phía trên các cột | Chân trang sáng, đủ dữ liệu | Hàng liên hệ, nút lên đầu trang, tông tối | Theme |
| 15 | Thẻ hàng: ô màu, đổi ảnh theo màu | Chỉ ghi "3 màu" dù dữ liệu đã có màu | Tối đa 5 ô màu và "+N"; bấm thì đổi ảnh, link mở đúng màu | Theme, **Core C1** |
| 16 | Thẻ hàng: nút thêm nhanh vào giỏ | Chưa có | Mở ngăn chọn màu/size rồi thêm giỏ, lấy biểu mẫu từ HTML trang sản phẩm, dùng luồng thêm giỏ hiện có | Theme |
| 17 | Nhãn "Bán chạy" trên thẻ | Có slot `plp.card_badges` | Gắn nhãn từ dữ liệu của khối bán chạy | StorefrontExtras |
| 18 | Điểm sao trên thẻ | Plugin `vani.product-reviews` | Bật plugin; sao hiện khi sản phẩm có đánh giá đã đăng | Xong 2026-12-25 |
| 19 | Trang Nam/Nữ dựng bằng khối | Chỉ trang chủ dựng được bằng khối | **Core C3** | Đợt sau |

Không làm: cửa sổ nổi, thanh chữ chạy, hoa văn động. Chúng che nội dung trên điện thoại.

### Đề xuất sửa Core (plugin-system §10a)

| Mã | Chỗ thiếu | Đề xuất | Nếu không sửa |
|---|---|---|---|
| C1 | `colors[]` trên thẻ không cho biết SKU, nên bấm màu không mở đúng màu ở trang sản phẩm | Thêm `sku` (SKU đang bán đầu tiên của màu, có thể null) vào `colors[]`; cập nhật schema `product-card.v1`, snapshot, CHANGELOG | Ô màu chỉ đổi ảnh, sang trang sản phẩm khách phải chọn lại |
| C2 | Contract cho plugin chỉ trả tên và slug của bộ sưu tập, không có ảnh bìa | Thêm hàm đọc ảnh bìa (máy tính, điện thoại) của bộ sưu tập đang hiện theo danh sách id | Nhân viên phải chọn lại ảnh cho từng bộ sưu tập trong khối |
| C3 (đợt sau) | Bộ dựng trang chỉ phục vụ trang chủ | Cho dựng khối ở đầu trang danh mục; cần đặc tả riêng | Trang Nam/Nữ vẫn là danh sách có bộ lọc |

Màu nền khối dùng danh sách tông có sẵn (sáng, ấm, tối, nhấn), nên không cần thêm kiểu ô nhập màu vào Core.

### Rủi ro

- **CSS gần hết ngân sách:** CSS theme khoảng 91/96 KB, JS khoảng 57/64 KB (chưa nén). Dải trượt mới dùng cuộn ngang của trình duyệt; mã thêm nhanh chỉ tải khi bấm. Không nới ngân sách.
- **Test khoá phong cách cũ:** `ThemeComponentStyleTest` kiểm góc vuông, cỡ chữ và màu. Đổi phong cách thì phải sửa các giá trị mong đợi, chỉ sau khi Owner duyệt.
- **Cache trang:** nội dung thẻ và khối vẫn giống nhau cho mọi khách. Đếm ngược chạy ở trình duyệt.
- **Tiền và tồn:** không đổi. Thêm nhanh dùng lại kiểm tra tồn, giới hạn mua và thị trường của giỏ.
- **Ảnh:** bố cục này cần ảnh ngang lớn cho đầu trang và ảnh dọc cho điện thoại.

### Owner quyết

1. **Phong cách.** Đề xuất A: lấy bố cục của Coolmate, giữ màu và font VaniShop, bo góc nhẹ 8 px, tiêu đề lớn hơn. B: đổi cả màu nhấn, chữ đậm, nút tròn cho gần Coolmate.
2. **Core C1 và C2.**

## Các bước

| # | Việc | Nơi sửa | Test | Trạng thái |
|---|---|---|---|---|
| 1 | Core C1, C2 | `modules/Catalog`, `docs/api/schemas/storefront` | Feature Catalog, Architecture | ✅ |
| 2 | Nền chung: token, tiêu đề khối kèm nút, dải trượt có thanh tiến độ | `custom/theme/vani-base` | ThemeComponents, trình duyệt | ✅ |
| 3 | Thẻ sản phẩm: ô màu, thêm nhanh | theme | Trình duyệt: đổi màu, thêm giỏ, hết hàng, bàn phím | ✅ |
| 4 | Thanh phụ (gỡ 2026-12-25 theo yêu cầu Owner; ngôn ngữ về lại header), menu, chân trang | theme | StorefrontHeader, MainMenu | ✅ |
| 5 | Khối: Dải sản phẩm, Ô danh mục lớn, Dải bộ sưu tập, Lưới câu chuyện; bố cục ảnh lớn; link cam kết; nhãn bán chạy | StorefrontExtras | Feature từng khối, số truy vấn | ✅ |
| 6 | Khối ưu đãi có đếm ngược; Lookbook ảnh tròn | PricingCampaign, Lookbook | Feature, trình duyệt | ✅ |
| 7 | Nội dung mẫu cho bố cục mới; đo 320–1920 px và ngân sách | plugin trên, `tests/Browser` | StorefrontMobileBudget | ✅ |

Mỗi bước một commit. Bước 7 không ghi đè trang chủ đang cấu hình của cửa hàng.

Đợt sau, duyệt riêng: C3 (dòng 19). Dòng 18 xong 2026-12-25.

## Kiểm thử

Bộ Pest đầy đủ, `--testsuite=Architecture`, `--group=browser`, PHPStan, Pint, `npm run build`. Chụp trang chủ, danh mục, sản phẩm ở 390 và 1440 px trước và sau.

## Docs cần cập nhật

- `docs/14-storefront/storefront.md`: đầu trang, thẻ, chân trang, khối.
- `docs/14-storefront/flat-luxury-audit.md`: quyết định phong cách mới.
- `docs/05-plugin/specs/storefront-extras.md`, README của PricingCampaign và Lookbook.
- `docs/04-extension/CHANGELOG-extension.md`: C1, C2.

## Kết quả

- Trang chủ dùng đủ khối mới: không cuộn ngang ở 320–1920 px, CSS 96 KB (chạm trần ngân sách), JS trong 64 KB. Thêm CSS thì phải gọt chỗ khác.
- Trình chiếu nhiều ảnh không còn tải Swiper (L140, xong 2026-12-25).
- Trang chủ đang cấu hình của cửa hàng giữ nguyên. Nội dung mẫu nằm trong `StorefrontExtrasDemoContent`, chỉ ghi khi chạy `HomeBlocksSeeder`.
- Còn lại, duyệt riêng: đánh giá sao trên thẻ (dòng 18), trang Nam/Nữ dựng bằng khối (dòng 19, Core C3).
