# vani.back-in-stock

Khách để lại email hoặc số điện thoại ở size/màu đang hết hàng và nhận **một** tin khi có hàng lại; cửa hàng thấy SKU nào nhiều khách chờ để ưu tiên nhập. Đặc tả: [specs/back-in-stock.md](../../../docs/05-plugin/specs/back-in-stock.md).

```bash
php artisan vani:plugin:install vani.back-in-stock && php artisan vani:plugin:enable vani.back-in-stock
```

- **Storefront**: form trên trang sản phẩm (`vani.storefront.pdp.after_add_to_cart`), `/tai-khoan/bao-co-hang`, trang huỷ `/huy-bao-co-hang?token=…`.
- **Storefront API** ([openapi.json](openapi.json)): `POST|GET …/x/vani-back-in-stock/subscriptions`, `DELETE …/subscriptions/{id}`, `POST …/unsubscribe`.
- **Admin**: Catalog → Khách chờ hàng (quyền `back_in_stock.view`; xem khách chờ theo SKU, báo ngay, huỷ: `back_in_stock.manage`), cột "Khách chờ" ở Tồn kho, ô "Việc cần làm".
- **Tin** `back_in_stock` (`Notifier`, theo yêu cầu của khách). Tin tới số điện thoại chỉ gửi khi có plugin thêm kênh và cửa hàng đã tạo mẫu ở Admin → Thông báo. Mẫu mặc định gửi theo ngôn ngữ khách dùng lúc đăng ký (có tiếng Việt và tiếng Anh).
- **Nghe event**: `AvailabilityChanged`, `OrderPlaced`, `CustomerMerged`, `CustomerAnonymized`.
- **Dữ liệu cá nhân** (`PersonalDataProvider`): góp đăng ký đã gắn với tài khoản; đăng ký của khách vãng lai không gắn tài khoản thì không có trong file.
- **Lệnh định kỳ**: `vani:back-in-stock:sweep` (hằng giờ, báo lô kế tiếp và lần báo bị lỡ), `vani:back-in-stock:prune` (hằng ngày, hết hạn và xoá liên hệ cũ).
- **Dữ liệu**: `plg_back_in_stock_subscriptions`, `plg_back_in_stock_batches`.
