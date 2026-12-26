# vani.product-reviews

Khách đã nhận hàng chấm sao, viết nhận xét, gửi ảnh và cho biết size có vừa không; cửa hàng duyệt, trả lời, ẩn. Điểm sao hiện ở thẻ sản phẩm, trang sản phẩm và JSON-LD. Đặc tả: [specs/product-reviews.md](../../../docs/05-plugin/specs/product-reviews.md).

```bash
php artisan vani:plugin:install vani.product-reviews && php artisan vani:plugin:enable vani.product-reviews
php artisan vani:product-reviews:backfill --days=90   # chạy một lần: nạp đơn đã giao trước khi cài
```

- **Storefront**: sao trên thẻ (`vani.storefront.plp.card.actions`), dưới tên và khối đánh giá ở trang sản phẩm (`vani.storefront.pdp.after_title`, `after_videos`), trang viết từ tin mời `/danh-gia-don-hang?token=…`, `/tai-khoan/danh-gia`, nút ở chi tiết đơn đã giao.
- **Storefront API** ([openapi.json](openapi.json)): `GET …/x/vani-product-reviews/products/{id}/reviews`, `invitations/{token}`, `pending`, `mine`; `POST …/reviews`, `PATCH …/reviews/{id}`; `extensions["vani.product-reviews"]` trên `product` và `product_card`.
- **Admin**: Catalog → Đánh giá (quyền `reviews.view`; duyệt, từ chối, ẩn, trả lời, xoá ảnh: `reviews.moderate`), cột "Đánh giá" ở Sản phẩm, ô "Việc cần làm".
- **Tin** `review_request` (`Notifier`): một tin mỗi đơn, sau `invite_after_days` ngày kể từ khi giao.
- **Nghe event**: `OrderDelivered`, `CustomerMerged`, `CustomerAnonymized`.
- **Dữ liệu cá nhân** (`PersonalDataProvider`): góp đánh giá của khách, kể cả đánh giá chưa đăng; không có lý do từ chối nội bộ.
- **Lệnh định kỳ**: `vani:product-reviews:invite` (hằng giờ), `vani:product-reviews:backfill --days=3` (hằng ngày, bù event bị mất).
- **Dữ liệu**: `plg_product_reviews_purchases`, `_reviews`, `_photos`, `_summaries`, `_events`.
