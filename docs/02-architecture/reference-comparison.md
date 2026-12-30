# Đối chiếu với hệ tham chiếu: học gì, giữ gì

> Trạng thái: **Designed** (tài liệu nghiên cứu). Phần "áp dụng" được hiện thực hoá bằng các tài liệu và ADR dẫn link bên dưới; trạng thái code nằm ở [status](../00-overview/status.md). §1–§5: hệ tham chiếu VaniCommerce. §6: các nền tảng mã nguồn mở khác (Shopware 6, Magento 2, Sylius, Bagisto — khảo sát 2026-12-10). §7: Shopify (2026-12-30, đề xuất chờ Owner duyệt).

## 0. Lưu ý clean-room (đọc trước)

Hệ tham chiếu là **VaniCommerce** (`~/Ecommerce/VaniCommerce`), một nền tảng Laravel SSR-first **dẫn xuất từ BeikeShop**: header phiên khách, helper hook, cấu trúc plugin và bảng `*_descriptions` của nó trùng với những chuỗi mà [clean-room](../01-principles/clean-room-license.md) cấm. Vì vậy:

- Lõi VaniCommerce chịu **cùng quy tắc với BeikeShop**: không mở mã nguồn/tài liệu của nó khi code VaniShop, không đưa vào context của AI agent khi sinh code. Plugin trong `VaniCommerce/plugins/` (của Owner) chuyển sang theo quy trình đặc tả → viết lại ([ADR-034](../19-adr/ADR-034-vanicommerce-plugin-migration.md)).
- Tài liệu này là **đầu ra của vai trò nghiên cứu**: chỉ ghi **khái niệm** bằng lời của VaniShop, không chép tên hook, tên bảng, tên class, cấu trúc file hay chuỗi thông báo. Người code chỉ đọc tài liệu này và các tài liệu nó dẫn tới.

## 1. Kết luận

VaniShop **đã vượt** hệ tham chiếu ở phần lõi thương mại: tồn kho (reservation đa kho, không oversell có concurrency test), trạng thái đơn tách 4 chiều, tiền `BIGINT`, idempotency, outbox/inbox, extension point có kiểu và compatibility policy. Các khoảng trống enterprise mà chính hệ tham chiếu tự liệt kê (hook trước khi ghi, event sau commit, outbox, idempotency key, audit, kiểm tra tương thích plugin) **VaniShop đều đã có**.

Hệ tham chiếu mạnh hơn ở bốn điểm, VaniShop nên học:

1. **Bốn mặt tiền trên một lõi**: web SSR, Admin, API khách, API quản trị gọi chung một tầng nghiệp vụ, không nhân đôi logic.
2. **Storefront SSR-first có sẵn điểm chèn UI** ở khắp theme: plugin thêm giao diện mà không sửa view.
3. **Tài liệu dành cho người viết plugin**: chữ ký chính xác, thông báo lỗi khi sai, checklist, "cạm bẫy đã gặp thật".
4. **Tài liệu tham chiếu kiểm chứng từ mã nguồn**: bản đồ thành phần, vòng đời request, số liệu đếm lại từ source.

## 2. Học và áp dụng

