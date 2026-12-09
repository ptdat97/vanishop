# vani.store-contents

Plugin nội dung (`kind: content`). Nội dung bán hàng ngoài mô tả catalog ([đặc tả store-content.md](../../../docs/05-plugin/specs/store-content.md)), chuyển từ `vani.cms` 1.5 và mở rộng cho thương hiệu, bộ sưu tập.

- **Thanh thông báo** đầu trang: nhiều dòng Markdown một dòng (đậm, link), tự xoay vòng (thời gian hiện/chuyển cấu hình), nút trước/sau, dừng khi rê chuột, tôn trọng "giảm chuyển động"; màu nền/chữ; khung giờ từ–đến (giờ cửa hàng). Render qua slot `layout.body_start` — khi bật, để trống dòng thông báo của theme.
- **Hộp ưu đãi** ở trang sản phẩm: một nội dung Markdown chung, vị trí sau giá / sau nút thêm vào giỏ / sau mô tả; ẩn riêng từng sản phẩm.
- **Điểm nổi bật**: form sản phẩm → Nội dung thêm, mỗi dòng một ý (tối đa 8, theo ngôn ngữ), hiện dưới tên sản phẩm.
- **Banner đầu trang**: Admin → Nội dung → Nội dung bổ sung, và phần form trên form danh mục / thương hiệu / bộ sưu tập (mỗi đối tượng một banner, ảnh desktop + mobile từ Thư viện ảnh, nút link trong cửa hàng hoặc `https`), hiện trước bộ lọc.
- **Storefront API** (headless): trang sản phẩm có `extensions["vani.store-contents"]` = `{highlights, promo_box}`; trang danh mục/thương hiệu/bộ sưu tập có `extensions["vani.store-contents"].banner` (Core 0.5.181).
- **Dữ liệu:** bảng `plg_store_contents_product_extras`, `plg_store_contents_banners`. Tắt plugin thì URL, menu, khối và API đều biến mất; dữ liệu vẫn giữ.

## An toàn

Khi render, HTML thô bị bỏ và link `javascript:`/`data:` bị chặn. Ảnh từ Thư viện ảnh chèn `![mô tả](media:123)`; ảnh đang dùng được khai báo với Core (`MediaDirectory::syncUsages`) nên Thư viện ảnh không cho xoá.
