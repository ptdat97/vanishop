# vani.cms

Plugin nội dung (`kind: content`). Đây là implementation tham chiếu cho `storefrontPages(..., prefix:)` và `SitemapProvider` (Core 0.3.14).

- **Trang** `/trang/{slug}`: giới thiệu, chính sách đổi trả, bảo mật… Mỗi trang có thể hiện link ở menu đầu trang và/hoặc chân trang, kèm thứ tự sắp xếp.
- **Tin tức** `/tin-tuc`, `/tin-tuc/{slug}`: bài viết có ảnh bìa, tóm tắt và phân trang. Thêm link đến trang tin tức trong Admin → Giao diện → Menu nếu muốn hiển thị ở header.
- **Soạn thảo** (Admin → Nội dung, quyền `cms.view` / `cms.manage`):
  - Nội dung viết bằng Markdown (GFM). Có xem trước, chèn ảnh từ Thư viện ảnh, và trường SEO (tiêu đề, mô tả).
  - Trạng thái nháp/đăng; có thể hẹn giờ đăng theo giờ Việt Nam.
  - Xem trước bản nháp trên storefront bằng link ký, hết hạn sau 30 phút, có `noindex`.
- **An toàn:** khi render, HTML thô bị bỏ và link `javascript:`/`data:` bị chặn. Người soạn không chèn được script vào storefront.
- **Ảnh** (từ 1.1.0) lấy từ **Thư viện ảnh dùng chung** của Core qua modal chọn ảnh (cần quyền `media.view`; tải ảnh mới trong modal cần `media.manage`):
  - Ảnh bìa lưu `cover_media_id`; ảnh trong bài chèn dạng `![mô tả](media:123)`. URL thật (bản thu nhỏ trong `public/cache`, `srcset`) được tạo lúc hiển thị nên không vỡ khi bật/tắt WebP hay đổi disk. Ảnh đã bị xoá khỏi thư viện thì không hiển thị.
  - Ảnh đang dùng ở trang/bài được khai báo với Core (`MediaDirectory::syncUsages`), nên Thư viện ảnh không cho xoá. Xoá bài, hoặc gỡ plugin có xoá dữ liệu, thì bỏ khai báo này.
  - Ảnh bìa tải riêng của bài tạo ở 1.0 (thư mục `cms/`, cột `cover_path`) không hiển thị từ 1.9.7: plugin chỉ dùng URL ảnh do Core cấp. Chọn lại ảnh bìa từ thư viện cho các bài này.
  - Nâng từ 1.0: `php artisan vani:plugin:upgrade vani.cms`.
