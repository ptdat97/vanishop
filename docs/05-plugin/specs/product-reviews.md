# Đặc tả: Đánh giá sản phẩm (`vani.product-reviews`)

> Trạng thái: **Implemented** (2026-12-25, plugin `0.1.0`). Lập 2026-12-09 theo [core-plugin-extraction N3](../../20-roadmap/core-plugin-extraction.md); Owner duyệt 2026-12-09: 2 thay đổi Core R1, R2 (§7) và quyết định D1–D5 (§8). Cài đặt, lệnh: [README của plugin](../../../custom/plugin/ProductReviews/README.md).
>
> [vanicommerce-plugin-migration](../vanicommerce-plugin-migration.md) dự kiến tên `vani.reviews` (M2). Từ đây dùng `vani.product-reviews` theo kế hoạch N3. Đặc tả viết mới theo VaniShop, không theo plugin cũ (clean-room).

## 1. Mục tiêu và phạm vi

Khách đã nhận hàng chấm sao, viết nhận xét, gửi ảnh mặc thật và cho biết size có vừa không. Đánh giá hiện ở:
- trang sản phẩm: điểm trung bình, phân bố sao, danh sách có lọc;
- thẻ sản phẩm: sao và số lượt;
- Google: `aggregateRating` trong JSON-LD.

Cửa hàng duyệt đánh giá, trả lời công khai và mời khách đánh giá sau khi giao.

**Trong phạm vi:**
- Chỉ khách đã nhận hàng mới đánh giá được. Mỗi dòng đơn đã giao được một đánh giá, ghi rõ size/màu đã mua.
- Sao 1–5, tiêu đề (tuỳ chọn), nội dung, tối đa 5 ảnh, câu hỏi "size thế nào" (chật / vừa / rộng).
- Khách vãng lai đánh giá qua link trong email mời; khách có tài khoản đánh giá thêm trong tài khoản.
- Duyệt trước khi hiện (§8 D1), cửa hàng trả lời, ẩn đánh giá.
- Storefront API, theme `vani-base`, JSON-LD (Core R1), ảnh qua thư viện ảnh của Core (Core R2).

**Ngoài phạm vi:**
- Đánh giá của người chưa mua.
- Bình chọn "hữu ích".
- Tặng voucher khi đánh giá (thêm sau qua `vani.coupon-code` nếu cần).
- Hỏi đáp sản phẩm (plugin khác).
- Nhập đánh giá từ kênh bán khác.
- Dịch đánh giá.

## 2. Ai được đánh giá — sổ "đã nhận hàng"

- Plugin nghe `OrderDelivered`. Với mỗi dòng đơn (`OrderReader::linesOf`), plugin ghi một dòng vào sổ riêng `plg_product_reviews_purchases`:
  - đơn, dòng đơn, khách, SKU;
  - mẫu sản phẩm (`VariantDirectory::productIdsOf`);
  - ngày giao, token mời (riêng từng đơn).
- Đơn đã giao trước khi cài plugin được nạp lại bằng lệnh `vani:product-reviews:backfill`:
  - duyệt `OrderReader::changedSince` theo trang;
  - chỉ lấy đơn có `fulfillmentStatus = delivered`;
  - chạy lại không tạo trùng;
  - chạy tay một lần khi cài; sau đó tự chạy hằng ngày với 3 ngày gần nhất để bù event bị mất.
- Điều kiện được đánh giá: dòng có trong sổ, chưa đánh giá, giao chưa quá `review_window_days` (mặc định 90).
  - Đã trả hàng vẫn được đánh giá, vì nhận xét về size/chất liệu vẫn có ích.
- Gộp khách (`CustomerMerged`): chuyển sổ và đánh giá sang khách đích.

Không kiểm tra trực tiếp trong `OrderReader` mỗi lần, vì không đọc được trạng thái nhiều đơn một lượt. Kết quả kiểm EP xem [kế hoạch N3](../../20-roadmap/core-plugin-extraction.md).

