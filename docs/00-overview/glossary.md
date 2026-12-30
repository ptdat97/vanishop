# Thuật ngữ

| Thuật ngữ | Tiếng Việt | Định nghĩa trong VaniShop |
|---|---|---|
| Owner | Chủ sở hữu | Công ty là chủ duy nhất của bản cài đặt, cửa hàng và dữ liệu khách hàng. Khác **Brand** bên dưới |
| Store | Cửa hàng | Toàn bộ bản cài đặt: một website, một giao diện, một bộ cấu hình ([ADR-028](../19-adr/ADR-028-single-store-brand-as-catalog.md)) |
| Legal Entity | Pháp nhân vận hành | Công ty có MST đứng tên bán hàng trên website; xuất hoá đơn, nhận tiền. Không có bảng riêng: mã số thuế nằm ở cài đặt của plugin hoá đơn |
| Brand | Thương hiệu (nhãn hàng) | Nhóm sản phẩm trong Catalog (trang brand, bộ lọc, điều kiện khuyến mãi, báo cáo). **Không** phải phạm vi dữ liệu |
| Order source | Nguồn đơn | `web`, `app`, `zalo` (header `X-Vani-Source`), `exchange` (đơn đổi hàng) — thuộc tính của đơn để báo cáo; `pos` mới có nhãn, chưa nơi nào ghi; `admin` chỉ còn ở đơn cũ ([ADR-033](../19-adr/ADR-033-out-of-scope.md)) |
| Channel | Kênh bán (khái niệm cũ) | Khái niệm của mô hình đa brand (ADR-008), đã gỡ khỏi code ở slice 12 theo ADR-028. Không nhầm với **kênh gửi tin** (email, SMS) của Notification |
| Market | Thị trường | Nhóm nước giao tới dùng chung tiền tệ và ngôn ngữ mặc định; thêm ở Admin ([ADR-061](../19-adr/ADR-061-cross-border-markets.md)) |
| Exchange rate | Tỷ giá | Số VND của một đơn vị ngoại tệ, nhập ở Admin theo thời điểm |
| Ship to | Giao đến | Nước khách chọn trên storefront, quyết định thị trường đang xem; lưu ở cookie `vani_ship_to` |
| Location | Địa điểm tồn kho | Kho hoặc cửa hàng giữ hàng |
| Product | Sản phẩm (mẫu) | Sản phẩm hiển thị trên 1 trang chi tiết; mã `product_code`. Trước [ADR-050](../19-adr/ADR-050-product-replaces-style.md) gọi là Style |
| Option type / axis | Loại tuỳ chọn / trục | Màu, Size, Chất liệu…; mỗi sản phẩm 1–3 trục ([ADR-045](../19-adr/ADR-045-flexible-variant-options.md)) |
| Variant / SKU | Biến thể | Đơn vị bán nhỏ nhất: một tổ hợp giá trị tuỳ chọn (vd. màu × size), có ảnh riêng |
| On-hand | Tồn vật lý | Số lượng thực tế tại location (từ ERP/ODO) |
| Reservation | Giữ hàng | Lượng hàng đang giữ cho giỏ/đơn chưa xuất kho |
| Safety stock | Tồn an toàn | Lượng không bán online |
| ATS | Có thể bán | Available-To-Sell = on_hand − reserved − safety_stock |
| Sourcing | Phân bổ kho | Chọn location xuất hàng cho đơn |
| BOPIS | Mua online nhận tại cửa hàng | Buy Online, Pick-up In Store |
| Ship-from-store | Giao từ cửa hàng | Cửa hàng là điểm xuất đơn online |
| Adjustment | Điều chỉnh giá | Một dòng cộng/trừ trong totals pipeline (KM, phí, điểm…) |
| Shipment | Kiện giao | Một lần giao hàng của đơn, có mã vận đơn |
| RMA / Return | Đổi trả | Yêu cầu đổi/trả hàng |
| COD | Thu hộ | Thanh toán khi nhận hàng |
| Xác nhận đơn | Chốt ① (hàng đợi "Cần xác nhận") | Nhân viên gọi/nhắn khách xác nhận đơn COD trước khi đóng gói ([ADR-046](../19-adr/ADR-046-staffed-operations-vietnam.md)); đơn `pending` → `confirmed` |
| Chờ đóng gói | Hàng đợi chốt ② | Đơn đã xác nhận, vận đơn nháp `pending_booking`, chưa có ở hãng |
| Đẩy lên hãng | Chốt ② | Nhân viên đặt vận đơn ở hãng (bấm cho hãng API, hoặc nhập mã/nhập file cho hãng nhập tay) sau khi đóng gói; vận đơn `created`. Plugin chặn được qua hook `vani.fulfillment.before_push` |
| Bàn giao | — | Shipper lấy hàng; vận đơn `picked_up`, tồn được trừ |
| Bom hàng | — | Khách COD không nhận hàng; vận đơn hoàn về (`returned`), hàng nhập lại kho |
| ODO | Hệ thống vận hành đơn/giao nhận | Hệ thống ngoài có thể xử lý pick–pack–ship; vai trò tạm hoãn, sẽ kết nối qua module Integration |
| Integration Client | Đối tác tích hợp | Hệ thống ngoài được cấp API key/scope để gọi Integration API và nhận webhook |
| ERP | Hoạch định nguồn lực | Hệ thống kế toán, hàng hoá, tồn kho gốc |
| Outbox / Inbox | Hộp thư đi / đến | Bảng lưu message tích hợp đảm bảo không mất và không trùng |
| Canonical model | Mô hình chuẩn | Định dạng payload nội bộ có version, độc lập hệ thống ngoài |
| Connector | Bộ kết nối | Plugin trong `custom/plugin/` chuyển đổi và gửi/nhận với một dịch vụ ngoài |
| Microkernel | Nhân nền tảng | Vòng 0: Extension, Identity, Shared — nạp plugin, registry, hook/event, cấu hình, quyền; không biết thương mại ([commerce-kernel](../02-architecture/commerce-kernel.md)) |
| Plugin hệ thống | System plugin | Plugin trong `custom/plugin-base/`, đi cùng Core: `vani:install` tự cài và bật. Plugin trong `custom/plugin/` là plugin bổ sung, cửa hàng tự chọn ([ADR-064](../19-adr/ADR-064-market-plugins-optional.md)) |
| Set (một SKU) | Set SKU | SKU khách mua, gồm các SKU thành phần nằm trong kho ([ADR-059](../19-adr/ADR-059-set-sku-components.md)). Khác **combo** của `vani.bundles`: mua đủ món thì giảm giá |
| Extension point bắt buộc | Required extension point | Extension point phải luôn có ≥ 1 (hoặc đúng 1) implementation đang bật; Core chặn tắt implementation cuối |
| Core / Commerce Kernel | Lõi | Phần trong `modules/`: commerce primitives, invariants, extension points ([commerce-kernel](../02-architecture/commerce-kernel.md)) |
| Invariant | Bất biến | Quy tắc nghiệp vụ luôn đúng mà plugin không được phá (không oversell, chuyển trạng thái hợp lệ, tổng không âm…) |
| Snapshot | Ảnh chụp | Bản sao dữ liệu tại thời điểm đặt hàng lưu trong đơn (tên, giá, thuế, địa chỉ…) |
| System of Record (SoR) | Hệ thống lưu gốc | Nơi lưu bản gốc đầy đủ và lâu dài của dữ liệu |
| System of Authority (SoA) | Hệ thống có quyền ghi | Hệ thống duy nhất được ghi một loại dữ liệu trong một scope |
| Correlation ID | Mã truy vết | Mã đi xuyên request → command → event → outbox → hệ thống ngoài |
| Plugin chính thức | Official plugin | Plugin nghiệp vụ do đội VaniShop phát triển, ở repo `vanishop-plugins` (`custom/plugin/`) ([plugin-catalog](../05-plugin/plugin-catalog.md)) |
| Plugin hệ thống | System plugin | Plugin trong `custom/plugin-base/`, đi cùng Core: `vani:install` tự cài và bật. Plugin trong `custom/plugin/` là plugin bổ sung, cửa hàng tự chọn ([ADR-064](../19-adr/ADR-064-market-plugins-optional.md)) |
| Plugin tuỳ chọn | Optional plugin | Plugin ở repo `vanishop-plugins`, clone vào `custom/plugin/`; Core chạy được khi thiếu ([ADR-063](../19-adr/ADR-063-optional-plugins-separate.md)) |
| `CORE_REF` | — | File trong `vanishop-plugins` ghi SHA Core đã test cùng; chọn bản Core khi deploy |
| Điểm mở rộng | Extension point | Contract, domain event, hook, registry mà Core cam kết cho plugin; có loại public và internal ([extension-point-catalog](../04-extension/extension-point-catalog.md)) |
| Hook | Điểm mở rộng | Filter, kiểm tra (`validate`) và slot giao diện công khai cho plugin, khai báo ở `hooks.php` của module; hook loại action đã gỡ ([ADR-055](../19-adr/ADR-055-laravel-first-simplification.md)), thay bằng domain event |
| HĐĐT | Hoá đơn điện tử | Hoá đơn theo NĐ 123/2020 (sửa đổi NĐ 70/2025) |
| Clean-room | Phát triển độc lập | Quy trình đảm bảo không sao chép mã của bên thứ ba |
| Tín hiệu rủi ro | Risk signal | Cảnh báo trên đơn chờ xác nhận (SĐT danh sách đen, từng hoàn về…) do plugin `OrderRiskSignal` chấm; mức thấp/trung bình/cao |
| Đặt trước | Backorder có giới hạn | Bán SKU vượt tồn thật tối đa hạn mức của `BackorderPolicy`, chỉ ở kho bù tồn ([ADR-047](../19-adr/ADR-047-backorder-incoming-stock.md)) |
| Chờ hàng | Số đang chờ hàng | `max(0, reserved + safety_stock − on_hand)` ở kho bù tồn; hàng về lấp đơn giữ trước |
| Hàng đang về | Incoming stock | Số lượng + ngày dự kiến theo SKU (`IncomingStock`); không tự cộng vào ATS |
| Đối soát lệch | Reconciliation mismatch | Tiền cổng/hãng/sao kê báo về khác khoản thanh toán: không ghi nhận, vào hàng đợi cho nhân viên xử lý |
| Chuyển trả | Refund payout | Chuyển khoản hoàn cho khách (nhân viên làm tay hoặc kênh của plugin `RefundPayout`); khoản hoàn `requested` → `paying_out` → `completed` |
| Ghi chú CSKH | Customer note | Ghi chú theo khách của nhân viên hoặc plugin (nguồn `staff` / `system:<plugin>`), hiện ở trang khách và trang đơn |
| API cho plugin | Plugin API | Class có `#[PluginApi]` + hook + `PluginServiceProvider`; version riêng `vanishop.extension_api` ([ADR-048](../19-adr/ADR-048-extension-api-version.md)). Phần còn lại của `Contracts`/`Events` là **API giữa module** |
| Experimental | Thử nghiệm | Mức ổn định của điểm mở rộng mới: đổi được ở bản minor của API cho plugin; lên `stable` sau một vòng có plugin thật dùng |
| Kho bù tồn | Top-up location | Kho giao online đầu tiên (theo ưu tiên) do VaniShop quản lý tồn — nơi áp sản phẩm không theo dõi tồn và hạn mức đặt trước |
