# vani.compliance-vn

Plugin hệ thống (`"bundled": true`): quy định của pháp luật Việt Nam với website bán hàng ([ADR-062](../../../docs/19-adr/ADR-062-market-neutral-core.md)). Core và theme không chứa luật của nước nào; nước khác là một plugin `vani.compliance-<mã nước>` riêng.

| Phần | Căn cứ | Điểm mở rộng |
|---|---|---|
| Thông tin chủ quản website, link và biểu tượng xác nhận của Bộ Công Thương ở chân trang | Điều 4 Nghị định 248/2026/NĐ-CP | slot `vani.storefront.layout.footer.after`, `StorefrontEnricher` (`store`) |
| Mức giảm giá tối đa mặc định 50% | Điều 7 Nghị định 81/2018/NĐ-CP | `SettingDefaults` (`pricing.max_discount_percent`) |
| Giờ gửi tin quảng cáo mặc định 07:00–22:00 | Khoản 6 Điều 13 Nghị định 91/2020/NĐ-CP | `SettingDefaults` (`notification.marketing_hours`) |

- **Mặc định** chỉ có hiệu lực khi nước của cửa hàng (`vanishop.locale.country`) là `VN`. Giá trị Admin đã đặt luôn thắng.
- **Cấu hình** (Admin → Plugin): tên, địa chỉ, nơi cấp nhập theo ngôn ngữ; ngôn ngữ để trống dùng bản của ngôn ngữ mặc định. Có ngày cấp hoặc nơi cấp thì số đăng ký in là giấy chứng nhận đăng ký doanh nghiệp, không có thì in là mã số thuế. Biểu tượng chỉ hiện khi đã có link xác nhận.
- **Trang thanh toán** có chân trang tối giản riêng nên không in phần này.
- **Kiểm tra thiếu** (`vani:plugin:doctor`): `compliance_vn_owner` khi thiếu tên, địa chỉ hoặc số đăng ký; `compliance_vn_terms` khi form mở tài khoản chưa hỏi đồng ý điều khoản. Trang chính sách và phiên bản do `vani.cms` giữ.
- **Storefront API:** `GET /store` → `plugins.vani.compliance-vn` có các ô chữ và link; `extensions["vani.compliance-vn"].moit_badge` là URL ảnh biểu tượng, chỉ có khi đã chọn ảnh và nhập link.
- **Dữ liệu:** không có bảng riêng. Khi cài, seeder chép thông tin đã nhập ở chân trang của theme trước đây sang cài đặt của plugin.
