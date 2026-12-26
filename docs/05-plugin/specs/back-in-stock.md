# Đặc tả: Báo khi có hàng lại (`vani.back-in-stock`)

> Trạng thái: **Implemented** (2026-12-24, [`custom/plugin/BackInStock`](../../../custom/plugin/BackInStock/README.md)). Lập 2026-12-09 theo [core-plugin-extraction N2](../../20-roadmap/core-plugin-extraction.md); Owner duyệt đặc tả và các quyết định D1–D6 cùng ngày (§7).

## 1. Mục tiêu và phạm vi

Khách xem một size/màu đang hết hàng thì để lại email hoặc số điện thoại. Khi SKU đó có hàng lại, plugin báo cho họ **một lần**, kèm link về trang sản phẩm đúng size/màu. Nhân viên thấy SKU nào đang có nhiều khách chờ để ưu tiên nhập hàng.

Khác với báo có hàng của `vani.wishlist` ([wishlist §7](wishlist.md)):

| | `vani.wishlist` | `vani.back-in-stock` |
|---|---|---|
| Đối tượng | Cả mẫu sản phẩm đã lưu yêu thích | Một SKU cụ thể (size/màu) khách chọn |
| Ai đăng ký được | Khách đã đăng nhập | Cả khách vãng lai (email/SĐT) |
| Loại tin | Marketing (cần consent) | Tin khách yêu cầu (§7, D1) |
| Số lần báo | Mỗi lần có hàng lại, cách nhau 7 ngày | Một lần, sau đó đăng ký đóng |

Hai plugin chạy độc lập. Khách vừa lưu yêu thích vừa đăng ký SKU có thể nhận 2 tin; chấp nhận được vì wishlist mặc định tắt báo có hàng.

**Trong phạm vi:**
- Đăng ký theo SKU trên trang sản phẩm (theme `vani-base` và Storefront API cho client headless).
- Danh sách đăng ký trong tài khoản khách; huỷ đăng ký bằng link trong tin.
- Gửi tin khi có hàng: theo lô, khách đăng ký trước được báo trước.
- Admin: cột "Khách chờ" ở trang Tồn kho, trang thống kê nhu cầu theo SKU (xuất CSV), cài đặt.
- Đo hiệu quả: số khách đặt đúng SKU trong 7 ngày sau khi được báo.

**Ngoài phạm vi:**
- Giữ hàng cho khách được báo.
- Báo giảm giá (đã có ở wishlist).
- Báo hàng sắp về theo ngày dự kiến (thuộc `vani.preorder`).
- Gửi qua kênh không có trong `Notifier` (push app…).

## 2. Luồng của khách

### 2.1 Đăng ký

1. Khách chọn size/màu trên trang sản phẩm. SKU có `availability = out_of_stock` và không bán được dạng đặt trước (§7, D4): nút mua của theme khoá và ghi "Hết hàng", ngay dưới hiện form "Báo tôi khi có hàng".
2. Form gồm:
   - Email hoặc SĐT, nhập ít nhất một (§7, D2).
   - Khách đã đăng nhập: điền sẵn email/SĐT của tài khoản.
3. Gửi form gọi `POST …/x/vani-back-in-stock/subscriptions`, rồi hiện "Chúng tôi sẽ báo khi size M có hàng".
4. Kiểm tra phía server:
   - SKU đang bán và còn hiển thị.
   - SKU hết hàng thật: ATS = 0. Nếu còn hàng thì trả lỗi `already_in_stock` để client tải lại tồn.
   - Email/SĐT hợp lệ (SĐT chuẩn hoá bằng contract `PhoneNumberPolicy`).
   - Đăng ký trùng (cùng SKU + cùng liên hệ, còn đang chờ) không tạo bản ghi mới mà trả lại đăng ký cũ. Khách đang đăng nhập đúng liên hệ đó thì đăng ký cũ được gắn vào tài khoản; liên hệ của người khác thì không.
