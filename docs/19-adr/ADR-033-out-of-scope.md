# ADR-033 — Phạm vi: những gì VaniShop không làm

- Trạng thái: Accepted · Ngày: 2026-10-10 · Người quyết định: Owner
- Thay thế: ADR-015 (đã xoá). Liên quan: [ADR-001](ADR-001-modular-monolith.md), [ADR-028](ADR-028-single-store-brand-as-catalog.md), [ADR-029](ADR-029-commerce-microkernel.md).

## Context
VaniShop là phần mềm cho **một Owner, một website, một người bán** ([ADR-028](ADR-028-single-store-brand-as-catalog.md)). Tài liệu cũ vẫn mô tả, dù ở trạng thái "đóng băng", một số hướng mở rộng: bán đa người bán, bán qua người có ảnh hưởng, kiến trúc tách service. Chúng kéo thiết kế đi xa mục tiêu: người đọc tưởng phải chừa chỗ (cột `seller_id`, nguồn đơn, scope phân quyền, extension point) cho thứ sẽ không làm.

## Decision
1. **Không nằm trong mục tiêu của dự án** (không phải hoãn, không phải đóng băng):

   | Hạng mục | Gồm |
   |---|---|
   | Microservice | Tách module thành service chạy riêng, giao tiếp qua mạng. Hệ thống là modular monolith ([ADR-001](ADR-001-modular-monolith.md), R19) |
   | Marketplace | Nhiều người bán (seller, commission, settlement, payout); bán trên sàn TMĐT bên ngoài (Shopee, Lazada, TikTok Shop): đồng bộ sản phẩm/tồn lên sàn, chừa tồn cho sàn, kéo đơn từ sàn, nguồn đơn từ sàn |
   | Creator | Người sáng tạo nội dung bán hộ, trang creator, mã/giảm giá theo creator |
   | Affiliate | Tiếp thị liên kết, hoa hồng giới thiệu, ghi nhận nguồn đơn (attribution) cho người giới thiệu |
   | Live Commerce | Bán qua phát trực tiếp |
   | Social commerce | Bán qua nền tảng mạng xã hội như một kênh có tích hợp riêng |
   | B2B | Bán cho doanh nghiệp: giá sỉ / bậc giá theo số lượng mua, báo giá, tài khoản công ty nhiều người dùng, công nợ và hạn mức tín dụng, đơn đặt sỉ. Cửa hàng chỉ bán lẻ trực tiếp cho người tiêu dùng — D2C/B2C (Owner, bổ sung 2026-11-17) |

2. Với các hạng mục trên: **không** tài liệu thiết kế, **không** plugin, **không** extension point, cột, bảng, nguồn đơn, scope phân quyền hay ví dụ chuẩn bị cho chúng, trong `docs/` lẫn code.
3. Tên các hạng mục **chỉ xuất hiện trong ADR này**. Test `tests/Architecture/ScopeTest.php` chặn chúng trong `docs/` và code.
4. Mở lại một hạng mục cần ADR mới thay thế ADR này, do Owner quyết định.

### Bổ sung 2026-11-05 — Plugin chỉ phát triển nội bộ (Owner)

5. **Hiện tại cấm** phát triển plugin cho bên thứ ba và **chưa cần plugin SDK**: mọi plugin trong `custom/plugin/` do đội VaniShop viết, review và triển khai cùng mã nguồn ([ADR-026](ADR-026-plugin-deploy-via-code.md)). Khác các hạng mục ở mục 1: đây là quyết định **tạm thời theo nhu cầu**, không phải ngoài mục tiêu vĩnh viễn — được nhắc trong tài liệu, không thuộc danh sách ScopeTest chặn.
   - **Không làm**: gói SDK/khung dự án tách riêng để người ngoài viết plugin, tài liệu "hướng dẫn cho nhà phát triển bên ngoài", cơ chế phân phối/ký số/xác minh plugin của bên khác, sandbox chạy mã không tin cậy, cài plugin qua upload hoặc từ máy chủ ngoài (ADR-026 đã loại).
   - **Vẫn giữ** (phục vụ đội nội bộ): contract, hook, `PluginServiceProvider`, `docs/05-plugin/contracts/`, contract test, snapshot public API + `CHANGELOG-extension` và compatibility policy ([extension-model §5](../04-extension/extension-model.md)) — để plugin nội bộ không vỡ khi Core đổi, và để module Core/plugin tách bạch (R4, R5, R35).
   - Khi thiết kế extension point: tối ưu cho người viết nội bộ (đọc được mã Core, chạy cùng test suite); không thêm lớp tương thích, ổn định API dài hạn hay kiểm soát quyền chỉ để phục vụ bên thứ ba.
   - Mở lại (cho phép plugin bên thứ ba / làm SDK) cần ADR mới do Owner quyết định, kèm đánh giá bảo mật (mã bên ngoài chạy cùng tiến trình, cùng quyền DB).

