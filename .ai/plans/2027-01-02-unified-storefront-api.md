# Một Storefront API thống nhất cho headless

- Ngày: 2027-01-02 · Yêu cầu: "thiết kế lại nguồn api ở vanishop, cung cấp api thống nhất cho headless; nextjs không biết có plugin nào, chỉ biết api trả dữ liệu; phát triển vanishop độc lập, hạn chế mỗi đợt phải kiểm chứng từ hai thư mục"
- Trạng thái: Owner duyệt hướng 2027-01-02 ([ADR-065](../../docs/19-adr/ADR-065-unified-storefront-api.md)). Cả năm đợt đã code 2027-01-02

## Phân tích

### Hiện trạng

| Đo được (2027-01-02) | Giá trị |
|---|---|
| Route Storefront API của Core / của plugin (`/x/vani-…`) | 78 / 32 |
| File OpenAPI client phải gom | 1 của Core + 19 của plugin, ở hai repo |
| File của Next nhắc tới plugin (id, `/x/…`, kiểu sinh theo plugin) | 53 |
| Gap Next đã tìm ra | 61, đều đã đóng |

Client biết plugin qua sáu chỗ: đường dẫn `/x/<plugin>`, khoá `extensions["vani.…"]`, `store.plugins["vani.…"]`, `account_pages[].plugin`, `extra[<plugin>]` ở checkout, và tag cache `vani.…` trong webhook.

61 gap theo nguyên nhân (tự phân loại từ `vanishop-nextjs/docs/api-gaps.md`):

| Nguyên nhân | Số gap | Ví dụ | Bắt được trong vanishop không |
|---|---|---|---|
| Mô tả thiếu hoặc lệch với response | 24 | G17, G26, G44, G57, G61 | Được. Phần lớn đã có test; còn thiếu `api.md` viết tay và snapshot cho plugin |
| Blade có dữ liệu, API không có | 23 | G20, G52, G54, G59, G60 | Được, nếu kiểm cả slot của plugin. AF2/AF3 hiện chỉ xét trang của Core |
| Vận hành headless (URL, webhook, hạn mức) | 10 | G1, G4, G35 | Đã xong một lần, ít lặp lại |
| Hành vi sai | 4 | G28, G30, G49, G50 | Một phần, bằng test luồng chỉ dùng API |

Hai gap mới nhất cho thấy rõ lỗ hổng: slot giỏ của `vani.recommendation` tự đổi `variant_id` sang `product_id` trong process (G59), và đọc một cài đặt chưa công bố (G60). Không test nào ở vanishop báo.

Chiều ngược lại cũng hở: dữ liệu của `size-chart`, `preorder`, `scarcity-signals`, `einvoice` và `highlights`, `promo_box` của `store-contents` đã có trên API nhưng Next không hiện. Mỗi plugin một khuôn riêng nên thêm plugin là phải viết thêm giao diện, kể cả khi chỉ thêm một nhãn.

### Học gì từ Shopware (`shopware-fashion`)

- **Lấy ý tưởng:** mỗi plugin mang một mảnh mô tả API, hệ thống ghép thành **một** tài liệu; client sinh kiểu từ tài liệu đó và không biết mảnh đến từ đâu.
- **Không lấy:** sinh API từ bảng dữ liệu, và cho client tự viết truy vấn. Trái với API theo use-case của ADR-044.
- Kiểm trùng tên giữa các mảnh là phần ta tự thêm.

### Thiết kế đề xuất

**1. Client thấy "tính năng", không thấy plugin.** Mỗi plugin có mặt trên storefront khai đúng một tên tính năng trung tính. Core giữ bảng `tính năng → plugin` lúc chạy và không ghi sẵn tên nào, nên luật "Core không biết plugin" vẫn đúng.

| Hôm nay | Sau khi đổi |
|---|---|
| `GET /x/vani-product-reviews/products/{product}/reviews` | `GET /reviews/products/{product}` |
| `GET /x/vani-wishlist/items` | `GET /wishlist/items` |
| `product.extensions["vani.product-reviews"]` | `product.extensions.reviews` |
| `store.plugins["vani.recommendation"]` | `store.features.recommendations` |
| `account_pages[] {plugin, key}` | `account_pages[] {feature, key, url}` |
| `extra[vani.loyalty][points]` | `extra[loyalty][points]` |
| webhook `{tags: ["vani.cms"]}` | webhook `{resources: ["content", "home", "menus"]}` |

