# Ảnh desktop và mobile cho nội dung Storefront

- Ngày 2026-12-13. Yêu cầu nâng cấp diện rộng Core và các plugin cung cấp banner, slideshow và các thành phần nội dung có ảnh.
- Trạng thái **Đã triển khai trong workspace; chờ kiểm chứng staging**. Mốc rà soát `main@75efd651`.

## Kết quả mong muốn

Người vận hành chọn ảnh chính và có thể chọn một ảnh mobile khác bố cục cho từng banner, từng slide và từng ô nội dung được hỗ trợ. Cấu hình một ảnh vẫn hiển thị tốt ở cả hai kích thước. Preview Admin, Storefront Blade và Storefront API cùng phản ánh cấu hình đã lưu.

## Phân tích

| Bề mặt | Hiện trạng trong mã | Phạm vi đề xuất |
|---|---|---|
| Catalog và theme | `MediaUrls::resized()` trả `url/srcset/width/height` theo preset. `ResponsiveImage`, `ImageComposer` và `theme::partials.image` hỗ trợ `sizes` cho một ảnh. Nhánh `<picture>` hiện dành cho ảnh hover thẻ sản phẩm. | Mở rộng khả năng render hai ảnh nguồn trong partial chung. Giữ hợp đồng tham số và hành vi của caller một ảnh, kể cả nhánh hover. |
| Builder Core | `PageBlocks` đã validate trường media/video lồng trong repeater. `BuilderEngine` ghi nhận ảnh đang dùng qua `syncUsages()`. `BuilderPreview.vue` đã có iframe đổi chiều rộng desktop/mobile. | Dùng lại `FieldDefinition::media()`, `MediaField`, repeater và preview. Dùng `StorefrontBlockConfig` cho ràng buộc ảnh mobile cần ảnh chính. Kiểm tra lưu, reset, nhập/xuất và thay ảnh. |
| StoreContents | Banner cấu hình đã lưu `desktop_media_id` và `mobile_media_id`, ghi nhận usage từng vai trò, API trả trong `extensions["vani.store-contents"].banner`. Header `CatalogBannerView` là luồng riêng lấy ảnh bìa/logo từ Catalog. | Chuyển banner cấu hình sang cơ chế render chung trước, giữ hai cột, slot và dữ liệu API cũ. Xử lý header dùng ảnh Catalog ở đợt ảnh biên tập. |
| StorefrontExtras | Hero dùng `image`. Slideshow và Banner Grid dùng `media` trong từng dòng. Featured Collection có một ảnh. Video Hero đã tách nguồn video, hiện có một poster. | Bổ sung trường mobile tuỳ chọn cho Hero, từng slide, từng ô Banner Grid và Featured Collection. Xử lý poster Video Hero ở đợt sau bằng cùng cơ chế cho ảnh hiển thị trước phát và chế độ giảm chuyển động. |
| Các điểm chạm còn lại | PricingCampaign có `banner_media_id`. CMS và Lookbook có `cover_media_id`. Catalog có ảnh bìa danh mục/bộ sưu tập. Menu Core có media theo vị trí và cấp. | Áp dụng cho banner chiến dịch, ảnh bìa biên tập và banner điều hướng cần bố cục riêng. Ảnh thẻ, thumbnail, logo, gallery sản phẩm/SKU và ảnh chia sẻ giữ chiến lược một nguồn với preset phù hợp. |

Đối chiếu thêm phần ảnh responsive và Builder trong [Storefront](../../docs/14-storefront/storefront.md), [Storefront Extras](../../docs/05-plugin/specs/storefront-extras.md) và [StoreContents](../../custom/plugin/StoreContents/README.md).

## Đề xuất Core theo §10a

| Chỗ thiếu | Đề xuất | Tác động nếu triển khai riêng ở plugin |
|---|---|---|
| Media Core tạo biến thể từ một nguồn, theme chưa có giao diện dùng thống nhất cho một cặp ảnh nội dung. StoreContents đã tự viết phần chọn nguồn. | Catalog công bố `ContentImages` qua `#[PluginApi]`. Contract nhận danh sách cặp ID và nhóm preset theo vị trí, dùng `MediaUrls::resized()` theo lô và trả ảnh cho API và view. Storefront và plugin dùng lại form Builder, slot và partial của theme. Đặt contract ở Catalog để Catalog và Storefront cùng dùng theo thứ tự phụ thuộc hiện hành. | Mỗi plugin phải tự quyết cách fallback, breakpoint và mô tả ảnh, dẫn đến khác nhau giữa khối Builder, banner tại slot và API. |

### Quy tắc dữ liệu và render

