# Storefront

> Đối chiếu mã nguồn ngày 22/11/2026. Native storefront, tầng ghép và Storefront API đã có các luồng mở bán bên dưới. Trạng thái nghiệm thu theo môi trường nằm trong [kế hoạch production](ke-hoach-production.md).
>
> | Phần | Trạng thái |
> |---|---|
> | Theme `vani-base` (`custom/theme/vani-base`), theme đang hoạt động `core.theme` + theme con (`parent`), token `theme.tokens` → CSS variables | Implemented |
> | Trang SSR: `/`, `/danh-muc`, `/danh-muc/{slug}`, `/bo-suu-tap`, `/bo-suu-tap/{slug}`, `/thuong-hieu`, `/thuong-hieu/{slug}`, `/tim-kiem`, `/san-pham/{slug}` (JSON-LD `Product`; breadcrumb + JSON-LD `BreadcrumbList` ở PDP, danh mục, thương hiệu — 0.3.66), `/gio-hang`, `/thanh-toan`, `/don-hang/{id}` | Implemented |
> | Slot storefront (`modules/Storefront/hooks.php`) + `<x-vani::hook-slot>` | Implemented; `vani.storefront.account.menu` bổ sung mục menu ngoài các trang tài khoản do plugin đăng ký qua `accountPage()` |
> | Đảo tương tác | JavaScript thuần điều phối listing, phiên và giỏ. PhotoSwipe tải theo nhu cầu. Menu tài khoản tải Vue riêng khi có điểm mount. |
> | Tài khoản `/tai-khoan` (đăng nhập email + mật khẩu — OTP theo SĐT là plugin `vani.phone-otp-login`, tổng quan, đơn hàng + huỷ, địa chỉ; giỏ vãng lai gộp khi đăng nhập), tra cứu đơn `/tra-cuu-don`, `robots.txt`, `sitemap.xml` | Implemented (2026-10-02) |
> | Đổi/trả trên native (2026-10-08): partial `order-returns` trên `/tai-khoan/don-hang/{id}` và `/don-hang/{id}` (token đơn trong phiên) — danh sách yêu cầu + huỷ khi chờ duyệt, form chọn số lượng, trả hoàn tiền hoặc đổi size/màu cùng mẫu (size hết hàng bị khoá), lý do, ghi chú; `POST /don-hang/{id}/doi-tra`, `POST /don-hang/{id}/doi-tra/{return}/huy`. Đổi mẫu khác: qua CSKH | Implemented |
> | Cache CDN trang công khai — **tuỳ chọn nâng cao**, mặc định tắt (0.3.34, 0.3.68, §5): không CDN thì trang có phiên, render sẵn theo khách; bật thì không phiên, `Cache-Control: public, s-maxage`, phần riêng của khách qua `/_vani/phien` — hiển thị như nhau | Implemented |
> | Chọn dòng giỏ (ô chọn + "Chọn tất cả", `POST /gio-hang/chon`), nút "Mua ngay" ở PDP (`buy_now` → `/thanh-toan`), giỏ mini ở header (0.3.64) | Implemented |
> | Purge CDN theo event | Designed |
> | Địa chỉ checkout | Có `vani.provinces-vn`: chọn tỉnh/phường (JS tải phường theo tỉnh). Nếu chưa cấu hình danh mục địa giới, form cho nhập địa chỉ tự do. |

Quyết định: [ADR-009](../19-adr/ADR-009-storefront-architecture.md), [ADR-021](../19-adr/ADR-021-storefront-composition-module.md), [ADR-025](../19-adr/ADR-025-native-storefront-ssr-slots.md), [ADR-028](../19-adr/ADR-028-single-store-brand-as-catalog.md) (một website, một giao diện).

## 1. Nguyên tắc

> ADR-044 mô tả hợp đồng hiện hành. Trang Blade gọi use-case trong cùng process. JSON chứa partial giỏ phục vụ giao diện web, còn Storefront API trả DTO cho client. Endpoint phiên giữ vai trò riêng trong chế độ CDN. [ADR-044](../19-adr/ADR-044-storefront-api-first.md)

- Storefront **độc lập với business domain**. Business logic **không** nằm trong Blade, Vue/React component, theme hay CSS (rule R10).
- Storefront chỉ dùng **Storefront Application layer**: các query/command giống hệt những gì Storefront API công bố.

```text
Commerce Core (modules/*)
      ↓
Storefront Application (Queries/Commands + DTO) ──► /api/storefront/v1 (HTTP, JSON)  ──► Headless / Mobile / Zalo Mini App
      ↓ (gọi in-process, cùng DTO)
Native Storefront (Blade SSR + JavaScript thuần, theme `custom/theme/vani-base`)
```

| Client | Cách dùng |
|---|---|
| **Tầng ghép** | Module `modules/Storefront` (**Implemented** cho API, [ADR-021](../19-adr/ADR-021-storefront-composition-module.md)): `ProductViews` gọi `CatalogReader` + `PriceResolver` + `AvailabilityReader` (chỉ công bố còn/hết/sắp hết, ngưỡng `inventory.low_stock_threshold`, đặt ở Admin, mặc định 3); `CartPresenter` định dạng giỏ từ contract `Carts` |
| **Native storefront** | Controller storefront gọi **cùng Query/Command** mà API dùng, trong cùng process (không tự gọi HTTP tới chính mình, rule R19). Blade chỉ render DTO |
| **Headless** (Next.js, mobile, Zalo Mini App) | Gọi `/api/storefront/v1` ([api](../06-api/api.md)). Repo `vanishop-nextjs` là client kiểm chứng hợp đồng ([ADR-054](../19-adr/ADR-054-headless-contract-client.md)), không thay Blade |

Nhờ vậy native và headless có cùng hành vi: giá, ATS, khuyến mãi, validation đều tính ở một nơi.

## 2. Một giao diện, tuỳ biến không fork

Cửa hàng có **một theme đang hoạt động** (cấu hình `theme`, mặc định `vani-base`). Brand **không** có theme riêng; brand hiện diện qua trang brand, logo, bộ lọc ([ADR-028](../19-adr/ADR-028-single-store-brand-as-catalog.md)).

| Lớp tuỳ biến | Lưu ở | Ai chỉnh |
|---|---|---|
| **Theme tokens** (màu, font, radius, spacing, shadow) | Setting cửa hàng `theme.tokens` (JSON) → CSS variables → Tailwind 4 `@theme` | Quản trị |
| **Thông tin cửa hàng** (logo, hotline, chính sách, footer pháp lý của pháp nhân vận hành) | Settings cửa hàng | Quản trị |
| **Brand** (logo, mô tả, banner trang brand, thứ tự hiển thị) | Catalog `brands` | Merchandiser |
| **Collection config** (bộ sưu tập, sắp xếp, ghim) | Catalog | Merchandiser |
| **Content** (trang, bài viết, banner danh mục, nội dung thêm) | Plugin `vani.cms` | Merchandiser |
| **Menu** (vị trí theo theme, có thể thêm link "Thương hiệu") | Setting `core.storefront.menu.<vị trí>` | Quản trị |
| **Layout / Blocks** (page builder trang chủ, gồm block "lưới thương hiệu") | Setting `core.storefront.home_blocks` | Merchandiser |
| **Components** (override view có chọn lọc) | Theme con `custom/theme/<store-theme>/` (`parent: vani-base`) | Dev |

View fallback: theme đang hoạt động → `custom/theme/vani-base` → view mặc định của module. Theme con chỉ override **ít file**.

> **Dùng nội bộ, không ưu tiên theme con** (Owner 2026-12-16). VaniShop phục vụ một cửa hàng; giao diện sửa thẳng trong `vani-base`. Cơ chế theme con (`parent`, fallback view, schema `settings`) giữ nguyên nhưng không phải mục tiêu: không viết hướng dẫn chuyển đổi, không giữ view/partial cũ hay alias cho theme con, CHANGELOG không cần mục "Theme con cần cập nhật". Lớp `vani-*` vẫn là API giao diện cho **plugin**.

```
custom/theme/vani-base/
├── theme.json            # tên, parent, blocks hỗ trợ, token mặc định, menus, settings (đầu/chân trang)
├── views/                # layouts, components, pages (pdp, plp, cart, checkout, account)
├── css/app.css           # @theme dùng CSS variables từ token
├── js/checkout.js        # Entry riêng, chỉ trang thanh toán nạp
└── js/app.js             # JS tăng cường (gallery, trình chiếu, PhotoSwipe, giỏ mini, gợi ý tìm kiếm…)
```

## 3. Render và điểm chèn UI (ADR-025)

| Quy tắc | Chi tiết |
|---|---|
| SSR là nguồn nội dung | PDP, PLP, danh mục, trang render đủ ở server (SEO, tốc độ hiển thị) |
| JS = đảo tương tác | Các module JavaScript tăng cường gallery, chọn màu/size, mini-cart và checkout trên HTML đã render. |
| JSON bridge | Presenter dựng dữ liệu trong thuộc tính `data-*` và các khối JSON. Khi bật CDN, theme lấy trạng thái phiên qua `/_vani/phien` rồi tải giá riêng qua Storefront API. |
| Không ẩn nội dung SSR chờ JS | Chống nhảy layout bằng kích thước cố định/skeleton CSS, không `display:none` rồi chờ JS bật lại |
| Slot UI | `<x-vani::hook-slot name="vani.storefront.pdp.after_price" :args="[$product]" />` render các phần tử plugin trả về (`Storefront\Contracts\Data\SlotView` hoặc `Htmlable`; chuỗi thô bị bỏ) theo priority; chỉ nối thêm; listener hoặc view plugin lỗi thì chỉ phần tử đó mất, phần còn lại của trang vẫn đủ (`Storefront\View\IsolatedRender`). `$errors` luôn có, kể cả ở trang lỗi. Danh mục: [extension-point-catalog §4.1](../04-extension/extension-point-catalog.md) |
| Thay khối | Override view trong theme con của cửa hàng (fallback `vani-base` → module). Không có cơ chế viết lại HTML lúc render |
| Không logic trong view | Blade chỉ render DTO; không query, không tính giá/tồn/khuyến mãi (R10) |

Luồng một trang PDP:

```text
GET /san-pham/{slug}
  → web → controller Storefront
  → ProductViews (CatalogReader + PriceResolver + AvailabilityReader) → DTO (gồm brand: tên, slug, logo)
  → Blade (theme đang hoạt động → vani-base) + slot UI (Hook::slot) + dữ liệu JSON cho JavaScript
  → HTML (cache CDN; giỏ/giá thành viên tải sau qua /api/storefront/v1)

GET /thuong-hieu/{slug}
  → ProductViews::search(brand = slug, lọc tiếp danh mục/màu/size/giá) → trang brand (logo, mô tả, lưới sản phẩm)
```

## 4. Block (page builder)