Luật đặt tên:

- Mỗi tính năng sở hữu một đoạn đầu đường dẫn. Các đoạn Core đang dùng (`products`, `carts`, `pages`…) bị giữ chỗ.
- Hai plugin đang bật trùng tên, hoặc trùng đoạn của Core: không cho bật, `vani:plugin:doctor` báo lỗi.
- Plugin chưa khai tên vẫn ở `/x/<plugin>` như cũ. Nhờ vậy chuyển được từng plugin một.
- Tên route PHP giữ nguyên; view và JS lấy URL theo tên route không phải sửa.
- Thay plugin A bằng plugin B cùng tính năng thì client không đổi, với điều kiện B giữ nguyên schema.

Tên đề xuất: `back_in_stock`, `bundles`, `content` (CMS), `coupons`, `lookbooks`, `loyalty`, `campaigns`, `reviews`, `recommendations`, `tracking`, `wishlist`, `store_content`, `business_info` (compliance), `promotions`, `size_chart`, `preorder`, `invoices`, `scarcity`, `bestsellers` (StorefrontExtras). Đường dẫn dùng dấu gạch ngang.

**2. Khuôn hiển thị chung cho thứ chỉ để hiện.** Client dựng một lần, plugin mới tự lên hình:

- `badges[] {code, label, tone}` ở thẻ và trang sản phẩm: bán chạy, sắp hết, nhãn chiến dịch.
- `notices[] {code, text, tone}` ở trang sản phẩm và giỏ: điểm dự kiến, ngày giao hàng đặt trước.
- Giữ các khuôn đã có: khối trang chủ, `extra_fields`, `account_pages`, `instruction_labels`.

Nói thẳng giới hạn: tính năng có tương tác riêng (viết đánh giá, chọn combo) vẫn cần Next viết giao diện. Cái được là Next không phải biết plugin nào cung cấp, và plugin chỉ thêm nhãn hay thông báo thì Next không phải sửa.

**3. Một tài liệu API, do vanishop ghép.** `php artisan vani:api:spec` ghép OpenAPI của Core và mảnh của plugin thành một file tự chứa (không còn `$ref` ra ngoài):

- Mỗi thao tác và trường gắn `x-vani-feature`; trường của tính năng là tuỳ chọn, vì cửa hàng có thể tắt.
- Trùng đường dẫn, trùng tên schema hoặc `$ref` hỏng thì lệnh báo lỗi.
- Repo Core kiểm bản Core + plugin hệ thống. Repo `vanishop-plugins` commit bản đầy đủ, vì repo này đã ghim Core bằng `CORE_REF` (ADR-063). Phụ thuộc vẫn một chiều.
- Next chỉ đọc đúng file này (đường dẫn hoặc URL). `api/` của Next còn một file.

**4. Kiểm chứng nằm ở vanishop.** Năm lớp, mỗi lớp nhắm một nhóm gap:

| Lớp | Chặn được |
|---|---|
| Snapshot bề mặt cho file đã ghép, gồm cả plugin. Xoá hoặc đổi kiểu một trường là **phá vỡ** và phải ghi changelog; thêm trường tuỳ chọn thì qua | Client vỡ âm thầm |
| Slot `vani.storefront.*` của plugin phải khai nguồn API cho dữ liệu nó hiện, hoặc lý do chỉ để trình bày. Mở rộng AF2/AF3 từ Core sang plugin | G20, G52, G54, G60 |
| Tham số id trong OpenAPI phải khai lấy từ đâu (`x-vani-source: Cart.lines[].product.id`); test kiểm trường đó có thật trong schema | G59 |
| Test luồng chỉ dùng HTTP: xem → giỏ → đặt → đổi trả, cho khách vãng lai và khách đăng nhập; chỉ được dùng giá trị lấy từ response trước | G21, G28, G30, G38 |
| Bảng endpoint trong `api.md` sinh từ OpenAPI | G6, G57, G61 |