5. Chống lạm dụng:
   - Giới hạn tần suất theo IP: 10 lần/phút.
   - Một liên hệ có tối đa 20 đăng ký đang chờ.
   - Không gửi email xác nhận khi đăng ký, để tránh dùng form gửi thư hàng loạt tới email người khác (§7, D3).

### 2.2 Khi có hàng lại

1. Plugin nghe `AvailabilityChanged` (Inventory, `#[PluginApi]`).
   - Event có thể bắn liên tục, mỗi lần giữ/bỏ giữ hàng.
   - Plugin chỉ xét các SKU có đăng ký đang chờ (truy vấn bảng của plugin trước).
   - Sau đó đưa vào job hàng đợi, trễ 2 phút để gom nhiều thay đổi và bỏ qua dao động ngắn khi giỏ giữ rồi nhả hàng.
2. Job đọc ATS qua `AvailabilityReader::forVariants()` rồi trừ hạn mức đặt trước (`Backorders::status()`): mở đặt trước chưa phải là có hàng lại. Nếu số còn lại ≥ `min_available` (mặc định 1):
   - Lấy các đăng ký đang chờ của SKU theo thứ tự cũ trước.
   - Số khách được báo trong lô = ATS × `notify_ratio` (mặc định 3, §7 D5); 0 nghĩa là báo tất cả.
   - Kiểm tra lại SKU đang bán và sản phẩm còn hiển thị (`VariantDirectory`, `ProductCards`); không còn thì đóng đăng ký với lý do `discontinued`.
   - Khách chưa gửi được vẫn chờ và không chiếm chỗ trong lô: SKU chưa có giá ở tiền tệ lúc đăng ký, hoặc chỉ để SĐT mà cửa hàng chưa có kênh và mẫu tin cho SĐT.
3. Gửi tin `back_in_stock` qua `Notifier`:
   - Khoá idempotency là `back_in_stock:<subscription id>`.
   - Ngôn ngữ là ngôn ngữ khách dùng lúc đăng ký.
   - Đăng ký chuyển sang `notified`.
4. Biến của mẫu tin:
   - `customer_name` (có thể trống).
   - `item_name` ("Đầm lụa (Đỏ / M)", sản phẩm một SKU thì chỉ có tên), `product_name`, `variant_label` (vd. "Đỏ / M", theo ngôn ngữ lúc đăng ký).
   - `product_url`: link trang sản phẩm có chọn sẵn SKU.
   - `image_url`, `price` (theo tiền tệ lúc đăng ký; trống khi cửa hàng ẩn giá với khách vãng lai).
   - `unsubscribe_url`.
   - Mẫu mặc định là kênh `mail`. Tin tới SĐT chỉ gửi khi có plugin thêm kênh (hiện không có) và cửa hàng đã tạo mẫu cho loại tin này trong Admin → Thông báo.
5. Khách chưa được báo trong lô này vẫn ở trạng thái chờ. Plugin báo lô kế tiếp khi tồn tăng quá mức lúc báo lô trước, khi SKU hết hàng rồi có lại, hoặc sau `batch_interval` (mặc định 6 giờ, lệnh hằng giờ `vani:back-in-stock:sweep`) mà vẫn còn hàng. Giỏ giữ rồi nhả hàng trong mức cũ không tính là tăng. Lệnh này cũng báo bù khi mất event.
6. Sau khi được báo, khách không mua và SKU hết hàng lại: đăng ký đã đóng, khách cần đăng ký lại. Mỗi đăng ký chỉ báo một lần.

### 2.3 Hết hạn, huỷ, dữ liệu cá nhân

