# vani.cms

Plugin nội dung, plugin hệ thống (`kind: content`). Đây là implementation tham chiếu cho `storefrontPages(..., prefix:)` và `SitemapProvider` (Core 0.3.14).

- **Trang** `/trang/{slug}`: giới thiệu, chính sách đổi trả, bảo mật… Mỗi trang có thể hiện link ở menu đầu trang và/hoặc chân trang, kèm thứ tự sắp xếp.
- **Tin tức** `/tin-tuc`, `/tin-tuc/{slug}`: bài viết có ảnh bìa, tóm tắt và phân trang. Thêm link đến trang tin tức trong Admin → Giao diện → Menu nếu muốn hiển thị ở header.
- **Soạn thảo** (Admin → Nội dung, quyền `cms.view` / `cms.manage`):
  - Nội dung viết bằng Markdown (GFM). Có xem trước, chèn ảnh từ Thư viện ảnh, và trường SEO (tiêu đề, mô tả).
  - Trạng thái nháp/đăng; có thể hẹn giờ đăng theo giờ Việt Nam.
  - Xem trước bản nháp trên storefront bằng link ký, hết hạn sau 30 phút, có `noindex`.
- **An toàn:** khi render, HTML thô bị bỏ và link `javascript:`/`data:` bị chặn. Người soạn không chèn được script vào storefront.
- **Ảnh** (từ 1.1.0) lấy từ **Thư viện ảnh dùng chung** của Core qua modal chọn ảnh (cần quyền `media.view`; tải ảnh mới trong modal cần `media.manage`):
  - Ảnh bìa lưu `cover_media_id`. Bài viết có thể gắn thêm `cover_mobile_media_id` cho ảnh bìa trang chi tiết dưới 768 px. Ảnh trong bài chèn dạng `![mô tả](media:123)`. URL thật (bản thu nhỏ trong `public/cache`, `srcset`) được tạo lúc hiển thị nên không vỡ khi bật/tắt WebP hay đổi disk. Ảnh đã bị xoá khỏi thư viện thì không hiển thị.
  - Ảnh đang dùng ở trang/bài được khai báo với Core (`MediaDirectory::syncUsages`), nên Thư viện ảnh không cho xoá. Xoá bài, hoặc gỡ plugin có xoá dữ liệu, thì bỏ khai báo này.
  - Cột ảnh bìa tải riêng của 1.0 (`cover_path`) ngừng hiển thị ở 1.9.7, xoá cột ở 1.9.8: plugin chỉ dùng URL ảnh do Core cấp.
  - Nâng từ 1.0: `php artisan vani:plugin:upgrade vani.cms`.