**5. Vai trò mới của `vanishop-nextjs`.** Từ "nơi tìm lỗi hợp đồng" thành "một client bình thường":

- Đồng bộ: lấy một file, sinh kiểu, `typecheck`. Chỉ thêm trường thì không cần làm gì.
- Khoảng 77 ca hợp đồng hiện có chuyển dần về vanishop. Next giữ unit và E2E giao diện.
- Một test của Next cấm chuỗi `vani.` và `/x/` trong `app`, `components`, `lib`.
- Chỉ cần kiểm cả hai repo khi snapshot báo phá vỡ, hoặc khi làm giao diện cho tính năng mới.

### Đã cân nhắc và loại

- **Core định nghĩa sẵn schema từng tính năng** (`reviews`, `wishlist`…), plugin chỉ cài đặt: bền hơn khi có nhiều nhà cung cấp, nhưng mỗi tính năng mới lại phải sửa Core. Chỉ làm khi thật sự có hai plugin cùng một tính năng.
- **Lớp gom (BFF) đổi tên trong Next:** chỉ dời việc biết plugin sang một file khác, vi phạm "Next không vòng qua".
- **GraphQL:** thêm dependency và một hợp đồng thứ hai. Không giải quyết việc Blade có mà API không có.
- **Mở `v2`:** chưa có client ngoài nào đang chạy thật. Đổi thẳng trong `v1` ở giai đoạn `dev`, đúng ADR-044 §8 và ADR-055.

### Phạm vi đụng tới

- Module/plugin sở hữu: `modules/Extension` (khai tính năng, ghép tài liệu), `modules/Storefront` (enrichment, store, webhook), 19 plugin có mảnh OpenAPI, `vanishop-nextjs`.
- Code liên quan đã đọc: `modules/Extension/PluginServiceProvider.php`, `modules/Extension/Testing/StorefrontApiContract.php`, `modules/Storefront/Application/{Enrichment,StoreProfile}.php`, `modules/Storefront/Application/Headless/DeliverCacheInvalidation.php`, `tests/Architecture/StorefrontApi{First,Snapshot}Test.php`.
- Tái sử dụng: `StorefrontFeatureRegistry`, `StorefrontApiContract`, bộ dựng dòng của `StorefrontApiSnapshotTest`, `AccountPages`, `CheckoutFieldRegistry`.
- Hợp đồng bị đụng: Storefront API v1 (phá vỡ), `PluginServiceProvider`, `StorefrontEnricher`, webhook làm mới cache → [contract-changes](../workflows/contract-changes.md).
- Rủi ro:
  - Đường dẫn cũ trả 404 sau khi chuyển. Mỗi plugin và phần Next tương ứng phải lên cùng lúc.
  - Plugin lưu dữ liệu theo khoá `extra[<plugin>]` trong đơn: Core đổi tên tính năng về id plugin trước khi gọi hook, nên dữ liệu cũ giữ nguyên.
  - Webhook sai tên tài nguyên thì Next hiện dữ liệu cũ. Gặp tên lạ, Next xoá toàn bộ cache như hiện nay.

### Câu hỏi cần Owner quyết

1. **Đổi thẳng trong `v1`, không giữ đường dẫn cũ?** Đề xuất: có.
2. **Làm cả năm đợt hay dừng sau đợt 2?** Đề xuất: duyệt cả hướng, nghiệm thu từng đợt. Đợt 1–2 đã giảm phần lớn việc kiểm hai nơi mà chưa phá vỡ hợp đồng nào.
3. **Cho phép phiên đã đọc Shopware viết code?** Phiên này đã mở phần ghép tài liệu API của Shopware (MIT). Theo [clean-room §3.4, §7](../../docs/01-principles/clean-room-license.md) cần Owner ghi ngoại lệ; nếu không, phiên khác làm từ kế hoạch này.

## Các bước

