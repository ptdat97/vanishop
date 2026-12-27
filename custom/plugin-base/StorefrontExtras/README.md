# vani.storefront-extras

Khối trang chủ bổ sung cho Builder Engine. Đặc tả: [specs/storefront-extras.md](../../../docs/05-plugin/specs/storefront-extras.md).

```bash
php artisan vani:plugin:install vani.storefront-extras && php artisan vani:plugin:enable vani.storefront-extras
```

- **Khối** (`StorefrontBlock`): `extras_bestsellers` (bán chạy), `extras_video_hero`, `extras_slideshow`, `extras_banner_grid`, `extras_product_tabs`, `extras_features` (biểu tượng + chữ), `hero` (banner chính), `rich_text` (đoạn văn bản), `extras_category_grid`, `extras_featured_collection`, `extras_product_rail`, `extras_category_tiles`, `extras_collection_rail`, `extras_story_grid`.
- Khối có thẻ sản phẩm khai báo trước (`PrefetchesProductCards`) để trang dựng thẻ một lần.
- Plugin đăng ký preset riêng với tiền tố `storefront-extras.*` cho trình chiếu, poster, banner, danh mục, bộ sưu tập, thẻ sản phẩm và rich text. Có thể ghi đè từng preset ở Admin → Thư viện ảnh → Kích thước ảnh. Ảnh giữ các bản resize phù hợp trong `srcset` và dùng bản lớn nhất cho `src`. Ảnh ngoài Thư viện hoặc quá nhỏ cho mọi preset bị bỏ qua.
- Script của khối ở slot `vani.storefront.layout.body_end`.
- CSS của khối có bố cục riêng: `public/blocks.css`, khối tự nhúng partial `styles`. Ô ảnh, lưới ghép, dải ô rộng và tràn lề dùng lớp của theme ([storefront §5](../../../docs/14-storefront/storefront.md)).
- Cài đặt `bestseller_badge_count`: số sản phẩm gắn nhãn "Bán chạy" trên thẻ và trang sản phẩm (0 = tắt); dữ liệu ở enricher `product_card` và `product`.
- **Dữ liệu**: không có bảng riêng (cấu hình nằm trong khối của Builder).