- **Hết hạn:** đăng ký chờ quá `expire_days` (mặc định 90) thì chuyển sang `expired` (lệnh định kỳ hằng ngày).
- **Huỷ:** khách huỷ bằng `unsubscribe_url` (token riêng của từng đăng ký, không cần đăng nhập) hoặc trong tài khoản. Trạng thái chuyển sang `cancelled`.
- **Xoá dữ liệu liên hệ:** đăng ký đã đóng (`notified`/`expired`/`cancelled`/`discontinued`) quá 180 ngày thì xoá email/SĐT, chỉ giữ số đếm cho thống kê.
- **Gộp/ẩn danh khách:**
  - `CustomerMerged`: chuyển đăng ký sang khách đích.
  - `CustomerAnonymized`: xoá liên hệ trên mọi đăng ký của khách và huỷ các đăng ký đang chờ.
  - `PersonalDataProvider`: bản sao dữ liệu cá nhân có các đăng ký gắn với tài khoản.

### 2.4 Đo hiệu quả

Plugin nghe `OrderPlaced`, rồi đọc dòng đơn và người nhận qua `OrderReader`. Đơn có dòng cùng SKU, đặt trong 7 ngày sau khi khách được báo, và khớp khách (`customer_id`, hoặc email/SĐT người nhận) thì ghi `converted_order_id` vào đăng ký. Chỉ dùng cho thống kê.

## 3. Storefront

### 3.1 Storefront API (`/api/storefront/v1/x/vani-back-in-stock/…`, `storefrontRoutes()`)

| Method | Đường dẫn | Mô tả |
|---|---|---|
| `POST` | `subscriptions` | `{variant_id, email?, phone?}` → `201 {id, variant_id, variant_label, status, created_at, notified_at}`. Lỗi: `validation.failed`, `already_in_stock`, `variant_unavailable`, `too_many_subscriptions`. Khách đăng nhập (Bearer/phiên) được gắn `customer_id`. |
| `GET` | `subscriptions` | Khách đăng nhập (`vani.customer`): danh sách đăng ký (đang chờ + đã báo 30 ngày gần nhất) kèm thẻ sản phẩm, nhãn SKU. |
| `DELETE` | `subscriptions/{id}` | Khách đăng nhập huỷ đăng ký của mình. |
| `POST` | `unsubscribe` | `{token}`: huỷ bằng token trong tin, không cần đăng nhập. Token không đúng trả `404`; đăng ký đã đóng vẫn trả `200`. |

Plugin có `openapi.json` riêng như `vani.wishlist`. Snapshot Storefront API được khoá bằng test kiến trúc.

### 3.2 Trang và URL (client headless phải có — không có Blade dự phòng)

| URL | Dùng cho | Theme `vani-base` |
|---|---|---|
| Trang sản phẩm (Core) | Form đăng ký khi SKU hết hàng | Slot `vani.storefront.pdp.after_add_to_cart` + JS gọi API. Trang sản phẩm vẫn cache được vì form không phụ thuộc khách. |
| `/huy-bao-co-hang?token=…`, `/en/back-in-stock-unsubscribe?token=…` | Link huỷ trong tin (`storefrontPages()`) | Trang có nút "Huỷ nhận tin"; chỉ mở trang thì chưa huỷ, vì phần mềm quét thư tự mở link |
| `/tai-khoan/bao-co-hang`, `/en/account/back-in-stock` | Danh sách đăng ký của khách (`accountRoutes()` + `accountPage()`) | Bảng: sản phẩm, size/màu, trạng thái, nút huỷ |

Ở chế độ `headless`, link trong tin dùng origin `storefront.url` với cùng đường dẫn. Client ngoài cần làm 3 điểm trên theo Storefront API của plugin.

### 3.3 Dữ liệu sản phẩm

Không thêm `StorefrontEnricher`, vì client đã có `variants[].availability`. Trạng thái đặt trước lấy từ `variants[].extensions["vani.preorder"]` khi plugin đó bật. Plugin công bố cài đặt `storefrontSettings(['enabled_channels'])` để client biết hiện ô email, SĐT hay cả hai.

## 4. Admin