- **Khối page builder** `cms_latest_posts` (bài viết mới) dùng cho trang chủ.
- **Cache trang công khai** (ADR-051): trang và bài viết gắn tag theo ID; danh sách bài viết và khối bài mới ghi tag bộ sưu tập kể cả khi rỗng; chuyên mục và menu có tag riêng. Lưu/xoá chỉ làm mới các trang phụ thuộc ở lô kế tiếp, không xoá toàn bộ cache. Thay đổi URL CMS cũng làm mới cache sitemap trong cùng lô; sửa nội dung không ảnh hưởng URL thì không làm mới sitemap.
- **Sitemap:** các trang, bài và chuyên mục có bài đã đăng được đưa vào `/sitemap.xml`. Cache sitemap vẫn dùng TTL stale-while-revalidate làm giới hạn an toàn; URL từ catalog/plugin và nội dung CMS tự đến giờ xuất bản vẫn dựa vào TTL.
- **Link cho menu** (từ 1.3.0, Core 0.3.58): loại link `page` (Trang nội dung) và `article` (Bài viết) cho Admin → Giao diện → Menu. Chỉ nội dung đang công khai mới hiện; nháp/hẹn giờ chưa tới thì mục menu tự ẩn.
- **Chuyên mục tin tức** (từ 1.4.0): Admin → Nội dung → Bài viết → Chuyên mục. Một cấp, URL `/tin-tuc/{chuyên-mục}` dùng chung không gian đường dẫn với bài viết (lưu bị từ chối nếu trùng). Trang tin tức có thanh chuyên mục (chỉ chuyên mục có bài công khai); xoá chuyên mục thì bài của nó thành "không chuyên mục". Link menu `article_category`; chuyên mục vào sitemap.
- **Trang khách phải đồng ý khi mở tài khoản** ([ADR-062](../../../docs/19-adr/ADR-062-market-neutral-core.md)): đánh dấu ở form trang; form mở tài khoản hiện ô đồng ý kèm link các trang đang công khai (`RegistrationConsent`). Không đánh dấu trang nào thì không hỏi. Tab **Chính sách** công bố bản chụp nội dung mọi ngôn ngữ thành phiên bản đánh số, không sửa hay xoá được; trang khách trong Admin mở lại đúng bản khách đã đồng ý (quyền `cms.view` hoặc `customers.view`). Đã công bố thì form mở tài khoản mở đúng bản đó ở `/trang/{slug}/v{số}` (`noindex`; API `GET …/pages/{slug}/versions/{number}`): sửa trang mà chưa công bố không đổi nội dung khách đồng ý. Ảnh trong một phiên bản không xoá được khỏi Thư viện ảnh. Tab Chính sách còn liệt kê trang nào có ở chân trang, form mở tài khoản, trang thanh toán (menu `checkout`, đọc qua `MenuLinks`), và báo trang chính sách thiếu một nơi.
- **Sản phẩm trong bài** (từ 1.4.0): gắn tối đa 12 mẫu (tìm theo tên/mã, sắp thứ tự), hiện bằng thẻ sản phẩm của theme ở cuối bài; mẫu bị ẩn/ngừng bán tự bỏ khi hiển thị. Nâng từ bản trước: `php artisan vani:plugin:upgrade vani.cms`.
- **Storefront API** (headless): `GET /api/storefront/v1/x/vani-cms/pages/{slug}`, `GET …/categories`, `GET …/posts?per_page=&category=`, `GET …/posts/{slug}` (có `category`, `products`). Trang, chuyên mục và chi tiết bài viết có `slugs`, `locales` để dựng hreflang. Link trang ở đầu trang và chân trang: `extensions["vani.cms"]` của `GET /store` (`header_links`, `footer_links`).
- **Bản dịch:** cửa hàng chạy nhiều ngôn ngữ thì form trang, bài viết, chuyên mục có thêm một khối cho mỗi ngôn ngữ khác ngôn ngữ mặc định ([ADR-038 §4–6](../../../docs/19-adr/ADR-038-localized-storefront-urls.md)):
  - Đường dẫn riêng để trống thì dùng đường dẫn gốc; có đường dẫn riêng thì URL gốc dưới `/en` chuyển hướng 301.
  - Đã dịch thì phải có tiêu đề và nội dung. Tóm tắt, SEO để trống thì lấy từ nội dung bản dịch, không lấy chữ của ngôn ngữ mặc định.
  - Chưa dịch thì khách thấy bản gốc, trang `noindex`, không vào sitemap. Trạng thái đăng, giờ đăng, ảnh bìa, sản phẩm dùng chung mọi ngôn ngữ.
- **Dữ liệu:** bảng `plg_cms_pages`, `plg_cms_posts`, `plg_cms_categories`, `plg_cms_translations`, `plg_cms_policy_versions`. Tắt plugin thì URL, menu, khối và API đều biến mất; dữ liệu vẫn giữ.

> Tính năng "Nội dung thêm" (thanh thông báo, hộp ưu đãi, điểm nổi bật sản phẩm, banner đầu trang danh mục) đã chuyển sang plugin `vani.store-contents` từ 1.10.0.

## Quyết định

- **URL cố định** (Owner chốt 2026-10-03): trang ở `/trang/{slug}`, tin tức ở `/tin-tuc` và `/tin-tuc/{slug}`. Không có cấu hình đổi prefix: URL ổn định cho SEO, và route đăng ký lúc boot nên không phụ thuộc cấu hình trong DB (chạy được với `route:cache`).

## Chưa làm

- **Trình soạn thảo WYSIWYG** (hoãn, Owner 2026-10-03): hiện soạn bằng Markdown. Khi làm cần trình soạn thảo trực quan ở Admin (gói npm) và bộ làm sạch HTML theo allowlist ở server (gói PHP), nên phải duyệt dependency theo R25 + ghi ADR. Giữ Markdown làm định dạng lưu, hoặc chuyển sang HTML đã làm sạch: quyết định khi làm.
- Thẻ (tag) cho bài viết, lịch sử phiên bản, lượt xem bài.
