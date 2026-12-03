# vani.size-chart

Bảng size gắn theo sản phẩm, danh mục hoặc thương hiệu, kèm gợi ý size theo số đo. Đặc tả: [specs/size-chart.md](../../../docs/05-plugin/specs/size-chart.md).

```bash
php artisan vani:plugin:install vani.size-chart && php artisan vani:plugin:enable vani.size-chart
```

- **Admin → Bảng size** (`/admin/plugins/vani-size-chart`): tạo/sửa/xoá bảng size, quy tắc gợi ý, phạm vi áp dụng. Quyền `size_chart.view`, `size_chart.manage`.
- **Storefront**: nút và bảng size ở slot `vani.storefront.pdp.add_to_cart_fields`; dữ liệu cho Storefront API qua `StorefrontEnricher`.
- **Dữ liệu**: `plg_size_charts`, `plg_size_chart_assignments`.
