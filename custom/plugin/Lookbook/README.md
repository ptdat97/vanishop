# vani.lookbook

Bộ ảnh thời trang theo mùa/chủ đề: trang danh sách, trang chi tiết dạng thư viện ảnh, khối trang chủ, dẫn sang danh mục liên quan. Đặc tả: [specs/lookbook.md](../../../docs/05-plugin/specs/lookbook.md).

```bash
php artisan vani:plugin:install vani.lookbook && php artisan vani:plugin:enable vani.lookbook
```

- **Admin → Lookbook** (`/admin/plugins/vani-lookbook`): tạo/sửa/xoá lookbook, ảnh và thứ tự ảnh, gắn sản phẩm. Quyền `lookbook.view`, `lookbook.manage`. Cài đặt: số lookbook mỗi trang (`per_page`).
- **Storefront**: trang `/lookbook`, `/lookbook/{slug}`; khối trang chủ `lookbook_latest` (`StorefrontBlock`; kiểu thẻ, ảnh tròn, lưới ghép, ô ảnh dọc trượt ngang); sitemap (`SitemapProvider`); cỡ ảnh riêng (`ImageSizeProvider`).
- **Storefront API**: `GET /api/storefront/v1/x/vani-lookbook/lookbooks`, `GET …/lookbooks/{slug}` (có `slugs`, `locales` để dựng hreflang).
- **Dữ liệu**: `plg_lookbooks`, `plg_lookbook_images`.