Admin → Giao diện → **Trang chủ** (`admin/storefront/builder/home`) là Builder duy nhất: kéo thả block của trang chủ. `StorefrontBlock` khai báo `type()`, `label()`, `fields(): list<FieldDefinition>`, `resolve(array $config, string $locale)` và `view()`. Core đăng ký `product_grid`, `brand_grid`; `hero` (banner) và `rich_text` (văn bản định dạng) thuộc plugin hệ thống `vani.storefront-extras` từ 0.5.184 (giữ mã loại cũ). Khối cần kiểm tra hay chuẩn hoá cấu hình ngoài `fields()` cài thêm `StorefrontBlockConfig` (`validateConfig()`, `normalizeConfig()`). Plugin đóng góp thêm qua `StorefrontBlock::TAG` (`vani.storefront.blocks`). Dữ liệu `resolve()` cũng là `data` của khối trong `GET /pages/home`, nên mỗi loại khối có JSON Schema (0.5.172, G15): Core ở `docs/api/schemas/storefront/blocks/<type>.v1.json`, plugin ở `components.schemas["block.<type>"]` trong `openapi.json` của plugin ([plugin-system §10b](../05-plugin/plugin-system.md#10b-storefront-api-first-cho-plugin-adr-044)); `StorefrontBlockContract` kiểm khớp.

- `BuilderEngine` (0.5.87) chỉ còn `blocks()`, `save()`, `reset()` của trang chủ, lưu ở `core.storefront.builder.home`; ảnh đang dùng ghi dưới `storefront.builder`, role `home`. Chưa cấu hình thì theme dùng trang chủ mặc định. Xem trước nháp, nhập/xuất JSON giữ nguyên.
- Bố cục bán lẻ demo trên local (cửa hàng đã có catalog demo): `php artisan db:seed --class='Database\Seeders\Demo\LayoutSeeder'`. Seeder bổ sung nội dung mẫu còn thiếu của plugin (lookbook, ưu đãi đang chạy, đánh giá), thêm menu cho vị trí chưa có và **thay trang chủ đang lưu**. Chỉ dựng lại các block: `HomeBlocksSeeder`. Muốn giữ trang chủ cũ thì xuất JSON trong Builder trước khi chạy.
- Validation/renderer dùng chung `PageBlocks`. Loại block hệ thống đứng trước loại block của plugin (`SystemFirst`), trình biên tập gắn nhãn "Plugin".
- **Thẻ sản phẩm dựng một lần cho cả trang** (0.5.125, §6b L66): khối có thẻ sản phẩm cài thêm `PrefetchesProductCards::productIds($config, $locale)`. `PageBlocks` gom id của mọi khối, `ProductViews` dựng thẻ (giá, tồn, tuỳ chọn, ảnh, enricher `product_card`) một lượt, rồi mới gọi `resolve()` — `ProductCards::forIds()`/`forFilters()` trong `resolve()` lấy thẻ đã dựng, chỉ dựng thêm id chưa khai báo. Id theo bộ lọc lấy bằng `ProductCards::productIds()`, khối khác cùng bộ lọc dùng lại. Lô chỉ sống trong lúc dựng khối (`ProductCardBatch`, scoped). Contract test `StorefrontBlockContract` kiểm khối khai báo đủ thẻ `resolve()` hiện. Core: `product_grid`; `vani.storefront-extras`: bán chạy, sản phẩm theo tab, bộ sưu tập nổi bật; `vani.pricing-campaign`: khối chiến dịch; `vani.bundles`: khối combo (0.5.126 — mọi khối có thẻ sản phẩm đều khai báo).
- **Trang khác không có Builder** (gỡ ở 0.5.87: surface trang sản phẩm, danh sách, giỏ, thương hiệu, surface của plugin, surface theo phạm vi, block theo ngữ cảnh, `GET /pages/layouts/{surface}`). Nội dung thêm ở các trang đó do plugin/theme chèn **bằng code** tại slot (`onSlot`, `<x-vani::hook-slot>`). Slot có thể có nội dung mặc định giữa thẻ mở/đóng, hiện khi không listener nào trả nội dung (vd. `vani.storefront.plp.header`, `vani.storefront.categories.header`).

Khối bố cục bán lẻ của StorefrontExtras: `extras_product_rail` (dải sản phẩm), `extras_category_tiles` (ô danh mục lớn), `extras_collection_rail` (dải bộ sưu tập), `extras_story_grid` (lưới câu chuyện) — [đặc tả §3.5](../05-plugin/specs/storefront-extras.md#35-khối-bố-cục-bán-lẻ). Khối có tông nền dùng lớp `vani-panel` và `data-tone` (`light`, `warm`, `accent`, `dark`) của theme: tông tối đổi token màu bên trong, nên nội dung lồng vào không cần lớp riêng.

StorefrontExtras có block `extras_featured_collection` tại Admin → Giao diện → Trang chủ → **Bộ sưu tập nổi bật**. Chọn bộ sưu tập trong danh sách tối đa 200 mục và thêm ảnh từ Thư viện nếu cần. Block dùng tên và slug theo locale, ảnh responsive và hai thẻ sản phẩm đầu từ catalog. Bộ sưu tập ẩn hoặc hết sản phẩm hiển thị sẽ bỏ qua block. Từ 1.4.1, nút xem bộ sưu tập dẫn tới trang riêng.

### Trang bộ sưu tập

- Trang danh mục, thương hiệu, bộ sưu tập dùng chung bố cục: phần đầu, rồi danh sách sản phẩm. Phần đầu mặc định của theme (`theme::partials.page-header`) chỉ có tiêu đề h1 + mô tả; banner (ảnh bìa danh mục/bộ sưu tập hoặc logo thương hiệu, nút cuộn tới lưới) do plugin `vani.store-contents` dựng ở slot `vani.storefront.plp.header` (0.5.188). Trang tất cả danh mục, tất cả bộ sưu tập, tất cả thương hiệu tương tự: phần đầu mặc định là tiêu đề + giới thiệu, banner ở slot `vani.storefront.categories.header`, `vani.storefront.collections.header`, `vani.storefront.brands.header`; cuối trang là 8 sản phẩm gợi ý. SEO lấy từ tiêu đề/mô tả SEO nhập ở Admin, trống thì dùng tên và đoạn đầu mô tả; ảnh chia sẻ là ảnh bìa/logo.
- Nội dung thêm ở trang danh sách do plugin chèn bằng code tại slot `vani.storefront.plp.*` (vd. banner danh mục của `vani.cms`).
- Trang tất cả bộ sưu tập ở `/bo-suu-tap` và `/en/collections`: thẻ ảnh bìa, tên, mô tả ngắn của bộ sưu tập đang hiện, theo thứ tự sắp xếp ở Admin (tối đa 200), có trong sitemap và loại link "Bộ sưu tập" của menu. Breadcrumb trang bộ sưu tập có cấp "Bộ sưu tập" trỏ về trang này. Storefront API `GET /collections` trả cùng danh sách.
- Trang công khai ở `/bo-suu-tap/{slug}` và `/en/collections/{slug}`. Bộ lọc và phân trang giữ phạm vi bộ sưu tập. Storefront API `GET /collections/{slug}` trả tên, mô tả, SEO, ảnh bìa; `GET /products?collection={slug}` trả sản phẩm. URL tìm kiếm cũ với tham số `collection` vẫn truy cập được.

## 3a. URL theo ngôn ngữ

> **Implemented** (Core 0.3.59–0.3.62, [ADR-038](../19-adr/ADR-038-localized-storefront-urls.md)).

- Đơn lưu `locale` lúc đặt (trang web theo URL, Storefront API theo header); thông báo giao dịch chọn mẫu theo ngôn ngữ của đơn, thiếu mẫu thì dùng ngôn ngữ mặc định. Khách có `preferred_locale` (cập nhật khi đặt hàng/sửa hồ sơ).

- Tiếng Việt giữ URL hiện tại; tiếng Anh dưới `/en` với đường dẫn tiếng Anh (`/en/products/{slug}`, `/en/category/{slug}`, `/en/brands`, `/en/cart`, `/en/account/…`). Bảng đường dẫn: `config/vanishop.php` → `locale.paths`. Tên route: `storefront.*` (mặc định), `storefront.en.*`.
- Ngôn ngữ của trang web lấy **từ URL** (`vani.storefront-context:<locale>` trên nhóm route), bỏ qua header `X-Vani-Locale` (Storefront API vẫn dùng header). Trang có cache chỉ `Vary: Accept-Encoding`.
- **URL storefront trong view (theme, plugin) sinh bằng `vani_route('storefront.…', $params)`**; class PHP dùng `LocalizedUrls::route()` (ngôn ngữ hiện hành; route chưa có bản ngôn ngữ → URL mặc định). Gọi `route('storefront.…')` trực tiếp sẽ ra URL tiếng Việt trên trang tiếng Anh.
- Plugin: `storefrontPages($file, prefix: ['vi' => 'tin-tuc', 'en' => 'news'])`; `vani.cms`: `/en/pages/{slug}`, `/en/news`.
- `/_vani/phien?locale=en` (trang có cache gọi bằng JS) trả link tài khoản theo ngôn ngữ của trang.
- **Gọi API từ JS của theme** (ADR-044, 0.4.14): dữ liệu (giá thành viên `GET /me/prices`, lượt xem `POST /products/views`, wishlist `x/vani-wishlist/*`, gợi ý tìm kiếm, sản phẩm) lấy từ Storefront API bằng **phiên web cùng nguồn** (`Shared\Http\Middleware\FirstPartySession`: `Sec-Fetch-Site: same-origin`, hoặc `Origin`/`Referer` khớp scheme, host và port, không `Authorization`; request ghi kèm CSRF) — không có endpoint JSON riêng cho theme. Ngoại lệ: `/_vani/phien` (CSRF, flash, lỗi form của Blade khi trang cache CDN).
- **Giỏ mini offcanvas** (0.3.93): JS của theme gửi chính form của storefront với `Accept: application/json` để nhận partial giỏ mini (cùng FormRequest với API, ADR-044); POST gửi `X-CSRF-TOKEN` lấy từ trạng thái phiên (`csrf_token`, trang cache CDN chờ `/_vani/phien`). `window.vani` (`cart`, `auth`, `search`, `request`) cho theme con/plugin; URL theo ngôn ngữ trang ở `script[data-vani-urls]`. Ở trang giỏ, giỏ mini không mở: nút giỏ cuộn lên đầu trang, `vani.cart.open(state)` cập nhật ngay trang giỏ. Giỏ mini là `<dialog>` (showModal: khoá nền, giữ focus, Esc), nội dung do partial `theme::partials.mini-cart` render ở server. Mã giảm giá nhập ở giỏ giữ trong phiên (checkout không trạng thái — ADR-023: đặt hàng vẫn tính lại). Trang giỏ đầy đủ (0.3.94) dùng cùng API: JSON kèm `page_html` (partial `theme::partials.cart-page`) khi gửi `X-Vani-Cart-View: page`. Chi tiết: [CHANGELOG 0.3.93–0.3.94](../04-extension/CHANGELOG-extension.md).
- **Thông báo (0.5.241)**: kết quả thao tác hiện bằng toast — flash `status`/`error` và lỗi `business` của trang, giỏ mini, trang giỏ, mã giảm giá, yêu thích, combo. Server vẫn in thông báo trang qua `theme::partials.notification` (`toast => true`); CSS ẩn bản in khi trình duyệt bật JS, tắt JS thì đọc trong trang. Trang cache CDN lấy flash từ `/_vani/phien`. Lỗi của trang ở lại tới khi khách đóng. Đổi số lượng giỏ chỉ báo cho trình đọc màn hình (`[data-vani-cart-status]`). Giữ tại chỗ, không dùng toast: lỗi của từng ô nhập, mã giảm giá sai (trong popup mã), biến thể chưa chọn, tóm tắt lỗi checkout, trạng thái đơn.
- **Font**. Theme `vani-base` dùng Anivele cục bộ (400, 600) cho toàn bộ storefront, gồm tiêu đề và mã ưu đãi. Vite phục vụ font từ `public/build`. Token `font-sans` đổi font mặc định, còn `font-serif` cho phép theme ghi đè font riêng cho tiêu đề. Admin dùng Inter. Token theme được in trong `<style>` sau khi lọc các ký tự `;{}<>`.
- **Trình chiếu & ảnh phóng to**: trình chiếu từng khung là `.vani-carousel` (`data-interval`: giây tự chuyển, 0 là không) > `.vani-carousel-track[data-carousel-track]` > các slide, nút `[data-carousel-prev]`/`[data-carousel-next]`. Cuộn bằng trình duyệt, `js/carousel.js` thêm nút và tự chuyển; dừng khi rê chuột, focus, ẩn tab, và không tự chuyển khi khách bật "giảm chuyển động". Dải nhiều ô dùng `.vani-rail`. PhotoSwipe 5 (MIT) là chunk riêng, chỉ tải khi trang có `[data-vani-lightbox]` hoặc gallery sản phẩm; plugin gọi `window.vaniLoadVendor('photoswipe')`.
- **Chuỗi giao diện** (ADR-049, 0.5.41): view theme bọc chữ hiển thị bằng khoá `__('theme::<nhóm>.<khoá>')` / `trans_choice('theme::catalog.product_count', $n)` (tham số `:name`), bản dịch ở `custom/theme/<theme>/lang/{vi,en}/<nhóm>.php` — nhóm `common`, `layout`, `catalog`, `product`, `cart`, `checkout`, `account`, `order`, `js`. `ThemeTranslationLoader` gộp theo chuỗi theme cha → con: theme con chỉ cần khai các khoá muốn đổi. Chuỗi cho `app.js` qua khối JSON `data-vani-i18n` trong layout (id ổn định, giá trị `__('theme::js.*')`). Không dùng câu làm khoá, không dùng `lang/*.json`. Arch test `TranslationKeysTest`: khoá có namespace, đủ `vi` + `en`, `vi`/`en` cùng khoá và tham số, không còn chữ tiếng Việt ngoài hàm dịch. View storefront của plugin dùng khoá `vani-<plugin>::<nhóm>.<khoá>` ([plugin-system §10 bước 11](../05-plugin/plugin-system.md)).
- **SEO** (0.3.61): layout sinh canonical, `hreflang` (vi, en, x-default — khi có ≥ 2 bản đã dịch), `noindex,follow` + canonical về bản tiếng Việt cho trang chưa dịch ("đã dịch" = bản dịch có tên), `noindex` cho trang giao dịch (route không qua page cache), và nút chuyển ngôn ngữ trỏ URL tương ứng. Trang khai báo qua contract `PageSeo::alternates($urls, $translated)` (sản phẩm, danh mục, `vani.cms`); không khai báo → suy ra từ route hiện tại. `sitemap.xml` có URL mọi bản đã dịch kèm `xhtml:link`.
- **Slug theo ngôn ngữ** (0.3.60): bản dịch `en` của sản phẩm/danh mục/bộ sưu tập có slug riêng tuỳ chọn (Admin: ô "Slug riêng", nút "Tạo từ tên"); trống = slug gốc. `/en/products/{slug}` tra slug `en` trước rồi slug gốc; khớp slug gốc khi đã có slug `en` → 301. Trang tiếng Việt chỉ nhận slug gốc. Thương hiệu một slug cho mọi ngôn ngữ. Dữ liệu catalog trả `slug` theo ngôn ngữ được yêu cầu, chi tiết sản phẩm/danh mục kèm `slugs` (mọi ngôn ngữ).

## 3b. Thị trường và "Giao đến"

> **Implemented** ([ADR-061](../19-adr/ADR-061-cross-border-markets.md) đợt 2, 3). Chỉ bật thị trường mặc định thì không có gì ở mục này hiện ra.

- Thị trường của request (`Shared\Http\RequestMarket`), theo thứ tự: header `X-Vani-Market` (chỉ Storefront API) → nước trong cookie `vani_ship_to` → thị trường mặc định của ngôn ngữ (nhiều thị trường cùng ngôn ngữ thì theo lựa chọn ở Admin). Mã lạ hoặc thị trường đang tắt bị bỏ qua. Trang HTML không đọc header.
- Thị trường quyết định tiền tệ của giá, lọc và sắp xếp theo giá, giỏ. Giỏ trên website chuyển theo thị trường đang xem ở lần đọc kế tiếp, tính lại giá và báo món chưa bán ở đó; giỏ qua API giữ tiền tệ tới khi gọi `PUT /carts/{id}/market`.
- Cache trang, cache API và `SharedPageData` tách theo thị trường. Ở chế độ `cdn`, trang chỉ được CDN giữ khi khách xem đúng thị trường mặc định của URL; quy tắc cần đặt ở CDN: [operations](../18-operations/operations.md).
- Theme: `$shell['ship_to']` (`null` khi chỉ có một thị trường) và `$seo['switcher']`, in ở `partials/layout/preferences`. `js/ship-to.js` ghi cookie rồi tải lại trang; đổi tiền tệ thì bỏ khoảng giá đang lọc.
- Checkout có ô quốc gia khi cửa hàng giao hơn một nước. Đổi nước thì `js/checkout.js` ghi cookie rồi gửi form với `action=quote`: trang dựng lại theo thị trường mới, giữ thông tin liên hệ, bỏ địa chỉ của nước cũ. Địa chỉ đã lưu chỉ gợi ý địa chỉ của nước đang giao.
- Ô địa chỉ của checkout và sổ địa chỉ lấy từ `AddressOptions::form()`: nước cửa hàng dùng tỉnh/phường, nước khác dùng `partials/international-address`. Sổ địa chỉ nhận mọi nước đang giao, `js/address-form.js` đổi bộ ô tại chỗ.
- `price_min`, `price_max` trong URL và API theo đơn vị nhỏ nhất của tiền tệ. Ô nhập trên trang theo đơn vị chính, `listing.js` nhân `data-price-scale` khi gửi.
- `GET /store` trả `market.current`, `market.options[]` (kèm bộ ô địa chỉ và ô bắt buộc của từng nước) để storefront ngoài tự làm ô chọn và form địa chỉ.
- SKU chưa có giá ở thị trường đang xem mang `availability = not_in_market`: trang ghi "Chưa bán ở nơi giao đang chọn", không ghi "Hết hàng". Thẻ sản phẩm mang `availability_status = not_in_market` khi chưa SKU nào có giá ở đó.

## 4a. Link có kiểu và menu

> **Implemented** (Core 0.3.58, [ADR-040](../19-adr/ADR-040-typed-links-menus.md)).

- **Link có kiểu** `LinkTarget {type, value, label?}` phân giải lúc render bằng `LinkResolver` (URL + nhãn theo ngôn ngữ; đối tượng đã ẩn/xoá → bỏ). Loại Core: `category`, `collection` (→ trang bộ sưu tập), `brand`, `product`, `route` (trang công khai cho phép), `url` (`/…`, `http(s)://`, `mailto:`, `tel:`). Plugin thêm loại qua `LinkType` (vd. `vani.cms`: `page`, `article`).
- **Vị trí menu** do `theme.json` khai báo (`menus`); `vani-base`: `header` 3 cấp (cấp 2–3 mở khi rê chuột/focus), `mobile` 3 cấp (mặc định dùng menu `header`), `footer_1..4` 1 cấp, `checkout` 1 cấp (link chính sách ở chân trang thanh toán; chưa xuất bản → không hiện). Vị trí chưa xuất bản → link mặc định của theme.
- **Layout `vani-base`**: `layouts/app` chỉ giữ khung trang và slot; từng phần ở `partials/layout/` — `head` (SEO, thẻ chia sẻ, token, CSS/JS), `header`, `footer`, `checkout-header`, `checkout-footer` (trang thanh toán), `client-data` (JSON cho `app.js`).
- **Header / thanh đáy `vani-base`**: header có hai bản theo màn hình — `partials/header/desktop` (≥ `md`: logo, menu chính, tìm kiếm, slot `vani.storefront.header.nav`/`header.actions`, ngôn ngữ khi có hơn một, tài khoản, giỏ) và `partials/header/mobile` (< `md`: nút menu di động · logo giữa · giỏ; slot header chỉ ở bản desktop). `js/header.js` gạch chân mục menu của trang đang mở. Điện thoại có thanh điều hướng cố định đáy `partials/bottom-nav` (Tìm kiếm → khung tìm kiếm toàn màn hình, Giỏ → giỏ mini, mục plugin qua slot `vani.storefront.bottom_nav.items`, Tài khoản; chưa có JS là link — trang chủ và danh mục đã có ở logo và nút menu của header), mọi trang trừ thanh toán; trang đặt mục đang mở bằng `@section('bottom_nav', 'search|cart|account')`. Thanh mua nhanh PDP, thanh tổng tiền giỏ và toast dưới nằm ngay trên thanh đáy. Thanh mua nhanh có tên, giá đang hiện của biến thể và nút mua; ẩn khi nút mua chính hoặc chân trang trong màn hình.
- **Menu di động `vani-base`** (`partials/mobile-menu-content`, `partials/mobile-category-nav/*`, `js/mobile-category-nav.js`): toàn màn hình; ô tìm kiếm, dải ngang mục cấp 1 (mục có con là tab, mục không có con là link đứng sau các tab; menu chỉ có link thì xếp dọc), một vùng cuộn gồm ảnh cấp 1 (khung ngang), "Xem tất cả …", các nhóm và lối tắt Tài khoản / Tra cứu đơn. Nhóm có ảnh là lưới ô 4:5 (1–2 mục: hai ô lớn), cả nhóm không có ảnh là danh sách chữ.
- **Admin → Giao diện → Menu** (quyền `storefront.manage`): cây theo vị trí, sắp bằng nút ↑ ↓ ← →; mỗi mục có link, nhãn theo ngôn ngữ, huy hiệu Mới/Sale, ảnh (cấp 1: banner của menu di động, không hiện ở menu desktop), bật/tắt, khung giờ hiển thị. Lưu nháp → Xuất bản; bỏ nháp; khôi phục 10 bản xuất bản trước. Lưu ở `core.storefront.menu.<vị trí>`.
- **Mega-menu**: vị trí khai `"mega": true` trong `theme.json` (`vani-base`: `header`) cho mỗi mục cấp 1 chọn kiểu hiển thị mục con: thường (danh sách thả xuống, mặc định) hoặc mega-menu. Mega-menu là panel rộng hết đầu trang, nội dung canh giữa: cột đầu là "Xem tất cả …" và các mục cấp 2 không có con (tối đa 7 mục mỗi cột), sau đó mỗi nhóm cấp 2 một cột, rồi tối đa 3 banner (ảnh giữ tỉ lệ gốc, link, chữ dưới ảnh theo ngôn ngữ; màn hình dưới `lg` chỉ hiện banner đầu). Lưu ở `display`, `banners` của mục; đổi về kiểu thường thì banner bị bỏ khi lưu. Banner trỏ tới đối tượng đã ẩn không hiện. Chỉ dùng trên máy tính; menu di động bỏ qua. Partial `theme::partials.menu-mega`. Đổi giữa các mục thì panel thay ngay, không có hiệu ứng kéo giãn; panel đang mở thì mục khác chỉ mở khi chuột dừng ở đó khoảng 0,12 giây, để rê chéo xuống panel không bị đổi panel (`mountMainMenu` trong `js/header.js`).
- **Menu demo** (`DemoSeeder`, không chạy ở production): `Database\Seeders\Demo\MenuSeeder` dựng menu cho mọi vị trí, đủ kiểu hiển thị, loại link, huy hiệu, banner, mục hẹn giờ, mục tắt, bản nháp và lịch sử. `DemoSeeder` chỉ dựng vị trí còn trống; chạy riêng `php artisan db:seed --class="Database\Seeders\Demo\MenuSeeder"` thì dựng lại cả menu đang có, bản cũ vào lịch sử.
- Mỗi cột chân trang có tiêu đề tùy chọn theo ngôn ngữ. Tiêu đề đi cùng bản nháp, bản xuất bản và lịch sử. Theme in tiêu đề phía trên các mục. Storefront API trả tiêu đề đã xuất bản qua `meta.title` tại `GET /menus/{location}`.
- Theme render: `$menus->items('header', app()->getLocale())` (layout) → `list<{label, url|null, badge, image_url, children}>` hoặc `null` (chưa xuất bản). Partial `theme::partials.menu` (ngang, nhiều cấp: mục cấp 1 có con là nút mở panel cấp 2–3, link mục cha ở đầu panel "Xem tất cả …"; có JS thì Basecoat `navigation-menu` lo rê chuột / bàn phím / Escape, không JS thì mở bằng hover / focus), `theme::partials.menu-list` (dọc).
- Phân giải theo lô (một truy vấn mỗi loại). Khi bật CDN, menu đã xuất bản theo chính sách cache ở mục 5.

## 4c. Breadcrumb

> **Implemented** (Core 0.3.66, [reference-parity §3.16-6](../20-roadmap/reference-parity-refactor.md)).

- Partial `theme::partials.breadcrumb` nhận `$crumbs = list<{label, url?, link?}>` (`link` = `LinkTarget` hoặc `{type, value}`; link không còn → chữ thường). Từ 0.5.20 Core dựng sẵn qua view composer: `$breadcrumb = {items: list<{label, url|null, current}>, json_ld}` (`Storefront\Application\Seo\Breadcrumbs` — thêm "Trang chủ" ở đầu, mục cuối là trang hiện tại không link, JSON-LD `BreadcrumbList` mục cuối không có `item`); partial chỉ hiển thị. Trang danh mục/thương hiệu nhận `$crumbs` dựng sẵn từ controller.
- `vani-base` dùng ở PDP (danh mục chính → sản phẩm), danh mục (`$category['breadcrumb']` — đường từ gốc, `CatalogReader::category`), thương hiệu (Thương hiệu → tên).

## 4c-1. Dữ liệu hiển thị trang sản phẩm

> **Implemented** (Core 0.5.20).

- `theme::pages.product` nhận `$product` (chi tiết sản phẩm) và `$page` do Core dựng (`Storefront\View\ProductPage`) — theme chỉ in ra, không gọi lớp Core hay tự tính:
  - `meta`: `title` (`meta_title` → tên), `description` (`meta_description` → đoạn đầu mô tả ≤ 160 ký tự, bỏ thẻ → `null`), `json_ld` (list chuỗi JSON in trong `<script type="application/ld+json">`; `Product` dùng ảnh gallery đầu; mọi SKU cùng giá khai `Offer` một giá, khác giá khai `AggregateOffer`).
  - `crumbs`: đường danh mục chính → tên sản phẩm, truyền cho partial breadcrumb.
  - `gallery`: `aspect` (tỉ lệ khung ảnh sản phẩm), `label`, `slides[]` (`url`, `srcset`, `sizes`, `alt`, `width`/`height`, `main` — ảnh LCP, `zoom {url, width, height}` = URL và kích thước của bản ảnh gốc trong cache, giữ tỉ lệ gốc. Mục gallery thiếu metadata gốc dùng bản lớn nhất trong srcset hoặc ảnh chính, `zoom_label`), `thumbs[]` (chỉ khi > 1 ảnh), `navigation`. Gallery dùng ảnh thay thế của cửa hàng khi nhóm ảnh đang hiển thị rỗng. Nếu cửa hàng chưa đặt ảnh thay thế, gallery giữ khung trống.
  - `variant_state`: các trục và trạng thái ban đầu của giá trị (`available`, `sold_out`, `unavailable`), SKU đang bán (`id`, `sku`, giá trị theo trục, mức tồn, `purchasable`, giá HTML từ partial `theme::partials.variant-price`, chỉ số ảnh trong gallery) và SKU đã chọn nếu có.
  - `gallery` đánh dấu sẵn ảnh hiển thị và ảnh ưu tiên theo SKU. `purchase_enabled` điều khiển nút mua tại lần render đầu.
  - Theme có thể ghi đè `theme::partials.variant-picker` hoặc `theme::partials.variant-price`. Template PDP tùy chỉnh dùng `variant_state` và giữ các trường form, thuộc tính `data-*` của bộ chọn để island tiếp quản.
- Plugin thêm dữ liệu cho sản phẩm qua `StorefrontEnricher` (resource `product`) và hiển thị tại slot của trang sản phẩm; không sửa `$page` của Core.

## 4c-2. Dữ liệu dựng sẵn cho layout và partial

> **Implemented** (Core 0.5.21). Template `vani-base` không gọi lớp Core, không đọc `request()`/`session()` (test `ThemeViewDataTest`); dữ liệu đến từ view composer của module Storefront (`Storefront\View\Composers`):

| View | Biến | Nội dung |
|---|---|---|
| `layouts.app` (và partial nó include) | `$shell` | `page_cache`, `session_url`, `menus {header, mobile (rơi về header), footer (vị trí đã xuất bản)}`, `search_query`, `account {url, label}` theo khách, `contact {phone, phone_href, email, address, socials[]}` hoặc `null`, `copyright` (trống → © năm + tên cửa hàng), `payment_methods[]`, `cart_change` (flash giỏ của lần gửi trước), `urls` (cho `window.vani`). Vẫn có `$menus`, `$seo`, `$themeSettings`, `$popularSearches`, `$customerState`. |
| `partials.listing` | `$listingView` | `context`, `action`, `filters[]` (lựa chọn có `url` bật/tắt + `active`; khoảng giá có `hidden_fields`, `min_value`/`max_value`, `min_placeholder`/`max_placeholder`, `clear_url`; bộ lọc thương hiệu ẩn ở trang thương hiệu), `sort {hidden_fields, current, by_price}`, `pages[] {number, url, current}` (rỗng khi một trang). |
| `partials.image` | `$sizes` | Từ `$layout` khi có `srcset` (`ResponsiveImage::sizes`). |
| `partials.product-card`, `partials.mini-cart` | `$productFrame` | `aspect` (tỉ lệ ảnh sản phẩm), `card {width, height}`. |
| `partials.notification` | `$notifications` | `[{id, type, role, message, dismissible}]` từ `messages` hoặc flash `status`/`error` và lỗi `business` (trừ trang cache CDN). |
| `partials.account-menu` | `$accountLinks`, `$accountMenu` | Trang tài khoản Core `{url, label, active}`; trang của plugin. `<details data-vani-account-menu-root>`: điện thoại thu gọn sau `<summary>` (dropdown), máy tính luôn mở. |

- Ngày giờ đơn đã định dạng theo giờ cửa hàng: `placed_at_label` (danh sách đơn, chi tiết đơn tài khoản), `returnForm.deadline_label`.

## 4d. Ảnh responsive

> **Implemented** (Core 0.3.67, [reference-parity §3.16-5](../20-roadmap/reference-parity-refactor.md)).

- Ảnh biên tập có thể chọn một ảnh mobile khác từ Thư viện ảnh. Banner, từng slide và ô banner, bộ sưu tập nổi bật, poster Video Hero, banner chiến dịch, ảnh bìa biên tập, danh mục, bộ sưu tập và ảnh menu hỗ trợ lựa chọn này. Ảnh mobile là tuỳ chọn, hiển thị dưới 768 px. Trình xem trước Builder dùng cùng markup với trang thật. Banner, Hero ảnh, Video Hero, slide, ô Banner Grid, header Catalog có ảnh và banner chiến dịch dùng khung dọc 4:5 trên mobile, khung ngang 16:9 từ 768 px. Banner trong menu mobile dùng khung dọc 4:5.
- Plugin dùng `Catalog\Contracts\ContentImages` để phân giải ảnh theo lô. Partial `theme::partials.image` nhận thêm `mobileSource` và để trình duyệt chọn bằng `<picture>`. Dữ liệu `responsive_image` gồm nguồn desktop và nguồn mobile nếu có, mỗi nguồn có URL, `srcset` và kích thước. Menu công bố `image_mobile_url` cho điều hướng di động.

- Thẻ sản phẩm ở danh sách, Storefront API, khối và sản phẩm liên kết có `image_srcset`. Core tính các bản từ kích thước ảnh đã lưu và danh sách bề rộng sản phẩm trong Admin. Danh sách này có thể kế thừa bề rộng chung. `image_srcset` là `null` khi ảnh không có bản thu nhỏ.
- Chọn **Ảnh chung** trong form tạo hoặc sửa sản phẩm. Danh sách Admin dùng ảnh chung đầu tiên và đánh dấu thiếu ảnh khi sản phẩm chưa có ảnh chung. PDP đổi ảnh ngay khi khách mới chọn một phần tổ hợp (vd. chỉ chọn màu, kể cả màu được chọn sẵn lúc mở trang): hiện ảnh riêng của mọi SKU khớp lựa chọn, theo thứ tự SKU, không trùng. Không SKU khớp nào có ảnh riêng, hoặc lựa chọn không thu hẹp được ảnh (vd. mới chọn size mà màu nào cũng có size đó) thì hiện ảnh chung. Chọn đủ trục sẽ hiển thị ảnh của SKU hoặc ảnh chung nếu SKU chưa có ảnh. Link `?sku=` dùng ảnh của SKU đã xác định. Nút **Chọn lại** (giữa bên phải cụm trục, chỉ hiện khi đã chọn ít nhất một giá trị) bỏ mọi lựa chọn, gỡ `?sku=` khỏi URL và trả gallery về ảnh chung. Quy tắc tính ở `VariantSelector::imagesFor` (ảnh lúc mở trang) và `product-variant-island.js` (khi đổi lựa chọn) — sửa thì sửa cả hai.
- Sản phẩm demo một màu dùng bộ ảnh chung cho mọi size. Trên trang **Áo thun cổ tròn** (`VS-A03`), chọn **Đen → S → Cotton** để xem SKU dùng ảnh chung, rồi chuyển sang **Cotton lụa** để xem ảnh riêng. **Quần ống rộng cạp cao** (`VS-Q02`) có mỗi màu một bộ ảnh.
- Để nạp lại riêng sản phẩm demo, chạy `php artisan db:seed --class='Database\Seeders\Demo\CatalogSeeder'` (sau `StoreSeeder`). Sản phẩm đã có được giữ nguyên; seed chỉ gắn lại bộ ảnh chung khi sản phẩm chưa có ảnh chung. Seed lưu nguyên tệp nguồn trong `database/seeders/Demo/photos` vào Thư viện ảnh và để ImageCache tạo bản hiển thị như ảnh tải từ Admin.
- Với tỉ lệ ảnh sản phẩm khác **Giữ tỉ lệ gốc**, Core cắt ảnh theo tỉ lệ đã chọn và chỉ đưa các bản cùng tỉ lệ vào `srcset`. Tỉ lệ khung do `ProductFrameComposer`/`ProductPage` truyền vào view. PDP dùng `images[].srcset` và `images[].thumb_url` (yêu cầu bề rộng 160 px, phân giải theo cấu hình). Ảnh chính dùng `fetchpriority="high"`. Thumbnail (`vani-base`): desktop (từ `md`) là cột dọc bên trái ảnh lớn, cao bằng ảnh lớn và cuộn dọc khi nhiều ảnh; di động là hàng ngang dưới ảnh. Rê chuột (chuột thật, không phải chạm) lên thumbnail đổi ảnh lớn ngay; bấm cũng đổi.
- Lưới sản phẩm của `vani-base` hiển thị ảnh trong khung dọc 3:4. Danh sách dạng hàng và gallery PDP dùng tỉ lệ ảnh do cửa hàng cấu hình. Thuộc tính sản phẩm trên PDP nằm trong mục **Thông số sản phẩm** có thể thu gọn, mặc định mở.
- Logo, banner và ảnh nội dung thường dùng bề rộng chung và giữ tỉ lệ gốc. Core/plugin dùng kích thước do Admin tự tạo qua `MediaUrls::image($id, 'custom.banner-mobile')`. Plugin có thể đăng ký kích thước mặc định qua `ImageSizeProvider` rồi dùng tên khai báo. [Cấu hình kích thước ảnh](../03-domains/catalog-pricing.md#41-kích-thước-ảnh-trong-admin)
- `Storefront\View\ResponsiveImage::sizes(vùng chứa px|null, cột desktop, cột mobile, breakpoint = 768)` sinh `sizes`; partial `theme::partials.image` (`src`, `srcset`, `layout = [vùng chứa, cột, cột mobile]`, `width`/`height`). `vani-base` mặc định 4 cột trên desktop và 2 cột trên mobile. Lưới toàn chiều rộng tính `sizes` theo viewport. Khối có bố cục riêng vẫn có thể truyền số cột và chiều rộng vùng chứa.
- Khối **Banner chính** chọn ảnh từ Thư viện ảnh qua trường `media` và xuất `srcset`. Cấu hình cũ còn giữ `image_url` chỉ dùng URL đã lưu nếu ảnh chưa được chuyển sang ID thư viện.

## 4b. Đầu & chân trang theo schema theme

Vani Base dùng khung toàn chiều rộng với cùng lề ngang cho header, Hero, lưới sản phẩm, footer và Builder Preview. Lề là 16 px dưới `md` và co giãn từ 32 đến 48 px trên desktop. Tiêu đề dùng chữ hoa, chiều cao dòng 1,5 và khoảng cách chữ 0,16 em. Hộp thoại và các nhóm checkout dùng cỡ 13–14 px, độ đậm 500. Nhóm nội dung dùng cỡ 14–16 px, độ đậm 500. Tiêu đề trang, tiêu đề khối và chi tiết sản phẩm viết thường, độ đậm 600. Góc bo mặc định 8 px (token `radius`). Hero và slideshow dùng cỡ 24–42 px, độ đậm 400. Điều hướng, thao tác, nhãn form, thông báo, tên trên thẻ sản phẩm và nội dung giữ nguyên cách viết. Văn bản dài và form giữ chiều rộng dễ đọc trong khung toàn trang.

> **Implemented** (Core 0.3.65, [reference-parity §3.16-3](../20-roadmap/reference-parity-refactor.md)).

- Theme khai báo trường trong `theme.json` → `settings`: `{"<nhóm>": {"label": "…", "fields": [{"key", "label", "type", "required?", "max?", "help?", "options?", "translatable?"}]}}`. `type` là kiểu của `FieldDefinition` (`string`, `text`, `int`, `bool`, `select`, `date`) hoặc `url` (chỉ `http(s)`), `email`. `translatable: true` (chỉ `string`/`text`) → một ô mỗi ngôn ngữ, bản trống rơi về ngôn ngữ mặc định. Trường khai báo sai bị bỏ (ghi log). Core không cứng trường nào.
- Theme con không khai báo `settings` → dùng schema **và giá trị** của theme cha gần nhất có khai báo; tự khai báo → thay hẳn. Giá trị lưu ở `core.storefront.theme_settings.<theme khai báo>`.
- **Admin → Giao diện → Đầu & chân trang** (quyền `storefront.manage`): form sinh từ schema, lỗi theo `settings.<nhóm>.<trường>[.<ngôn ngữ>]`, ghi audit `storefront.theme_settings_updated`.
- Layout nhận `$themeSettings[<nhóm>][<trường>]` theo ngôn ngữ trang (mọi trường đều có khoá: chưa nhập = `null`, `bool` = `false`). `vani-base`: `footer` (điện thoại, email, địa chỉ, Facebook/Instagram/TikTok/YouTube/Zalo, phương thức thanh toán — mỗi dòng một nhãn, dòng bản quyền — trống = `© năm + tên cửa hàng`). Thanh thông báo đầu trang không thuộc theme (bỏ từ 0.5.195): plugin `vani.store-contents` render qua slot `layout.body_start` và trả qua `GET /store` → `extensions`.

## 5. Hiệu năng và SEO

- **Trang công khai và cache trang (Implemented, 0.3.34; 0.5.101: cache trong ứng dụng, [ADR-051](../19-adr/ADR-051-tagged-page-cache.md)):** trang chủ, danh mục, thương hiệu, tìm kiếm, sản phẩm và trang CMS (`/trang/…`, `/tin-tuc/…`) dùng middleware `vani.page-cache` (`PublicPageCache`). Ba chế độ `VANI_PAGE_CACHE`, **hiển thị như nhau**:
  - **`app` (mặc định, 0.5.101)**: trang chạy **không phiên** như chế độ CDN bên dưới; HTML lưu ở store cache mặc định kèm tag dữ liệu đã dùng (`PageCacheTags`), hết hiệu lực khi tag bị xoá (lô mỗi phút) hoặc tới hạn tối đa 1 giờ — ngắn lại tới mốc lịch bảng giá, khung giờ hiển thị sản phẩm, khung giờ mục menu, `PublicPageExpiry`. `Cache-Control: private, no-store`. Header `X-Vani-Cache: HIT | MISS | BYPASS` (+ `X-Vani-Cache-Reason`). Không lưu: tìm kiếm có từ khoá, quá 4 giá trị lọc, query có tham số ngoài danh sách `page_cache.query_params` (`reason: query` — `?x=…` tuỳ ý không tạo bản cache), phản hồi khác 200, link có chữ ký, nhân viên xem trước khi bảo trì, trang có khối gọi `uncacheable()`, trang có plugin lỗi hoặc đang bị ngắt khi render (`plugin_error`, `plugin_breaker_open`), store cache lỗi (`cache_error` — trang vẫn phục vụ). Tham số theo dõi `utm_*`, `gclid`, `fbclid`… (`page_cache.ignored_query`) bị gỡ khỏi request trước khi render, nên không vào khoá cache và không lọt vào HTML dùng chung. Khoá phân biệt http/https, không phân biệt thứ tự query. Nhân viên sửa trong Admin (≤ 200 tag, vd. sửa giá, kéo thả Builder) → trang mới ngay khi tải lại; sửa hàng loạt, job, nhập file, đổi tồn do khách đặt hàng → sau tối đa ~1 phút (lô); bảo trì, chế độ hiện giá, theme và nút **Admin → Giao diện → Xoá cache trang** áp dụng ngay. Gỡ lỗi: `php artisan vani:page-cache:tags /san-pham/…`.
  - **`off`**: trang chạy **có phiên** như mọi trang (middleware tự chạy `StartSession`, `ShareErrorsFromSession`, nhận diện khách), `Cache-Control: private, no-store`. Layout render sẵn phần riêng của khách: nhãn Đăng nhập/Tài khoản, số món, thông báo flash, lỗi form, giá cho khách đã đăng nhập khi ẩn giá; nhúng `script[data-vani-session-state]` (cùng dữ liệu `/_vani/phien` trừ flash — `CustomerSessionState`) để JS dựng giỏ mini, giá thành viên. Không gọi `/_vani/phien`.
  - **`cdn`** (tuỳ chọn khi deploy — [production §7](../18-operations/production.md)): như `app`, thêm header cho CDN; trang chạy **không phiên** (bỏ middleware phiên, CSRF và nhận diện khách trên route công khai), HTML giống nhau với mọi khách, không `Set-Cookie`, không ghi phiên mỗi lượt xem. Response: `Cache-Control: public, max-age=0, s-maxage=300, stale-while-revalidate=600`, `Vary: Accept-Encoding` (`VANI_PAGE_CACHE_TTL`), header danh sách tag `Cache-Tag` (`VANI_PAGE_CACHE_TAG_HEADER`) để plugin CDN xoá theo tag khi nhận `PageCacheTagsInvalidated`. Không cache: link có chữ ký (xem trước CMS), phản hồi khác 200. **Phần riêng của khách** lấy bằng JS từ `GET /_vani/phien` (`private, no-store`, flash đọc xong là hết) rồi cập nhật nhãn tài khoản, số món, flash và giá riêng theo phiên. Giỏ mini tải partial do Blade render khi mở hoặc dùng HTML trả về sau thao tác giỏ.
  - Hạn cache được tính từ lúc bắt đầu render. Nếu một mốc đổi nội dung đã qua khi render xong hoặc cache bị xoá trong lúc render, origin trả `private, no-store`. Ở chế độ `cdn`, tổng thời gian `s-maxage` và `stale-while-revalidate` được giới hạn bởi hạn còn lại. Tìm kiếm theo từ khoá ở chế độ `app` bỏ qua truy vấn lịch dùng để tính hạn cache.
  - Cache HIT và JSON của `/_vani/phien` bỏ qua khởi tạo view của theme. Endpoint JSON vẫn đọc phiên và cấp token CSRF. Trang render mới và trang bảo trì dùng theme đang bật.
  - SEO (canonical, hreflang, `noindex`) theo cờ "trang công khai" (`PageCacheMode::PUBLIC_PAGE`), không phụ thuộc chế độ cache.
  - **Lấy phiên (0.5.107):** một request `/_vani/phien` dùng chung cho mọi nơi cần (mở trang, token CSRF, trang khôi phục); lỗi mạng/lỗi server thử lại một lần sau 1 giây, vẫn lỗi thì giữ trạng thái đang hiện. Trang khôi phục từ back/forward cache (`pageshow` + `persisted`) lấy lại phiên; đăng nhập/đăng xuất đã đổi thì tải lại trang. Trang công khai mở quá 5 phút thì tải lại khi khôi phục (giá, tồn trong HTML có thể đã đổi); trang giỏ lấy lại nội dung giỏ tại chỗ.
  - **Dữ liệu phiên cho JS** (0.3.76): sau khi có dữ liệu phiên (nhúng sẵn hoặc `/_vani/phien`), theme đặt `window.vaniSession` và phát `vani:session` (`{signed_in, account, cart, prices_url, csrf_token, …}`). Plugin dùng `csrf_token` cho POST (header `X-CSRF-TOKEN`) vì trang cache CDN không có token trong HTML; theme tự viết phải giữ hành vi này.
  - **`window.vani.request(method, url, data = null, options = {})`** (0.5.134): mọi request của theme và plugin đi qua đây — không gọi `fetch` riêng. Tự gắn `X-Vani-Locale` (ngôn ngữ trang) và `X-CSRF-TOKEN` cho request ghi (chờ phiên ở trang cache; hết phiên 419 → lấy token mới, thử lại một lần). GET: `data` (object hoặc `URLSearchParams`) thành query string; ghi: `FormData` giữ nguyên, còn lại gửi JSON. Tuỳ chọn: `as` `'json'` (mặc định) | `'text'` (HTML), `signal`, `timeout` (ms), `headers` (thêm/đè, vd. `Accept`), `keepalive`, `redirect`, `csrf: false` (endpoint không cần token, vd. beacon). Lỗi HTTP: `Error` có `status`, `errors` (theo trường), `code`; huỷ/hết giờ: lỗi của `fetch` (`AbortError`/`TimeoutError`). Chỉ `/_vani/phien` (nền của token CSRF) gọi `fetch` trực tiếp. Theme tự viết phải cung cấp hàm này; plugin dùng `window.vani?.request` và bỏ qua khi không có.
  - **Sự kiện giỏ** (0.3.43): sau thêm/sửa/xoá dòng giỏ, trang kế tiếp phát `document` event `vani:cart-updated` với `detail = {action: add|remove, variant_id, sku, name, quantity, unit_amount, currency}` (một lần; trang không cache đọc từ thẻ `script[data-vani-cart-change]`, trang có cache từ `cart_change` của `/_vani/phien`). Plugin đo quảng cáo/khuyến nghị nghe sự kiện này; theme tự viết phải giữ hành vi này.
  - **Hợp đồng sự kiện JS cho theme/plugin (0.5.107):** mọi sự kiện phát trên `document` (`CustomEvent`, dữ liệu ở `detail`).

    | Sự kiện | Khi nào | Số lần | Plugin phải |
    |---|---|---|---|
    | `vani:session` | Có dữ liệu phiên: nhúng sẵn (`off`) hoặc từ `/_vani/phien` (`app`/`cdn`); lấy lại khi trang khôi phục từ back/forward cache hoặc khi làm mới token sau lỗi 419 | **Có thể nhiều lần** mỗi trang | Áp dụng lặp lại không sai (idempotent). Mount sau khi sự kiện đã phát thì đọc `window.vaniSession` (luôn là bản mới nhất), không chờ sự kiện |
    | `vani:cart` | Sau mỗi thao tác giỏ qua `window.vani.cart` (detail = trạng thái giỏ, gồm `count`, có thể `html`) | Mỗi thao tác một lần | Cập nhật theo trạng thái, không cộng dồn |
    | `vani:cart-updated` | Mỗi thay đổi dòng giỏ (`add`/`remove`) — ngay sau thao tác JS, hoặc ở trang kế tiếp khi thao tác bằng form | **Đúng một lần** mỗi thay đổi (server trả `cart_change` một lần) | Dùng cho đo lường; không tự phát lại |
    | `vani:content-updated` | Sau khi thay một vùng HTML (`detail.element`): lọc danh sách, giỏ mini/trang giỏ, checkout, plugin | Mỗi lần thay | Plugin **thay HTML chứa thẻ sản phẩm/phần phụ thuộc phiên phải phát sự kiện này**. Plugin nghe thì chỉ khởi tạo trong `detail.element` và đánh dấu phần tử đã khởi tạo (vd. `data-*-ready`) để không khởi tạo hai lần |

    Không có sự kiện "unmount": vùng bị thay thì phần tử cũ bị bỏ. Plugin dùng uỷ quyền sự kiện trên `document` thay vì gắn listener vào từng phần tử, và dừng timer/observer khi `element.isConnected === false`. Theme tự áp lại trong vùng mới: hiệu ứng hiện dần, giá cho khách đã đăng nhập khi ẩn giá.
  - Form "thêm vào giỏ" trên trang sản phẩm không có token CSRF (HTML như nhau ở cả hai chế độ); `POST` giỏ (`/gio-hang`, `/en/cart`… mọi ngôn ngữ) được miễn CSRF — an toàn vì cookie phiên `SameSite=Lax` (form chéo trang không mang phiên theo). Lớp thứ hai (0.5.107, `vani.same-origin`): trình duyệt gửi `Sec-Fetch-Site` khác `same-origin`, hoặc `Origin` khác host → 403 `storefront.cross_site_request` (chặn cả subdomain khác cùng tên miền và khi lỡ đặt `SESSION_SAME_SITE=none`); không có cả hai header thì cho qua (không phải trình duyệt). Beacon lượt xem cố ý nhận request khác nguồn (chỉ đếm theo IP + trình duyệt, bỏ `viewer_id`).
  - **Quy tắc cho theme/plugin:** để trang chạy đúng ở chế độ mặc định `app` và `cdn`, view và slot trên trang công khai không được đọc phiên, `old()`, `@csrf`, khách đăng nhập hay dữ liệu riêng của khách — trừ khi chỉ dùng để render sẵn khi chế độ CDN tắt (`$customerState !== null`, `$errors` của phiên), với cùng kết quả hiển thị như phần JS điền ở chế độ CDN. Cá nhân hoá (giá thành viên ở Phase 8, gợi ý theo khách) tải qua API sau khi trang hiện. Plugin bật cache cho trang của mình bằng `storefrontPages($file, prefix: …, cacheable: true)`. Khối/slot hiển thị dữ liệu riêng của plugin: khai báo model bằng `pageCacheModels()` hoặc ghi tag (`PageCacheTags::add('vani.x:…')`) và xoá bằng `PageCacheInvalidator`; nội dung theo request (vị trí, A/B, giờ thực, cookie) gọi `PageCacheTags::uncacheable()`.
  - Livewire chỉ dùng cho Pulse, tắt tự chèn script (`config/livewire.php`), vì script đó mang token CSRF theo phiên.
  - Ở CDN, thời gian phục vụ nội dung cũ phụ thuộc cả `s-maxage`, `stale-while-revalidate` và chính sách edge. Plugin xoá CDN theo tag còn ở L4. Plugin CMS dùng `PublicPageExpiry::limit()` để giới hạn tổng thời gian tươi và phục vụ bản cũ đến mốc đổi lịch của thông báo. Khi thanh CMS ẩn, `vani-base` dùng thông báo của theme nếu đã cấu hình.
- **Bộ lọc và gợi ý (Implemented, 0.3.71):** Admin → Catalog → Bộ lọc (bật/tắt, thứ tự, kiểu danh sách/ô màu) → `$listing['filters']` (cũng `meta.filters` của API); theme render chung, link thường (`ListingUrl::toggle($request, $filter['param'], $value)`), facet không có giá trị thì ẩn. Ô tìm kiếm gợi ý sản phẩm/danh mục/thương hiệu qua `GET /api/storefront/v1/search/suggestions` (JS, gửi `X-Vani-Locale`).
- **Cấu hình danh sách (Implemented, 0.3.70):** `storefront.per_page` (12–60, mặc định 24), `storefront.popular_searches` (`$popularSearches` ở layout — `datalist` của ô tìm kiếm — và trang tìm kiếm khi chưa gõ), `storefront.placeholder_image` (ID ảnh; thẻ sản phẩm thiếu ảnh dùng ảnh này).
- **Cấu hình vận hành (Implemented, 0.3.49 — [reference-parity §3.2](../20-roadmap/reference-parity-refactor.md)):** Admin → Cài đặt, namespace `core`.
  - `storefront.maintenance` (bool, mặc định tắt) + `storefront.maintenance_message`: middleware `vani.maintenance` (gắn vào route storefront web, trang và Storefront API của plugin, `/api/storefront/v1`) trả **503** + `Retry-After: 600` + `private, no-store`; web render `theme::pages.maintenance` (độc lập với layout, không đọc phiên), API trả lỗi `storefront.maintenance`. **Không** chặn: IPN/webhook (`/api/payments/*`, `/api/integrations/*`), Integration API, `/health`, `/up`, Admin, `robots.txt`, `sitemap.xml`.
  - Nhân viên xem trước: Admin → Giao diện → "Xem trang" (khi đang bảo trì đi qua `admin.storefront.maintenance.preview`, quyền `storefront.manage`, có audit) phát cookie `vani_maintenance_bypass` (HMAC theo `APP_KEY`, path `/`, HttpOnly, 12 giờ). Cookie phiên Admin bị giới hạn path Admin (ADR-020) nên storefront không dùng nó được. Phản hồi khi có cookie là `private, no-store` — không lọt bản "đang mở" vào CDN.
  - `storefront.guest_checkout` (bool, mặc định bật): tắt thì `Checkout::placeOrder` từ chối khách chưa đăng nhập bằng `checkout.sign_in_required` (403) cho mọi kênh; trang `/thanh-toan` chuyển sang đăng nhập rồi quay lại. Xem giá, thêm giỏ, báo giá vẫn không cần đăng nhập.
  - `storefront.price_visibility` (`public` | `members`, 0.3.50): một chỗ quyết định — `Storefront\Application\PriceVisibility` (ẩn khi `members` và actor của request không phải khách). `ProductViews` (web, Storefront API, `ProductCards`, khối trang chủ, sản phẩm liên kết) trả `price: null` + `price_hidden: true`; JSON-LD không có `offers` vì giá null. Trang cache được chạy không phiên nên HTML **luôn** là bản ẩn giá ("Đăng nhập để xem giá", `[data-vani-price-for]`); khách đã đăng nhập nhận giá sau qua Storefront API `GET /me/prices?product_ids[]=` gọi bằng phiên cùng nguồn (`private, no-store`, ADR-044). Vùng DOM thay sau (lọc danh sách bằng AJAX, giỏ mini, plugin) cũng được điền giá khi có `vani:content-updated` (`detail.element`) — plugin thay HTML chứa thẻ sản phẩm phải phát event này. Giỏ và checkout (web + API) qua middleware `vani.prices-visible`: API 403 `storefront.sign_in_to_view_prices`, web chuyển sang đăng nhập rồi quay lại trang sản phẩm. Sitemap không chứa giá; chưa có feed sản phẩm.
- Cache ứng dụng: không cache từng sản phẩm/thương hiệu — trang đọc read model (`product_listing`, `product_facet_values`). Tổng số + facet của trang danh sách cache theo phiên bản read model (`ListingCacheVersion`, 600 giây); cài đặt cửa hàng cache theo phiên bản (`DatabaseSettings`). Chi tiết ở [operations §5](../18-operations/operations.md).
- URL: một website ([ADR-028](../19-adr/ADR-028-single-store-brand-as-catalog.md)): `/san-pham/{slug}`, `/danh-muc/{slug}`, `/thuong-hieu/{slug}`…
- SEO: một canonical cho mỗi sản phẩm (không lặp theo brand), một sitemap (chia file khi lớn, gồm trang brand), schema.org `Product`/`Offer` có `brand`, schema.org `Product`/`Offer`, hreflang khi đa ngôn ngữ.
- **SEO & chia sẻ link (0.5.25, stabilization S3 — `SeoShareTest`):**
  - Tiêu đề/mô tả: `meta_title`/`meta_description` nhập ở Admin (sản phẩm, danh mục, thương hiệu) → tên / đoạn đầu mô tả (bỏ HTML, ≤ 160 ký tự) → mô tả cửa hàng (`core`/`storefront.meta_description`). `Storefront\Application\Seo\SeoPresenter` (dùng `PageMeta`, `StructuredData`, `Breadcrumbs`) dựng sẵn `$meta`/`$crumbs` cho trang danh mục/thương hiệu/bộ sưu tập (`$page['meta']` ở trang sản phẩm) và cùng dữ liệu đó thành `seo` của Storefront API (0.5.166) — storefront ngoài in cùng tiêu đề, mô tả, ảnh, JSON-LD, breadcrumb. Danh mục: Catalog nay trả `meta_title`, `meta_description` (trước 0.5.25 nhập ở Admin nhưng storefront bỏ qua).
  - Thẻ chia sẻ (Open Graph + `twitter:card`) do layout in cho trang công khai được index: `og:title` = tiêu đề trang, `og:description`, `og:url` = canonical, `og:image` = ảnh của trang (ảnh đầu gallery, ảnh danh mục, logo thương hiệu, ảnh bìa bài viết CMS/lookbook) → ảnh chia sẻ của cửa hàng (`core`/`storefront.share_image`, Admin → Cài đặt), `og:type` (`product`, `article`, mặc định `website`), `og:locale` theo `vanishop.locale.og_locales`. Trang/plugin đặt bằng section `title`, `description`, `og_image`, `og_type` — không tự in thẻ `og:*` (bị trùng). URL ảnh luôn tuyệt đối (cả `image` trong JSON-LD `Product`).
  - Trang chủ: JSON-LD `Organization` (tên, logo = ảnh chia sẻ, SĐT + mạng xã hội ở chân trang) + `WebSite` có `SearchAction` (ô tìm kiếm trên Google).
  - Canonical/hreflang chỉ giữ `page` (> 1): bộ lọc, sắp xếp, `utm_*` không tạo trang trùng; trang 2 trở đi tự canonical. Nút đổi ngôn ngữ vẫn giữ bộ lọc. Trang tìm kiếm `noindex` (link trong trang vẫn được đi theo).
  - Đổi slug ở Admin (sản phẩm, danh mục, thương hiệu): slug cũ lưu ở `slug_redirects` (Catalog), link cũ **301** sang slug mới, giữ query (`?sku=`, `?page=`); bản ghi khác lấy lại slug cũ thì slug thuộc bản ghi đó. Slug riêng của bản dịch cũng được ghi (0.5.34, `slug_redirects.locale`). Contract `CatalogReader::slugRedirect()`.
  - Sản phẩm ngừng bán (lưu trữ, kể cả mở bằng slug cũ) → **410** `theme::pages.product-gone` (`$name`, `$categoryUrl`, `$suggestedProducts` cùng danh mục), `noindex` (0.5.34, `CatalogReader::discontinuedProduct()`). Slug chưa từng có hoặc bản ghi ẩn → 404.
- Mục tiêu: LCP mobile < 2,5s, CLS < 0,1.
- **Form checkout (0.5.24, stabilization S2 — `Storefront\View\CheckoutForm` dựng `$form` cho `theme::pages.checkout`):**
  - Giá trị từng ô: lần gửi trước (`old`) nếu có; chưa gửi và khách đã đăng nhập → điền sẵn họ tên/SĐT/email từ hồ sơ và người nhận + địa chỉ mặc định trong sổ địa chỉ (tỉnh/phường chọn sẵn, danh sách phường tải sẵn). Báo giá dựng theo đúng giá trị đang hiện (cả địa chỉ điền sẵn). Có từ 2 địa chỉ: ô "Địa chỉ đã lưu" (chỉ hiện khi có JS) điền lại các ô.
  - Tóm tắt lỗi đầu trang (`[data-checkout-errors]`, `role="alert"`): lỗi chung (`business` — tổng đã đổi, hết hàng…) và lỗi từng ô kèm link tới ô; ô lỗi có `aria-invalid` + `aria-describedby`. Lỗi in sẵn trong HTML (trước 0.5.24 lỗi chung chỉ hiện sau khi JS đọc phiên); focus vào tóm tắt khi trang mở.
  - Bấm "Đặt hàng" khi còn ô bắt buộc trống (có JS): báo tại từng ô bằng câu ở `data-required` (cùng câu server trả, `checkout::messages`), đưa khách tới ô đầu tiên, không gửi form. Sửa ô nào thì lỗi của ô đó và dòng tương ứng ở tóm tắt lỗi tắt.
  - Phí giao bằng 0 hiện "Miễn phí" ở checkout và trang đơn (`data-vani-amount` vẫn là 0).
  - Trang đơn: người nhận, địa chỉ và phương thức giao cạnh phần tổng tiền (trang tra cứu không in); mã đơn, số tài khoản, số tiền, nội dung chuyển khoản có nút chép (`partials/copy-button`: `data-copy`, `data-copied`); cuối trang có link tra cứu và "Tiếp tục mua sắm".
  - Trang thanh toán mở quá hạn phiên: bấm "Đặt hàng" không đặt đơn mà đưa về form, giữ thông tin đã điền (`Storefront\Http\ExpiredCheckoutRenderer`). Lỗi 500: trang tĩnh `resources/views/errors/500.blade.php`, không dùng theme, có mã lỗi (correlation id) để tra log.
  - Bố cục checkout một trang (0.5.173): `@section('chrome', 'checkout')` cho layout đầu trang tối giản (`partials/layout/checkout-header`: tên cửa hàng + giỏ, thẳng hai cột của form) và chân trang tối giản (`partials/layout/checkout-footer`: link menu vị trí `checkout` mở tab mới, điện thoại + email cửa hàng, bản quyền), không menu/tìm kiếm/chân trang đầy đủ (slot `vani.storefront.header.*` và `footer.columns` không hiện trên trang này). Trái: Liên hệ, Địa chỉ nhận hàng, Phương thức vận chuyển, Thanh toán (lựa chọn xếp liền khối), Ghi chú, nút "Đặt hàng" + "Quay lại giỏ hàng" (từ `lg`). Phải: tóm tắt đơn trên nền nhạt — ảnh SKU kèm huy hiệu số lượng, phân loại (`quote.lines[].image_url`, `variant_label`), mã giảm giá, các số tiền, tổng kèm mã tiền tệ.
  - Điện thoại: tóm tắt thu gọn trong `<details data-checkout-summary-panel>`, `<summary data-checkout-summary-toggle>` (kèm tổng) ở đầu trang — mở / đóng không cần JS; link `#checkout-summary` ở thanh đáy và popup mã tự mở thì checkout.js mở khung. Máy tính: khung luôn mở (`::details-content`; trình duyệt chưa hỗ trợ thì hiện `<summary>` và checkout.js mở sẵn); thanh đáy cố định (`[data-checkout-bar]`) có tổng + "Đặt hàng". Thanh nằm cuối form để Enter trong ô nhập vẫn bấm "Áp dụng" (tính lại), không đặt hàng.
  - Đổi phường/xã, phương thức giao hoặc thanh toán (có JS) → POST `action=quote` như nút "Áp dụng", thay `[data-checkout-summary]`, `[data-checkout-shipping]`, `[data-checkout-payment]`, `[data-checkout-bar]`, `[data-checkout-summary-toggle]` và `expected_total` bằng bản server vừa render, rồi phát `vani:content-updated` — phí giao theo địa chỉ của plugin hãng vận chuyển luôn khớp tổng khách thấy. Theme con giữ các thuộc tính `data-checkout-*` này.
  - Popup mã giảm giá (0.5.215, có JS): "Áp dụng" / "Bỏ" gửi POST kèm `X-Vani-Checkout-View: voucher` — server gắn hoặc gỡ mã trong giỏ như khi không có JS, trả partial `theme::partials.checkout-quote`; checkout.js đóng popup, thay các vùng trên tại chỗ (không tải lại trang, như trang giỏ) và trả focus về nút mở popup. Mã bị từ chối hiện thông báo `data-voucher-notice` trong tóm tắt. Lỗi mạng/kiểm tra → gửi form thường (tải lại trang). Tính lại khi đổi địa chỉ (`X-Vani-Checkout-View: quote`) vẫn chỉ đọc, không gắn mã đang gõ.
  - Phường/xã: ô `[data-ward-filter]` lọc danh sách của tỉnh đang chọn, gõ không dấu (`đ` → `d`), hiện khi danh sách ≥ 15 mục; còn đúng một kết quả thì tự chọn. Dùng chung cho sổ địa chỉ.
  - Test: `CheckoutFormTest` (điền sẵn, sổ địa chỉ, lỗi giữ giá trị khách gõ, lỗi chung in sẵn trong HTML), `tests/Browser/CheckoutMobileTest` (đặt COD qua thanh đáy, tìm phường không dấu, tính lại khi đổi phường, focus tóm tắt lỗi, chọn địa chỉ đã lưu, áp / bỏ mã trong popup không tải lại trang). Luồng trọn vẹn theo hành vi khách: `tests/Browser/OrderJourneyTest` (tìm → chọn size → giỏ mini → trang giỏ → COD → trang đơn → tra cứu; khách đăng nhập bỏ chọn dòng + mã ở giỏ + huỷ đơn; giá tăng / hết hàng lúc đang thanh toán; bấm đặt hai lần; "Mua ngay" giữ món khác trong giỏ).
- **Đánh dấu số liệu (0.5.49, L46):** view của theme gắn `data-vani-value="<tên>"` (+ `data-vani-amount` số nguyên thô, `data-vani-code` mã trạng thái) cho số liệu chính: `price.min` (+ `data-vani-amount-max`), `price.compare_at`, `price.discount_percent` (thẻ sản phẩm có `data-vani-product="<slug>"`), `in_stock`, `line.total` (+ `data-vani-line`), `cart.selected_subtotal`, `quote.subtotal|discount|shipping_fee|total`, `order.subtotal|discount|shipping_fee|total`, `order.pricing.*`, `order.status`. `BladeApiParityTest` so các giá trị này (và chữ khách thấy) với Storefront API. Theme con override các partial này phải giữ thuộc tính.
- **Ngân sách mobile (0.5.23, `tests/Browser/StorefrontMobileBudgetTest`):** ở màn 375px, các trang chính (trang chủ, danh mục, sản phẩm, tìm kiếm, thương hiệu, giỏ, tra cứu đơn, đăng nhập) phải: không cuộn ngang (danh mục và sản phẩm kiểm thêm ở 320px); mọi `<img>` có `width`/`height`; JS tải lúc mở trang ≤ 64 KB, CSS ≤ 96 KB (chưa nén); trang danh sách và trang sản phẩm không có ảnh `lazy` trong màn hình đầu; không phần tử nào trong màn hình đầu bị ẩn chờ hiệu ứng; chữ trong ô nhập, ô chọn ≥ 16px (nhỏ hơn thì iPhone tự phóng to trang khi chạm) — `app.css` đặt chung cho màn < 1024px và màn cảm ứng, thắng `text-xs`/`text-sm` khai trên ô, kể cả ô của plugin. Số đo 2026-11-18: JS 34 KB (trang sản phẩm 48 KB, thêm PhotoSwipe), CSS 74–79 KB. Theme con hoặc plugin làm vượt ngân sách → test đỏ.
  - **Thẻ sản phẩm** (`partials/product-card`, kiểu lưới): tối đa 5 ô màu từ `colors[]` và "+N"; bấm ô màu thì đổi ảnh và link mở đúng `sku` của màu đó. Nút thêm nhanh hiện khi còn hàng và có giá: `js/quick-add.js` (tải khi bấm) lấy trang sản phẩm, đưa biểu mẫu mua vào ngăn `partials/quick-add-drawer`, nên giới hạn mua, tồn và cách thêm giỏ là một với trang sản phẩm. Phần của plugin trong biểu mẫu không chạy ở ngăn này; khách mở trang chi tiết để dùng.
  - **Dải trượt**: `partials/product-rail` (`$products`, `$label`) hoặc khung `.vani-rail` + `partials/rail-controls` cho nội dung khác. Chỉ cuộn ngang bằng trình duyệt, `js/rail.js` thêm nút và thanh tiến độ; nội dung trong dải hiện mờ dần, không trồi lên. Tiêu đề khối dùng `partials/section-heading` (`$title`, `$links`, `$overline`).
  - Lưới sản phẩm: `theme::partials.product-grid` nhận `$eager` (số ảnh đầu tải ngay, `fetchpriority="high"`); trang danh sách dùng 2 (hàng đầu trên điện thoại).
  - Hiệu ứng hiện dần (`data-vani-motion="rise|fade"`, nhóm `data-vani-motion-stagger` > `data-vani-motion-item`): CSS transition + `IntersectionObserver`, không tải thư viện Motion (trước 0.5.23 tải ~60 KB gzip ở mọi trang có lưới sản phẩm, và ẩn cả nội dung màn hình đầu — kể cả ảnh hero — tới khi tải xong). Phần tử trong màn hình đầu lúc tải trang hiện ngay; phần tử phía dưới hiện khi cuộn tới, các mục so le cùng hàng lệch 45 ms. Không đặt `data-vani-motion` trên phần tử chứa nhóm so le (khung và mục mờ chồng lên nhau) — đặt trên tiêu đề. `prefers-reduced-motion` tắt mọi animation và transition (0.5.241). Theme con/plugin vẫn gọi được `window.vaniLoadVendor('motion')` khi cần animation riêng.

### 5a. Điều hướng tăng cường trên HTML

| Thành phần | Hợp đồng cần giữ khi override theme |
| --- | --- |
| Tìm kiếm | Off-canvas toàn màn hình `#vani-search-drawer` (`<x-theme::drawer>`, nội dung `partials/search-drawer-content`): ô nhập cố định ở trên, phần dưới cuộn. Chưa gõ thì hiện từ khoá phổ biến (Cài đặt `storefront.popular_searches`); gõ từ 2 ký tự thì hiện gợi ý danh mục, sản phẩm (từ `md` là thẻ ảnh), thương hiệu; không có gợi ý thì báo tại chỗ. |
| Danh sách và bộ lọc | `listing.blade.php` dùng chung `drawer.blade.php` trên desktop và mobile. Nút điều khiển `#vani-listing-filters`; bộ lọc nằm trong partial `listing-filters`: mỗi nhóm là `<details open data-filter>` với `<summary class="vani-summary">` (thu gọn được, không cần JS); lọc tại chỗ thì `listing.js` giữ nhóm khách đã thu gọn. Chọn một mục không đóng ngăn: ngăn giữ mở, giữ vị trí cuộn và focus ở mục vừa chọn (`data-filter-option`); trong lúc tải, mục lọc tạm chưa nhận lựa chọn mới. Khách xem kết quả bằng nút "Xem N sản phẩm" (`data-vani-filter-results`) ở chân ngăn; đóng ngăn thì focus về nút Bộ lọc. Danh sách trống có nút bỏ bộ lọc, hoặc xem danh mục khi không có bộ lọc nào. Lưới mặc định có hai cột mobile và bốn cột từ `md`. |
| URL và focus | `js/listing.js` thay `[data-vani-listing]` khi link cùng trang, hủy yêu cầu cũ, cập nhật history và hỗ trợ Back/Forward. Chọn lọc trong drawer trả focus về nút lọc sau khi thay HTML. Link lọc/phân trang và form GET vẫn do server dựng. |
| Tìm kiếm | `js/header.js` điều khiển modal và gợi ý, hủy yêu cầu cũ và trả focus khi đóng. |
| Bộ chọn biến thể | Blade render mỗi trục một hàng và trạng thái ban đầu. `?sku=` chọn đúng SKU, giá, ảnh và trạng thái mua kể cả khi hết hàng. Không có SKU trên URL thì sản phẩm nhiều trục giữ mặc định trục đầu. Một thẻ `script[data-variant-state]` chứa các SKU và chỉ số ảnh, không lặp metadata ảnh trên từng ô chọn. Khi có tương tác, Vue cập nhật các node Blade hiện có, giữ focus và đồng bộ giá, gallery, tồn, nút mua và URL. Island tra tổ hợp trong dữ liệu đã nhúng, không tải lại giá hoặc tồn. Tổ hợp không tồn tại làm bỏ các giá trị không tương thích và trục chỉ còn một giá trị tự được chọn. Form có JavaScript gửi `variant_id` và các trục. Form Blade có thể gửi slug và các trục để máy chủ tìm tổ hợp trước khi xác thực lại giá và tồn trong giỏ. Dữ liệu demo ở `/san-pham/dam-suong-ba-truc-demo-bo-chon`. |
| Giỏ và checkout | `js/cart.js` nhận `html`/`page_html` do Blade render và phát `vani:content-updated` sau khi thay vùng. Khi mất phản hồi thêm hàng, chuyển khách về giỏ để kiểm tra. Checkout giữ cùng `idempotency_key` qua lần gửi lại và đối chiếu `expected_total` với tổng server tính. Storefront API dùng header `Idempotency-Key`. |
| Wishlist | Khách vãng lai lưu ID sản phẩm trong trình duyệt và có thể xem/bỏ món ở `/yeu-thich`. HTML thẻ sản phẩm tuân theo chính sách nhìn giá của Storefront. Khách đã đăng nhập dùng trang tài khoản; thông báo giảm giá lấy giá riêng của khách từ hợp đồng `CustomerProductPrices`. |

`theme::partials.checkout-summary` chứa danh sách dòng quote (ảnh, số lượng, phân loại), dòng mã giảm giá mở popup (0.5.196: `partials.checkout-voucher-dialog`, slot `vani.storefront.voucher.picker` cho ví mã; trang giỏ dùng `partials.cart-voucher` + `partials.cart-voucher-dialog`; giỏ mini `vani-base` không có ô mã, chỉ hiện mức giảm của mã đã gắn) và các số tiền checkout. Giữ `[data-checkout-summary]`, các slot bên trong và `data-vani-value` khi override. Nút đặt hàng ở cuối cột form (từ `lg`) và thanh đáy (điện thoại), không ở khung tóm tắt. `<x-theme::empty-state>` dùng chung cho listing, trang chủ, danh mục, trang giỏ và giỏ mini. Link tiếp tục mua ở giỏ mini giữ `data-cart-close`.

Storefront khai báo nhóm middleware qua `StorefrontRouteMiddleware`. Shared dùng nhóm API khi nạp route module. Extension dùng các nhóm API, trang plugin và tài khoản, theo thứ tự middleware và quy tắc cache do Storefront định nghĩa.

### 5c. Thành phần UI (lớp `vani-*`, `<details>`, Basecoat)

Kế hoạch: [.ai/plans/2026-12-10-ui-basecoat.md](../../.ai/plans/2026-12-10-ui-basecoat.md) (0.5.209–0.5.213).

- **Toast (0.5.241):** `window.vani.toast.show(message, type, duration)` (`success|error|warning|info`) hiện một thông báo giữa màn hình, trên cả drawer / modal; `message` là chữ thuần. Giao diện: `<x-theme::toast>`. `queue(…)` chờ thông báo đang hiện đóng xong.
  Plugin chọn cách theo nơi sinh ra thông báo:

  | Trường hợp | Cách làm |
  | --- | --- |
  | Câu biết trước, hiện từ JS | Khai báo trong `boot()`: `$this->storefrontToast('added', 'vani-wishlist::storefront.added')`; JS phát `document.dispatchEvent(new CustomEvent('vani:toast', { detail: { id: 'vani.wishlist:added', params: {} } }))`. `:name` trong câu lấy từ `params.name` |
  | Gửi form rồi chuyển trang | `->with('status', __('…'))`, không cần JS |
  | Câu do server trả về trong JS (lỗi API) | `window.vani.toast.show(error.message, 'error')` |
- **Nguồn quét Tailwind:** khai ở đầu `css/app.css` (view, JS của theme và plugin, `Infrastructure/*.php` của plugin), không tự dò cả project. Viết class Tailwind ở chỗ khác thì thêm `@source`.
- **Lớp `vani-*` là API giao diện cho plugin và theme con** (định nghĩa trong `css/app.css` bằng `@apply`, chỉ sinh CSS cho lớp có thật). Giữ tên; đổi / gỡ lớp → ghi CHANGELOG-extension. `ThemeUiConventionsTest` đỏ khi plugin dùng lớp `vani-*` mà theme không định nghĩa.

  | Lớp | Dùng cho |
  | --- | --- |
  | `vani-button-primary` | Nút chính chữ hoa (thêm giỏ, đặt hàng, thanh toán) |
  | `vani-button-secondary` | Nút phụ viền màu chính, chữ hoa (mua ngay) |
  | `vani-button` | Nút đặc gọn (form tài khoản, tra cứu đơn, đổi trả, áp mã) |
  | `vani-button-outline` | Nút viền (bộ lọc) |
  | `vani-button-xs`, `vani-button-sm`, `vani-button-lg`, `vani-button-xl` | Cỡ nút, dùng cùng một lớp biến thể ở trên. Cỡ `xs` và `sm` cao tối thiểu 28 và 32 px trên màn hình từ 768 px dùng chuột, hoặc 44 px trên màn hình nhỏ và thiết bị cảm ứng. `lg` và `xl` cao tối thiểu 48 và 56 px. |
  | `vani-button-wide` | Nút rộng tối thiểu 10 rem khi khung chứa đủ chỗ. |
  | `vani-input` | Ô nhập / chọn / văn bản của form tài khoản, tra cứu, đổi trả (checkout: `vani-checkout-input`); `aria-invalid="true"` → viền đỏ |
  | `vani-field-label`, `vani-field-label-checkout`, `vani-field-hint`, `vani-field-error` | Nhãn, gợi ý, lỗi của trường form |
  | `vani-alert`, `vani-alert-success`, `vani-alert-error`, `vani-alert-warning`, `vani-alert-info` | Khung thông báo và màu theo loại (thông báo trang, toast dùng chung lớp màu) |
  | `vani-empty-state` | Khung trạng thái trống |
  | `vani-page-title`, `vani-page-subtitle` | Tiêu đề trang và dòng phụ |
  | `vani-button-danger` | Nút đỏ cho thao tác không hoàn tác (xoá tài khoản, huỷ đơn) |
  | `vani-badge` | Badge đếm (số món giỏ, số yêu thích, số lượng dòng) — vị trí, màu khác thêm utility |
  | `vani-summary` | `<summary>` dạng hàng: ẩn marker, `[data-chevron]` bên trong xoay khi `<details>` mở |
  | `vani-text-link`, `vani-overline`, `vani-prose`, `vani-bottom-nav-*`, `vani-carousel*`, `vani-catalog-banner*`, `vani-editorial-title` | Như trước |

  Utility thêm sau lớp thắng lớp (lớp nằm ở `@layer components`): `vani-button py-1.5 text-sm`, `vani-badge bg-slate-600`.
- **Component Blade của theme** (0.5.232): `<x-theme::tên>` là view `theme::components.tên` (`Blade::anonymousComponentNamespace`), tìm theo chuỗi theme như mọi view `theme::` — theme con đặt `views/components/tên.blade.php` để thay một component cho mọi trang của theme cha. View theme dùng component thay vì viết lại lớp; plugin vẫn dùng lớp `vani-*`.

  | Component | Tham số |
  | --- | --- |
  | `<x-theme::button>` | `variant` (`default`, `primary`, `secondary`, `outline`, `danger`, `link`), `size` (`xs`, `sm`, `md` mặc định, `lg`, `xl`), `width` (`auto` theo nội dung, `wide` tối thiểu 10 rem, `full` toàn hàng, `responsive` toàn hàng dưới 768 px và theo nội dung từ 768 px). `block` ưu tiên chiều rộng toàn hàng. `href` render `<a>`, `type` mặc định là `button`. Thuộc tính khác (`name`, `data-*`, `disabled`, `class`) chuyển nguyên vào thẻ. |
  | `<x-theme::field>` | Khung trường: `for` (id ô), `label`, `error` (khoá lỗi, chuỗi hoặc mảng, mặc định = `for`), `hint`, `required` (dấu *), `variant` (`default`, `checkout`); slot `aside` cạnh nhãn. Lỗi in `<p id="{for}-error" role="alert">`, gợi ý `{for}-hint`. |
  | `<x-theme::input>`, `<x-theme::select>`, `<x-theme::textarea>` | Ô nhập trong `field`: nhận `for` / `error` / `hint` / `variant` của trường (`@aware`) để gắn `aria-invalid`, `aria-describedby` và lớp `vani-input` (checkout: `vani-checkout-input`). |
  | `<x-theme::select>` | Slot nhận `<option>` hoặc `<optgroup>`. Dùng `bare` khi cần tự đặt lớp bố cục của ô chọn. Trình duyệt hỗ trợ `appearance: base-select` hiển thị dropdown theo theme. Các trình duyệt khác dùng bộ chọn của hệ thống. |
  | `<x-theme::checkbox>` | Ô tích có nhãn (slot), `checked`. |
  | `<x-theme::quantity>` | Bộ tăng / giảm số lượng (lớp `vani-quantity*`): `id`, `name`, `value`, `min`, `max`, `label` (nhãn ẩn), `step` (thuộc tính nút: `data-quantity-step` mặc định — `js/quantity.js` đổi giá trị ô; trang giỏ `data-cart-step`). Thuộc tính khác vào ô nhập. |
  | `<x-theme::page-title>` | `title` (h1, lớp `vani-page-title`); slot mặc định là dòng phụ (`vani-page-subtitle`), slot `actions` cùng hàng bên phải. Trang có tiêu đề kiểu riêng (trang chủ, danh mục, sản phẩm, giỏ, lỗi) không dùng. |
  | `<x-theme::footer-section>` | Cột chân trang: `title`, `as` (`div` mặc định, `nav`). Điện thoại là accordion đóng sẵn, từ `md` luôn hiện. Cột plugin ở slot `vani.storefront.footer.columns` dùng component này để cùng kiểu. |
  | `<x-theme::account-layout>` | Khung trang tài khoản: `theme::partials.account-menu` + `<section>` nội dung; `narrow` giới hạn `max-w-lg` cho trang form. Trang tài khoản của plugin dùng component này. |
  | `<x-theme::alert>` | Khung thông báo: `type` (`success`, `error`, `warning`, `info`), `as` (thẻ bọc, mặc định `div`); role mặc định `alert` (error) / `status` (success), truyền `role` để đổi. |
  | `<x-theme::modal>` | `<dialog class="vani-modal">` có thanh tiêu đề và nút đóng: `id`, `title`; slot là nội dung. Mở bằng `data-vani-modal-open="<id>"`; thuộc tính khác (class, `data-*`, `data-vani-modal-autoopen`) vào `<dialog>`. Plugin dùng cho popup (vd. bảng size). |
  | `<x-theme::drawer>` | `<dialog class="vani-drawer">`: `id`, `title`, `header` (false: nội dung tự dựng tiêu đề `id="<id>-title"` và nút `data-vani-drawer-close`), `close-attributes` (thuộc tính cho nút đóng); slot là nội dung. |
  | `<x-theme::icon>` | Biểu tượng Lucide (đóng, mũi tên, dấu tích, phát video…): `name` theo tên Lucide, cỡ mặc định `size-5`, đổi bằng `class`. SVG nội tuyến nên dùng được trong `<template>` và HTML thay bằng JS; không gõ ký tự × › ✓ làm biểu tượng. Dãy sao theo điểm: lớp `vani-stars` với `style="--stars: 90%"`. |
  | `<x-theme::empty-state>` | Trạng thái trống: `message`, `action-url` + `action-label` (link), hoặc slot thay link. Lớp `vani-empty-state`. |
  | `<x-theme::error-state>` | Trang lỗi (`resources/views/errors/*`): `code`, `title`, `message`; slot `icon` (SVG), slot mặc định là các nút. |
  | `<x-theme::error>` | Lỗi không gắn với ô (`business`, nhóm lựa chọn): `name` (chuỗi hoặc mảng); slot in sau thông báo. |

  `theme::partials.checkout-button` nhận `size` và `block` (thay `class`).
- **Mở / đóng dùng `<details>` gốc** (không cần JS): tóm tắt đơn checkout (điện thoại), menu trang tài khoản (điện thoại), cột chân trang (điện thoại), nhóm bộ lọc danh sách. Khung luôn mở trên màn rộng dùng `::details-content` (ngoài layer, trong `@supports`); trình duyệt chưa hỗ trợ thì `<summary>` vẫn hiện và JS mở sẵn.
- **Basecoat** 1.4.5 (MIT, gói npm `basecoat-css`, ghim bản trong `package.json`): **chỉ JS, không dùng CSS** của Basecoat. `js/app.js` import lõi `basecoat-css/basecoat` rồi component; lõi tự khởi tạo phần tử có lớp móc, kể cả HTML dựng lại sau (`MutationObserver`). Hiện dùng `navigation-menu` cho menu chính máy tính (`partials.menu`). Lớp móc (`navigation-menu`, `[data-popover]`…) chỉ để JS tìm, không có rule CSS; trạng thái hiện / ẩn theo `aria-hidden` bằng utility. Plugin không dùng lớp móc hay `window.basecoat` (`ThemeUiConventionsTest`).
- **Thêm component Basecoat:** chỉ khi hành vi phím / ARIA chưa có bằng phần tử gốc (`<details>`, `<dialog>`) và JS hiện có. Import component trong `app.js` sau lõi, đo JS (ngân sách `StorefrontMobileBudgetTest`: JS 64 KB, CSS 96 KB chưa nén), test trình duyệt cả có và không JS. Không dùng `dropdown-menu` cho danh sách link (là widget `role="menu"`, gắn `aria-hidden` khi đóng). Nâng bản: `npm install --save-exact basecoat-css@<bản>`, đọc changelog, chạy `MainMenuTest`.

### 5b. Ảnh sản phẩm và đo lượt xem

- Ảnh bìa CMS, banner danh mục desktop và logo thương hiệu lấy `srcset` từ các bản thu nhỏ khi có. Ảnh gốc storefront nhận cũng nằm dưới `/cache/` (bản đã thu vừa khung, bỏ EXIF — 0.5.144); chỉ video và chuyển hướng dự phòng khi xử lý ảnh lỗi dùng `/storage/media/…`, phụ thuộc link `public/storage` đến `storage/app/public` khi dùng disk `public`. URL `/cache/` được cấu hình riêng ở web server. [Runbook production](../18-operations/production.md)
- PDP gửi `product_id` và `viewer_id` qua `POST /api/storefront/v1/products/views`. Theme tạo mã ngẫu nhiên và lưu trong trình duyệt với thời hạn sử dụng 24 giờ. Beacon có phiên web cùng nguồn dùng mã này để lọc trùng mỗi sản phẩm trong 30 phút. Khi thiếu mã hợp lệ, endpoint dùng phiên có cookie hoặc IP và User-Agent. [OpenAPI Storefront](../api/openapi/storefront-v1.json)
- HTML cache CDN có thể phục vụ đồng nhất cho khách vãng lai và thành viên. Beacon gửi sau khi trang hiện có thể nhận diện thành viên từ phiên web cùng nguồn. `ProductViewed` chỉ phát khi lượt xem được tính và dùng `customerId = null` với khách vãng lai. Core không lưu lượt xem; plugin `vani.product-views` nghe event để đếm (0.5.183).

## 6. Kiểm thử

- Arch test: namespace controller storefront không dùng `Persistence`/`Domain` (chỉ dùng Application).
- Test snapshot HTML tối thiểu cho các trang chính; E2E luồng mua ([testing](../17-testing/testing.md)).
- Test theme fallback: theme con thiếu view thì dùng view của `vani-base`.
- Test trang brand: chỉ hiện sản phẩm của brand; brand ẩn → 404.
- Test slot: listener plugin ném lỗi → trang vẫn render, phần tử khác vẫn có; plugin tắt → không hiện.
- Nghiệm thu theme: `tests/Browser/StorefrontAcceptanceTest` mở mọi trang trên dữ liệu `DemoSeeder` ở 390/768/1024/1440px (mã HTTP, lỗi JS, tràn ngang, ảnh hỏng, khoá dịch lộ, trùng id, header một hàng, axe mức nghiêm trọng) và một lượt mua. Trang mới của theme thêm vào danh sách trong test.
- `StorefrontMobileBudgetTest`, `StorefrontHeaderTest`, `StorefrontCartTest` và `CheckoutMobileTest` kiểm trải nghiệm browser. `PublicPageCacheTest`, `ProductViewsTest`, `StoreContentsTest` và `BladeApiParityTest` kiểm riêng tư HTML, beacon, lịch thông báo và đối chiếu số tiền. [Kế hoạch nghiệm thu production](ke-hoach-production.md)
