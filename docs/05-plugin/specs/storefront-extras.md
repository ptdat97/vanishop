# Đặc tả: Khối storefront bổ sung (`vani.storefront-extras`)

> Trạng thái: **Implemented** (plugin 1.0.0, Core ≥ 0.3.81, 2026-11-05) — kèm khối §3.16-4 của [reference-parity](../../20-roadmap/reference-parity-refactor.md): trình chiếu, sản phẩm theo tab, biểu tượng + chữ (tường thương hiệu là khối `brand_grid`, chuyển từ Core 2026-12-27). Tính năng "Đã xem gần đây" thuộc plugin `vani.recommendation`. Từ 1.10.0 (Core 0.5.184, 2026-12-09) plugin là **plugin hệ thống** (`bundled`, `vani:install` cài và bật sẵn) và nhận hai khối trước đây ở Core: banner `hero` và văn bản định dạng `rich_text` (giữ mã loại cũ, tối đa 5000 ký tự, HTML làm sạch qua `StorefrontBlockConfig`) — [core-plugin-extraction T3](../../20-roadmap/core-plugin-extraction.md). Tắt plugin thì các khối này bị ẩn, trang chủ không lỗi. Ảnh của khối lấy từ Thư viện ảnh. Từ 1.9.7, Blade và Storefront API chỉ xuất URL bản thu nhỏ cho ảnh và poster. Nếu thiếu kích thước yêu cầu, dùng bản thu nhỏ lớn nhất hiện có. Ảnh trong nội dung rich text cần có bản thu nhỏ trong Thư viện để xuất hiện. Đặc tả gốc — Owner đã duyệt 2026-10-14 (M0). Nguồn: plugin StorefrontBlocks 1.0.0 và Bestseller 1.0.1 của VaniCommerce (Owner xác nhận có quyền). Đợt: M1. Hai plugin cũ gộp thành một plugin VaniShop.

## 1. Mục tiêu

Thêm khối cho page builder trang chủ và các vị trí gợi ý mua thêm: **Bán chạy**, **Video hero**. "Đã xem gần đây" thuộc plugin độc lập `vani.recommendation`, không có block trang chủ.

## 2. Kiểm kê plugin cũ và quyết định

| Tính năng cũ | Quyết định |
|---|---|
| Khối "Bán chạy nhất" trang chủ, chọn số lượng (mặc định 8, tối đa 50), xếp theo tổng số đã bán từ trước tới nay, cache 5 phút | **Chuyển**, đổi cách tính: theo số lượng đã bán trong N ngày gần nhất (§3.1) |
| Khối "Sản phẩm đã xem" trang chủ (lưới hoặc trượt ngang, 1–20 sản phẩm) | **Không triển khai**: plugin độc lập chỉ hiển thị trên PDP và giỏ |
| Thanh "Đã xem" cuối trang sản phẩm và cuối trang giỏ | **Tách** sang plugin độc lập `vani.recommendation` |
| Lịch sử xem lưu trên server theo khách đăng nhập hoặc phiên | **Đổi**: lưu trong trình duyệt (§3.2) |
| Khối "Video trang chủ": video máy tính và di động, nội dung phủ, nút CTA (chữ + link), tự phát, lặp, tắt tiếng, nút phát/dừng (bắt buộc khi không tự phát) | **Chuyển** |
| Trang "Sản phẩm mới nhất" | **Đã có**: danh sách sản phẩm mặc định sắp mới nhất; khối Nhóm sản phẩm có nguồn "Mới nhất" |

## 3. Hành vi

### 3.1 Nguồn "Bán chạy" của Nhóm sản phẩm

- Chọn khoảng thời gian 7 / 30 / 90 ngày (`days`, mặc định 30), số sản phẩm 1–24.
- Xếp sản phẩm theo **tổng số lượng** trên dòng đơn đã đặt trong khoảng, trừ phần đã huỷ; chỉ lấy sản phẩm còn bán được. Thiếu dữ liệu (cửa hàng mới) → bù bằng sản phẩm mới nhất để khối không trống.
- Kết quả cache 1 giờ (không phụ thuộc khách) — khối nằm trong HTML có cache CDN.

### 3.2 "Sản phẩm đã xem" (plugin độc lập)

- Trang sản phẩm ghi id công khai của sản phẩm vào danh sách trong `localStorage` của trình duyệt (mới nhất trước, bỏ trùng, tối đa 30). Không gửi về server, không lưu DB, không cần đăng nhập; xoá dữ liệu trình duyệt là mất.
- Mục "Đã xem" trên PDP và thanh ở giỏ render khung rỗng trong HTML (cache được); JS lấy danh sách id rồi gọi Storefront API để lấy thẻ sản phẩm (chỉ sản phẩm còn bán), loại sản phẩm đang xem hoặc đã trong giỏ, cắt theo giới hạn. Danh sách rỗng → ẩn mục. Không có block "Đã xem" ở trang chủ.
- Thanh giỏ có thể bật/tắt và giới hạn 1–20 sản phẩm; PDP hiển thị tối đa 6 sản phẩm.