### Bổ sung 2026-12-25 — Gỡ tính năng nhân viên tạo đơn hộ khách (Owner)

6. **Đơn hàng chỉ do khách đặt** trên website, app hoặc Zalo Mini App. Đã gỡ màn Tạo đơn trong Admin (`admin.orders.new*`, `Checkout\Application\AdminOrders`). Khách gọi điện hoặc nhắn tin thì nhân viên gửi link sản phẩm để khách tự đặt.
   - **Không làm**: màn, API hay plugin để nhân viên tạo đơn mới thay khách, kể cả nhập mã hoặc giảm tay cho đơn đó (đóng L156).
   - **Vẫn giữ**: nhân viên sửa đơn đã đặt trước khi giao ([order §2.3–2.7](../09-order/order.md)), tạo yêu cầu đổi/trả hộ khách, đơn thay thế khi đổi hàng (`source = exchange`).
   - Đơn cũ có `source = admin` giữ nguyên, vẫn xem, lọc và xuất được; không đơn mới nào ghi nguồn này.
   - Không thuộc danh sách ScopeTest chặn. Mở lại cần Owner quyết định.

### Bổ sung 2026-12-25 — Không giao một phần kiện hàng (Owner)

7. **Khách không nhận một phần kiện lúc giao.** Khách muốn giữ vài món và trả phần còn lại thì liên hệ CSKH; vận đơn chỉ có "đã giao" hoặc "hoàn về" cả kiện.
   - **Không làm**: thao tác "Giao một phần" trên vận đơn, chia tiền COD theo món khách giữ (đóng L150).
   - **Vẫn giữ**: đổi/trả một phần đơn sau khi giao, tách vận đơn trước khi bàn giao. Cách CSKH xử lý: [hướng dẫn nhân viên §6](../../modules/Extension/resources/guides/vi/1-staff.md#6-đổi--trả).
   - Không thuộc danh sách ScopeTest chặn. Mở lại cần Owner quyết định.

### Bổ sung 2026-12-25 — Bỏ các kết nối dịch vụ ngoài chưa dùng (Owner)

8. **Cửa hàng vận hành không cần dịch vụ ngoài nào trong nhóm dưới đây.** Đã gỡ năm plugin cùng bảng, test và tài liệu riêng: `vani.vietqr` (tự xác nhận chuyển khoản qua webhook ngân hàng), `vani.vnpay`, `vani.zalo-zns`, `vani.phone-otp-login`, `vani.carrier-routing` (chỉ có nghĩa khi nối nhiều hãng). Gỡ theo contract `PhoneOtpLogin`.
   - **Không làm** (trước đây "đóng băng"): nối API hãng vận chuyển (GHN, GHTK…) cùng gửi khối lượng và mẫu xuất riêng từng hãng (đóng L11, L25), xoá cache CDN theo event (đóng L4), gửi tin qua SMS (đóng L48), đăng nhập bằng mạng xã hội, dịch máy ([ADR-041](ADR-041-translation-provider.md)), xuất sản phẩm sang Google, Meta, TikTok.
   - **Cách làm thay:** khách chuyển khoản bằng mã QR ở trang đơn, nhân viên xác nhận tay hoặc nhập sao kê (`vani.bank-statement`); xuất file cho hãng rồi nhập mã vận đơn, bảng kê COD bằng file; tin gửi khách qua email, Zalo và nút Chép tin; đăng nhập bằng email và mật khẩu.
   - **Vẫn giữ:** email, `vani.tracking-pixels`, `vani.video-youtube`, module Integration, `vani.einvoice` với nhà cung cấp `manual`, sao lưu lên S3. Extension point liên quan (`PaymentGateway`, `CallbackResponder`, `ShippingCarrier`, `CarrierAssignment`, `NotificationChannel`, `OtpSender`, `AuthProvider`) vẫn còn và có contract test chạy trên bản mẫu trong test của Core.
   - **Làm lại Zalo (Owner 2026-12-25, cùng ngày):** `vani.zalo-zns` viết lại, gửi tin đơn hàng và mã xác thực qua Zalo. Khách ([customer §4](../03-domains/customer.md#4-xác-thực-khách)) và nhân viên ([ADR-020](ADR-020-admin-path-no-2fa.md)) đăng nhập được bằng mã, mặc định tắt.
   - Cổng nhận USD cho đơn quốc tế theo [ADR-061](ADR-061-cross-border-markets.md), không bị ảnh hưởng.
   - Không thuộc danh sách ScopeTest chặn. Mở lại cần Owner quyết định.

Không bị ảnh hưởng: Zalo Mini App và app dùng Storefront API (`source = zalo`, `app`); campaign và mã giảm giá của cửa hàng.

### Bổ sung 2026-12-26 — Không làm công cụ thu hồi hàng lỗi (Owner)

9. **Khi có hàng lỗi phải thu hồi**, cửa hàng thông báo bằng văn bản và đăng trang hoặc bài viết trong CMS (`vani.cms`).
   - **Không làm**: plugin quản lý đợt thu hồi, tra đơn theo SKU để báo từng khách, gửi tin thu hồi tự động.
   - Không thuộc danh sách ScopeTest chặn. Mở lại cần Owner quyết định.

### Bổ sung 2026-12-27 — Không multi-vendor, không multi-tenant (Owner)

10. **Một bản cài đặt = một cửa hàng = một chủ sở hữu.** VaniShop là nền tảng để từng công ty có cửa hàng riêng ([ADR-028 mục 9](ADR-028-single-store-brand-as-catalog.md#bổ-sung-2026-12-27--nền-tảng-cho-từng-công-ty-owner)). Đây là phạm vi lâu dài, không phải tạm hoãn.
    - **Không multi-vendor**: không có nhiều người bán trong một cửa hàng (hạng mục Marketplace ở mục 1).
    - **Không multi-tenant**: không có nhiều chủ hay nhiều cửa hàng trên một bản cài đặt hoặc một cơ sở dữ liệu; không SaaS cho thuê, không cột `tenant_id`/`store_id`, không phạm vi dữ liệu, phân quyền hay cấu hình theo cửa hàng, không màn quản lý tập trung nhiều cửa hàng.
    - **Cách làm thay:** công ty khác cần cửa hàng riêng thì cài một bản mới với tên miền, cơ sở dữ liệu và file `.env` riêng.
    - Không thuộc danh sách ScopeTest chặn. Mở lại cần ADR mới do Owner quyết định.

### Bổ sung 2027-01-02 — Đăng nhập mạng xã hội, chọn hãng, lấy hàng trả (Owner)

11. **Sửa mục 8:**
    - **Đăng nhập bằng mạng xã hội không còn thuộc diện không làm**: dự kiến Google, Facebook và Zalo, làm ở plugin qua `AuthProvider` ([core-plugin-extraction N6](../20-roadmap/core-plugin-extraction.md#4-plugin-tính-năng-mới)).
    - **Gỡ `CarrierAssignment`** (tự chọn hãng vận chuyển) và **`ReturnPickup`** (gọi hãng lấy hàng trả): cửa hàng không nối API hãng nên không có plugin nào dùng. Vận đơn mới dùng hãng nhân viên chọn, rồi hãng của phương thức giao, rồi hãng mặc định. Khách tự gửi hàng trả, hoặc nhân viên tự đặt hãng tới lấy.
    - Không thuộc danh sách ScopeTest chặn. Mở lại hai phần đã gỡ cần Owner quyết định.

## Alternatives
- **Giữ ở trạng thái đóng băng** (hiện trạng từ 2026-10-08): vẫn phải đọc, vẫn gợi ý chừa chỗ trong thiết kế. Loại.
- **Gắn nhãn "ngoài phạm vi" trên từng tài liệu cũ**: tài liệu vẫn được tìm thấy và trích dẫn. Loại.

## Consequences
- (+) Tài liệu và extension point chỉ phục vụ một cửa hàng một người bán; không còn thiết kế cho trường hợp giả định.
- (+) Bỏ nguồn đơn `marketplace`; báo cáo kênh bán chỉ còn kênh thật.
- (−) Nếu Owner đổi hướng, phải thiết kế lại từ đầu; bản cũ vẫn còn trong lịch sử git (`docs/13-marketplace/`, ADR-015, roadmap Phase 10).

## Trade-offs
Mất các ghi chú thiết kế sẵn có, đổi lấy phạm vi rõ ràng và Core không mang gánh nặng cho thứ sẽ không làm.
