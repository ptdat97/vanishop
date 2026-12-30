# Việt Nam: localization & compliance

> Trạng thái: **Partially Implemented** — địa giới 2 cấp, SĐT, tiền/ngày theo thị trường đã có; mục pháp lý và plugin VN ghi trạng thái theo từng mục.

> Các mục pháp lý dưới đây là **tóm tắt để định hướng kỹ thuật**, cần bộ phận pháp chế xác nhận văn bản hiện hành trước khi go-live (quy định thay đổi thường xuyên).

> **Core** đảm nhận các nền tảng VN: contract địa giới hành chính (§1 — dữ liệu ở plugin `vani.provinces-vn`), SĐT/tên/tiếng Việt (§2), tiền tệ/ngày (§3); cơ chế nước nào cũng cần như lịch sử đồng ý, trần giảm giá, khung giờ gửi tin, lịch sử giá. **Plugin**: quy định của luật Việt Nam (§6, `vani.compliance-vn`, [ADR-062](../19-adr/ADR-062-market-neutral-core.md)), thanh toán/vận chuyển VN (§4), hoá đơn điện tử (§5), Zalo Mini App (§7) — xem [plugin-catalog](../05-plugin/plugin-catalog.md).

## 1. Địa chỉ & địa giới hành chính *(Core: contract · plugin `vani.provinces-vn`: dữ liệu)*

- Từ **01/07/2025**, Việt Nam áp dụng **chính quyền địa phương 2 cấp**: **34 tỉnh/thành phố** và **cấp xã (phường/xã/đặc khu)**, **bỏ cấp quận/huyện**.
- **Hiện trạng:** Core khai báo contract `Shared\Contracts\AddressDirectory`; plugin `vani.provinces-vn` (repo `vanishop-plugins`, [ADR-064](../19-adr/ADR-064-market-plugins-optional.md)) cung cấp danh mục 2 cấp (34 tỉnh/thành, 3.321 phường/xã). Checkout (API + native) kiểm `region_code` (tỉnh/thành) + `city_code` (phường/xã) hợp lệ và khớp nhau, tên lưu vào đơn lấy theo danh mục; Storefront API `GET /address/VN/regions`, `/address/VN/regions/{region}/cities`. Tên hai cấp trên form và câu báo lỗi do plugin đặt (`labels()`). Tắt plugin → địa chỉ nhập tự do.
- Địa chỉ lưu theo khuôn chung của mọi nước: `country_code`, `region_code`, `region`, `city_code`, `city`, `postal_code`, `street_line`, **chụp tên** đầy đủ tại thời điểm đặt hàng (không phụ thuộc danh mục sau này).
- **Nước khác** ([ADR-061 §6](../19-adr/ADR-061-cross-border-markets.md)): cùng khuôn; không có danh mục thì nhập tay và để trống mã. `country_code` trống là nước của cửa hàng. Bộ ô và trường bắt buộc theo nước ở `Shared\Contracts\ShippingAddresses::format()`; chỉ nhận nước thuộc thị trường đang bật. Mỗi `AddressDirectory` khai nước của mình bằng `countryCode()`. Số điện thoại theo nước giao: policy có mã trùng mã nước, không có thì chỉ nhận dạng `+…`. Hiện mới nhận qua Storefront API; form trên website và Admin làm ở đợt 3.
- **Chưa làm:** ánh xạ địa chỉ cũ 3 cấp → mới 2 cấp (gợi ý "Phường X (trước đây thuộc Quận Y)"). Tìm phường/xã gõ không dấu đã có trên form checkout và sổ địa chỉ (0.5.24, lọc danh sách của tỉnh đang chọn — chưa tìm toàn quốc theo tên).
- VAT gồm trong giá: plugin `vani.tax-vn-vat` (thuế suất ở Admin → Plugin, mặc định 10%) — kế toán xác nhận mức hiện hành.
- Nguồn dữ liệu: danh mục đơn vị hành chính của Bộ Nội vụ, đóng gói trong plugin `vani.provinces-vn` (`Database/data/vn-divisions-2025.json`); cập nhật = thay file + tăng version plugin.

## 2. Số điện thoại, tên, ngôn ngữ

