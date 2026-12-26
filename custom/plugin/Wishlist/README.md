# vani.wishlist

Khách lưu sản phẩm yêu thích (khách vãng lai lưu ở trình duyệt, gộp khi đăng nhập); báo khi có hàng lại hoặc giảm giá. Đặc tả: [specs/wishlist.md](../../../docs/05-plugin/specs/wishlist.md).

```bash
php artisan vani:plugin:install vani.wishlist && php artisan vani:plugin:enable vani.wishlist
```

- **Storefront**: nút yêu thích ở thẻ sản phẩm (`vani.storefront.plp.card_badges.right`), trang sản phẩm (`vani.storefront.pdp.after_add_to_cart`), biểu tượng ở đầu trang (`vani.storefront.header.actions`); trang `/yeu-thich` và `/tai-khoan/yeu-thich`.
- **Storefront API**: `GET …/x/vani-wishlist/items`, `GET …/ids`, `POST …/items`, `DELETE …/items/{product}`, `POST …/items/merge` (gộp danh sách của trình duyệt khi đăng nhập).
- **Thông báo** (`Notifier`): có hàng lại (nghe `AvailabilityChanged`), giảm giá (nghe `PriceChanged`); bật/tắt bằng `notify_back_in_stock`, `notify_price_drop`. Gộp/ẩn danh theo `CustomerMerged`, `CustomerAnonymized`. Bản sao dữ liệu cá nhân của khách có danh sách này (`PersonalDataProvider`).
- **Dữ liệu**: `plg_wishlist_items`.