### 3.3 Khối "Video hero"

- Cấu hình: URL video máy tính, URL video di động (tuỳ chọn), ảnh poster (Thư viện ảnh), tiêu đề/nội dung phủ (Markdown ngắn) và bật/tắt phủ, chữ + link nút, tự phát (luôn kèm tắt tiếng — trình duyệt chặn tự phát có tiếng), lặp, nút phát/dừng (bắt buộc khi không tự phát).
- Poster mobile tuỳ chọn dùng dưới 768 px. Có thể dùng poster chính đã chọn hoặc poster tự tạo từ video làm ảnh mặc định.
- URL video phải là `https` và đuôi `.mp4`/`.webm` (lưu trên S3/CDN của cửa hàng); Thư viện ảnh hiện chỉ nhận ảnh.
- Tôn trọng "giảm chuyển động": không tự phát, hiện poster + nút phát. Video tải lười, có `poster` để không làm chậm LCP.

### 3.4 Kích thước ảnh của plugin

Hero, Featured Collection, từng slide và từng ô ảnh có thể chọn riêng ảnh mobile trong Builder. Storefront API bổ sung `responsive_image` ở vị trí có cấu hình ảnh mobile hợp lệ. Các khoá ảnh hiện có tiếp tục dùng cho ảnh chính.

| Nhóm preset `storefront-extras.*` | Cỡ mặc định |
| --- | --- |
| `hero` · trình chiếu và poster video | Rộng 480, 768 hoặc 1536 px, giữ tỉ lệ |
| `cover` · trình chiếu hết chiều ngang | Các cỡ `hero`, thêm rộng 2400 px |
| `banner` · ô danh mục lớn, lưới câu chuyện | Rộng 640 hoặc 1280 px, giữ tỉ lệ |
| `collection` · bìa bộ sưu tập | 480 × 600 hoặc 960 × 1200 px, cắt 4:5 |
| `card` · ảnh sản phẩm trong khối | Rộng 240, 480 hoặc 768 px, giữ tỉ lệ |
| `content` · ảnh rich text | Rộng 480 hoặc 960 px, giữ tỉ lệ |

Các preset xuất hiện ở Admin → Thư viện ảnh → Kích thước ảnh và được ghi đè riêng. Blade và Storefront API chọn từ cùng danh sách preset, dùng bản lớn nhất có thể tạo làm `src` và các bản hợp lệ cho `srcset`. Ảnh không đủ kích thước cho preset nào sẽ được bỏ qua.

### 3.5 Khối bố cục bán lẻ

Owner duyệt 2026-12-24. Không có dữ liệu để hiện thì khối tự ẩn. Các khối `extras_bestsellers`, `extras_banner_grid`, `extras_category_grid` đã gỡ 2026-12-27 (Owner duyệt): dùng Nhóm sản phẩm, Lưới câu chuyện, Nhóm danh mục.

Bốn khối dưới đây, Sản phẩm theo tab (mặc định `grid`) và `product_grid` (mặc định `grid`, giữ type/cấu hình cũ sau khi chuyển khỏi Core) có chung trường `layout` (`Storefront\Contracts\BlockLayout`): `rail` (dải trượt ngang), `grid` (lưới đều), `mosaic` (một ô lớn và các ô nhỏ, tối đa 7 ô ảnh; sản phẩm thì không giới hạn riêng).

| Khối | Cấu hình | Hành vi |
| --- | --- | --- |
| `extras_product_rail` · Nhóm sản phẩm | Nhãn nhỏ, tiêu đề, nguồn (bán chạy, mới nhất, danh mục, bộ sưu tập, thương hiệu, chọn tay), khoảng ngày của nguồn bán chạy, số sản phẩm (mặc định 12), tông nền, tối đa 2 nút | Mặc định `rail`. Nguồn bán chạy tính như §3.1 |
| `product_grid` · Lưới sản phẩm | Tiêu đề, nguồn (mới nhất, danh mục, bộ sưu tập, thương hiệu, chọn tay), slug hoặc ID, số sản phẩm (mặc định 8), bố cục | Mặc định `grid`; giữ khóa `source`, `slug`, `limit` của cấu hình Builder trước đây |
| `extras_category_tiles` · Nhóm danh mục | Tối đa 6 danh mục, ảnh riêng cho từng ô (tuỳ chọn) | Mặc định `grid`. Ô nhỏ của `mosaic` không hiện danh mục con. Tối đa 6 danh mục con đang hiện, lấy từ cây danh mục. Không chọn ảnh thì dùng ảnh danh mục |
| `extras_collection_rail` · Nhóm bộ sưu tập | Tối đa 10 bộ sưu tập, tối đa 2 nút | Mặc định `rail`. Ảnh bìa của chính bộ sưu tập (`CatalogLookup::collectionCovers()`), bỏ bộ sưu tập ẩn |
| `brand_grid` · Nhóm thương hiệu | Tiêu đề | Logo các thương hiệu đang hiện, theo thứ tự hiển thị |
| `extras_story_grid` · Lưới câu chuyện | Tối đa 7 ô (ảnh, tiêu đề, mô tả, link), tông nền, tối đa 2 nút | Mặc định `mosaic`. Ô thiếu ảnh bị bỏ |