| # | Việc | File | Test / điều kiện nghiệm thu | Trạng thái |
|---|---|---|---|---|
| 0 | ADR-065 (sửa đổi ADR-030 §4.B, ADR-044, ADR-054); ghi ngoại lệ clean-room nếu duyệt | `docs/19-adr/`, `docs/01-principles/` | Owner duyệt | ✅ |
| 1 | **Một tài liệu.** Lệnh `vani:api:spec`, snapshot cho bản đầy đủ ở repo plugin, Next đọc một file. Chưa đổi tên gì | `modules/Extension`, `custom/plugin/api/`, Next `scripts/api-*.mjs` | Ghép đủ 110 route; kiểu sinh ra ở Next tương đương bản cũ; E2E Next xanh | ✅ |
| 2 | **Kiểm ở vanishop.** Nguồn API cho slot plugin, `x-vani-source`, test luồng chỉ dùng API, `api.md` sinh tự động | `tests/Architecture`, `modules/Storefront/Tests`, `custom/plugin/tests`, `docs/06-api/api.md` | Hoàn tác thử bản sửa G59, G60, G61: cả ba phải làm test đỏ | ✅ |
| 3a | **Tên trung tính, cơ chế.** Khai tính năng, kiểm trùng, `store.features`, `extensions.<tính năng>`, `extra`, `account_pages.url`, webhook `resources` | `modules/Extension`, `modules/Storefront` | Plugin giả: trùng tên bị chặn; plugin chưa khai tên vẫn chạy ở `/x/` | ✅ |
| 3b | Chuyển plugin, làm thử `wishlist` và `reviews` trước, rồi phần còn lại; Next chuyển cùng từng lượt | 19 plugin, Next `lib/vanishop` | Sau lượt cuối: không còn route `/x/` của plugin trong repo, bỏ `store.plugins` | ✅ |
| 4 | **Khuôn hiển thị chung.** `badges[]`, `notices[]`; chuyển StorefrontExtras, ScarcitySignals, PricingCampaign, Loyalty, Preorder; Blade đọc cùng dữ liệu | `modules/Storefront`, `vani-base`, 5 plugin, Next | Plugin giả thêm nhãn: hiện ở Blade và Next mà không sửa Next | ✅ |
| 5 | **Gọn Next.** Chuyển ca hợp đồng về vanishop, test cấm chuỗi plugin, viết lại quy trình đồng bộ | Next `tests/`, `README.md`, `docs/` | 0 file nhắc tới plugin (hiện 53); đợt chỉ thêm trường không cần sửa Next | ✅ |

Thứ tự 1 → 2 → 3 là có chủ đích: có một tài liệu và lưới kiểm trước, rồi mới đổi tên. Dừng sau đợt nào hệ thống cũng chạy được. Đợt 4 không phụ thuộc đợt 5.

Ngoài phạm vi: giao diện Next cho bảng size, hoá đơn, `highlights`, `promo_box`. Nên làm sau đợt 4, vì hàng đặt trước và nhãn sắp hết sẽ đi theo khuôn chung.

## Kiểm thử

- Core: `php artisan test --compact --testsuite=Architecture`, `php artisan test --compact modules/Storefront modules/Extension`
- Plugin: `custom/plugin/pest --compact`, `custom/plugin/pest --compact tests/Architecture`
- Next: `npm run typecheck`, `npm test`, `npm run test:e2e`, `npm run build`

## Docs cần cập nhật

- `docs/19-adr/ADR-065`, `docs/06-api/api.md`, `docs/05-plugin/plugin-system.md` §10b, `docs/04-extension/{extension-point-catalog,CHANGELOG-extension}.md`, `docs/01-principles/architecture-rules.md` (R37), `.ai/rules/{plugins,http-api}.md`.

## Kết quả

Đợt 1 (2027-01-02):

- `custom/plugin/api/storefront-v1.json`: 102 đường dẫn, 111 thao tác; đủ 39 phần dữ liệu plugin (khối, `extensions`) ở đúng chỗ.
- `x-vani-feature` để lại đợt 3a, vì chưa có tên tính năng.
- Next: `api/` còn một file, `lib/vanishop/generated/` còn một file; bỏ `pluginApi`.
- E2E nội dung (`/tin-tuc`, `/lookbook`) cần cửa hàng bật headless: tắt thì link trong API trỏ về Blade.

