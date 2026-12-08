# vani.storefront-extras

Khối trang chủ bổ sung cho Builder Engine. Đặc tả: [specs/storefront-extras.md](../../../docs/05-plugin/specs/storefront-extras.md).

```bash
php artisan vani:plugin:install vani.storefront-extras && php artisan vani:plugin:enable vani.storefront-extras
```

- **Khối** (`StorefrontBlock`): `extras_bestsellers` (bán chạy), `extras_video_hero`, `extras_slideshow`, `extras_banner_grid`, `extras_product_tabs`, `extras_features` (biểu tượng + chữ), `extras_markdown`, `extras_category_grid`, `extras_featured_collection`.
- Khối có thẻ sản phẩm khai báo trước (`PrefetchesProductCards`) để trang dựng thẻ một lần.
- Plugin đăng ký preset riêng với tiền tố `storefront-extras.*` cho trình chiếu, poster, banner, danh mục, bộ sưu tập, thẻ sản phẩm và rich text. Có thể ghi đè từng preset ở Admin → Thư viện ảnh → Kích thước ảnh. Ảnh giữ các bản resize phù hợp trong `srcset` và dùng bản lớn nhất cho `src`. Ảnh ngoài Thư viện hoặc quá nhỏ cho mọi preset bị bỏ qua.
- Script của khối ở slot `vani.storefront.layout.body_end`.
- **Dữ liệu**: không có bảng riêng (cấu hình nằm trong khối của Builder).