## 3. Luồng của khách

### 3.1 Mời đánh giá

- Sau `invite_after_days` ngày (mặc định 3) kể từ khi giao, plugin gửi tin `review_request` qua `Notifier` (§8 D2).
  - Lệnh định kỳ hằng giờ gom các đơn đến hạn.
  - Khoá idempotency là `review_request:<order id>`.
  - Ngôn ngữ là ngôn ngữ của đơn.
- Biến của mẫu tin:
  - `customer_name`, `order_number`;
  - `review_url`: link tới trang viết đánh giá của đơn, có token;
  - `items`: danh sách tên sản phẩm + size/màu, dạng chữ.
- `invite_after_days = 0` thì tắt việc mời. Đơn đã đánh giá hết thì không mời.
- Chỉ mời đơn tới hạn trong 7 ngày gần nhất, để nạp lại đơn cũ không gửi dồn tin cho khách mua từ lâu.

### 3.2 Viết đánh giá

1. Khách mở được form đánh giá từ 3 nơi:
   - link trong tin mời (không cần đăng nhập);
   - mục "Chờ đánh giá" trong tài khoản;
   - nút "Đánh giá" trên trang chi tiết đơn đã giao trong tài khoản (slot `vani.storefront.account.order_detail`).
2. Form gồm: sao (bắt buộc), tiêu đề (≤ 120 ký tự), nội dung (10–2.000 ký tự), size thế nào (tuỳ chọn, bật bằng `ask_fit`), ảnh (≤ `max_photos`, JPEG/PNG/WebP ≤ 8 MB/ảnh).
   - Ảnh lưu qua `MediaUploads` (Core R2).
   - Ảnh của đánh giá bị từ chối hoặc xoá thì `discard`.
3. Tên hiển thị:
   - mặc định viết tắt theo ngôn ngữ lúc viết: "Lan N." (tiếng Việt, tên đứng cuối), "Mary S." (ngôn ngữ khác) (§8 D4);
   - khách chọn được "Ẩn danh";
   - không bao giờ hiện SĐT/email.
4. Sau khi gửi:
   - `moderation = manual` (mặc định): đánh giá ở trạng thái `pending`, khách thấy "Đang chờ duyệt".
   - `auto`: đánh giá công khai ngay, trừ khi có từ trong `blocked_words` thì vẫn về `pending`.
5. Sửa đánh giá:
   - Khách sửa được trong `edit_days` ngày (mặc định 30).
   - Sửa đánh giá đã công khai thì đánh giá quay về `pending` nếu đang `manual`. Đánh giá bị từ chối hoặc ẩn thì luôn về `pending`, kể cả khi đang `auto`.
6. Chống lạm dụng: giới hạn tần suất theo IP và token; nội dung lưu dạng chữ thuần (không HTML), lọc `blocked_words`.

### 3.3 Hiển thị

- **Trang sản phẩm:**
  - Dưới tên: sao trung bình + số lượt (slot `vani.storefront.pdp.after_title`).
  - Khối đánh giá: phân bố 5–1 sao, tỷ lệ size (vd. "78% khách thấy vừa size"), ảnh của khách, danh sách đánh giá (section riêng hết chiều ngang dưới phần mua hàng, slot `vani.storefront.pdp.after_videos`).
  - Danh sách lọc được theo sao và "có ảnh", sắp xếp mới nhất / sao cao / sao thấp. Mặc định hiện 3 đánh giá, nút "Xem thêm đánh giá" tải thêm 3 mỗi lần (`ReviewReader::PER_PAGE`, Storefront API dùng chung).
  - Mỗi đánh giá: tên hiển thị, ngày, nhãn "Đã mua: Đỏ / M", sao, nội dung, ảnh, trả lời của cửa hàng.