| # | Khái niệm của hệ tham chiếu | Cách VaniShop áp dụng (thiết kế riêng) | Tài liệu |
|---|---|---|---|
| L1 | Các mặt tiền khác nhau gọi chung một tầng nghiệp vụ | Năm bề mặt (Storefront native, Storefront API, Admin, Admin API, Integration API) cùng gọi Application/Contracts; bảng bề mặt × auth × middleware kiểm chứng từ code | [system-map](system-map.md), [request-lifecycle](request-lifecycle.md) |
| L2 | Render server là chính (SEO, tốc độ), JS cho phần tương tác; không ẩn nội dung SSR chờ JS | Native storefront Blade SSR + JavaScript thuần cho "đảo tương tác", dữ liệu qua JSON bridge đã render, không router phía client | [ADR-025](../19-adr/ADR-025-native-storefront-ssr-slots.md), [storefront §5](../14-storefront/storefront.md) |
| L3 | Theme đánh dấu sẵn nhiều điểm chèn UI cho plugin | Slot UI có tên trong registry hook (`type: slot`), **chỉ nối thêm**, lỗi một listener không làm sập trang; danh mục slot storefront chốt trước khi dựng theme | [ADR-025](../19-adr/ADR-025-native-storefront-ssr-slots.md), [extension-point-catalog §4](../04-extension/extension-point-catalog.md) |
| L4 | Page builder kéo-thả trang chủ, plugin thêm component | `StorefrontBlock` (đã thiết kế): block có schema cho Admin editor, dữ liệu lấy qua Query | [storefront §3](../14-storefront/storefront.md) |
| L5 | Contract riêng cho plugin thanh toán/vận chuyển, ghi rõ lỗi khi thiếu, checklist | Bộ "contract cho người viết plugin" kiểm chứng từ `Contracts/` của VaniShop | [05-plugin/contracts](../05-plugin/contracts/README.md) |
| L6 | Mỗi họ extension point có ≥ 1 plugin mẫu chạy được để xác thực | Rule R26: extension point public phải có implementation tham chiếu + contract test | [architecture-rules](../01-principles/architecture-rules.md) |
| L7 | ADR ghi "cạm bẫy đã gặp thật" + nguyên tắc rút ra | Mẫu ADR thêm mục tuỳ chọn **Bài học thực tế** | [ADR README](../19-adr/README.md) |
| L8 | Tài liệu tham chiếu đếm số liệu từ source, ghi mâu thuẫn theo code | `system-map` có lệnh đếm lại; chỗ tài liệu lệch code thì sửa theo code (R24) | [system-map §6](system-map.md) |
| L9 | Tổng đơn gồm nhiều dòng, plugin thêm dòng (giảm giá, điểm) không đổi schema | **Đã có và chặt hơn**: `TotalsCalculator` theo priority, `order_adjustments` truy vết, guard cuối pipeline | [cart-checkout](../03-domains/cart-checkout.md) |
| L10 | Plugin đăng ký tác vụ định kỳ, route API riêng cho headless | **Đã có** `schedule()` và `storefrontRoutes()` (0.3.3) | [plugin-system §9](../05-plugin/plugin-system.md) |
| L11 | Gần như mọi màn hình quản trị mở cho plugin thêm trường/cột/tab/thao tác (nghiên cứu BeikeShop v3.0.0.11, 2026-10-02) | Registry có kiểu theo resource (`adminFormSection`, `adminColumn`, `adminAction`, `adminTab`, `adminFilter`), dùng chung cho Admin API | [ADR-030](../19-adr/ADR-030-extension-surface-v2.md) |
| L12 | Dữ liệu trả API khách bổ sung được qua điểm lọc tài nguyên | `StorefrontEnricher` batch ở Presenter, chỉ ghi dưới `extensions.<plugin-id>` | [ADR-030](../19-adr/ADR-030-extension-surface-v2.md) |
| L13 | Phân loại plugin theo loại capability | `kind` manifest chuẩn hoá, doctor kiểm tra contract tối thiểu | [ADR-030](../19-adr/ADR-030-extension-surface-v2.md) |
| L14 | Nhà cung cấp dịch máy và công cụ trợ lý AI do plugin đăng ký | Không làm dịch máy ([ADR-033](../19-adr/ADR-033-out-of-scope.md) mục 8) | [ADR-030](../19-adr/ADR-030-extension-surface-v2.md) |

## 3. Giữ khác biệt có chủ đích (ưu điểm của VaniShop)