- **Trang Tồn kho:** cột "Khách chờ" (`adminColumn('stock', …)`) hiện số đăng ký đang chờ theo SKU.
- **Trang "Khách chờ hàng"** (menu nhóm `catalog`, quyền `back_in_stock.view`):
  - Bảng theo SKU: sản phẩm, size/màu, tồn hiện tại, số đang chờ, đăng ký cũ nhất, đã báo 30 ngày, đã mua sau khi báo (tỷ lệ).
  - Sắp xếp theo số đang chờ; lọc theo thương hiệu/danh mục.
  - Xuất CSV để gửi bộ phận mua hàng.
  - Không hiện email/SĐT của khách trên trang này.
- **Chi tiết một SKU** (quyền `back_in_stock.manage`):
  - Danh sách đăng ký, liên hệ được che một phần.
  - Nút "Báo ngay lô tiếp theo" (bỏ qua `batch_interval`).
  - Huỷ một đăng ký.
- **Bảng việc trên dashboard** (`vani.admin.dashboard.tasks`): "SKU có ≥ 5 khách chờ mà đang hết hàng" (§7, D6).
- **Cài đặt:**

| Khoá | Mặc định | Ý nghĩa |
|---|---|---|
| `enabled_channels` | `email` | `email`, `phone` hoặc `email_phone` — ô khách được nhập |
| `min_available` | 1 | ATS tối thiểu để coi là có hàng lại |
| `notify_ratio` | 3 | Số khách báo mỗi lô = ATS × hệ số; 0 = báo tất cả |
| `batch_interval_hours` | 6 | Thời gian chờ trước khi báo lô kế tiếp khi vẫn còn hàng |
| `expire_days` | 90 | Đăng ký chờ quá hạn thì đóng |

## 5. Dữ liệu (plugin sở hữu)

- **`plg_back_in_stock_subscriptions`:**
  - Liên kết: `variant_id`, `product_id` (sao lưu để lọc), `customer_id` (nullable).
  - Liên hệ: `email`, `phone` (E.164), `locale`, `currency_code`, `variant_label`, `token` (unique, để huỷ).
  - Trạng thái: `status` (`waiting` | `notified` | `cancelled` | `expired` | `discontinued`).
  - Mốc thời gian và kết quả: `notified_at`, `closed_at`, `converted_order_id`, `source` (`web` | `app` | …), `created_at`.
  - Chỉ mục: (`variant_id`, `status`, `id`), (`email`, `status`), (`phone`, `status`).
  - Đăng ký đang chờ không được trùng theo `variant_id` + liên hệ: `waiting_key` (unique) là mã băm của hai giá trị đó, null khi đã đóng.
- **`plg_back_in_stock_batches`:** `variant_id`, `available`, `notified_at` — tồn và giờ của lô báo gần nhất, để biết khi nào báo lô kế tiếp. Xoá khi SKU hết hàng.
- **Tham chiếu Core:** `variants.id`, `products.id`, `customers.id`, `orders.id` (khai báo trong `data.references`). Dữ liệu Core đọc qua contract, không query bảng Core.

## 6. Extension point dùng — đối chiếu (không cần sửa Core)

| Nhu cầu | Điểm mở rộng có sẵn |
|---|---|
| Biết tồn đổi | Event `AvailabilityChanged` (`#[PluginApi]`) |
| Đọc ATS, hạn mức đặt trước | `AvailabilityReader::forVariants()`, `Backorders::status()` |
| SKU/sản phẩm còn bán, tên, tuỳ chọn, ảnh, giá, URL | `VariantDirectory::find()`, `ProductCards::forIds()`, `CatalogReader::productDetail()`, `PriceResolver`, `LocalizedUrls` |
| Gửi tin, mẫu mặc định, idempotent | `NotificationCatalog::define()`, `Notifier::notify()` (`NotificationRequest`, `Recipient`) |
| Chuẩn hoá SĐT | `PhoneNumberPolicy` (`vani.phone-vn` cho số Việt Nam); `Phones` không mở cho plugin |
| API, trang, trang tài khoản, cài đặt công bố | `storefrontRoutes()`, `storefrontPages()`, `accountRoutes()`, `accountPage()`, `storefrontSettings()` |
| Form trên trang sản phẩm | Slot `vani.storefront.pdp.after_add_to_cart` |
| Admin | `adminColumn('stock', …)`, `adminMenu()`, `adminRoutes()`, `adminPages()`, slot `vani.admin.dashboard.tasks` |
| Gộp/ẩn danh khách | Event `CustomerMerged`, `CustomerAnonymized` |
| Đo chuyển đổi | Event `OrderPlaced`, `OrderReader::lines()`/`find()` |
| Lệnh định kỳ | `schedule()` |