- **Thẻ sản phẩm:** sao + số lượt (slot `vani.storefront.plp.card.actions`; dữ liệu từ enricher `product_card`). Sản phẩm chưa có đánh giá thì không hiện gì.
- **JSON-LD:** hook `vani.storefront.structured_data.product` (Core R1) thêm `aggregateRating` (`ratingValue` làm tròn 1 chữ số, `reviewCount`) và tối đa 5 `review` mới nhất. Chỉ thêm khi có ít nhất 1 đánh giá công khai.
- **Cache trang:** đánh giá chuyển trạng thái công khai/ẩn, hoặc cửa hàng trả lời, thì tính lại tóm tắt và xoá tag `product:{id}` (`PageCacheInvalidator`). Trang danh sách có thẻ của sản phẩm đó cũng được làm mới theo tag này.

## 4. Storefront API (`/api/storefront/v1/x/vani-product-reviews/…`) và URL cho client headless

| Method | Đường dẫn | Mô tả |
|---|---|---|
| `GET` | `products/{product_id}/reviews` | Công khai, cache được. `?rating=1..5&with_photos=1&sort=newest\|highest\|lowest&page=` → danh sách + phân trang |
| `GET` | `pending` | Khách đăng nhập: các dòng đơn đã giao chưa đánh giá (thẻ sản phẩm, size/màu, ngày giao) |
| `GET` | `invitations/{token}` | Không cần đăng nhập: các dòng của đơn theo token, kèm đánh giá đã viết |
| `POST` | `reviews` | multipart: `purchase_id` + (`token` hoặc đăng nhập), `rating`, `title?`, `body`, `fit?`, `anonymous?`, `photos[]` → `201` đánh giá (kèm `status`) |
| `PATCH` | `reviews/{id}` | Sửa trong `edit_days` (cùng quyền như khi tạo), chỉ gửi trường cần đổi; `remove_photos[]` bỏ ảnh. Kèm ảnh: `POST` multipart với `_method=PATCH` |
| `GET` | `mine` | Khách đăng nhập: món đã đánh giá, kèm đánh giá và trạng thái |

`pending`, `mine`, `invitations` trả cùng một dạng món; dạng dữ liệu và mã lỗi: [openapi.json](../../../custom/plugin/ProductReviews/openapi.json).

**Enricher:**
- `product`: `extensions["vani.product-reviews"] = {average, count, distribution: {5..1}, fit: {small, true, large}, photos_count}`.
- `product_card`: `{average, count}`.

**URL client headless phải có** (không có Blade dự phòng):

| URL | Dùng cho | Theme `vani-base` |
|---|---|---|
| Trang sản phẩm (Core) | Tóm tắt, khối đánh giá | Slot PDP như §3.3; trang đầu in sẵn từ server, lọc và xem thêm bằng JS |
| `/danh-gia-don-hang?token=…`, `/en/review-order?token=…` | Link trong tin mời: viết đánh giá cho cả đơn (`storefrontPages()`) | Trang form theo dòng đơn |
| `/tai-khoan/danh-gia`, `/en/account/reviews` | Chờ đánh giá + đánh giá của tôi (`accountRoutes()`, `accountPage()`) | Hai mục trên một trang |

Ở chế độ `headless`, link trong tin dùng origin `storefront.url` với cùng đường dẫn. Plugin có `openapi.json` riêng; snapshot Storefront API được khoá bằng test kiến trúc.

## 5. Admin

- **Trang "Đánh giá"** (menu nhóm `catalog`):
  - Tab theo trạng thái: `pending` (mặc định), `published`, `rejected`, `hidden`.
  - Lọc theo sao, có ảnh, sản phẩm, khoảng ngày.
  - Mỗi dòng: sản phẩm + size/màu, sao, nội dung, ảnh (bấm phóng to), tên khách, số đơn (link sang trang đơn), ngày.
- **Thao tác** (quyền `reviews.moderate`):
  - duyệt; từ chối (kèm lý do nội bộ); ẩn/hiện lại;
  - trả lời (một trả lời công khai mỗi đánh giá, sửa được);
  - duyệt hàng loạt;
  - xoá ảnh vi phạm riêng lẻ.
