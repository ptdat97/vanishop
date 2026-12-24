# vani.shipping-international

Phí giao ra nước ngoài theo nước và khối lượng đơn ([ADR-061](../../../docs/19-adr/ADR-061-cross-border-markets.md) §8), đóng góp `ShippingRateProvider`.

- **Cấu hình:** Admin → Phí giao quốc tế. Trang liệt kê các nước đang bán bằng tiền tệ khác tiền tệ cửa hàng (`StoreCountries`), kể cả thị trường chưa bật, và báo nước chưa có phí. Mỗi nước có các dòng "nặng tới … gram, phí …", nhập bằng tiền tệ của nước đó. Plugin không có phí mặc định.
- **Cách tính:** lấy mức cân nhỏ nhất đủ chứa khối lượng cả đơn. Khách thấy phương thức `international`.
- **Không có phương thức giao** (khách không đặt được) khi: nước chưa có phí, đơn vượt mức cao nhất, SKU thiếu khối lượng, hoặc bảng phí nhập ở tiền tệ khác tiền tệ của đơn.
- **Quyền:** `shipping_international.view`, `shipping_international.manage`.
- **Dữ liệu:** bảng `plg_shipping_international_rates`, mỗi nước một dòng.

## Giới hạn

- Chỉ tính theo khối lượng thực. Hãng tính theo khối lượng quy đổi từ kích thước kiện thì phí nhập phải tính sẵn phần đó.
- Không gồm thuế nhập khẩu: người nhận trả, trang thanh toán đã ghi rõ.