- Giữ nguyên khoá ảnh hiện có làm ảnh chính. Khi cần dữ liệu mới, thêm khoá tuỳ chọn theo ngữ cảnh, ví dụ `image_mobile` ở Hero hoặc `media_mobile` trên từng dòng slideshow. Với bản ghi quan hệ, ưu tiên cột nullable như `banner_mobile_media_id` do plugin sở hữu. Mặc định dữ liệu cũ đọc như trước, bỏ bước backfill và tránh nhân đôi media. Dùng lại hai ID sẵn có của StoreContents.
- Nếu khai báo ảnh mobile, form yêu cầu ảnh chính và kiểm tra cả hai ID là ảnh còn tồn tại qua `MediaDirectory`. Ảnh chính có thể bỏ trống ở vị trí vốn hỗ trợ nội dung chỉ có chữ. Khi ảnh mobile không có hoặc không phân giải được lúc đọc, dùng ảnh chính cùng `srcset` phù hợp viewport. Nếu ảnh chính không phân giải được, áp dụng fallback của vị trí hiện tại. Cùng ID cho hai thiết bị có thể dùng nhánh một ảnh.
- Gợi ý trường API mới là `responsive_image` chứa `desktop` và `mobile` tuỳ chọn, mỗi nguồn gồm `url`, `srcset`, `width` và `height`. Chỉ bổ sung trường, giữ khoá và kiểu cũ như `image`, `srcset`, `banner_url`, `cover_url`, `desktop`, `mobile`. Dữ liệu API lấy từ presenter đã dùng cho Blade, không xuất ID nội bộ mới. Giữ các khoá cũ của payload Hero cả khi tên không theo cấu trúc mới.
- Dùng một `<picture>` cho mỗi ảnh biên tập và để trình duyệt chọn theo breakpoint `md` hiện hành của `vani-base` ở 768 px. Mỗi nguồn có `srcset/sizes` đúng cỡ của vị trí và cùng tỉ lệ trong nhóm preset. Dành chỗ theo tỉ lệ desktop/mobile hoặc kích thước nguồn để tránh dịch bố cục. Kiểm tra request mạng trên lần tải mới của từng viewport để phát hiện tải cả hai ảnh. [MDN về art direction](https://developer.mozilla.org/en-US/docs/Web/HTML/Guides/Responsive_images#art_direction)
- Dùng Alt hiện có hoặc một mô tả chung theo ngôn ngữ của nội dung. Ảnh trang trí dùng Alt rỗng khi tiêu đề kế bên đã đủ thông tin. Giữ điều hướng bàn phím, trạng thái giảm chuyển động và liên kết của carousel. Ưu tiên tải ảnh đầu có khả năng là LCP, tải lười các slide sau và ảnh dưới màn hình đầu.
- HTML cache và JSON trả cùng dữ liệu ở mọi viewport. Dùng tag cache Builder, Catalog, menu hoặc tag của plugin đang sở hữu nội dung. Kiểm tra chỉnh ảnh hoặc thay crop, preset hay định dạng có khiến HTML/API cache còn URL cũ. Tận dụng cơ chế invalidation theo tag trước khi xem xét mở rộng.

## Các bước

| Đợt | Việc và file chính | Điều kiện hoàn thành | Trạng thái |
|---|---|---|---|
| **0. Kiểm kê và baseline** | Ghi ma trận trường, schema, preset, slot, quyền sửa và tag cache cho từng vị trí. Dùng trang chủ có slideshow và các trang danh mục/bộ sưu tập của StoreContents làm fixture. Chụp baseline request ảnh, LCP và CLS trên cùng fixture và điều kiện đo. | Chốt từng vị trí một ảnh/hai ảnh và quy tắc ưu tiên ảnh cấu hình so với ảnh Catalog tại từng slot. Kết quả đo lặp lại được. | Đã kiểm kê; chờ đo baseline trên staging |
| **1. Core** | Catalog `MediaUrls` và preset hiện hành, Storefront presenter, `PageBlocks`, `ImageComposer`, `theme::partials.image` và Builder preview. Tận dụng hai trường media hiện có trước khi xem xét loại field mới. | Renderer dùng được cho một hoặc hai nguồn. Hai ID được validate và ghi nhận usage ở top-level lẫn repeater. Admin hiển thị đúng ở desktop/mobile. Core và hợp đồng cũ vẫn chạy được khi plugin chưa nâng cấp. | Đã triển khai |
| **2. Banner và slideshow** | StoreContents `ExtraContent`, form và `banner.blade.php`; StorefrontExtras `HeroBlock`, `SlideshowBlock`, `BannerGridBlock`, `FeaturedCollectionBlock`, template, preset và schema tương ứng. Bổ sung ảnh mobile cho từng ô/slide, kể cả khi thêm, xoá, nhân bản hay đổi thứ tự dòng. | Banner StoreContents đã lưu hai ảnh vẫn cho cùng kết quả. Cấu hình Builder chỉ có ảnh chính vẫn render và mở/lưu lại được. `GET /api/storefront/v1/pages/home` và payload extension của PLP hợp lệ. | Đã triển khai |
| **3. Ảnh biên tập, chiến dịch và điều hướng** | PricingCampaign banner, CMS/Lookbook cover ở trang chi tiết, poster Video Hero. Core mở rộng ảnh bìa danh mục/bộ sưu tập và ảnh ở vị trí menu có cùng nội dung nhưng cần crop riêng. Header StoreContents đọc cặp ảnh bìa từ payload Catalog đã công bố. Thực hiện theo plugin và chỉ thêm cột khi luồng cần lưu ID riêng. | Cả Admin và Storefront hoạt động trên dữ liệu cũ và mới. Ảnh menu tuân theo vị trí/cấp hiện tại, ảnh chia sẻ và thumbnail vẫn lấy nguồn chính. Plugin tắt/bật lại giữ media đã gán. | Đã triển khai |
| **4. Phát hành** | Cập nhật tài liệu gốc, OpenAPI/schema, snapshot và CHANGELOG theo đợt. Triển khai Core trước, rồi plugin/theme. Thử với CDN bật và tắt trên staging. | Kiểm thử dữ liệu trước nâng cấp, quyền, hai viewport, cache và hiệu năng đều qua. Có quy trình rollback giữ công việc biên tập. | Đã cập nhật hợp đồng; chờ staging |

## Kiểm thử và phát hành

- Feature test cho cấu hình cũ, một/hai nguồn, chọn nhầm video hoặc ID hỏng, ảnh mobile không có ảnh chính, mở lại form, quyền sửa, plugin tắt/bật, usage khi thêm/thay/xoá/reset và chặn xoá ảnh còn tham chiếu. Kiểm tra tính nhất quán giữa lưu setting và `syncUsages()` khi một bước thất bại.
- Kiểm schema `StorefrontBlockContract`, response thật của `pages/home`, các endpoint PLP/CMS/Lookbook và cache invalidation sau cập nhật. Kiểm tra migration mới trên SQLite và MySQL 8.4 nếu có, gồm áp dụng, rollback và áp dụng lại.
- Browser test dựa trên `BuilderWorkspaceTest` và `StorefrontMobileBudgetTest`. Đo tại 390 px, 767/768 px và 1440 px, thêm mobile DPR 2. Kiểm tra giữ nháp khi đổi viewport preview, `currentSrc`, request ảnh trên lần tải mới, slide đầu và slide sau, ảnh hai tỉ lệ khác nhau, nội dung/bàn phím và CLS. So sánh với baseline và ngân sách Storefront hiện hành trên cùng fixture.
- Chạy test của Catalog, Storefront và các plugin được sửa, `php artisan test --compact --testsuite=Architecture`, `vendor/bin/pint --dirty --format agent` và `npm run build`. Chạy browser suite liên quan và kiểm tra schema MySQL nếu đợt có migration.
- Trước khi phát hành, xuất cấu hình Builder và sao lưu các bản ghi đã bổ sung ảnh mobile. Migration SQL theo hướng thêm cột nullable. Khi rollback mã, giữ dữ liệu đã lưu và chặn chỉnh sửa phần ảnh trên Admin cũ cho đến khi nâng lại, vì khâu lọc trường theo schema cũ có thể bỏ khoá mới khi lưu. Thử rollback ở staging trước khi cho biên tập nội dung thật.

## Hợp đồng và tài liệu

- Thực hiện [quy trình đổi hợp đồng](../workflows/contract-changes.md). Ghi vào `Chưa phát hành`, kiểm diff các snapshot liên quan và cập nhật schema/OpenAPI của Core hoặc plugin sở hữu. Trong `contract_stage=dev` áp dụng ADR-055, ở `stable` làm thủ tục version tương ứng.
- Cập nhật tài liệu gốc tại [Storefront §4d](../../docs/14-storefront/storefront.md#4d-ảnh-responsive), [Catalog và kích thước ảnh](../../docs/03-domains/catalog-pricing.md#41-kích-thước-ảnh-trong-admin), đặc tả từng plugin và [danh mục điểm mở rộng](../../docs/04-extension/extension-point-catalog.md) nếu công bố API mới. Bổ sung bản dịch vi/en cho các trường Admin và thông báo mới.
- Triển khai dùng breakpoint `md` 768 px và ảnh mobile tuỳ chọn. Mỗi vị trí dùng nhóm preset phù hợp khung hiển thị.

## Kết quả

Đã triển khai Core, plugin, theme và bổ sung kiểm thử trên trình duyệt cho bốn chiều rộng. Cần đo LCP/CLS, xác nhận cache CDN và thử rollback mã trên staging trước khi phát hành.