- Mọi thao tác ghi lịch sử (ai, lúc nào).
- **Trang sản phẩm Admin:** cột "Đánh giá" (`adminColumn('product', …)`): điểm trung bình · số lượt.
- **Bảng việc trên dashboard** (`vani.admin.dashboard.tasks`): "N đánh giá chờ duyệt"; đánh giá ≤ 2 sao được đánh dấu để CSKH liên hệ.
- **Quyền:** `reviews.view`, `reviews.moderate` (preset `content`); cài đặt dùng quyền `settings.plugin.vani.product-reviews`.
- **Cài đặt:**

| Khoá | Mặc định | Ý nghĩa |
|---|---|---|
| `moderation` | `manual` | `manual` = duyệt trước khi hiện; `auto` = hiện ngay trừ khi có từ bị chặn |
| `invite_after_days` | 3 | Số ngày sau khi giao thì gửi tin mời; 0 = tắt |
| `review_window_days` | 90 | Hạn đánh giá kể từ ngày giao |
| `edit_days` | 30 | Hạn khách sửa đánh giá |
| `max_photos` | 5 | Số ảnh tối đa mỗi đánh giá (0 = không cho ảnh) |
| `ask_fit` | bật | Hỏi "size thế nào" |
| `blocked_words` | trống | Mỗi dòng một từ/cụm; gặp thì về `pending` |

## 6. Dữ liệu (plugin sở hữu)

- **`plg_product_reviews_purchases`:** `order_id`, `order_number`, `order_line_id` (unique), `customer_id` (nullable), `variant_id`, `product_id`, `product_name`, `variant_label`, `delivered_at`, `invite_token` (theo đơn), `invited_at`. Đánh giá tìm qua `reviews.purchase_id`.
- **`plg_product_reviews_reviews`:**
  - Liên kết: `purchase_id` (unique), `product_id`, `variant_id`, `customer_id`.
  - Nội dung: `display_name`, `anonymous`, `rating` (1–5), `title`, `body`, `fit` (`small` | `true` | `large` | null), `locale`.
  - Trạng thái: `status` (`pending` | `published` | `rejected` | `hidden`), `reject_reason`.
  - Trả lời: `reply`, `replied_at`, `replied_by`.
  - Mốc thời gian: `published_at`, `edited_at`, `created_at`.
  - Chỉ mục: (`product_id`, `status`, `published_at`), (`status`, `created_at`).
- **`plg_product_reviews_photos`:** `review_id`, `media_id`, `position`. Ghi nhận dùng ảnh qua `MediaDirectory::syncUsages('vani.product-reviews.review', id, 'photos', …)`.
- **`plg_product_reviews_summaries`:** `product_id` (PK), `count`, `rating_sum`, `distribution` (JSON), `fit_small`, `fit_true`, `fit_large`, `photos_count`, `updated_at`. Tính lại khi đánh giá đổi trạng thái; enricher chỉ đọc bảng này.
- **`plg_product_reviews_events`:** lịch sử thao tác của nhân viên (chỉ insert).
- **Tham chiếu Core:** `orders.id`, `variants.id`, `products.id`, `customers.id`, `media.id` (khai báo trong `data.references`). Dữ liệu Core đọc qua contract.
- **Ẩn danh khách** (`CustomerAnonymized`, §8 D4): tên hiển thị → "Khách hàng", bỏ liên kết khách. Sao, nội dung và tóm tắt giữ nguyên; ảnh bị `discard`.
- **Bản sao dữ liệu cá nhân** (`PersonalDataProvider`): mọi đánh giá của khách, kể cả chưa đăng; không có lý do từ chối nội bộ.

## 7. Sửa Core (Owner duyệt 2026-12-09, xong 2026-12-25)

