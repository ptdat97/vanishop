# vani.provinces-vn

Plugin hệ thống (`"bundled": true`): danh mục địa giới hành chính Việt Nam **2 cấp** (tỉnh/thành – phường/xã) sau sắp xếp 07/2025 — 34 tỉnh/thành, 3.321 phường/xã — cung cấp `Modules\Shared\Contracts\AddressDirectory`.

- Checkout (API + native): `shipping_address.region_code` (tỉnh/thành) + `city_code` (phường/xã) phải hợp lệ và khớp nhau; tên lưu vào đơn lấy theo danh mục.
- Storefront API: `GET /api/storefront/v1/address/VN/regions`, `GET /api/storefront/v1/address/VN/regions/{region}/cities`.
- Dữ liệu: `Database/data/vn-divisions-2025.json` (mã tỉnh theo danh mục Bộ Nội vụ; `code_tms` giữ để đối chiếu). Cập nhật danh mục = thay file + tăng version plugin.
- Tên hai cấp trên form và câu báo lỗi: `Resources/lang` ("Tỉnh/Thành phố", "Phường/Xã").
- Tắt plugin → địa chỉ nhập tự do.
