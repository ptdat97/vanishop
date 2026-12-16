# vani.store-contents

Plugin nội dung (`kind: content`). Nội dung bán hàng ngoài mô tả catalog ([đặc tả store-content.md](../../../docs/05-plugin/specs/store-content.md)), chuyển từ `vani.cms` 1.5 và mở rộng cho thương hiệu, bộ sưu tập.

- **Thanh thông báo** đầu trang: nhiều dòng Markdown một dòng (đậm, link), tự xoay vòng (thời gian hiện/chuyển cấu hình), nút trước/sau, dừng khi rê chuột, tôn trọng "giảm chuyển động"; màu nền/chữ; khung giờ từ–đến (giờ cửa hàng). Render qua slot `layout.body_start`; Storefront API `GET /store` có `extensions["vani.store-contents"].announcement` cho headless (từ 1.2.0). Đây là thanh thông báo duy nhất — theme `vani-base` không còn dòng riêng (Core 0.5.195).
- **Hộp ưu đãi** ở trang sản phẩm: một nội dung Markdown chung, vị trí sau giá / sau nút thêm vào giỏ / sau mô tả; ẩn riêng từng sản phẩm.
- **Điểm nổi bật**: form sản phẩm → Nội dung thêm, mỗi dòng một ý (tối đa 8, theo ngôn ngữ), hiện dưới tên sản phẩm.
- **Banner phần đầu trang (có h1)**: thay phần đầu mặc định của theme (chỉ có tiêu đề + mô tả) bằng banner — trang tất cả danh mục / bộ sưu tập / thương hiệu (slot `categories.header`, `collections.header`, `brands.header`: dòng chữ nhỏ, tiêu đề, giới thiệu, link xuống danh sách) và trang danh mục / thương hiệu / bộ sưu tập (slot `plp.header`: tên, mô tả, ảnh hoặc logo). Một view `catalog-banner`, dữ liệu dựng ở `CatalogBannerView`. Headless tự dựng phần này (chữ cố định + dữ liệu sẵn có của trang).
- **Banner đầu trang**: Admin → Nội dung → Nội dung bổ sung, và phần form trên form danh mục / thương hiệu / bộ sưu tập (mỗi đối tượng một banner, ảnh desktop + mobile từ Thư viện ảnh, nút link trong cửa hàng hoặc `https`), hiện trước bộ lọc.
- **Storefront API** (headless): trang sản phẩm có `extensions["vani.store-contents"]` = `{highlights, promo_box}`; trang danh mục/thương hiệu/bộ sưu tập có `extensions["vani.store-contents"].banner` (Core 0.5.181).
- **Dữ liệu:** bảng `plg_store_contents_product_extras`, `plg_store_contents_banners`. Tắt plugin thì URL, menu, khối và API đều biến mất; dữ liệu vẫn giữ.

## An toàn

Khi render, HTML thô bị bỏ và link `javascript:`/`data:` bị chặn. Ảnh từ Thư viện ảnh chèn `![mô tả](media:123)`; ảnh đang dùng được khai báo với Core (`MediaDirectory::syncUsages`) nên Thư viện ảnh không cho xoá.