| Chủ đề | Hệ tham chiếu | VaniShop giữ | Lý do |
|---|---|---|---|
| Tồn kho | Trừ trên SKU khi thanh toán, không giữ chỗ (hợp lý khi nguồn hàng không giới hạn) | Reservation có TTL, đa location, ATS, ledger append-only | Thời trang có size/màu khan hiếm, sale theo đợt; 0 oversell là NFR ([inventory](../08-inventory/inventory.md)) |
| Trạng thái đơn | Một máy trạng thái, plugin được **sửa cả bảng chuyển** | 4 chiều trạng thái, bảng chuyển **không mở rộng** | Plugin sửa bảng chuyển từng làm rò kho ở hệ tham chiếu (thêm nhánh trừ kho mà thiếu nhánh hoàn) |
| Mở rộng dữ liệu | Plugin thêm cột vào bảng Core và thêm quan hệ động vào model | Bảng `plg_<plugin>_*` + `meta` JSON theo namespace plugin | Gỡ plugin không để lại cột trên bảng Core; migration Core không bị plugin chặn ([ADR-027](../19-adr/ADR-027-plugin-data-no-core-columns.md)) |
| Hook | Chuỗi tự do, không khai báo trước, filter không kiểm kiểu | Registry `hooks.php`, strict mode, public/internal, kiểm kiểu trả về, đo thời gian | Nâng cấp Core không phá plugin âm thầm |
| Lối thoát sửa view | Viết lại HTML của view bất kỳ bằng bộ phân tích DOM lúc render | **Không có**; thay khối bằng override view trong theme của cửa hàng | Viết lại HTML dễ vỡ khi view đổi, khó review ([ADR-025](../19-adr/ADR-025-native-storefront-ssr-slots.md)) |
| Cài plugin | Upload zip trong Admin (phải chặn path traversal, zip bomb) | Plugin chỉ vào hệ thống qua mã nguồn + CI | Bỏ hẳn một bề mặt tấn công; một Owner, một đội ([ADR-026](../19-adr/ADR-026-plugin-deploy-via-code.md)) |
| Phạm vi | Một cửa hàng | **Nay giống**: một cửa hàng, brand là thuộc tính catalog ([ADR-028](../19-adr/ADR-028-single-store-brand-as-catalog.md), thay ADR-008) | Owner chỉ cần một website, một giao diện |
| Đa ngôn ngữ nội dung | Bảng mô tả theo ngôn ngữ | `*_translations` | Clean-room + đã triển khai |
| Tích hợp | Hook sau commit, gọi ngoài trong listener | Outbox/inbox, retry, dead letter, replay, đối soát | ERP không được làm hỏng checkout (R12) |
| Admin | Blade SSR | Inertia + Vue 3 + TS ([ADR-017](../19-adr/ADR-017-admin-ui-inertia.md)) | Màn hình vận hành nhiều bảng lọc, form sinh từ settings |
| Giỏ khách headless | Header id phiên cố định | Id công khai + token bí mật ([ADR-022](../19-adr/ADR-022-guest-cart-token.md)) | Không đoán được giỏ người khác |

## 4. Không áp dụng

| Khái niệm | Lý do không áp dụng |
|---|---|
| Wizard cài đặt qua web | Một Owner, triển khai bằng CI; cấu hình bằng `.env` + Settings |
| Trình dịch tự thử nhiều biến thể khoá ngôn ngữ | Che lỗi đặt sai khoá; VaniShop dùng namespace dịch rõ ràng cho plugin |
| Plugin nạp hook theo nhánh "admin/không admin" để tiết kiệm | Listener của VaniShop đã gắn plugin id và chỉ chạy khi plugin bật trong scope; chi phí đăng ký nhỏ. Xem lại khi đo được chi phí boot |
| Tích hợp mini-app nước ngoài | Ngoài thị trường; Zalo Mini App đi qua Storefront API |

## 5. Việc tiếp theo

1. Viết thêm contract cho người viết plugin khi extension point tương ứng có plugin thật đầu tiên (`PromotionRule`, `NotificationChannel`, `Connector`).
2. Giữ [system-map](system-map.md) đúng với code: đếm lại số liệu khi thêm module.
3. Đặc tả chi tiết theo từng module cho bản v3 của hệ tham chiếu (2026-11-03), gồm hàm toàn cục và kế hoạch refactor: [reference-parity-refactor](../20-roadmap/reference-parity-refactor.md).
4. Việc học từ các nền tảng khác: §6.4, §7.2.

## 6. Nền tảng mã nguồn mở khác: Shopware 6, Magento 2, Sylius, Bagisto (2026-12-10)

### 6.1 Cách khảo sát và giới hạn clean-room