| # | Thay đổi | Ghi chú |
|---|---|---|
| R1 | Hook filter `vani.storefront.structured_data.product` (args: mảng schema.org `Product` trước khi mã hoá, `product` = `ProductViews::detail`), gọi trong `StructuredData::product()` | Áp dụng cho Blade và `seo.json_ld` của Storefront API. Hook lỗi thì giữ dữ liệu của Core (`on_error: skip`). Plugin không được sửa khoá do Core dựng (`name`, `offers`…), chỉ thêm khoá mới; Core kiểm tra sau filter. |
| R2 | Contract `Catalog\Contracts\MediaUploads` (`#[PluginApi]`): `store(UploadedFile $file, string $source): MediaData`, `discard(int $mediaId): void` | `$source` = plugin id. Lưu vào thư mục hệ thống `_uploads/<plugin>`, ẩn khỏi thư viện ảnh mặc định của Admin. Kiểm loại (JPEG/PNG/WebP) và dung lượng theo cấu hình; chống trùng như thư viện. `discard` chỉ xoá khi không còn nơi dùng. URL qua `MediaUrls` (đã bỏ EXIF/GPS, thu nhỏ, WebP nếu bật). Có contract test. |

Chỉ thêm, không đổi hợp đồng cũ; ghi ở [CHANGELOG-extension](../../04-extension/CHANGELOG-extension.md).

## 8. Quyết định của Owner (2026-12-09 — duyệt cả D1–D5 theo đề xuất)

| # | Câu hỏi | Đã chốt |
|---|---|---|
| D1 | Duyệt đánh giá trước khi hiện hay hiện ngay | Duyệt trước (`manual`) lúc mới chạy; chuyển `auto` khi đủ người kiểm |
| D2 | Tin mời đánh giá: gửi tự động sau khi giao? loại tin? | Bật, sau 3 ngày, loại `transactional` (chăm sóc sau bán, gắn với đơn khách đã mua, một tin mỗi đơn) |
| D3 | Hỏi "size thế nào" (chật/vừa/rộng) và hiện tỷ lệ trên trang sản phẩm | Có (hữu ích cho hàng thời trang) |
| D4 | Tên hiển thị và khi khách xoá tài khoản | Tên viết tắt "Lan N." hoặc ẩn danh theo lựa chọn; khi ẩn danh khách: giữ sao + nội dung với tên "Khách hàng", xoá ảnh |
| D5 | Đánh giá thấp có cần ẩn/ưu tiên khác không | Không: hiện như mọi đánh giá đã duyệt (tránh thiên lệch); dashboard đánh dấu đánh giá ≤ 2 sao để CSKH liên hệ |

## 9. Kiểm thử

- **Core R1:** filter thêm `aggregateRating` hiện trong Blade và `seo.json_ld`; filter cố sửa `offers` bị bỏ qua; hook lỗi giữ JSON-LD của Core.
- **Core R2:** `MediaUploadsContract`: lưu ảnh hợp lệ, từ chối loại/dung lượng sai, chống trùng, `discard` khi không còn dùng; URL không chứa EXIF.
- **Sổ đã nhận hàng:** `OrderDelivered` ghi sổ; backfill chạy lại không trùng; quá hạn đánh giá; `CustomerMerged`.
- **Viết đánh giá:**
  - qua token (vãng lai) và qua tài khoản;
  - dòng chưa giao / đã đánh giá / token sai bị từ chối;
  - ảnh vượt số lượng/dung lượng bị từ chối;
  - từ bị chặn → `pending`;
  - sửa trong hạn, quá hạn bị từ chối.
- **Duyệt:**
  - `manual` → duyệt → tóm tắt, enricher `product`/`product_card` và JSON-LD cập nhật; tag `product:{id}` bị xoá;
  - từ chối và ẩn → không còn trong API;
  - trả lời hiện trên API.
- **Mời:** đúng hạn, một lần mỗi đơn, không mời khi đã đánh giá hết, `invite_after_days = 0` tắt.
- **Ẩn danh khách:** tên thành "Khách hàng", ảnh bị `discard`.
- **Quyền:** `reviews.view`/`reviews.moderate`.
- **Storefront:** snapshot Storefront API của plugin; trang viết đánh giá và trang tài khoản ở theme `vani-base`.
