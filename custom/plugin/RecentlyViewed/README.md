# vani.recently-viewed

Lịch sử xem sản phẩm lưu trong trình duyệt (không lưu ở server); gợi ý "Đã xem gần đây" ở trang sản phẩm và trang giỏ. Đặc tả: [specs/storefront-extras.md §3.2, §5](../../../docs/05-plugin/specs/storefront-extras.md).

```bash
php artisan vani:plugin:install vani.recently-viewed && php artisan vani:plugin:enable vani.recently-viewed
```

- **Storefront**: slot `vani.storefront.pdp.after_related_products` (trang sản phẩm), `vani.storefront.cart.after_lines` (trang giỏ), script ở `vani.storefront.layout.body_end`.
- **Cài đặt**: hiện ở trang giỏ (`recent_on_cart`), số sản phẩm ở trang giỏ (`recent_on_cart_limit`).
- **Dữ liệu**: không có bảng riêng.