Đợt 2 (2027-01-02):

- `StorefrontApiSourcesTest` (nguồn của định danh, slot, cài đặt, độ mới của tài liệu endpoint), `ApiOnlyJourneyTest` ở Core, `ApiOnlyPluginJourneyTest` ở repo plugin.
- Hoàn tác thử G59, G60, G61: mỗi lần đều có test đỏ chỉ đúng trường thiếu.
- Bảng endpoint của `api.md` thành `docs/06-api/storefront-endpoints.generated.md`; mô tả nghiệp vụ chuyển vào `description` trong OpenAPI.
- Gap mới tìm được và đã sửa (G62): link trang CMS đánh dấu "hiện ở đầu trang", "hiện ở chân trang" trước chỉ Blade có, nay ở `GET /store` → `extensions["vani.cms"]`.

Đợt 3 (2027-01-02):

- 19 plugin khai `storefront.feature`; tài liệu API không còn đường dẫn `/x/`. `x-vani-feature` có ở mọi thao tác của plugin.
- Trùng tên bị chặn từ lúc cài, không chỉ lúc bật, vì route của plugin đang tắt vẫn được đăng ký.
- Webhook gửi `resources` là đoạn đầu đường dẫn, nên Next tự gắn nhãn cache theo URL và bỏ bảng đối chiếu.
- Còn thấy plugin id, ngoài danh sách đã duyệt: `lines[].options` (chưa plugin nào dùng), `quote.fees[].source`, `sections[].code` của `GET /me/export`.

Đợt 4 (2027-01-02):

- Extension point `StorefrontDisplay` với `Badge`, `Notice`. Thông báo theo SKU mang `variant_ids`, nên "Chỉ còn N" và "Đặt trước" không cần JS riêng của plugin.
- Năm plugin bỏ 7 view và 2 file JS. Khung ưu đãi có đếm ngược của PricingCampaign vẫn là slot.
- Thông báo ở giỏ có cơ chế, chưa plugin nào dùng. Thanh tiến độ miễn phí giao giữ khuôn riêng.
- Lỗi cũ được sửa theo: sản phẩm chỉ có một SKU trước đây không hiện "Chỉ còn N" hay "Đặt trước" ở Blade.

Đợt 5 (2027-01-02):

- 13 file ca hợp đồng của Next được đối chiếu từng ca: phần lớn đã có test tương ứng ở `vanishop`. Phần còn thiếu thành `custom/plugin/tests/Feature/DemoStoreApiTest.php`: gọi mọi thao tác GET trên cửa hàng demo đủ plugin, kiểm schema ở chế độ đóng, kiểm dữ liệu giữa các API khớp nhau, chạy cả tiếng Anh và storefront ngoài.
- Thao tác GET mới mà demo chưa gọi tới làm test này đỏ. Ngoại lệ ghi lý do ngay trong test.
- Next còn `tests/smoke` (3 ca cho chỗ nối với mã Next) và `tests/unit/boundary.test.ts` (cấm chuỗi plugin). Mã Next còn một ngoại lệ: khoá trình duyệt `vani.wishlist` dùng chung với Blade.
- Test cấm chuỗi tìm ra hơn mười mô tả trong tài liệu API còn nói về plugin. Đã viết lại ở nguồn, `StorefrontApiSourcesTest` giữ từ nay.
- Thử thêm một trường bắt buộc vào 5 tài nguyên và một thao tác mới: Next qua `typecheck` và test mà không sửa gì. Bỏ một trường đang dùng: `typecheck` đỏ đúng chỗ.
- Còn nhắc tới plugin: `docs/PLAN.md` và `docs/api-gaps.md` của Next, vì là hồ sơ đã qua.
- Sau đợt 5: `lines[].options`, `quote.fees[]`, `sections[].code` của `GET /me/export` và lỗi tuỳ chọn cũng dùng tên tính năng. `DemoStoreApiTest` quét mọi response để không lộ plugin id. Id chỉ còn trong đường dẫn file tĩnh `/plugins/<id>/…`, và ở plugin chưa khai tên.