- `extras_slideshow` có bố cục `split` (chữ cạnh ảnh, mặc định) và `cover` (chữ trên ảnh, hết chiều ngang màn hình). Kiểu `cover` cần ảnh ngang rộng từ 2400 px và nên có ảnh dọc cho điện thoại.
- `extras_features`: mỗi mục có thêm link.
- **Nhãn "Bán chạy" trên thẻ và trang sản phẩm:** N sản phẩm bán nhiều nhất 30 ngày, N đặt ở Admin (`bestseller_badge_count`, 0–50, mặc định 10, 0 là tắt). API trả `extensions["vani.storefront-extras"].bestseller` ở thẻ và chi tiết sản phẩm.
- CSS riêng của khối nằm ở `public/blocks.css`, chỉ tải khi trang có khối cần. Ô ảnh có chữ phủ, lưới ghép, dải ô rộng và tràn lề là lớp của theme (`vani-tile`, `vani-mosaic`, `vani-rail-wide`, `vani-bleed`), dùng chung với `vani.lookbook` và `vani.pricing-campaign`. Cộng với CSS của theme, trang vẫn trong ngân sách 96 KB; thêm CSS thì phải gọt chỗ khác.

## 4. Dữ liệu

Không có bảng. Cấu hình khối StorefrontExtras lưu trong page builder của Core; cài đặt thanh giỏ "Đã xem" thuộc plugin `vani.recommendation`.

## 5. Cấu hình thanh giỏ của plugin `vani.recommendation`

| Khoá | Kiểu | Mặc định |
|---|---|---|
| `recent_on_cart`, `recent_on_cart_limit` (1–20) | bool, số | bật, 12 |

## 6. Extension point

| Nhu cầu | Extension point | Có sẵn? |
|---|---|---|
| Các khối page builder của StorefrontExtras | `StorefrontBlock` | ✅ |
| **Thẻ sản phẩm theo danh sách id** cho khối và cho API "đã xem" | Service contract trả thẻ sản phẩm (giá, ảnh, nhãn) giống lưới Core | ✅ 0.3.43 `Storefront\Contracts\ProductCards::forIds(list<int> $productIds, locale)`; khối theo nguồn (mới nhất, danh mục, bộ sưu tập, thương hiệu) dùng `forFilters(ProductFilters, locale)` (0.5.100 — chỉ tìm id rồi dựng thẻ, không đếm/facet) |
| Lấy thẻ sản phẩm cho JS "đã xem" | Storefront API `GET /api/storefront/v1/products?ids=…` (tối đa 30) | ✅ 0.3.43 |
| Top sản phẩm theo số lượng bán | `OrderStatistics` | ✅ 0.3.43 `OrderStatistics::topProducts(from, to, limit)` (id sản phẩm chụp ở `order_lines.product_id`; số lượng sau huỷ một phần; bỏ đơn huỷ, đơn đổi hàng) |
| Mục "Đã xem" PDP / giỏ | Slot `vani.storefront.pdp.after_related_products`, `vani.storefront.cart.after` | ✅ plugin `vani.recommendation` |
| Poster | Thư viện ảnh | ✅ |

## 7. Quyền

Khối StorefrontExtras cấu hình trong page builder (quyền hiện có); cài đặt thanh giỏ "Đã xem" trong Admin → Cài đặt của plugin `vani.recommendation`.

## 8. Tiêu chí chấp nhận

1. "Bán chạy": đơn huỷ và dòng huỷ không được tính; sản phẩm ngừng bán không xuất hiện; cửa hàng chưa có đơn → khối hiện sản phẩm mới nhất.
2. "Đã xem": HTML trang (cache) không chứa sản phẩm đã xem của ai; JS hiện đúng thứ tự mới nhất, bỏ sản phẩm đang xem / đã trong giỏ, ẩn khi rỗng.
3. API `ids` chỉ trả sản phẩm còn bán, giữ thứ tự id truyền vào, tối đa 30.
4. "Video hero": URL không phải `https` hoặc không phải mp4/webm bị từ chối khi lưu; không tự phát → có nút phát; giảm chuyển động → không tự phát.
5. Contract test cho ba `StorefrontBlock`.

## 9. Khác biệt có chủ đích so với plugin cũ

- Bán chạy theo cửa sổ thời gian thay vì cộng dồn từ trước tới nay (sản phẩm cũ bán nhiều không chiếm chỗ mãi).
- Lịch sử xem trong trình duyệt: không lưu dữ liệu duyệt web của khách trên server (ít dữ liệu cá nhân hơn), không phá cache CDN.
