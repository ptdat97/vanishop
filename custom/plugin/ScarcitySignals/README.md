# vani.scarcity-signals

Trang sản phẩm hiện "Chỉ còn N" của đúng phân loại khách đang chọn và "Đã bán N trong X ngày"; nhãn "Sắp hết" ở danh sách. Mọi con số đọc từ tồn kho (`AvailabilityReader`) và đơn đã thu tiền/đã giao (`OrderStatistics`), không có chế độ bịa số. Đặc tả: [specs/scarcity-signals.md](../../../docs/05-plugin/specs/scarcity-signals.md).

```bash
php artisan vani:plugin:install vani.scarcity-signals && php artisan vani:plugin:enable vani.scarcity-signals
```

- **Storefront**: slot `vani.storefront.pdp.after_price`, `vani.storefront.pdp.badges`, `vani.storefront.pdp.add_to_cart_fields`, `vani.storefront.plp.card_badges`; dữ liệu cho Storefront API qua `StorefrontEnricher`.
- **Cài đặt**: ngưỡng sắp hết (`low_stock_threshold`, ghi đè theo danh mục `threshold_overrides`), số ngày tính đã bán (`sold_window_days`), số bán tối thiểu để hiện (`sold_min_to_show`), bật/tắt từng tín hiệu (`show_low_stock`, `show_sold_count`, `show_list_label`).
- **Dữ liệu**: không có bảng riêng.