- Chuẩn hoá SĐT về E.164 (`+849xxxxxxxx`), chấp nhận nhập `09…`, `849…`, có/không khoảng trắng; kiểm tra đầu số di động hợp lệ.
- Hiển thị SĐT dạng trong nước `09xxxxxxxx` (0.5.217 storefront, 0.5.218 Admin): view storefront gọi `vani_phone()`, class PHP gọi `Shared\Support\Phones::display()`; bản che `091****678` (`ContactMask`). Dữ liệu lưu, API và file xuất giữ E.164.
- Họ tên: 1 trường `full_name` (người Việt không quen tách họ/tên); nếu cần thì tách phía sau.
- Tiếng Việt có dấu: UTF-8 toàn hệ thống; collation/tìm kiếm **không phân biệt dấu** (collation `utf8mb4_0900_ai_ci` của MySQL cho so sánh không dấu; cột `search_text` đã bỏ dấu + chuyển `đ→d` cho tìm kiếm trong DB — tìm kiếm storefront cũng chạy bằng truy vấn SQL).
- Slug URL: bỏ dấu (`áo sơ mi lụa` → `ao-so-mi-lua`), xử lý đúng chữ `đ` → `d`.

## 3. Tiền tệ, số, ngày

| Mục | Quy ước |
|---|---|
| Tiền | VND, **số nguyên**, không phần thập phân. Hiển thị `1.250.000 ₫` hoặc `1.250.000đ` (cấu hình của cửa hàng) |
| Làm tròn | Giảm % → làm tròn đến đồng ở từng dòng; tổng đơn = tổng các dòng |
| Số | Dấu `.` phân cách nghìn, `,` thập phân |
| Ngày giờ | `dd/mm/yyyy`, múi giờ `Asia/Ho_Chi_Minh` (Admin → Cài đặt → Cửa hàng đổi được); DB lưu UTC |

## 4. Thanh toán & giao nhận *(plugin)*

- **COD** vẫn chiếm tỷ trọng lớn → đầu tư: chấm điểm rủi ro "bom hàng", đối soát COD theo bảng kê của hãng ([order](../09-order/order.md)).
- **Chuyển khoản** tăng mạnh → mã QR điền sẵn số tiền và mã đơn ở trang đơn, xác nhận hàng loạt bằng file sao kê.
- **Hãng vận chuyển** phổ biến: GHN, GHTK, Viettel Post, VNPost, J&T Express, Ninja Van, BEST Express, Ahamove/Grab/Be (giao nhanh nội thành). Làm việc với hãng bằng file, không nối API ([ADR-033](../19-adr/ADR-033-out-of-scope.md) mục 8).
- **Cho xem hàng / thử hàng** khi nhận: tuỳ chọn cấu hình (ghi chú gửi hãng VC).
- Ngày giao dự kiến theo tuyến nội tỉnh/liên vùng; lưu ý Tết Nguyên đán (hãng ngưng lấy hàng).

## 5. Hoá đơn điện tử *(plugin `vani.einvoice` + plugin nhà cung cấp)*

- Theo **Nghị định 123/2020/NĐ-CP** (sửa đổi bởi **Nghị định 70/2025/NĐ-CP**) và Thông tư hướng dẫn: bán lẻ cho người tiêu dùng cũng phải lập hoá đơn điện tử (có thể từ máy tính tiền hoặc lập theo từng lần bán / tổng hợp theo quy định hiện hành — kế toán quyết định mô hình).
- Tích hợp nhà cung cấp HĐĐT (VNPT Invoice, Viettel S-Invoice, MISA meInvoice, BKAV eHoadon, EasyInvoice, FPT eInvoice…) qua contract `EInvoiceProvider`:
  ```php
  interface EInvoiceProvider
  {
      public function issue(InvoiceDraft $draft): IssuedInvoice;   // số HĐ, mã tra cứu, mã CQT
      public function cancel(IssuedInvoice $invoice, string $reason): void;
      public function adjust(IssuedInvoice $invoice, InvoiceDraft $adjustment): IssuedInvoice;
      public function replace(IssuedInvoice $invoice, InvoiceDraft $replacement): IssuedInvoice;
  }
  ```
- Hoá đơn phát hành bởi **pháp nhân vận hành** cửa hàng, một hoá đơn mỗi đơn.
- Khách yêu cầu hoá đơn công ty: thu MST, tên, địa chỉ; tra cứu MST tự điền (nếu có dịch vụ).
- Thời điểm phát hành: cấu hình (khi giao thành công / khi thanh toán) — phải khớp quy định về thời điểm lập hoá đơn với bán hàng hoá.
- Đổi trả → hoá đơn điều chỉnh/thay thế.
- **Quyết định mở**: VaniShop phát hành trực tiếp hay ERP phát hành (xem checklist [integration-platform](../11-integration/integration-platform.md)).

## 6. Pháp lý thương mại điện tử