Sản phẩm ngừng bán hay bị ẩn không có event mở cho plugin (`ProductArchived` chưa có `#[PluginApi]`). Plugin không cần event này: kiểm tra lúc gửi, và đăng ký tự hết hạn sau `expire_days`. Vì vậy không đề xuất sửa Core.

## 7. Quyết định của Owner (2026-12-09 — duyệt cả D1–D6 theo đề xuất)

| # | Câu hỏi | Đã chốt |
|---|---|---|
| D1 | Loại tin: **theo yêu cầu** (`transactional` — gửi được cho khách vãng lai, có link huỷ) hay **marketing** (chỉ gửi khi khách có consent marketing, khách vãng lai không nhận được) | `transactional`: khách chủ động yêu cầu đúng một tin về đúng SKU; tin vẫn có link huỷ |
| D2 | Kênh khách nhập: chỉ email, hay email + SĐT (gửi qua kênh của plugin nếu có) | Mặc định chỉ email; cài đặt `enabled_channels` cho bật SĐT khi có kênh gửi tới SĐT |
| D3 | Gửi email xác nhận khi đăng ký? | Không gửi (tránh bị lợi dụng gửi thư tới người khác); chỉ báo trên trang |
| D4 | SKU hết hàng nhưng đặt trước được (`vani.preorder`) | Không hiện form đăng ký vì khách đặt trước được ngay |
| D5 | Báo theo lô (ATS × 3) hay báo tất cả cùng lúc | Theo lô, hệ số 3, có cài đặt; 0 = báo tất cả |
| D6 | Ngưỡng việc trên dashboard | ≥ 5 khách chờ một SKU đang hết hàng |

## 8. Kiểm thử

- **Đăng ký:**
  - Khách vãng lai đăng ký bằng email, khách đăng nhập được gắn `customer_id`.
  - Đăng ký trùng thì trả lại đăng ký cũ.
  - SKU còn hàng bị từ chối với `already_in_stock`.
  - Quá 20 đăng ký thì từ chối; giới hạn tần suất hoạt động.
- **Khi có hàng:**
  - Nhập kho 2 cái với 10 khách chờ → báo 6 khách cũ nhất, mỗi khách 1 tin.
  - `AvailabilityChanged` lặp lại không gửi trùng.
  - Sau `batch_interval` vẫn còn hàng → báo lô kế tiếp.
  - SKU ngừng bán → đóng `discontinued`, không gửi.
- **Huỷ, hết hạn, dữ liệu:** huỷ bằng token và trong tài khoản; hết hạn; xoá liên hệ sau 180 ngày; `CustomerMerged`/`CustomerAnonymized`.
- **Chuyển đổi:** đặt đúng SKU trong 7 ngày sau khi được báo thì ghi `converted_order_id`.
- **Admin:**
  - Cột Tồn kho, trang thống kê, xuất CSV, quyền `back_in_stock.view`/`back_in_stock.manage`.
  - Trang thống kê không lộ liên hệ.
- **Storefront:** form hiện khi SKU hết hàng và không đặt trước được; snapshot Storefront API của plugin; trang huỷ và trang tài khoản ở theme `vani-base`.