- Chỉ dùng **khái niệm và hành vi công khai** (tài liệu người dùng, mô tả tính năng). Không mở mã nguồn của nền tảng nào trong phiên khảo sát này. Không chép tên class, tên bảng, tên sự kiện, cấu trúc file hay chuỗi hiển thị.
- **Magento 2 dùng OSL-3.0**, cùng license với BeikeShop ([clean-room §1](../01-principles/clean-room-license.md)). Vì vậy chỉ được học khái niệm, như với BeikeShop. Shopware 6, Sylius và Bagisto dùng MIT. Dù vậy, dự án vẫn chỉ học ở mức khái niệm: VaniShop không thêm dependency và không chép thiết kế bảng ([ADR-035](../19-adr/ADR-035-product-links-videos-from-vanilo.md) là tiền lệ).
- **Thước đo**: chỉ học thứ giúp cửa hàng SME vận hành dễ hơn mà không làm Core phức tạp thêm ([vision §2.1](../00-overview/vision.md#21-định-hướng-giai-đoạn-bắt-đầu-từ-sme-mở-rộng-khi-doanh-nghiệp-lớn-lên)).

### 6.2 Đã có tương đương (không cần làm thêm)

| Khái niệm | Nền tảng | VaniShop |
|---|---|---|
| Máy trạng thái riêng cho đơn, thanh toán, giao hàng | Sylius | Trạng thái đơn tách 4 chiều, bảng chuyển cố định ([order](../09-order/order.md)) |
| Chuỗi bước tính lại đơn theo thứ tự; các dòng điều chỉnh tiền có truy vết | Sylius | `TotalsCalculator` theo priority, `order_adjustments` ([cart-checkout](../03-domains/cart-checkout.md)) |
| Khuyến mãi tách điều kiện và hành động; sinh mã hàng loạt | Sylius, Shopware | `PromotionRule` / `PromotionAction`, `Vouchers::generate` ([promotion](../03-domains/promotion.md)) |
| Giá khuyến mãi tính sẵn cho trang danh sách, khác khuyến mãi ở giỏ | Sylius | Bảng giá + campaign (`vani.pricing-campaign`), khác với Promotion |
| Tồn kho đa nguồn có giữ chỗ | Magento | Reservation có TTL, ATS, ledger ([inventory](../08-inventory/inventory.md)) |
| Dữ liệu dựng sẵn (indexer) phục vụ lọc/tìm | Magento, Shopware | Read model `product_listing`, `vani:catalog:rebuild-listing` |
| Cache HTTP xoá theo tag | Shopware | [ADR-051](../19-adr/ADR-051-tagged-page-cache.md) |
| API cho khách tách khỏi Admin | Shopware | Storefront API v1 ([ADR-044](../19-adr/ADR-044-storefront-api-first.md)) |
| Bảng dữ liệu Admin khai báo một lần, dùng chung lọc, sắp xếp, thao tác hàng loạt | Bagisto | Component danh sách dùng chung ([reference-parity L33](../20-roadmap/reference-parity-refactor.md)) |
| URL cũ tự chuyển hướng khi đổi slug | Magento, Bagisto | Bảng chuyển hướng slug của Catalog (301/410) |
| Nhập file có bước kiểm tra trước, báo lỗi từng dòng | Bagisto, Magento | Nhập sản phẩm dry-run, chạy nền |
| Điều kiện ẩn/hiện phương thức thanh toán | Shopware | `PaymentGateway::isAvailable()`, `vani.cod-risk-guard` |
| Thuộc tính tuỳ chỉnh cho sản phẩm | Shopware, Magento | Thuộc tính Catalog; dữ liệu plugin ở `plg_*` / `meta` ([ADR-027](../19-adr/ADR-027-plugin-data-no-core-columns.md)) |

### 6.3 Không áp dụng (giữ đơn giản)

| Khái niệm | Nền tảng | Lý do |
|---|---|---|
| Chặn và bọc mọi phương thức public của mọi class (interceptor) | Magento | Phá hợp đồng có kiểu; VaniShop chỉ mở rộng qua điểm đã khai báo ([extension-model](../04-extension/extension-model.md)) |
| Mô hình thuộc tính EAV, cấu hình DI/bố cục bằng XML | Magento | Truy vấn và review khó; Eloquent + bảng có cột rõ ràng là đủ |
| Phạm vi website / cửa hàng / store view; nhiều kênh bán, giá theo kênh | Magento, Shopware, Sylius, Bagisto | Một cửa hàng, một website ([ADR-028](../19-adr/ADR-028-single-store-brand-as-catalog.md)) |
| Lớp truy cập dữ liệu riêng thay ORM | Shopware | Eloquent là đủ; thêm một lớp nữa chỉ tăng thứ phải học |
| App chạy ngoài tiến trình, kho ứng dụng, cài qua Admin | Shopware, Magento | Plugin chỉ nội bộ, vào qua mã nguồn ([ADR-026](../19-adr/ADR-026-plugin-deploy-via-code.md), [ADR-033](../19-adr/ADR-033-out-of-scope.md) mục 5) |
| Bắt buộc máy chủ tìm kiếm riêng | Shopware, Magento | Tìm bằng SQL trên read model đã đủ nhanh ở quy mô SME ([status](../00-overview/status.md)) |
| Trình dựng luật dạng cây AND/OR kéo thả dùng chung cho mọi nơi | Shopware | Mạnh nhưng khó dùng với nhân viên SME. Chỉ học phần "khi – nếu – thì" ở dạng một tầng (§6.4) |
| Cấu hình resource/grid bằng YAML | Sylius | Cách làm của Symfony; VaniShop viết bằng PHP/Vue như phần còn lại |
| Proxy model, repository bọc Eloquent | Bagisto | Đã loại ở [ADR-035](../19-adr/ADR-035-product-links-videos-from-vanilo.md) |
| Thuế theo vùng | cả bốn | Đơn ra nước ngoài khách tự trả thuế nhập khẩu; nhiều tiền tệ theo thị trường đã làm ([ADR-061](../19-adr/ADR-061-cross-border-markets.md)) |

### 6.4 Học và áp dụng

| # | Khái niệm | Nền tảng | Cách VaniShop áp dụng (rút gọn) | Trạng thái |
|---|---|---|---|---|
| O1 | Tự động hoá theo sự kiện: sự kiện nghiệp vụ → điều kiện → danh sách hành động; mỗi sự kiện khai báo mang đối tượng nào (đơn, khách) để chỉ hiện điều kiện/hành động hợp lệ | Shopware | Plugin `vani.workflow`: form một tầng "Khi – Nếu – Thì", không canvas kéo thả. Hành động chỉ gọi lệnh của nhân viên ([ADR-046](../19-adr/ADR-046-staffed-operations-vietnam.md) quy tắc 4). Giải quyết L73 | **Implemented** — đặc tả `vanishop-plugins/Workflow/SPEC.md` |
| O2 | Định nghĩa điều kiện một lần, dùng lại ở nhiều nơi (khuyến mãi, phí giao, thanh toán, tự động hoá) | Shopware | **Chưa làm.** Điều kiện của `vani.workflow` để trong plugin. Chỉ đề xuất contract điều kiện dùng chung trong Core khi có nơi thứ hai thật sự cần (ADR riêng) | Planned |
| O3 | Bộ lọc đã lưu của từng người trên lưới Admin | Magento, Shopware | Nhân viên ghim bộ lọc hàng đợi ("COD Hà Nội chờ xác nhận") ngay trên màn danh sách. Chỉ là UI Admin + một bảng nhỏ | **Implemented** (`staff_saved_filters`, module Identity) |
| O4 | Test viết theo kịch bản nghiệp vụ đọc được | Sylius | Không thêm thư viện. Đặt tên và dựng test feature theo câu chuyện của nhân viên, như `tests/Feature/Operations/StaffedCheckpointsTest` | Áp dụng dần |

## 7. Shopify (2026-12-30)

> Trạng thái: **Implemented** cho phần được duyệt. Owner duyệt **S1 và S6** ngày 2026-12-30. **S2, S3, S4, S5 không được duyệt**: giữ lại làm hồ sơ, không làm và không đề xuất lại khi chưa có nhu cầu mới. S1 đã xong ([cart-checkout §1](../03-domains/cart-checkout.md#link-giỏ-dựng-sẵn)); S6 cũng xong ([customer §3](../03-domains/customer.md#3-khách-hàng-hợp-nhất)). Chưa có code cho §7.3.

Shopify là dịch vụ đóng, nên chỉ đối chiếu theo **hành vi** trong tài liệu trợ giúp công khai (nguồn ở §7.5) và hiểu biết chung về sản phẩm; quy tắc clean-room và thước đo SME ở §6.1 vẫn áp dụng. Cột "VaniShop hiện có" đã đối chiếu với code ngày 2026-12-30.

### 7.1 Đã có tương đương

| Khái niệm | VaniShop |
|---|---|
| Nhãn đơn do nhân viên đặt, lọc theo nhãn, giao người phụ trách | `order_labels`, `OrderWork` |
| Hẹn giờ hiện và gỡ sản phẩm | `products.published_from`, `published_to` |
| Bộ lọc danh sách lưu theo nhân viên | `staff_saved_filters` (O3, §6.4) |
| Tự động hoá theo sự kiện | `vani.workflow` (O1, §6.4) |
| Bán nhiều thị trường, nhiều tiền tệ | [ADR-061](../19-adr/ADR-061-cross-border-markets.md) |
| Bộ sưu tập tự động theo điều kiện | Catalog ([catalog-pricing](../03-domains/catalog-pricing.md)) |
| Trường tuỳ chỉnh cho sản phẩm, dạng đơn giản | Thuộc tính Catalog kiểu chọn, chữ, có/không |
| Chuyển hướng khi đổi đường dẫn | `slug_redirects` |

### 7.2 Đề xuất làm trong Core

Xếp theo lợi ích cho vận hành so với công sức. Cột "VaniShop hiện có" là lúc đề xuất.

| # | Shopify làm gì | VaniShop hiện có | Đề xuất | Owner quyết |
|---|---|---|---|---|
| S1 | Link mở sẵn giỏ gồm nhiều món, kèm mã giảm giá | Chỉ có link một sản phẩm (`?sku=`). Nhân viên tư vấn ba món phải gửi ba link và nhắc khách tự nhập mã | **Link giỏ dựng sẵn**: nhân viên chọn SKU, số lượng, mã giảm giá trong Admin rồi chép link | ✅ Duyệt, xong |
| S2 | Sửa giao diện trên bản nháp, xem trước rồi mới xuất bản | Bấm Lưu ở Builder trang chủ là khách thấy ngay. Menu đã có nháp, xuất bản và khôi phục | **Bản nháp trang chủ**: lưu nháp, xem trước, xuất bản, khôi phục bản cũ | Không duyệt |
| S3 | Danh sách việc cần làm khi mới mở cửa hàng, ngay trong Admin | `vani:production:check` chỉ chạy ở dòng lệnh và chỉ kiểm kỹ thuật. Trang Tổng quan chỉ có việc hằng ngày | **Hướng dẫn thiết lập** trên trang Tổng quan, tự ẩn khi xong | Không duyệt |
| S4 | Xem trước sản phẩm chưa bán bằng link chia sẻ | Bài và trang CMS có link xem trước có chữ ký; sản phẩm thì không | **Link xem trước sản phẩm nháp** hoặc chưa tới giờ hiện, có hạn | Không duyệt |
| S5 | Báo khi một khách đặt nhiều đơn gần nhau, để giữ lại và gom giao | Hàng đợi "Cần xác nhận" có số đơn theo SĐT, không chỉ ra đơn nào còn chưa giao | **Báo đơn khác cùng người nhận chưa giao** ở trang đơn và lúc tạo vận đơn | Không duyệt |
| S6 | Nhóm khách tự cập nhật theo điều kiện mua hàng | Lọc khách theo nhóm, tag, trạng thái; không lọc theo hành vi mua | **Lọc khách** theo số đơn, tổng chi tiêu, lần mua gần nhất | ✅ Duyệt, xong |
| S7 | Mua lại từ đơn cũ | Chưa có | Đã đặc tả ở [kế hoạch storefront](../14-storefront/ke-hoach-production.md#việc-sản-phẩm-còn-lại), giữ thứ tự "sau mở bán" | — |

Ràng buộc lúc đề xuất:

- **S1.** Khách vẫn tự đặt đơn, nên không trái [ADR-033](../19-adr/ADR-033-out-of-scope.md) mục 6. Mở link chỉ hiện danh sách món với giá và tồn hiện tại; khách bấm nút mới thêm vào giỏ, vì yêu cầu GET không được đổi giỏ. Món đang có trong giỏ giữ nguyên. Link không mang giá và không giảm tay: chỉ dùng mã đã có, kiểm điều kiện như khi khách tự nhập. Món đã gỡ hoặc hết hàng thì nêu lý do, các món còn lại vẫn thêm được. Endpoint Storefront API có trước, trang Blade dùng cùng service.
- **S2.** Dùng lại cách làm của menu thay vì dựng cơ chế mới. Bản nháp chỉ hiện qua đường xem trước dành cho nhân viên và không vào page cache. Hẹn giờ xuất bản để đợt sau.
- **S3.** Mỗi việc tự kiểm từ dữ liệu thật, không có ô tự đánh dấu: thông tin cửa hàng, sản phẩm đang bán có giá và tồn, phương thức thanh toán, phí giao, trang chính sách, email gửi được. Module và plugin tự góp việc của mình như ô "Việc cần làm", nên cần một điểm mở rộng mới, duyệt cùng mục này. Core không biết quy định riêng của từng nước ([ADR-062](../19-adr/ADR-062-market-neutral-core.md)).
- **S4.** Trang xem trước không vào page cache, không cho lập chỉ mục và không cho đặt mua.
- **S5.** Đợt này chỉ báo và dẫn link, không gộp đơn. Một vận đơn chở nhiều đơn sẽ chạm tiền COD, đổi trả và trạng thái giao, nên cần ADR riêng khi có số liệu cho thấy đáng làm.
- **S6.** Module Customer không đọc bảng đơn ([boundaries](../../.ai/architecture/boundaries.md)): số liệu mua hàng đi qua contract hoặc bộ lọc do Ordering góp vào. Kết hợp với bộ lọc đã lưu là có nhóm khách tự cập nhật, không cần ngôn ngữ truy vấn.

### 7.3 Để sau, ở plugin

Plugin tuỳ chọn đang tạm dừng ([vision §2.1](../00-overview/vision.md#giai-đoạn-hiện-tại-tập-trung-core)), nên các mục dưới chỉ ghi lại.

| Khái niệm | Vì sao chưa làm |
|---|---|
| Giới hạn số lượng mỗi khách được mua theo sản phẩm | Core đã có hook `vani.cart.validate_line` và giới hạn chung mỗi sản phẩm trong giỏ. Khi làm phải chốt cách nhận ra cùng một khách vãng lai |
| Hoàn tiền vào số dư mua hàng (store credit) | Là tiền cửa hàng nợ khách: cần sổ ghi chỉ thêm, hạn dùng và quy tắc hoàn ngược. Đã ghi là phần thiếu ở [order §7](../09-order/order.md#7-returns-rma) |
| Thẻ quà tặng | Cùng loại sổ với store credit, chỉ xét sau khi có sổ đó. Cần hỏi kế toán về thuế và hoá đơn trước |
| Nội dung có cấu trúc dùng lại ở nhiều sản phẩm (hướng dẫn giặt, chất liệu) | Thuộc tính, bảng size và CMS đã đủ cho catalog thời trang nhỏ. Xét lại khi nhân viên phải chép cùng một đoạn vào nhiều sản phẩm |

### 7.4 Không áp dụng

| Khái niệm | Lý do |
|---|---|
| Nhân viên tạo đơn nháp rồi gửi khách thanh toán | Đơn chỉ do khách đặt ([ADR-033](../19-adr/ADR-033-out-of-scope.md) mục 6). S1 đáp ứng nhu cầu tư vấn mà không tạo đơn |
| Kho ứng dụng, cài qua Admin | Plugin chỉ vào qua mã nguồn ([ADR-026](../19-adr/ADR-026-plugin-deploy-via-code.md)) |
| Đẩy sản phẩm sang kênh quảng cáo và kênh bán khác | [ADR-033](../19-adr/ADR-033-out-of-scope.md) mục 8 |
| Trợ lý AI trong Admin | Đang đóng băng ([quyết định của Owner](../20-roadmap/reference-parity-refactor.md#7-quyết-định-của-owner-2026-11-03)) |
| Ngôn ngữ truy vấn để lọc khách, báo cáo | Khó dùng với nhân viên SME; form lọc là đủ (S6) |
| Ngôn ngữ mẫu riêng cho theme | Blade và slot đã đủ ([ADR-025](../19-adr/ADR-025-native-storefront-ssr-slots.md)) |

### 7.5 Nguồn

Trang trợ giúp công khai, tra ngày 2026-12-30: [link giỏ hàng](https://help.shopify.com/en/manual/checkout-settings/cart-permalink), [nhóm khách theo điều kiện](https://help.shopify.com/en/manual/customers/customer-segmentation), [dữ liệu tuỳ chỉnh](https://help.shopify.com/en/manual/custom-data), [ví dụ tự động hoá: giữ đơn khi khách đặt nhiều đơn trong ngày](https://help.shopify.com/en/manual/shopify-flow/advanced-workflows/examples). Các hành vi còn lại (S2, S3, S4, S7, §7.3, §7.4) ghi theo hiểu biết chung, chưa tra lại từng trang; đối chiếu lại khi viết đặc tả.