- **Khối page builder** `cms_latest_posts` (bài viết mới) dùng cho trang chủ.
- **Cache trang công khai** (ADR-051): trang và bài viết gắn tag theo ID; danh sách bài viết và khối bài mới ghi tag bộ sưu tập kể cả khi rỗng; chuyên mục và menu có tag riêng. Lưu/xoá chỉ làm mới các trang phụ thuộc ở lô kế tiếp, không xoá toàn bộ cache. Thay đổi URL CMS cũng làm mới cache sitemap trong cùng lô; sửa nội dung không ảnh hưởng URL thì không làm mới sitemap.
- **Sitemap:** các trang, bài và chuyên mục có bài đã đăng được đưa vào `/sitemap.xml`. Cache sitemap vẫn dùng TTL stale-while-revalidate làm giới hạn an toàn; URL từ catalog/plugin và nội dung CMS tự đến giờ xuất bản vẫn dựa vào TTL.
- **Link cho menu** (từ 1.3.0, Core 0.3.58): loại link `page` (Trang nội dung) và `article` (Bài viết) cho Admin → Giao diện → Menu. Chỉ nội dung đang công khai mới hiện; nháp/hẹn giờ chưa tới thì mục menu tự ẩn.
- **Chuyên mục tin tức** (từ 1.4.0): Admin → Nội dung → Bài viết → Chuyên mục. Một cấp, URL `/tin-tuc/{chuyên-mục}` dùng chung không gian đường dẫn với bài viết (lưu bị từ chối nếu trùng). Trang tin tức có thanh chuyên mục (chỉ chuyên mục có bài công khai); xoá chuyên mục thì bài của nó thành "không chuyên mục". Link menu `article_category`; chuyên mục vào sitemap.
- **Sản phẩm trong bài** (từ 1.4.0): gắn tối đa 12 mẫu (tìm theo tên/mã, sắp thứ tự), hiện bằng thẻ sản phẩm của theme ở cuối bài; mẫu bị ẩn/ngừng bán tự bỏ khi hiển thị. Nâng từ bản trước: `php artisan vani:plugin:upgrade vani.cms`.
- **Nội dung thêm** (từ 1.5.0, [đặc tả](../../../docs/05-plugin/specs/store-content.md)):
  - *Thanh thông báo* đầu trang: nhiều dòng Markdown một dòng (đậm, link), tự xoay vòng (thời gian hiện/chuyển cấu hình), nút trước/sau, dừng khi rê chuột, không tự xoay khi hệ điều hành bật "giảm chuyển động"; màu nền/chữ; khung giờ từ–đến (giờ cửa hàng). Đây là bản đầy đủ của dòng thông báo đơn trong theme (Giao diện → Đầu & chân trang) — khi bật, để trống dòng của theme.
  - *Hộp ưu đãi* ở trang sản phẩm: một nội dung Markdown chung, vị trí sau giá / sau nút thêm vào giỏ / sau mô tả; ẩn riêng từng sản phẩm.
  - *Điểm nổi bật*: form sản phẩm → Nội dung thêm, mỗi dòng một ý (tối đa 8, theo ngôn ngữ), hiện dưới tên sản phẩm.
  - *Banner danh mục*: Admin → Nội dung → Banner danh mục (mỗi danh mục một banner, ảnh desktop + mobile từ Thư viện ảnh, nút link trong cửa hàng hoặc `https`), hiện trước bộ lọc.
  - Cấu hình: Admin → Plugin → vani.cms → Cấu hình. Nâng từ bản trước: `php artisan vani:plugin:upgrade vani.cms` (thêm bảng + publish `announcement.js`).
- **Storefront API** (headless): `GET /api/storefront/v1/x/vani-cms/pages/{slug}`, `GET …/categories`, `GET …/posts?per_page=&category=`, `GET …/posts/{slug}` (có `category`, `products`). Trang sản phẩm có `extensions["vani.cms"]` = `{highlights, promo_box}` (1.5.0).
- **Dữ liệu:** bảng `plg_cms_pages`, `plg_cms_posts`, `plg_cms_categories`, `plg_cms_product_extras`, `plg_cms_category_banners`. Tắt plugin thì URL, menu, khối và API đều biến mất; dữ liệu vẫn giữ.

## Quyết định

- **URL cố định** (Owner chốt 2026-10-03): trang ở `/trang/{slug}`, tin tức ở `/tin-tuc` và `/tin-tuc/{slug}`. Không có cấu hình đổi prefix: URL ổn định cho SEO, và route đăng ký lúc boot nên không phụ thuộc cấu hình trong DB (chạy được với `route:cache`).

## Chưa làm

- **Trình soạn thảo WYSIWYG** (hoãn, Owner 2026-10-03): hiện soạn bằng Markdown. Khi làm cần trình soạn thảo trực quan ở Admin (gói npm) và bộ làm sạch HTML theo allowlist ở server (gói PHP), nên phải duyệt dependency theo R25 + ghi ADR. Giữ Markdown làm định dạng lưu, hoặc chuyển sang HTML đã làm sạch: quyết định khi làm.
- Đa ngôn ngữ, thẻ (tag) cho bài viết, lịch sử phiên bản, lượt xem bài.
