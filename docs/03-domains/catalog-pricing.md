# Catalog & Pricing

> Trạng thái: **Partially Implemented** (slice 1). Context: Catalog, Pricing ([bounded-contexts](../02-architecture/bounded-contexts.md)).
>
> **Định hướng [ADR-028](../19-adr/ADR-028-single-store-brand-as-catalog.md)**: một catalog cho cả cửa hàng; **brand là thực thể của Catalog** (§1.1). Bảng dưới đây tóm tắt các phần của Catalog và Pricing.
>
> | Phần | Trạng thái |
> |---|---|
> | Brand là thực thể catalog (`brands`, `brand_translations`, `products.brand_id` tuỳ chọn), Admin `/catalog/brands`, Storefront API `/brands` + lọc/facet `brand`, snapshot trên dòng đơn | Implemented (trang native `/thuong-hieu/{slug}`: slice 12b) |
> | Danh mục (một cây cho cả cửa hàng): `parent_id` + materialized `path` (`/12/57/`), tối đa **5 cấp**, di chuyển kéo theo cả cây con, chặn chuyển vào cây con của chính nó, không xoá danh mục còn con, `lock_version`, bản dịch vi/en + SEO, ảnh | Implemented |
> | Thuộc tính spec/internal, kiểu `select`/`multiselect`/`text`/`boolean`, giá trị có bản dịch; sửa giá trị giữ nguyên id theo `code` | Implemented |
> | Loại tuỳ chọn biến thể dùng chung ([ADR-045](../19-adr/ADR-045-flexible-variant-options.md), 0.4.25–0.4.28): Màu, Size là hai loại có sẵn, thêm được Chất liệu, Dung tích…; mỗi sản phẩm 1–3 trục; ảnh theo SKU; lọc danh mục `opt[<mã>]`; giỏ/đơn chụp `variant_options` | Implemented |
> | Media: thư viện dùng chung, khử trùng lặp theo SHA-256 + `mediables` (gắn đa hình theo `role`); disk `VANI_MEDIA_DISK` | Implemented |
> | Thư viện ảnh dùng chung `/{admin}/media` (2026-10-08): thư mục ảo `media_folders` + `media.folder` (slug, lồng tối đa 4 cấp, đổi tên kéo theo con, chỉ xoá thư mục rỗng), tải lên/kéo thả (jpg/png/webp ≤ 10 MB, 20 ảnh/lần), tìm theo tên mọi thư mục, sắp xếp, đổi tên hiển thị, chuyển thư mục, xoá chỉ ảnh không còn dùng (kèm file gốc + bản thu nhỏ). Modal chọn ảnh `MediaPicker` (`resources/js/admin/Components/Media`) ở ảnh SKU và ảnh danh mục. Quyền `media.view` (xem/chọn), `media.manage` (ghi) | Implemented |
> | Product (mã `product_code`, slug, trạng thái, khung giờ hiển thị, bản dịch, danh mục + danh mục chính, thuộc tính), bộ sưu tập thủ công hoặc tự động theo điều kiện. Tên bảng/model `Style` đổi thành `Product` ở 0.5.89 ([ADR-050](../19-adr/ADR-050-product-replaces-style.md)) | Implemented (slice 2; automatic collections 2026-11-30) |
> | Tìm kiếm: `ProductSearch` (truy vấn SQL trên read model `product_listing` + `product_facet_values` từ 0.5.90 — tìm không dấu qua `products.search_text` (FULLTEXT ngram trên MySQL), lọc danh mục gồm danh mục con, loại tuỳ chọn biến thể, thuộc tính, giá; facet). Dự án chỉ tìm bằng SQL: plugin `vani.search-meilisearch` gỡ 2026-11-12, extension point `SearchProvider` + `vani:search:reindex` gỡ ở 0.5.63. Đo 10.000 sản phẩm / 50.000 SKU: 5–16 ms mỗi truy vấn.
> | **Nhập/xuất file sản phẩm** (mỗi SKU một dòng, xem trước rồi áp dụng): xuất 10.000 sản phẩm / 50.000 SKU ≈ 6 s, số truy vấn không tăng theo số sản phẩm; nhập tối đa `ProductFile::MAX_ROWS` = 60.000 dòng (file tới 20 MB) — xem trước 50.000 dòng ≈ 3 s; quá 200 sản phẩm ghi được thì áp dụng **chạy nền** theo lô 100 sản phẩm (`ApplyProductImportChunkJob`, `Shared\Support\BulkRun`, cần queue worker `default`), trang danh sách hiện tiến độ và lỗi (0.5.63).
> | Variant/SKU (tổ hợp giá trị tuỳ chọn, SKU/barcode duy nhất, sinh ma trận), bảng giá cấp cửa hàng (có thể gắn nhóm khách), `PricingStrategy` `price_list_priority`, `price_history` | Implemented (slice 3) |
> | Giá thành viên theo nhóm khách (0.3.35): bảng giá gắn `customer_group_id` (loại `member` bắt buộc), `PricingContext.customerId` → `PriceResolver` tự tra nhóm qua `Pricing\Contracts\CustomerGroupDirectory` (module Customer cung cấp); giỏ/checkout của khách đăng nhập tính giá nhóm; trang công khai (cache) hiện giá chung, giá thành viên qua `GET /api/storefront/v1/me/prices` (JS của theme gọi bằng phiên cùng nguồn, ADR-044) | Implemented |
> | Nhập giá từ file `.xlsx`/`.csv` vào bảng giá: xem trước rồi áp dụng (`PriceListController::import`, `applyImport`) | Implemented |
> | Bộ sưu tập tự động | Implemented (2026-11-30; điều kiện mở rộng 2026-12-16): danh sách điều kiện (danh mục gồm danh mục con, thương hiệu, giá trị thuộc tính, mã lọc tuỳ chọn, sản phẩm mới trong N ngày), khớp tất cả/bất kỳ, tuỳ chọn chỉ còn hàng, thêm/loại tay theo mã; chỉ sản phẩm active. Khoảng giá theo giá bán thật (2b). |
> | Resize ảnh: tạo bản thu nhỏ khi có request đầu tiên. Admin cấu hình bề rộng chung, bề rộng và tỉ lệ ảnh sản phẩm, kích thước tự tạo và kích thước do plugin khai báo. Xem [§4](#4-nội-dung--media) | Implemented |

## 1. Mô hình sản phẩm

Sản phẩm có 1–3 trục tuỳ chọn chọn từ danh mục loại dùng chung ([ADR-045](../19-adr/ADR-045-flexible-variant-options.md)); SKU là một tổ hợp giá trị. Thời trang dùng hai trục Màu × Size; hàng khác dùng trục khác (Dung tích, Chất liệu) hoặc một SKU không trục.

```mermaid
erDiagram
    BRAND |o--o{ PRODUCT : "thương hiệu"
    PRODUCT ||--o{ PRODUCT_OPTION : "1–3 trục"
    OPTION_TYPE ||--o{ PRODUCT_OPTION : "loại"
    OPTION_TYPE ||--o{ OPTION_VALUE : "giá trị"
    PRODUCT ||--o{ PRODUCT_OPTION_VALUE : "giá trị dùng, thứ tự"
    PRODUCT ||--o{ VARIANT : "SKU"
    VARIANT ||--o{ VARIANT_OPTION_VALUE : "tổ hợp"
    VARIANT ||--o{ MEDIA : "ảnh theo SKU"
    PRODUCT }o--o{ CATEGORY : "thuộc"
    PRODUCT }o--o{ COLLECTION : "thuộc"
    PRODUCT ||--o{ PRODUCT_ATTRIBUTE_VALUE : "chất liệu, form..."
    VARIANT ||--o{ PRICE : "theo bảng giá"
    VARIANT ||--o{ STOCK_LEVEL : "theo location"
```

| Thực thể | Định nghĩa | Ví dụ |
|---|---|---|
| **Product** (sản phẩm, mẫu) | Sản phẩm mà khách nhìn thấy, 1 trang PDP. Mã `product_code` (bảng `products`) | `LM24FW-SH012` Áo sơ mi lụa |
| **Option type / value** | Loại tuỳ chọn dùng chung và giá trị của nó; sản phẩm chọn 1–3 loại làm trục | Màu: Trắng ngà; Size: M |
| **Variant (SKU)** | Đơn vị bán & tồn kho nhỏ nhất = một tổ hợp giá trị (`variants.option_key`). Có `sku`, `barcode` (EAN/GTIN), ảnh riêng | `LM24FW-SH012-IVR-M` |
| **Brand** | Thương hiệu của sản phẩm (tuỳ chọn); có trang riêng, logo, mô tả, SEO | Lumière, Urbanx |
| **Size Chart** | Bảng size theo loại hàng, có thể riêng theo brand (plugin `vani.size-chart`) | Bảng size áo nữ Lumière |

- Sản phẩm **không có biến thể** (túi, phụ kiện) có 0 trục và 1 SKU.
- **Set bán một SKU** ([ADR-059](../19-adr/ADR-059-set-sku-components.md), *Implemented*): biến thể có `variant_components` là set; tồn tính theo món. Món khai ở thẻ "Set gồm các món" của trang sửa sản phẩm: chọn món một lần, SKU cùng cỡ/màu được điền sẵn theo giá trị tuỳ chọn chung, món còn nhiều SKU phù hợp thì để trống cho nhân viên chọn; SKU đang bán phải đủ mọi món. **Giá:** nhập tay, hoặc tự tính = tổng giá niêm yết các món − X% (làm tròn nghìn, giá gạch ngang = tổng giá mua lẻ), ghi vào bảng giá `base` và tự tính lại khi giá niêm yết của món đổi; món thiếu giá thì giữ giá cũ; giá sale của món không kéo theo giá set. Giá tự tính không sửa tay được ở ma trận, đổi giá hàng loạt bỏ qua. **Khối lượng:** SKU set không nhập khối lượng thì cộng từ các món. Trang sản phẩm và Storefront API (`variants[].components`) liệt kê món theo biến thể; món của sản phẩm đang ẩn vẫn hiện tên, không có link. Giỏ, trang thanh toán và trang đơn in món dưới dòng set, số lượng của cả dòng (`lines[].components` ở API): giỏ và báo giá theo khai báo hiện tại, đơn theo bản chụp lúc đặt. Nhân bản chép cả các món. **File sản phẩm:** cột "Món trong set" (`SKU x 2 | SKU x 1`) và "Giảm giá set (%)"; ô trống giữ nguyên, `-` để bỏ. Món và set nằm cùng một file được, thứ tự dòng tuỳ ý: món của set ghi sau khi mọi sản phẩm đã có SKU (file lớn: `ApplyProductImportSetsJob` chờ các lô khác). **Báo cáo:** `OrderStatistics::stockUnitSales` đếm lượng bán theo món, gồm cả bán trong set; trang sản phẩm của món có thẻ "Bán trong set". Doanh thu, lợi nhuận gộp, "đã bán N" và sản phẩm bán chạy vẫn tính theo SKU khách mua.
- **Dữ liệu hải quan** ([ADR-061 §8](../19-adr/ADR-061-cross-border-markets.md), *Implemented*): `products.hs_code`, `origin_country`, `customs_description`, nhập ở form sản phẩm, điền hàng loạt ở danh sách hoặc bằng ba cột trong file sản phẩm (ô trống giữ nguyên). Mã HS và mô tả chỉ có khi cửa hàng có tiền tệ thứ hai; **nước xuất xứ luôn có** vì là nội dung nhãn hàng hoá. Set dùng dữ liệu của chính sản phẩm set.
- **Nhãn hàng hoá** (NĐ 43/2017, 111/2021): khung thông số ở trang sản phẩm hiện xuất xứ và các thuộc tính loại `spec` (chất liệu, cách giặt…); API trả `origin_country {code, name}`. Sản phẩm chưa có xuất xứ hoặc chưa có thuộc tính nào khách xem được thì báo ở mục "Thiếu dữ liệu" của danh sách và form, không chặn đăng bán. Hệ thống không biết thuộc tính nào là chất liệu nên không kiểm được riêng mục đó.
- **Combo giảm giá** (mua đủ áo + quần thì giảm): plugin `vani.bundles` — đơn vẫn có từng món, khách chọn cỡ từng món.
- Trạng thái sản phẩm: `draft` → `active` → `archived`; lịch hiển thị `published_from/to`.
- **Xoá sản phẩm** (Admin, một hoặc hàng loạt; quyền `catalog.manage`): mọi trạng thái, nhưng **chỉ khi chưa SKU nào đã phát sinh** ở
  bất kỳ nhà cung cấp `VariantUsage` nào — đơn hàng, đổi trả, giỏ, tồn/giữ hàng, bảng giá ngoài niêm yết, dữ liệu plugin (cùng luật
  với tắt ô ma trận, [variant-matrix §3.2](variant-matrix.md#32-lưu-cùng-request-và-transaction-với-form-sản-phẩm)). Đã phát sinh →
  từ chối (lỗi `catalog.product_has_history`, báo SKU và loại lịch sử), dùng "Ngừng bán". Kiểm tra lại trong transaction xoá; xoá
  thì nhà cung cấp `release()` dữ liệu phụ thuộc (giá niêm yết, dòng tồn bằng 0), ghi audit `catalog.product.deleted`, phát
  `ProductArchived`. Xoá hàng loạt bỏ qua sản phẩm đã phát sinh và báo số bỏ qua.

### 1.1 Brand

Brand là nhóm sản phẩm theo thương hiệu, **không** là phạm vi dữ liệu ([ADR-028](../19-adr/ADR-028-single-store-brand-as-catalog.md)):

- `brands(code, slug, logo_media_id, status, position, lock_version)` + `brand_translations(brand_id, locale, name, description, meta_title, meta_description)`; `products.brand_id` (nullable, `RESTRICT`, mỗi sản phẩm tối đa một brand). Slug dùng chung giữa các locale. Logo lấy từ Thư viện ảnh; cột file cũ `logo_path` đã xoá ở 0.5.145.
- Dùng cho trang `/thuong-hieu/{slug}`, facet tìm kiếm, menu, rule khuyến mãi "thuộc brand", báo cáo, snapshot trên dòng đơn.
- Không ảnh hưởng giá, tồn, quyền, cấu hình. Ẩn brand chỉ ẩn trang brand, không ẩn sản phẩm.

## 2. Thuộc tính

| Loại | Dùng cho | Ví dụ |
|---|---|---|
| **Option axis** (loại tuỳ chọn, ADR-045) | Tạo variant — 1–3 trục mỗi sản phẩm | Màu, Size, Chất liệu, Dung tích |
| **Spec attribute** | Hiển thị + lọc | Chất liệu, Form dáng, Cổ áo, Độ dày, Mùa |
| **Internal attribute** | Vận hành, không hiển thị | Nhà cung cấp, Mã ERP, Nhóm thuế |

- **Loại tuỳ chọn** (`option_types`): mã, tên theo ngôn ngữ, kiểu hiển thị (`swatch` ô màu | `button` nút | `dropdown` danh sách), "lọc được" ở danh mục, thứ tự. Giá trị (`option_values`): mã, tên theo ngôn ngữ, thứ tự, `group` (vd. hệ size VN/US/EU, chữ/số) và — với loại ô màu — `hex` + `family` (nhóm lọc chuẩn: Trắng, Đen, Be, Xanh…; "Trắng ngà" thuộc nhóm Trắng).
- **Màu** (`color`, ô màu) và **Size** (`size`, nút) là hai loại có sẵn; sản phẩm không có màu/size (phụ kiện một cỡ, mỹ phẩm theo dung tích) chọn loại khác hoặc một trục.
- Sản phẩm chọn 1–3 loại làm trục (`product_options`) và giá trị dùng, có thứ tự riêng (`product_option_values`); SKU là một tổ hợp giá trị (`variant_option_values`, khoá `variants.option_key`). Ảnh riêng gắn theo SKU (có thể áp một bộ ảnh cho mọi SKU cùng màu). Bộ ảnh chung gắn với sản phẩm và dùng khi SKU chưa có ảnh riêng.
- Thuộc tính và loại tuỳ chọn khai báo **một lần cho cả cửa hàng** (Admin → Catalog → Tuỳ chọn biến thể).

## 3. Danh mục, bộ sưu tập, merchandising

- **Category**: **một cây** cho cả cửa hàng (dùng `parent_id` + đường dẫn materialized `path`), chứa sản phẩm của mọi brand. Duyệt theo brand dùng trang brand + bộ lọc, không dùng cây riêng. Đổi danh mục cha cập nhật `parent_id`, `path`, `depth` của cả cây con trong một transaction (`path` là nguồn đúng). Xoá danh mục đang là **danh mục chính** của sản phẩm thì danh mục chính chuyển sang danh mục còn lại của sản phẩm (id nhỏ nhất, như gỡ danh mục hàng loạt); không còn danh mục nào thì để trống.
- **Collection**: tập hợp thủ công hoặc tự động. Điều kiện tự động (`collections.rules`, `CollectionRules`) là `{match, conditions, in_stock_only, include, exclude}`, đánh giá trên read model trang danh sách — cùng dữ liệu với bộ lọc Admin/storefront:
  - `category` (gồm danh mục con; chuyển nhánh cây thì thành viên theo cây mới), `brand`, `attribute` (giá trị thuộc tính select), `option` (mã lọc của tuỳ chọn trên SKU đang bán — màu theo nhóm màu như khách lọc; lưu theo id loại tuỳ chọn), `new_within_days` (sản phẩm tạo trong 1–365 ngày), `price` (giá bán thấp nhất trong khoảng `min`–`max`, xem dưới); mỗi điều kiện khớp bất kỳ giá trị đã chọn, tối đa 10 điều kiện;
  - `match`: `all` (khớp mọi điều kiện) hoặc `any` (ít nhất một);
  - `in_stock_only`: mặc định tắt — giữ cả sản phẩm hết hàng để bộ sưu tập không nhảy theo tồn; bật thì "còn hàng" đổi (Inventory ghi `in_stock`) cập nhật thành viên ngay;
  - `include`/`exclude`: mã sản phẩm thêm/loại tay (tối đa 500 mỗi bên, lưu id), ưu tiên hơn điều kiện; một mã không được nằm ở cả hai.

  - Khoảng giá dùng **giá bán thật**: `product_listing_prices.sale_price_min` (một dòng mỗi cặp sản phẩm–tiền tệ, [ADR-061](../19-adr/ADR-061-cross-border-markets.md)) = giá `PriceResolver` cho khách vãng lai lúc này (gồm bảng giá sale/chiến dịch đang chạy và còn suất), thấp nhất trong các SKU đang bán; sản phẩm chưa có giá không khớp. Pricing ghi qua `ListPrices::setSaleMinimums` khi giá đổi, khi sản phẩm được dựng lại, tại mốc lịch bảng giá (`vani:pricing:sync-sale-prices` chạy mỗi phút, chỉ tính lại sản phẩm có giá trong bảng giá vừa qua mốc bắt đầu/kết thúc hoặc mở/đóng của lịch tuần) và khi suất giá hết/mở lại. Giá thành viên và khuyến mãi giỏ hàng không tính. Bộ lọc, sắp xếp và khoảng giá của trang danh sách (storefront, Storefront API) cũng dùng cột này theo tiền tệ đang xem; bộ sưu tập chỉ xét tiền tệ cửa hàng (từ 2026-12-17; trước theo giá niêm yết `list_price_min`).

  Chỉ sản phẩm `active` khớp điều kiện. Thay điều kiện thì Catalog tính lại cả bộ sưu tập; dữ liệu sản phẩm đổi (dựng lại read model, giá bán, còn hàng) thì chỉ bộ sưu tập có điều kiện dùng trường đã đổi được tính lại cho sản phẩm đó — đổi trạng thái hoặc sản phẩm mới thì mọi bộ sưu tập; sửa tên, mô tả, ảnh không chạm bộ sưu tập nào (`CollectionRules::refreshChanged`). Cập nhật `collection_product` và read model; `vani:catalog:refresh-collections` (hằng ngày 03:20; `--all` cho mọi bộ sưu tập tự động) đưa sản phẩm quá hạn "mới" ra. Xoá danh mục/thương hiệu/giá trị thuộc tính/loại tuỳ chọn gỡ id khỏi điều kiện (tăng `lock_version`); nếu điều kiện chỉ còn giá trị đó thì không cho xoá — bộ sưu tập sẽ âm thầm nới ra — mà báo tên bộ sưu tập cần sửa trước. Mã lọc của tuỳ chọn đổi (đổi mã hoặc nhóm màu của giá trị, đổi kiểu hiển thị của loại, xoá giá trị): mã không còn giá trị nào mang được thay bằng mã mới của các giá trị từng mang nó, hoặc gỡ khỏi điều kiện khi giá trị bị xoá; điều kiện hết mã thì chặn thao tác như trên. Dùng cho landing page và campaign.

  Form Admin: mỗi điều kiện một khối (chọn loại rồi giá trị), ô "Sản phẩm phải khớp" chỉ hiện khi có từ hai điều kiện, luôn còn ít nhất một điều kiện. Xem trước tự chạy khi mọi điều kiện đã nhập đủ (sau khi ngừng gõ ~0,6 s; kết quả cũ mờ đi trong lúc tải lại), hiện số sản phẩm khớp và 20 mã đầu. Lỗi của từng điều kiện hiện ngay tại điều kiện. Chuyển bộ sưu tập thủ công sang tự động: mã sản phẩm đang có được chép sang "Luôn thêm" để không mất sản phẩm. Trang sửa có liên kết tới danh sách sản phẩm lọc theo bộ sưu tập.
- **Ảnh bìa**: danh mục và bộ sưu tập có thể chọn thêm ảnh mobile trong form Admin. Storefront API kèm `responsive_image` khi cặp ảnh phân giải được. Header StoreContents dùng cặp này khi hiển thị ảnh bìa.
- **Merchandising**: ghim vị trí sản phẩm, sắp xếp theo doanh số/tồn/mới; ẩn sản phẩm hết size chủ lực.
- **Taxonomy Google/Meta**: ánh xạ category → `google_product_category` để xuất feed quảng cáo.

## 4. Nội dung & media

- Nội dung dịch được (tên, mô tả, hướng dẫn giặt, SEO) lưu `product_translations(locale, ...)`.
- Ảnh gốc lưu trên disk cấu hình bằng `VANI_MEDIA_DISK`. Mặc định dùng disk `public`, production có thể dùng S3-compatible. Bảng `media` khử trùng lặp theo SHA-256. Bảng `mediables` liên kết ảnh với SKU, danh mục và các nội dung khác.
- Thư viện ảnh dùng chung `MediaField` và `MediaPicker` để chọn theo ID ảnh. Mở **Admin → Thư viện ảnh → Kích thước ảnh** để xem cấu hình với quyền `media.view`. Quyền `media.manage` cho phép lưu cấu hình và xoá cache ảnh.

### 4.1 Kích thước ảnh trong Admin

| Cấu hình | Cách áp dụng |
|---|---|
| Bề rộng chung | Từ 1 đến 8 bề rộng, mỗi giá trị nằm trong khoảng 16–8000 px. Mặc định gồm 160, 400, 800 và 1600 px. Ảnh được thu theo bề rộng và giữ tỉ lệ gốc. |
| Ảnh sản phẩm | Kế thừa bề rộng chung hoặc dùng danh sách riêng. Có thể giữ tỉ lệ gốc hoặc chọn 2:3, 3:4, 4:5, 1:1. Mặc định là 2:3. Admin xem trước kích thước theo tỉ lệ đã chọn. Nếu chiều cao tính ra vượt 8000 px, hệ thống bỏ qua bề rộng kế thừa tương ứng và báo lỗi khi bề rộng đó được nhập trong danh sách riêng. |
| Kích thước tự tạo | Tối đa 12 mục, mỗi mục có tên hiển thị, mã, bề rộng và chiều cao tuỳ chọn. Có thể thu ảnh vừa khung và giữ tỉ lệ hoặc cắt để lấp đầy khung. Cắt khung yêu cầu cả hai chiều. Mã có tối đa 48 ký tự, bắt đầu bằng chữ thường hoặc số, các ký tự còn lại có thể gồm dấu gạch ngang. |
| Kích thước của plugin | Plugin khai báo qua `ImageSizeProvider`. Admin có thể ghi đè bề rộng, chiều cao và chế độ cắt, hoặc trả về mặc định của plugin. |
| Chất lượng | Từ 30 đến 100, mặc định 80. Giá trị dùng cho encoder hỗ trợ chất lượng, chẳng hạn JPEG hoặc WebP. |

Cấu hình lưu theo cửa hàng qua `Settings` trong namespace `core`. Các khoá tương ứng là `media.widths`, `media.product_widths`, `media.product_ratio`, `media.custom_sizes`, `media.size_overrides` và `media.quality`. Khi `media.product_widths` chưa có hoặc bằng `null`, ảnh sản phẩm kế thừa bề rộng chung.

Code Core và plugin gọi `MediaUrls::image($mediaId, 'custom.banner-mobile')` rồi truyền URL vào view. Tên kích thước plugin khai báo cũng dùng được.

`ImageCache` tạo bản thu nhỏ theo các kích thước cấu hình và giữ nguyên file tải lên trên disk. "Ảnh gốc" phục vụ ra ngoài (0.5.144, `ImageCache::original()`) cũng là một bản trong cache: file tải lên thu vừa khung `vanishop.media.cache.original` (mặc định 4160 × 6240, không phóng to), nén theo chất lượng cấu hình, bỏ EXIF/GPS. Ảnh nhỏ hơn khung vẫn đi qua bước này. Đây là URL khi gọi ảnh không kèm kích thước (`MediaUrls::url($id)`, `MediaData::$url`) và khi ảnh quá nhỏ để tạo bản yêu cầu. Video không thu nhỏ được nên vẫn là file gốc. URL file tải lên (`ImageCache::sourceUrl()`) chỉ Core dùng; plugin và theme không tự dựng URL trên disk media (`tests/Architecture/StorefrontTest`). Xem cách tạo trước và dọn bản thu nhỏ trong [Vận hành ảnh thu nhỏ](../18-operations/operations.md#ảnh-thu-nhỏ).

## 5. Mã hàng & đồng bộ với ERP

- **ERP là nguồn gốc của mã hàng** (`sku`, `barcode`, đơn vị, nhóm hàng, giá vốn) — xem ma trận ở [integration-platform](../11-integration/integration-platform.md).
- **VaniShop là nguồn gốc của nội dung bán hàng** (tên hiển thị, mô tả, ảnh, danh mục, SEO).
- Luồng: ERP tạo item → module Integration nhận → tạo/cập nhật variant ở trạng thái `draft` + gom thành sản phẩm theo `product_code` → merchandiser bổ sung nội dung → `active`.
- Bảng `external_references(entity_type, entity_id, system, external_id)` lưu ánh xạ mã giữa hệ thống.

## 6. Giá (Pricing)

### 6.1 Mô hình

```
price_lists(id, code, currency_code, type[base|sale|member], customer_group_id NULL, priority, starts_at, ends_at, active)
prices(price_list_id, variant_id, amount, compare_at_amount, min_qty)
```

- **Giá niêm yết** (`compare_at_amount`) và **giá bán** (`amount`). Hiển thị "giảm x%" chỉ khi giá bán < giá niêm yết.
- Giá tính theo **variant**; có thể nhập nhanh theo sản phẩm/màu (áp cho mọi size).
- Chọn giá (**Implemented**, `Modules\Pricing\Domain\PriceSelection`): lọc bảng giá đang bật và trong khung giờ, áp dụng điều kiện nhóm khách nếu có → **giá thấp nhất** thắng (từ 0.5.189: khách thành viên không bao giờ trả cao hơn khách vãng lai; bảng giá không dùng để nâng giá trên giá niêm yết) → cùng giá lấy bảng `priority` cao hơn → vẫn trùng lấy id nhỏ hơn. Giá gốc: `compare_at` của mức thắng nếu lớn hơn giá bán; nếu mức thắng không phải bảng `base` thì dùng giá `base` cao nhất lớn hơn giá bán. `% giảm` làm tròn **xuống** (không phóng đại mức giảm).
- Decision trace (**Implemented**, 0.5.198): mỗi giá kèm `PriceDecision` — lý do thắng (`only_price`, `lowest_price`, `priority_tiebreak`, `order_tiebreak`; strategy plugin không giải thích → `strategy`), mọi mức đã xét theo hạng và kết quả (`selected`, `higher_price`, `lower_priority`, `later_list`), bảng bị loại trước khi xét (`outside_schedule`, `quota_exhausted`). Hook `vani.service.pricing.prices` đã gỡ (ADR-055): giá chỉ đến từ bảng giá qua `PricingStrategy`. Chụp vào `order_lines.meta.pricing_trace.price` lúc đặt; Admin → chi tiết đơn hiện "Vì sao ra giá này"; tra giá hiện tại ở Admin → Giá bán → Giải thích giá (theo khách thường hoặc nhóm khách; mở được từ trang sản phẩm) hoặc bằng `php artisan vani:pricing:explain <sku> [--customer=<id>]`.
- Tiền theo [money](../02-architecture/money.md).
- Cách chọn giá là extension point:

```php
interface PricingStrategy
{
    public function code(): string;                     // mặc định 'price_list_priority'
    public function resolve(VariantId $variant, PricingContext $ctx): ResolvedPrice;  // amount + compare_at + nguồn bảng giá
}
```

Core dùng strategy được cấu hình cho cửa hàng; giá trả về vẫn là `Money` và được snapshot vào đơn.
- Giá **đã bao gồm VAT** (thói quen B2C tại VN); lưu `tax_class` để tách thuế khi xuất hoá đơn.
- **Nhập giá chưa VAT** (Owner, 2027-01-02): cài đặt `price_entry` của `vani.tax-vn-vat` chọn nhân viên nhập giá đã gồm VAT (mặc định) hoặc chưa gồm. Chọn chưa gồm thì ô giá bán ở Admin nhận 300.000, hiện "Khách trả 330.000" và gửi lên 330.000. Giá lưu, giá khách thấy, đơn và hoá đơn không đổi cách tính. Quy đổi ở ô nhập (`PriceInput`), không ở server, nên mở ra lưu lại không bị cộng VAT lần hai. Đổi cài đặt hay thuế suất không đổi giá đã lưu. Áp cho giá niêm yết, giá so sánh, giá bảng giá và đồng giá của chiến dịch ở tiền tệ cửa hàng; file nhập giá, thao tác "Đổi giá" hàng loạt, mức giảm và phí giao vẫn là số tiền đã gồm VAT.

### 6.1a Thao tác Admin (0.4.55–0.4.57)

- **Một bảng giá niêm yết** (mã `base`): giá bán thường, sửa ở sản phẩm (form/ma trận, sửa trong ô và "Đổi giá" ở danh sách sản phẩm); trang bảng giá chỉ xem. Bảng sale/thành viên tạo bằng Loại + Tên + khung giờ (mã, độ ưu tiên tự sinh).
- **Trang làm việc của bảng giá**: mọi SKU trong bảng, sửa trong ô, chọn nhiều → áp giá (giảm %, giảm số tiền, đồng giá — tính từ giá niêm yết, làm tròn 1.000đ, có xem trước) hoặc gỡ; thêm sản phẩm (tìm theo tên/mã/SKU) hoặc "Đưa vào bảng giá…" từ danh sách sản phẩm; xuất/nhập file. Nhập file hoặc dán dòng từ Excel: xem trước giá đang có cạnh giá mới (token 30 phút, dùng một lần) rồi mới ghi; giá bị người khác đổi sau khi xem trước thì giữ nguyên và báo lại.
- Cảnh báo **không chặn** (giá sale được về 0đ — Owner 2026-11-15): 0đ, không thấp hơn giá niêm yết, giảm vượt mức trần khuyến mãi của cửa hàng, chưa có giá niêm yết.

### 6.2 Lịch sử giá & tuân thủ

- Ghi `price_history` mỗi lần đổi giá (ai, khi nào, giá cũ/mới) — phục vụ kiểm tra khuyến mãi theo quy định (giá trước khuyến mãi phải là giá thực tế đã bán).
- Giá do ERP đẩy về (nếu ERP làm master giá) hay nhập ở VaniShop là **cấu hình của cửa hàng**.

## 7. Tìm kiếm & lọc

- Truy vấn SQL trong Core (`ProductSearch`) trên read model `product_listing` + `product_facet_values`; không có máy chủ tìm kiếm hay extension point thay thế (gỡ ở 0.5.63). Cần chỉ mục ngoài thì Owner quyết định lại và thêm extension point khi đó.
- Trường tìm: cột `products.search_text` đã bỏ dấu (FULLTEXT ngram trên MySQL). `vani:catalog:search-index` kiểm chỉ mục hằng ngày và sau khi khôi phục bản sao lưu.
- Facet: thương hiệu, loại tuỳ chọn lọc được (màu theo nhóm màu, size…), thuộc tính, khoảng giá.
- Đồng bộ: projector cập nhật read model theo event của Catalog, Pricing, Inventory (queue `catalog-sync`); dựng lại toàn bộ bằng `vani:catalog:rebuild-listing`.
- **Từ đồng nghĩa** (Admin → Sản phẩm → Từ đồng nghĩa, `core`/`catalog.search_synonyms`): mỗi dòng một nhóm ("đầm, váy liền"). Khách gõ từ nào trong nhóm cũng ra sản phẩm của cả nhóm, ở trang kết quả, gợi ý và Storefront API. So khớp không phân biệt dấu, theo trọn từ, cụm dài trước. Ô tìm trong Admin không dùng từ đồng nghĩa.
- **Từ khoá khách tìm**: trang kết quả gửi `POST /search/terms` sau khi tải. Core tính cùng người và cùng từ khoá trong 30 phút là một lượt, bỏ từ khoá có email hay số điện thoại, tự đếm số sản phẩm rồi phát event `ProductsSearched` (không kèm người tìm). Core không lưu; plugin `vani.search-terms` (`vanishop-plugins/SearchTerms/README.md`) cộng theo ngày và hiện trong Admin. Khách bấm thẳng gợi ý mà không mở trang kết quả thì không được đếm.

## 8. Import / Export

- Import Excel theo mẫu (sản phẩm, variant, giá, thuộc tính), chạy qua queue, có **dry-run** báo lỗi từng dòng.
- Export feed: Google Merchant, Meta Catalog, TikTok Catalog (trường `brand` lấy từ brand catalog).

## Bảng giá do plugin quản lý, lịch lặp, suất giá (0.5.115–0.5.117)

- **`ManagedPriceLists`**: plugin (vd. `vani.pricing-campaign`) đồng bộ bảng giá sale/thành viên của mình; Admin → Bảng giá chỉ xem, liên kết sang plugin; giá thấp hơn trần giảm bị từ chối.
- **Lịch lặp theo tuần** (`WeeklySchedule`, `price_lists.recurrence`): bảng giá chỉ tham gia giải giá trong khung; trạng thái "Ngoài khung giờ"; cache trang hết hạn đúng mốc mở/đóng.
- **Suất giá** (`PriceQuotas`): suất tổng và giới hạn mỗi khách theo cả bảng / sản phẩm / variant. Hết suất → giá về giá thường; vượt giới hạn → chặn ở checkout kèm số còn mua được; trừ suất trong transaction đặt hàng, huỷ đơn hoàn lại; đổi size trước giao thì lượt dùng đi theo size mới, thêm hàng thì trừ thêm suất. Huỷ một phần chỉ hoàn suất của bảng giá mà dòng đó đã dùng. Bảng giá Core (Sale/Thành viên) sửa suất cả bảng ngay ở form bảng giá (tổng suất, tối đa mỗi khách, số đã bán); suất theo sản phẩm/variant hiện chỉ plugin đặt.

