# vani.product-views

Đếm lượt xem trang sản phẩm và hiện cột "Lượt xem 30 ngày" ở danh sách sản phẩm Admin. Core nhận beacon `POST /api/storefront/v1/products/views`, lọc trùng cùng người xem trong 30 phút, chỉ tính mẫu đang bán rồi phát `Modules\Catalog\Events\ProductViewed`; plugin đếm. Kế hoạch tách: [core-plugin-extraction T2](../../../docs/20-roadmap/core-plugin-extraction.md).

```bash
php artisan vani:plugin:install vani.product-views && php artisan vani:plugin:enable vani.product-views
```

- **Đếm**: bộ đếm cache theo (giờ, sản phẩm); `vani:product-views:flush` (mỗi phút) ghi dồn xuống DB, `--compact` (04:40 hằng đêm) gộp dữ liệu cũ hơn 30 ngày theo ngày. Số liệu gần đúng: trễ tối đa ~1 phút, cache bị xoá thì mất phần chưa ghi.
- **Admin**: cột `views` trên danh sách sản phẩm (`adminColumn('product', …)`).
- **Dữ liệu**: `plg_product_views_stats` (product_id, hour UTC, views). Tắt plugin: beacon vẫn trả 204, không đếm.