| Chủ đề | Văn bản (tham khảo) | Tác động kỹ thuật |
|---|---|---|
| Website TMĐT bán hàng | **Luật Thương mại điện tử 122/2025/QH15**, **Nghị định 248/2026/NĐ-CP** (cùng hiệu lực 01/7/2026, thay NĐ 52/2013 và 85/2021). Website đã thông báo trước ngày này phải bổ sung hồ sơ trước 30/6/2027 (Điều 53 NĐ 248) | **Một pháp nhân bán hàng trên website của mình** ([ADR-028](../19-adr/ADR-028-single-store-brand-as-catalog.md)) → website TMĐT bán hàng: **thông báo** với Bộ Công Thương (online.gov.vn). Không bán hàng của pháp nhân khác trên website ([ADR-033](../19-adr/ADR-033-out-of-scope.md)) |
| Thông tin bắt buộc | Điều 11, 12 Luật 122/2025/QH15; Điều 4–11, 13, 14 NĐ 248/2026/NĐ-CP | Chủ quản website (tên, trụ sở, người đại diện, giấy đăng ký hoặc mã số thuế) và link xác nhận của Bộ Công Thương: chân trang, nhập ở Admin → Plugin → Tuân thủ pháp luật Việt Nam (`vani.compliance-vn`). Trang chính sách do plugin `vani.cms`, bật "hiện ở chân trang": quyền và nghĩa vụ, giới hạn bán hàng, giá, thanh toán, giao hàng, đổi trả, bảo mật, khiếu nại, tiêu chí hiển thị (mẫu: `CmsDemoPolicies`). Checkout hiển thị rõ tổng giá, phí, cho phép khách xem lại trước khi xác nhận; trang đơn giữ đủ giá, thuế, phí giao và phương thức thanh toán. Mở tài khoản phải tích đồng ý với các trang được đánh dấu trong `vani.cms`, ghi kèm phiên bản đã công bố; doctor báo khi chưa đánh dấu trang nào ([customer §5](customer.md#5-giao-tiếp-khách-hàng)). Biểu tượng xác nhận: cửa hàng tải ảnh lấy từ online.gov.vn lên cùng chỗ nhập link; chưa có ảnh thì chân trang hiện nhãn chữ có link |
| Bảo vệ dữ liệu cá nhân | **Luật Bảo vệ dữ liệu cá nhân 91/2025/QH15**, **Nghị định 356/2025/NĐ-CP** (cùng hiệu lực 01/01/2026, thay Nghị định 13/2023) | Consent rõ ràng từng mục đích, quyền truy cập/xoá/rút consent, đánh giá tác động xử lý DLCN, thông báo vi phạm, hạn chế chuyển dữ liệu ra nước ngoài (chọn vị trí lưu trữ) — xem [security](../15-security/security.md) |
| Bảo vệ người tiêu dùng | Luật Bảo vệ quyền lợi người tiêu dùng 2023 | Ghi âm/lưu vết giao dịch, chính sách đổi trả rõ ràng, không điều khoản bất lợi ẩn |
| Khuyến mãi | Luật Thương mại, **Nghị định 81/2018/NĐ-CP** (và văn bản thay thế nếu có) | Mức giảm tối đa (thường 50%, trừ trường hợp đặc biệt; `vani.compliance-vn` đặt mặc định), thời gian KM, thông báo/đăng ký KM với Sở Công Thương; lưu lịch sử giá để chứng minh giá gốc |
| Quảng cáo, tin nhắn | Luật Quảng cáo, Nghị định 91/2020/NĐ-CP (Bộ Công an đang dự thảo nghị định thay thế, 09/2026) | SMS/Email marketing cần consent, có cách từ chối, chỉ gửi trong khung giờ cửa hàng đặt, mặc định 07:00–22:00 của `vani.compliance-vn` ([notification §2](notification.md)) |
| Nhãn hàng hoá | Nghị định 43/2017 & 111/2021 | Trang sản phẩm hiện xuất xứ, chất liệu, hướng dẫn bảo quản; Admin báo sản phẩm còn thiếu ([catalog-pricing](catalog-pricing.md)) |
| Thuế | Luật Quản lý thuế, quy định với website TMĐT | Báo cáo doanh thu, xuất dữ liệu cho kế toán |

## 7. Zalo Mini App và khách nhắn tin, gọi điện

- Khách nhắn tin hoặc gọi điện: nhân viên gửi link sản phẩm để khách tự đặt, không tạo đơn thay khách ([ADR-033](../19-adr/ADR-033-out-of-scope.md)).
- Zalo Mini App của cửa hàng (tuỳ chọn) dùng Storefront API.

## 8. Hành vi người dùng & UX

- > 80% traffic từ mobile: thiết kế mobile-first, ảnh tối ưu, checkout ít bước.
- Nút **chat Zalo/Messenger** nổi; hotline click-to-call.
- **Bảng size** & gợi ý size (chiều cao/cân nặng) — giảm tỷ lệ đổi trả.
- Mùa cao điểm: 9.9, 10.10, 11.11, 12.12, Black Friday, Tết, 8/3, 20/10 → kế hoạch tải & flash sale ([operations](../18-operations/operations.md)).
