# Endpoint của Storefront API (sinh tự động)

> Sinh bởi `php artisan vani:docs:api` từ [OpenAPI của Core](../api/openapi/storefront-v1.json) — **không sửa tay**. Quy ước chung, màn hình ghép từ nhiều endpoint: [api](api.md). API của plugin: `openapi.json` trong thư mục plugin.

## Cửa hàng

### `GET /robots`

Quy tắc robots.txt của storefront.

`text/plain`, quy tắc dùng chung với Blade; URL sitemap nằm trên origin của storefront.

- 200

### `GET /sitemap`

Sitemap công khai hoặc một phần của sitemap index.

`application/xml`: sitemap hoặc sitemap index. `page=2` đọc phần thứ hai; `default_locale_only=1` chỉ gồm ngôn ngữ mặc định.

- Gửi: `page`, `default_locale_only`
- 200

### `GET /store`

Thông tin cửa hàng ("vỏ" trang).

`currency` là quy tắc định dạng tiền giống máy chủ. `prices.hidden` cho biết giá có bị ẩn với người đang xem. `market.options` là nơi giao và bộ ô địa chỉ của từng nước: `directory` = vùng và thành phố chọn từ `GET /address/{country}/regions`, `postal_code` = hiện ô mã bưu chính. `registration_consent` null = không hỏi đồng ý khi mở tài khoản. `phone_login` = hiện đăng nhập bằng mã gửi tới số điện thoại. `features` chỉ có tính năng đang bật; không có khoá = tính năng tắt. `account_pages` là mục tính năng thêm vào menu tài khoản.

- 200 → `data`: `name`, `locale{current, default, supported[]}`, `currency{currency, exponent, thousands_separator, decimal_separator, symbol, symbol_first, compact_units[]}`, `market{current, options[]}`, `prices{visibility, hidden}`, `phone_login`, `registration_consent{documents[]}`, `guest_checkout`, `popular_searches[]`, `menu_locations[]{code, label, depth}`, `theme{settings}`, `features`, `account_pages[]{feature, key, label, url, order}`, `extensions`

### `GET /store/theme-settings/schema`

JSON Schema của cài đặt theme (`theme.settings` của `GET /store`).

Sinh từ khai báo `settings` trong theme.json của theme đang bật (0.5.171, G10): mỗi nhóm/trường có khoá, kiểu, nhãn (`title`), gợi ý (`description`); chuỗi có `maxLength`, `format` `uri`/`email`. Chỉ dùng từ khoá JSON Schema chuẩn. Theme không khai báo cài đặt → `theme: null`, schema không có thuộc tính.

- 200 → `data`: `theme`, `schema{$schema, type, required[], additionalProperties, properties}`

### `GET /menus/{location}`

Menu đã xuất bản của một vị trí.

Link đã giải theo ngôn ngữ; mục hết hạn hoặc ẩn bị bỏ. Không có `badge_label` thì storefront dùng chữ mặc định theo `badge`. Mục cấp 1 có thêm `banners` khi có banner, và `display: "mega"` với mega-menu. Chưa xuất bản → `data: []`, `meta.published: false`; vị trí lạ → 404.

- 200 → `data[]`: `label`, `url`, `badge`, `badge_label`, `image_url`, `children[]{label, url, badge, badge_label, image_url, children[], image_mobile_url, display, banners[]}`, `image_mobile_url`, `display`, `banners[]{label, alt, url, image}`; `meta`: `location`, `published`, `title`

### `GET /pages/home`

Trang chủ dựng bằng khối.

Khối theo thứ tự Admin sắp; `data` giống dữ liệu view của khối trên Blade, HTML đã làm sạch, khoá giữ nguyên (có khoá camelCase). Chưa cấu hình → `data: null`, `meta.configured: false`. Gặp `type` không biết thì client bỏ qua khối đó.

- 200 → `data[]`: `type`, `data`; `meta`: `configured`

## Catalog

### `GET /categories`

Cây danh mục.

- 200 → `data[]`: `id`, `slug`, `slugs`, `locales[]`, `name`, `description`, `meta_title`, `meta_description`, `image_url`, `children[]{id, slug, slugs, locales[], name, description, meta_title, meta_description, image_url, children[], breadcrumb[], seo, description_html, extensions, responsive_image}`, `breadcrumb[]{id, slug, name}`, `seo{title, description, image, json_ld[], breadcrumb[]}`, `description_html`, `extensions`, `responsive_image{desktop, mobile}`

### `GET /categories/{slug}`

Một danh mục kèm breadcrumb.

Slug đã đổi ở Admin → 404 `storefront.slug_moved`, `details.slug` là slug hiện tại; client chuyển hướng 301 như trang Blade. `seo` dựng sẵn như trang Blade: tiêu đề, mô tả, ảnh có dự phòng; `json_ld` in nguyên; mục cuối của breadcrumb có `url` null.

- 200 → `data`: `id`, `slug`, `slugs`, `locales[]`, `name`, `description`, `meta_title`, `meta_description`, `image_url`, `children[]{id, slug, slugs, locales[], name, description, meta_title, meta_description, image_url, children[], breadcrumb[], seo, description_html, extensions, responsive_image}`, `breadcrumb[]{id, slug, name}`, `seo{title, description, image, json_ld[], breadcrumb[]}`, `description_html`, `extensions`, `responsive_image{desktop, mobile}`

### `GET /brands`

Thương hiệu đang hiện.

- 200 → `data[]`: `id`, `code`, `slug`, `name`, `description`, `logo_url`, `logo_srcset`, `meta_title`, `meta_description`, `seo{title, description, image, json_ld[], breadcrumb[]}`, `description_html`, `extensions`

### `GET /brands/{slug}`

Một thương hiệu.

Slug đã đổi ở Admin → 404 `storefront.slug_moved`, `details.slug` là slug hiện tại; client chuyển hướng 301 như trang Blade. `seo` dựng sẵn như trang Blade: tiêu đề, mô tả, ảnh có dự phòng; `json_ld` in nguyên; mục cuối của breadcrumb có `url` null.

- 200 → `data`: `id`, `code`, `slug`, `name`, `description`, `logo_url`, `logo_srcset`, `meta_title`, `meta_description`, `seo{title, description, image, json_ld[], breadcrumb[]}`, `description_html`, `extensions`

### `GET /collections`

Bộ sưu tập đang hiện.

Trang tất cả bộ sưu tập: tên, mô tả ngắn, ảnh bìa, theo thứ tự ở Admin. Sản phẩm bằng GET /products?collection={slug}. Tối đa 200 bộ sưu tập; `description` là văn bản thuần, ảnh bìa 800px.

- 200 → `data[]`: `id`, `slug`, `name`, `description`, `image_url`, `image_srcset`

### `GET /collections/{slug}`

Nội dung trang bộ sưu tập.

Trả tên, mô tả, SEO, ảnh bìa, slug theo locale. Sản phẩm bằng GET /products?collection={slug}. Bộ sưu tập thủ công hoặc tự cập nhật theo luật. Không có khối nội dung riêng: client dựng trang từ tên, mô tả, ảnh bìa và lưới sản phẩm. `seo` dựng sẵn như trang Blade: tiêu đề, mô tả, ảnh có dự phòng; `json_ld` in nguyên; mục cuối của breadcrumb có `url` null.

- 200 → `data`: `id`, `slug`, `slugs`, `locales[]`, `name`, `description`, `meta_title`, `meta_description`, `image_url`, `image_srcset`, `seo{title, description, image, json_ld[], breadcrumb[]}`, `description_html`, `extensions`, `responsive_image{desktop, mobile}`

### `GET /products`

Danh sách/tìm kiếm sản phẩm + bộ lọc.

Trong một nhóm lọc là OR, giữa các nhóm là AND. Giá ở `meta.facets.price` là giá niêm yết, đơn vị nhỏ nhất. `ids` trả thẻ theo thứ tự id đã gửi (tối đa 30, chỉ sản phẩm đang hiện), bỏ qua bộ lọc khác và `meta.facets` là null. Gửi Bearer sai → 401.

- Gửi: `q`, `category`, `collection`, `brand`, `opt`, `attr`, `price_min`, `price_max`, `sort`, `page`, `per_page`, `ids`
- 200 → `data[]`: `id`, `slug`, `locales[]`, `product_code`, `name`, `brand{id, slug, name}`, `image_url`, `image_srcset`, `hover_image{url, srcset}`, `colors[]{code, name, hex, family, image_url, sku}`, `price{min, max, compare_at, discount_percent, price_list_codes[]}`, `price_hidden`, `in_stock`, `availability_status`, `badges[]{code, label, suffix, tone, color}`, `extensions`; `meta`: `total`, `page`, `per_page`, `facets{attributes[], brands[], options[], price}`, `filters[]{key, param, label, display, options[], range}`

### `GET /products/{slug}`

Chi tiết sản phẩm.

Không trả số tồn chính xác. `availability` `not_in_market` = chưa bán ở thị trường đang xem. `price_hidden: true` khi cửa hàng ẩn giá với khách chưa đăng nhập; lúc đó `price` và `variants[].price` là null, còn giỏ và checkout trả 403 `storefront.sign_in_to_view_prices`. Slug đã đổi ở Admin → 404 `storefront.slug_moved`, `details.slug` là slug hiện tại; client chuyển hướng 301 như trang Blade. Sản phẩm ngừng bán, kể cả mở bằng slug cũ → 410 `storefront.product_discontinued`, `details` có `name`, `category_slug` để gợi ý qua `GET /products?category=`. `seo` dựng sẵn như trang Blade: tiêu đề, mô tả, ảnh có dự phòng; `json_ld` in nguyên; mục cuối của breadcrumb có `url` null.

- 200 → `data`: `id`, `slug`, `locales[]`, `product_code`, `name`, `brand{id, slug, name}`, `image_url`, `image_srcset`, `price{min, max, compare_at, discount_percent, price_list_codes[]}`, `price_hidden`, `in_stock`, `options[]{code, name, display_type, values[]}`, `variants[]{id, sku, is_active, is_default, option_values[], price, availability, media, extensions, components[]}`, `media{common_image_ids[], gallery[]}`, `inventory{availability_status}`, `purchase{min_quantity, max_quantity, is_purchasable}`, `description`, `origin_country{code, name}`, `care_instructions`, `description_html`, `care_instructions_html`, `meta_title`, `meta_description`, `slugs`, `breadcrumb[]{id, slug, name}`, `attributes[]{code, name, value[], value_label}`, `videos[]{id, driver, reference, title, watch_url, embed_url, thumbnail_url}`, `links[]{code, name, products[]}`, `seo{title, description, image, json_ld[], breadcrumb[]}`, `badges[]{code, label, suffix, tone, color}`, `notices[]{code, text, tone, variant_ids[]}`, `extensions`

### `POST /products/views`

Ghi lượt xem sản phẩm (beacon).

Miễn CSRF. viewer_id (32 ký tự hex ngẫu nhiên) dùng để lọc trùng khi gửi cùng nguồn có phiên hoặc qua proxy dành riêng cho BFF được khai báo trong VANI_TRUSTED_PROXIES và VANI_STOREFRONT_VIEWER_PROXIES. Dự phòng dùng phiên hoặc IP và trình duyệt.

- Gửi: `product_id`*, `viewer_id`
- 204

### `POST /search/terms`

Ghi từ khoá khách tìm (beacon).

Miễn CSRF. Gửi sau khi trang kết quả tìm kiếm hiện. Máy chủ tự đếm số sản phẩm tìm thấy; cùng người xem và cùng từ khoá trong 30 phút chỉ tính một lượt. Từ khoá có email hoặc số điện thoại bị bỏ. viewer_id theo cùng quy tắc với POST /products/views.

- Gửi: `q`*, `viewer_id`
- 204

### `GET /search/suggestions`

Gợi ý khi gõ tìm kiếm.

`q` từ 2 ký tự, không phân biệt dấu. Sản phẩm tối đa `limit` (mặc định 5), không có giá; danh mục và thương hiệu tối đa 3 mỗi loại.

- Gửi: `q`*, `limit`
- 200 → `data`: `products[]{id, slug, name, image_url, url}`, `categories[]{id, slug, name, url}`, `brands[]{slug, name, logo_url, url}`, `search_url`

## Địa chỉ

### `GET /address/{country}/regions`

Vùng (tỉnh, bang) của một nước theo danh mục địa giới.

Có dữ liệu khi cửa hàng có danh mục địa giới của nước đó; không có → `data` rỗng, khách nhập tay. Tên hai cấp ở `meta.labels`.

- 200 → `data[]`: `code`, `name`; `meta`: `directory`, `labels{region, city}`

### `GET /address/{country}/regions/{region}/cities`

Thành phố (phường/xã) của một vùng.

- 200 → `data[]`: `code`, `name`; `meta`: `directory`, `labels{region, city}`

## Giỏ hàng

### `POST /carts`

Tạo giỏ.

`meta.token` chỉ trả một lần; gửi lại ở header `X-Vani-Cart-Token`. Hạn mức 30 lần/phút/IP.

- 201 → `data`: `id`, `status`, `currency`, `item_count`, `subtotal{amount, currency, formatted}`, `selected_subtotal{amount, currency, formatted}`, `selected_count`, `checkout_ready`, `voucher_codes[]`, `payable_line_ids[]`, `lines[]{id, variant_id, quantity, selected, sku, product, unit_price, compare_at, price_when_added, line_total, issues[], options[], components[]}`, `discount_summary{code, discount, total}`, `promotion_hints[]{name, target, shortfall, message}`, `shipping_discount{amount, currency, formatted}`, `skipped_promotions[]{name, reason, message}`, `notices[]{code, text, tone, variant_ids[]}`, `extensions`; `meta`: `token`

### `GET /carts/{cart}`

Xem giỏ.

`discount_summary`, `promotion_hints`, `shipping_discount` và `skipped_promotions` chỉ có ở lệnh xem giỏ (cả `GET /me/cart`) và báo giá; lệnh sửa giỏ không trả. `promotion_hints` là khuyến mãi tự động suýt đạt; `skipped_promotions` là khuyến mãi không áp thêm vì đã giảm tối đa. Khách đăng nhập không cần `X-Vani-Cart-Token`.

- 200 → `data`: `id`, `status`, `currency`, `item_count`, `subtotal{amount, currency, formatted}`, `selected_subtotal{amount, currency, formatted}`, `selected_count`, `checkout_ready`, `voucher_codes[]`, `payable_line_ids[]`, `lines[]{id, variant_id, quantity, selected, sku, product, unit_price, compare_at, price_when_added, line_total, issues[], options[], components[]}`, `discount_summary{code, discount, total}`, `promotion_hints[]{name, target, shortfall, message}`, `shipping_discount{amount, currency, formatted}`, `skipped_promotions[]{name, reason, message}`, `notices[]{code, text, tone, variant_ids[]}`, `extensions`

### `POST /carts/{cart}/lines`

Thêm dòng.

Cộng dồn nếu biến thể đã có trong giỏ. Gửi `items` để thêm cả bộ: tất cả hoặc không món nào. Lỗi: 404 `cart.not_found`, 409 `cart.closed`. Thêm: 409 `cart.insufficient_stock`; 422 `cart.variant_unavailable`, `cart.quantity_limit`, `cart.too_many_lines`, `cart.line_rejected` (cửa hàng từ chối món này).

- Gửi: `variant_id`, `items[]{variant_id, quantity}`, `quantity`, `buy_now`, `options`, `axis`
- 200 → `data`: `id`, `status`, `currency`, `item_count`, `subtotal{amount, currency, formatted}`, `selected_subtotal{amount, currency, formatted}`, `selected_count`, `checkout_ready`, `voucher_codes[]`, `payable_line_ids[]`, `lines[]{id, variant_id, quantity, selected, sku, product, unit_price, compare_at, price_when_added, line_total, issues[], options[], components[]}`, `discount_summary{code, discount, total}`, `promotion_hints[]{name, target, shortfall, message}`, `shipping_discount{amount, currency, formatted}`, `skipped_promotions[]{name, reason, message}`, `notices[]{code, text, tone, variant_ids[]}`, `extensions`

### `PATCH /carts/{cart}/lines/{line}`

Đặt số lượng (0 = xoá).

Lỗi: 404 `cart.not_found`, 409 `cart.closed`. Thêm: 404 `cart.line_not_found`, 409 `cart.insufficient_stock`, 422 `cart.quantity_limit`.

- Gửi: `quantity`*
- 200 → `data`: `id`, `status`, `currency`, `item_count`, `subtotal{amount, currency, formatted}`, `selected_subtotal{amount, currency, formatted}`, `selected_count`, `checkout_ready`, `voucher_codes[]`, `payable_line_ids[]`, `lines[]{id, variant_id, quantity, selected, sku, product, unit_price, compare_at, price_when_added, line_total, issues[], options[], components[]}`, `discount_summary{code, discount, total}`, `promotion_hints[]{name, target, shortfall, message}`, `shipping_discount{amount, currency, formatted}`, `skipped_promotions[]{name, reason, message}`, `notices[]{code, text, tone, variant_ids[]}`, `extensions`

### `DELETE /carts/{cart}/lines/{line}`

Xoá dòng.

Lỗi: 404 `cart.not_found`, 409 `cart.closed`. Thêm: 404 `cart.line_not_found`.

- 200 → `data`: `id`, `status`, `currency`, `item_count`, `subtotal{amount, currency, formatted}`, `selected_subtotal{amount, currency, formatted}`, `selected_count`, `checkout_ready`, `voucher_codes[]`, `payable_line_ids[]`, `lines[]{id, variant_id, quantity, selected, sku, product, unit_price, compare_at, price_when_added, line_total, issues[], options[], components[]}`, `discount_summary{code, discount, total}`, `promotion_hints[]{name, target, shortfall, message}`, `shipping_discount{amount, currency, formatted}`, `skipped_promotions[]{name, reason, message}`, `notices[]{code, text, tone, variant_ids[]}`, `extensions`

### `PUT /carts/{cart}/market`

Đổi nước giao của giỏ.

Khác tiền tệ thì tính lại giá cả giỏ; món chưa có giá ở tiền tệ đó mang `issues` `unavailable`, `not_in_market` và không chọn thanh toán được. Nước chưa giao tới → 422. Giỏ của khách đăng nhập còn đổi theo thị trường của request khi gọi `GET /me/cart`.

- Gửi: `country`*
- 200 → `data`: `id`, `status`, `currency`, `item_count`, `subtotal{amount, currency, formatted}`, `selected_subtotal{amount, currency, formatted}`, `selected_count`, `checkout_ready`, `voucher_codes[]`, `payable_line_ids[]`, `lines[]{id, variant_id, quantity, selected, sku, product, unit_price, compare_at, price_when_added, line_total, issues[], options[], components[]}`, `discount_summary{code, discount, total}`, `promotion_hints[]{name, target, shortfall, message}`, `shipping_discount{amount, currency, formatted}`, `skipped_promotions[]{name, reason, message}`, `notices[]{code, text, tone, variant_ids[]}`, `extensions`

### `PUT /carts/{cart}/selection`

Chọn dòng để thanh toán.

`mode`: `only` (mặc định, chỉ đúng các dòng này), `select`, `deselect`; `line_ids` rỗng với `only` = bỏ chọn hết. Báo giá và đặt hàng chỉ lấy dòng đã chọn; dòng chưa chọn ở lại giỏ. `checkout_ready` chỉ xét dòng đã chọn. Lỗi: 404 `cart.line_not_found`.

- Gửi: `mode`, `line_ids[]`*, `checkout`
- 200 → `data`: `id`, `status`, `currency`, `item_count`, `subtotal{amount, currency, formatted}`, `selected_subtotal{amount, currency, formatted}`, `selected_count`, `checkout_ready`, `voucher_codes[]`, `payable_line_ids[]`, `lines[]{id, variant_id, quantity, selected, sku, product, unit_price, compare_at, price_when_added, line_total, issues[], options[], components[]}`, `discount_summary{code, discount, total}`, `promotion_hints[]{name, target, shortfall, message}`, `shipping_discount{amount, currency, formatted}`, `skipped_promotions[]{name, reason, message}`, `notices[]{code, text, tone, variant_ids[]}`, `extensions`

### `PUT /carts/{cart}/vouchers`

Đặt mã giảm giá của giỏ.

Thay toàn bộ danh sách mã, rỗng = bỏ hết. Chỉ lưu mã đang dùng được; mã bị từ chối nằm ở `meta.rejected_vouchers`, không phải lỗi.

- Gửi: `voucher_codes[]`*
- 200 → `data`: `id`, `status`, `currency`, `item_count`, `subtotal{amount, currency, formatted}`, `selected_subtotal{amount, currency, formatted}`, `selected_count`, `checkout_ready`, `voucher_codes[]`, `payable_line_ids[]`, `lines[]{id, variant_id, quantity, selected, sku, product, unit_price, compare_at, price_when_added, line_total, issues[], options[], components[]}`, `discount_summary{code, discount, total}`, `promotion_hints[]{name, target, shortfall, message}`, `shipping_discount{amount, currency, formatted}`, `skipped_promotions[]{name, reason, message}`, `notices[]{code, text, tone, variant_ids[]}`, `extensions`; `meta`: `rejected_vouchers[]{code, reason, message}`

## Checkout

### `POST /checkout/{cart}/quote`

Tính tổng.

Không ghi gì. Gửi cùng `extra` sẽ gửi khi đặt hàng: trường của tính năng có thể đổi tổng tiền (vd. dùng điểm thưởng), nên tính lại mỗi khi khách đổi trường trong `extra_fields`; thiếu thì đặt hàng trả 409 `checkout.totals_changed`. `extra_fields` có thể khác nhau giữa các lần tính. Mã giảm giá lấy từ giỏ, không nhận `voucher_codes`. `rejected_vouchers` là mã trên giỏ không còn dùng được. Đã chọn phương thức giao thì `shipping.fee` và `shipping_fee` là phí sau ưu đãi; `shipping_options[].fee` là cước trước ưu đãi. `discount` chỉ là giảm tiền hàng. `adjustments[].requested_amount` là mức giảm trước khi bị giới hạn (null = không bị giới hạn), `note` là câu giải thích cho khách.

- Gửi: `contact{full_name, phone, email}`, `shipping_address{country_code, region_code, region, city_code, city, postal_code, street_line}`, `shipping_method`, `payment_method`, `note`, `marketing_email`, `extra`, `expected_total`, `cart_version`
- 200 → `data`: `currency`, `cart_ready`, `cart_version`, `lines[]{cart_line_id, variant_id, sku, name, variant_label, image_url, quantity, unit_price, subtotal, discount, total, options[], components[]}`, `adjustments[]{type, code, label, amount, requested_amount, note}`, `rejected_vouchers[]{code, reason, message}`, `promotion_hints[]{name, target, shortfall, message}`, `shipping_discount{amount, currency, formatted}`, `skipped_promotions[]{name, reason, message}`, `shipping{code, label, fee}`, `shipping_options[]{code, label, fee}`, `payment_methods[]{code, label}`, `subtotal{amount, currency, formatted}`, `discount{amount, currency, formatted}`, `shipping_fee{amount, currency, formatted}`, `fees[]{code, label, cart_line_id, amount, feature}`, `fees_total{amount, currency, formatted}`, `tax_included{amount, currency, formatted}`, `import_duties_excluded`, `total{amount, currency, formatted}`, `extra_fields[]{feature, key, label, type, required, max, options[], help, min, show_when}`, `extensions`

### `POST /checkout/{cart}/orders`

Đặt hàng.

Header `Idempotency-Key` bắt buộc. Gửi lại cùng `Idempotency-Key` và cùng thân → phản hồi đã lưu, kèm header `Idempotent-Replayed: true`; cùng khoá khác thân → 409 `idempotency.conflict`. Mã giảm giá lấy từ giỏ: mỗi đơn tối đa một mã giảm sản phẩm và một mã giảm phí giao; mã không còn dùng được thì chặn đặt hàng, không tự bỏ. Nước có danh mục địa giới gửi `region_code`, `city_code`; nước khác gửi `region`, `city`, `postal_code`. `payment` null khi đơn không cần thanh toán; `action` lấy lại mỗi lần gọi. Lỗi: 422 `checkout.invalid` (`details.issues[]`, trường của tính năng là `extra.<tính năng>.<khoá>`), 422 `checkout.voucher_rejected`, 409 `checkout.totals_changed`, `inventory.insufficient_stock`, `promotion.voucher_exhausted`, `cart.closed`, `idempotency.in_progress`. Hạn mức 20 lần/phút/IP.

- Gửi: `Idempotency-Key`*, `contact{full_name, phone, email}`, `shipping_address{country_code, region_code, region, city_code, city, postal_code, street_line}`, `shipping_method`, `payment_method`, `note`, `marketing_email`, `extra`, `expected_total`, `cart_version`
- 201 → `data`: `id`, `number`, `order_status`, `payment_status`, `total{amount, currency, formatted}`, `item_count`, `access_token`, `payment{id, method, status, amount, expires_at, action, error, retryable, switchable_to_cod, order}`

## Đơn hàng

### `GET /orders/track`

Tra cứu đơn theo số đơn + SĐT.

Không cần đăng nhập; tên, số điện thoại, địa chỉ bị che. Hạn mức 10 lần/phút/IP.

- Gửi: `number`*, `phone`*
- 200 → `data`: `id`, `number`, `status{code, label}`, `order_status`, `payment_status`, `fulfillment_status`, `payment_method`, `payment_method_label`, `placed_at`, `can_cancel`, `cancellation_reasons[]{code, label}`, `customer{full_name, phone, email}`, `shipping_address{region_code, region, city_code, city, postal_code, street_line, country_code}`, `shipping_method{label, fee}`, `lines[]{id, variant_id, sku, name, variant_options[], variant_label, quantity, unit_price, discount, total, image_url, compare_at, options[], components[]}`, `adjustments[]{type, code, label, amount}`, `subtotal{amount, currency, formatted}`, `discount{amount, currency, formatted}`, `shipping_fee{amount, currency, formatted}`, `fees[]{code, label, order_line_id, amount}`, `fees_total{amount, currency, formatted}`, `tax_included{amount, currency, formatted}`, `import_duties_excluded`, `total{amount, currency, formatted}`, `due_on_delivery{amount, currency, formatted}`, `pricing{list_amount, markdown, promotion_discount, voucher_discount, other_discount, vouchers[]}`, `timeline[]{type, to, at}`, `shipments[]{carrier, service, tracking_number, status, events[]}`, `returns[]{id, number, order, status, status_label, reason_code, reason, resolution, return_tracking_number, attachments[], can_add_photos, refund, created_at, lines[]}`, `returnable{lines, deadline}`, `receipt{confirmed_at, returns_waived, can_confirm}`, `extensions`, `payment{id, method, status, amount, expires_at, action, error, retryable, switchable_to_cod, order}`

### `GET /orders/{order}`

Xem đơn.

Quyền: header `X-Vani-Order-Token`, hoặc khách đăng nhập là chủ đơn. Không có quyền → 404, không lộ đơn có tồn tại; Bearer sai hoặc hết hạn → 401. `X-Vani-Order-Token` là `access_token` trong phản hồi đặt hàng. `payment` là khoản thanh toán mới nhất, `action` lấy lại mỗi lần nên tải lại trang vẫn hiện QR và hướng dẫn; `action.qr_image` dùng thẳng cho thẻ `img`. Danh sách đơn không có `payment`.

- 200 → `data`: `id`, `number`, `status{code, label}`, `order_status`, `payment_status`, `fulfillment_status`, `payment_method`, `payment_method_label`, `placed_at`, `can_cancel`, `cancellation_reasons[]{code, label}`, `customer{full_name, phone, email}`, `shipping_address{region_code, region, city_code, city, postal_code, street_line, country_code}`, `shipping_method{label, fee}`, `lines[]{id, variant_id, sku, name, variant_options[], variant_label, quantity, unit_price, discount, total, image_url, compare_at, options[], components[]}`, `adjustments[]{type, code, label, amount}`, `subtotal{amount, currency, formatted}`, `discount{amount, currency, formatted}`, `shipping_fee{amount, currency, formatted}`, `fees[]{code, label, order_line_id, amount}`, `fees_total{amount, currency, formatted}`, `tax_included{amount, currency, formatted}`, `import_duties_excluded`, `total{amount, currency, formatted}`, `due_on_delivery{amount, currency, formatted}`, `pricing{list_amount, markdown, promotion_discount, voucher_discount, other_discount, vouchers[]}`, `timeline[]{type, to, at}`, `shipments[]{carrier, service, tracking_number, status, events[]}`, `returns[]{id, number, order, status, status_label, reason_code, reason, resolution, return_tracking_number, attachments[], can_add_photos, refund, created_at, lines[]}`, `returnable{lines, deadline}`, `receipt{confirmed_at, returns_waived, can_confirm}`, `extensions`, `payment{id, method, status, amount, expires_at, action, error, retryable, switchable_to_cod, order}`

### `POST /orders/{order}/cancel`

Khách huỷ đơn.

Chỉ khi hàng chưa rời kho (`can_cancel`). Lỗi: 409 `order.cannot_cancel`. Quyền như `GET /orders/{order}`.

- Gửi: `reason_code`, `reason`, `reason_code`*, `reason`*
- 200 → `data`: `id`, `number`, `status{code, label}`, `order_status`, `payment_status`, `fulfillment_status`, `payment_method`, `payment_method_label`, `placed_at`, `can_cancel`, `cancellation_reasons[]{code, label}`, `customer{full_name, phone, email}`, `shipping_address{region_code, region, city_code, city, postal_code, street_line, country_code}`, `shipping_method{label, fee}`, `lines[]{id, variant_id, sku, name, variant_options[], variant_label, quantity, unit_price, discount, total, image_url, compare_at, options[], components[]}`, `adjustments[]{type, code, label, amount}`, `subtotal{amount, currency, formatted}`, `discount{amount, currency, formatted}`, `shipping_fee{amount, currency, formatted}`, `fees[]{code, label, order_line_id, amount}`, `fees_total{amount, currency, formatted}`, `tax_included{amount, currency, formatted}`, `import_duties_excluded`, `total{amount, currency, formatted}`, `due_on_delivery{amount, currency, formatted}`, `pricing{list_amount, markdown, promotion_discount, voucher_discount, other_discount, vouchers[]}`, `timeline[]{type, to, at}`, `shipments[]{carrier, service, tracking_number, status, events[]}`, `returns[]{id, number, order, status, status_label, reason_code, reason, resolution, return_tracking_number, attachments[], can_add_photos, refund, created_at, lines[]}`, `returnable{lines, deadline}`, `receipt{confirmed_at, returns_waived, can_confirm}`, `extensions`, `payment{id, method, status, amount, expires_at, action, error, retryable, switchable_to_cod, order}`

### `POST /orders/{order}/received`

Khách xác nhận đã nhận hàng.

Khi đơn đã giao hết, hoặc đang giao quá số ngày cửa hàng đặt (`receipt.can_confirm`). `waive_returns` = không đổi trả đơn này nữa; đơn có thể hoàn tất ngay. Lỗi: 409 `order.cannot_confirm_receipt`. Quyền như `GET /orders/{order}`.

- Gửi: `waive_returns`
- 200 → `data`: `id`, `number`, `status{code, label}`, `order_status`, `payment_status`, `fulfillment_status`, `payment_method`, `payment_method_label`, `placed_at`, `can_cancel`, `cancellation_reasons[]{code, label}`, `customer{full_name, phone, email}`, `shipping_address{region_code, region, city_code, city, postal_code, street_line, country_code}`, `shipping_method{label, fee}`, `lines[]{id, variant_id, sku, name, variant_options[], variant_label, quantity, unit_price, discount, total, image_url, compare_at, options[], components[]}`, `adjustments[]{type, code, label, amount}`, `subtotal{amount, currency, formatted}`, `discount{amount, currency, formatted}`, `shipping_fee{amount, currency, formatted}`, `fees[]{code, label, order_line_id, amount}`, `fees_total{amount, currency, formatted}`, `tax_included{amount, currency, formatted}`, `import_duties_excluded`, `total{amount, currency, formatted}`, `due_on_delivery{amount, currency, formatted}`, `pricing{list_amount, markdown, promotion_discount, voucher_discount, other_discount, vouchers[]}`, `timeline[]{type, to, at}`, `shipments[]{carrier, service, tracking_number, status, events[]}`, `returns[]{id, number, order, status, status_label, reason_code, reason, resolution, return_tracking_number, attachments[], can_add_photos, refund, created_at, lines[]}`, `returnable{lines, deadline}`, `receipt{confirmed_at, returns_waived, can_confirm}`, `extensions`, `payment{id, method, status, amount, expires_at, action, error, retryable, switchable_to_cod, order}`

### `POST /orders/{order}/payment/retry`

Thanh toán lại.

Đơn thanh toán online chưa trả và còn hạn (`payment.retryable`) → khoản thanh toán kèm `action` mới. `gateway` để đổi sang cổng online khác. Lỗi: 422 `payment.gateway_unavailable`, 409 `payment.expired`, `payment.invalid_state` (đã trả). Quyền như `GET /orders/{order}`.

- Gửi: `gateway`
- 200 → `data`: `id`, `method`, `status`, `amount{amount, currency, formatted}`, `expires_at`, `action{type, url, qr, qr_image, instructions, instruction_labels}`, `error`, `retryable`, `switchable_to_cod`, `order{id, number}`

### `POST /orders/{order}/payment/cod`

Đổi chuyển khoản sang trả khi nhận hàng.

Khi `payment.switchable_to_cod` là true. Không có thân; gửi lặp trả lại khoản đó. Lỗi: 409 `payment.cannot_switch_to_cod`, `payment.expired`, 422 `payment.cod_unavailable`. Quyền như `GET /orders/{order}`.

- 200 → `data`: `id`, `method`, `status`, `amount{amount, currency, formatted}`, `expires_at`, `action{type, url, qr, qr_image, instructions, instruction_labels}`, `error`, `retryable`, `switchable_to_cod`, `order{id, number}`

### `GET /orders/{order}/returns/form`

Dữ liệu form đổi/trả.

0.5.165 (G37): dòng còn đổi/trả được kèm lựa chọn đổi size/màu cùng mẫu (còn hàng hay không), lý do đổi trả đang bật, hạn — cùng dữ liệu form trên trang đơn Blade. `data: null` khi không còn gì đổi/trả được. Quyền như GET /orders/{order}.

- 200 → `data`: `lines[]{id, name, variant, image_url, returnable, exchange_options[]}`, `reasons[]{code, label}`, `deadline`, `refund_account_needed`

### `GET /payments/{gateway}/return`

Return URL của cổng thanh toán (storefront ngoài).

Khi đặt VANI_STOREFRONT_URL (0.5.164, G1), `PaymentData::$returnUrl` gửi cổng là endpoint này: trình duyệt khách quay về đây sau khi trả tiền ở cổng. VaniShop đọc tham số trả về qua `HandlesReturn` của cổng rồi chuyển hướng 302 về trang đơn của storefront `<VANI_STOREFRONT_URL>/don-hang/{order}?thanh-toan=paid|pending|failed`; không xác định được giao dịch → `<VANI_STOREFRONT_URL>/?thanh-toan=unknown`. Không ghi nhận thanh toán (chỉ callback/IPN đã xác minh mới ghi) — storefront đọc trạng thái qua GET /orders/{order}. Không phải endpoint cho client gọi bằng fetch.


### `GET /payments/{payment}`

Trạng thái khoản thanh toán.

Cho trang kết quả khi khách quay về từ cổng. Chỉ đọc; tiền chỉ được ghi nhận qua callback của cổng.

- 200 → `data`: `id`, `method`, `status`, `amount{amount, currency, formatted}`, `expires_at`, `action{type, url, qr, qr_image, instructions, instruction_labels}`, `error`, `retryable`, `switchable_to_cod`, `order{id, number}`

## Đổi trả

### `POST /orders/{order}/returns`

Gửi yêu cầu đổi/trả.

Gửi lại cùng `Idempotency-Key` và cùng thân → phản hồi đã lưu, kèm header `Idempotent-Replayed: true`; cùng khoá khác thân → 409 `idempotency.conflict`. Bỏ trống `resolution` thì suy ra từ `exchange_variant_id`; đổi hàng thì mọi dòng phải có `exchange_variant_id`. Gửi `multipart/form-data` để kèm tối đa 5 ảnh JPEG, PNG, WebP, mỗi ảnh ≤ 5 MB. Lỗi: `return.not_eligible` (chưa giao, quá hạn), `return.quantity_exceeded`, `return.exchange_invalid`. Quyền như `GET /orders/{order}`.

- Gửi: `Idempotency-Key`*, `resolution`, `lines[]{order_line_id, quantity, exchange_variant_id}`*, `reason_code`*, `note`, `refund_account{bank_name, account_number, account_holder}`, `photos[]`
- 201 → `data`: `id`, `number`, `status{code, label}`, `order_status`, `payment_status`, `fulfillment_status`, `payment_method`, `payment_method_label`, `placed_at`, `can_cancel`, `cancellation_reasons[]{code, label}`, `customer{full_name, phone, email}`, `shipping_address{region_code, region, city_code, city, postal_code, street_line, country_code}`, `shipping_method{label, fee}`, `lines[]{id, variant_id, sku, name, variant_options[], variant_label, quantity, unit_price, discount, total, image_url, compare_at, options[], components[]}`, `adjustments[]{type, code, label, amount}`, `subtotal{amount, currency, formatted}`, `discount{amount, currency, formatted}`, `shipping_fee{amount, currency, formatted}`, `fees[]{code, label, order_line_id, amount}`, `fees_total{amount, currency, formatted}`, `tax_included{amount, currency, formatted}`, `import_duties_excluded`, `total{amount, currency, formatted}`, `due_on_delivery{amount, currency, formatted}`, `pricing{list_amount, markdown, promotion_discount, voucher_discount, other_discount, vouchers[]}`, `timeline[]{type, to, at}`, `shipments[]{carrier, service, tracking_number, status, events[]}`, `returns[]{id, number, order, status, status_label, reason_code, reason, resolution, return_tracking_number, attachments[], can_add_photos, refund, created_at, lines[]}`, `returnable{lines, deadline}`, `receipt{confirmed_at, returns_waived, can_confirm}`, `extensions`, `payment{id, method, status, amount, expires_at, action, error, retryable, switchable_to_cod, order}`

### `POST /orders/{order}/returns/{return}/cancel`

Huỷ yêu cầu đang chờ duyệt.

- 200 → `data`: `id`, `number`, `status{code, label}`, `order_status`, `payment_status`, `fulfillment_status`, `payment_method`, `payment_method_label`, `placed_at`, `can_cancel`, `cancellation_reasons[]{code, label}`, `customer{full_name, phone, email}`, `shipping_address{region_code, region, city_code, city, postal_code, street_line, country_code}`, `shipping_method{label, fee}`, `lines[]{id, variant_id, sku, name, variant_options[], variant_label, quantity, unit_price, discount, total, image_url, compare_at, options[], components[]}`, `adjustments[]{type, code, label, amount}`, `subtotal{amount, currency, formatted}`, `discount{amount, currency, formatted}`, `shipping_fee{amount, currency, formatted}`, `fees[]{code, label, order_line_id, amount}`, `fees_total{amount, currency, formatted}`, `tax_included{amount, currency, formatted}`, `import_duties_excluded`, `total{amount, currency, formatted}`, `due_on_delivery{amount, currency, formatted}`, `pricing{list_amount, markdown, promotion_discount, voucher_discount, other_discount, vouchers[]}`, `timeline[]{type, to, at}`, `shipments[]{carrier, service, tracking_number, status, events[]}`, `returns[]{id, number, order, status, status_label, reason_code, reason, resolution, return_tracking_number, attachments[], can_add_photos, refund, created_at, lines[]}`, `returnable{lines, deadline}`, `receipt{confirmed_at, returns_waived, can_confirm}`, `extensions`, `payment{id, method, status, amount, expires_at, action, error, retryable, switchable_to_cod, order}`

### `POST /orders/{order}/returns/{return}/shipped`

Báo đã gửi hàng về.

Yêu cầu đã duyệt → `in_transit`. Trạng thái khác → 409 `return.transition_invalid`. Quyền như `GET /orders/{order}`.

- Gửi: `tracking_number`
- 200 → `data`: `id`, `number`, `status{code, label}`, `order_status`, `payment_status`, `fulfillment_status`, `payment_method`, `payment_method_label`, `placed_at`, `can_cancel`, `cancellation_reasons[]{code, label}`, `customer{full_name, phone, email}`, `shipping_address{region_code, region, city_code, city, postal_code, street_line, country_code}`, `shipping_method{label, fee}`, `lines[]{id, variant_id, sku, name, variant_options[], variant_label, quantity, unit_price, discount, total, image_url, compare_at, options[], components[]}`, `adjustments[]{type, code, label, amount}`, `subtotal{amount, currency, formatted}`, `discount{amount, currency, formatted}`, `shipping_fee{amount, currency, formatted}`, `fees[]{code, label, order_line_id, amount}`, `fees_total{amount, currency, formatted}`, `tax_included{amount, currency, formatted}`, `import_duties_excluded`, `total{amount, currency, formatted}`, `due_on_delivery{amount, currency, formatted}`, `pricing{list_amount, markdown, promotion_discount, voucher_discount, other_discount, vouchers[]}`, `timeline[]{type, to, at}`, `shipments[]{carrier, service, tracking_number, status, events[]}`, `returns[]{id, number, order, status, status_label, reason_code, reason, resolution, return_tracking_number, attachments[], can_add_photos, refund, created_at, lines[]}`, `returnable{lines, deadline}`, `receipt{confirmed_at, returns_waived, can_confirm}`, `extensions`, `payment{id, method, status, amount, expires_at, action, error, retryable, switchable_to_cod, order}`

### `POST /orders/{order}/returns/{return}/photos`

Gửi thêm ảnh cho yêu cầu còn mở.

multipart/form-data `photos[]` (jpg/png/webp, ≤ 5 MB/ảnh, tổng ≤ 5 ảnh mỗi yêu cầu). Chỉ khi `returns[].can_add_photos` = true (chờ duyệt/đã duyệt); yêu cầu đã đóng → 422.

- Gửi: `photos[]`*
- 200 → `data`: `id`, `number`, `status{code, label}`, `order_status`, `payment_status`, `fulfillment_status`, `payment_method`, `payment_method_label`, `placed_at`, `can_cancel`, `cancellation_reasons[]{code, label}`, `customer{full_name, phone, email}`, `shipping_address{region_code, region, city_code, city, postal_code, street_line, country_code}`, `shipping_method{label, fee}`, `lines[]{id, variant_id, sku, name, variant_options[], variant_label, quantity, unit_price, discount, total, image_url, compare_at, options[], components[]}`, `adjustments[]{type, code, label, amount}`, `subtotal{amount, currency, formatted}`, `discount{amount, currency, formatted}`, `shipping_fee{amount, currency, formatted}`, `fees[]{code, label, order_line_id, amount}`, `fees_total{amount, currency, formatted}`, `tax_included{amount, currency, formatted}`, `import_duties_excluded`, `total{amount, currency, formatted}`, `due_on_delivery{amount, currency, formatted}`, `pricing{list_amount, markdown, promotion_discount, voucher_discount, other_discount, vouchers[]}`, `timeline[]{type, to, at}`, `shipments[]{carrier, service, tracking_number, status, events[]}`, `returns[]{id, number, order, status, status_label, reason_code, reason, resolution, return_tracking_number, attachments[], can_add_photos, refund, created_at, lines[]}`, `returnable{lines, deadline}`, `receipt{confirmed_at, returns_waived, can_confirm}`, `extensions`, `payment{id, method, status, amount, expires_at, action, error, retryable, switchable_to_cod, order}`

## Tài khoản

### `POST /auth/register`

Đăng ký (họ tên, email, SĐT, mật khẩu) — tạo ngay hoặc xác minh qua email/OTP theo cài đặt cửa hàng.

Trả 201 kèm phiên khi cửa hàng tự chấp nhận; cấu hình xác minh email hoặc mã thì trả 202. `accept_terms: true` khi `registration_consent` của `GET /store` khác null. Lỗi: 409 `customer.email_taken`, `customer.phone_taken`; `cart_id` sai → 404 `cart.not_found`, kiểm trước khi tạo phiên. Hạn mức 20 lần/phút/IP.

- Gửi: `full_name`*, `email`*, `phone`*, `password`*, `password_confirmation`*, `accept_terms`, `marketing_email`, `device`, `cart_id`
- 201 → `data`: `id`, `phone`, `email`, `email_verified`, `phone_verified`, `can_verify_phone`, `full_name`, `birth_date`, `gender`, `registered`, `has_password`, `preferred_locale`; `meta`: `token`, `token_type`, `status`, `cart_id`
- 202 → `data`: `status`, `reason`, `email`, `phone`, `expires_in`, `channel`

### `POST /auth/register/verify`

Xác minh email (token trong link) → tạo tài khoản, đăng nhập.

- Gửi: `token`*, `device`, `cart_id`
- 200 → `data`: `id`, `phone`, `email`, `email_verified`, `phone_verified`, `can_verify_phone`, `full_name`, `birth_date`, `gender`, `registered`, `has_password`, `preferred_locale`; `meta`: `token`, `token_type`, `status`, `cart_id`

### `POST /auth/register/verify-otp`

Xác minh SĐT (mã OTP đăng ký) → tạo tài khoản, đăng nhập.

- Gửi: `phone`, `code`*, `device`, `cart_id`
- 200 → `data`: `id`, `phone`, `email`, `email_verified`, `phone_verified`, `can_verify_phone`, `full_name`, `birth_date`, `gender`, `registered`, `has_password`, `preferred_locale`; `meta`: `token`, `token_type`, `status`, `cart_id`

### `POST /auth/phone/code`

Gửi mã đăng nhập tới số điện thoại.

Chỉ dùng khi `phone_login` của `GET /store` là true, không thì 422 `customer.phone_login_disabled`. Số có hay chưa có tài khoản nhận cùng câu trả lời. Xin mã mới trước `resend_in` giây hoặc quá nhiều lần → 429 `customer.otp_rate_limited`; mã mới làm mã cũ hết dùng được.

- Gửi: `phone`*
- 202 → `data`: `challenge_id`, `channel`, `expires_in`, `resend_in`

### `POST /auth/phone/login`

Đăng nhập bằng mã gửi tới số điện thoại.

Số chưa có tài khoản thì được tạo sau khi nhập đúng mã và gửi `accept_terms: true`; thiếu → 422 `customer.terms_required`. Số thuộc tài khoản chưa xác minh số → 409 `customer.phone_not_verified` (đăng nhập bằng email rồi xác minh ở `/me/phone/code`).

- Gửi: `challenge_id`*, `code`*, `accept_terms`, `device`, `cart_id`
- 200 → `data`: `id`, `phone`, `email`, `email_verified`, `phone_verified`, `can_verify_phone`, `full_name`, `birth_date`, `gender`, `registered`, `has_password`, `preferred_locale`; `meta`: `token`, `token_type`, `status`, `cart_id`

### `POST /auth/unsubscribe`

Huỷ nhận tin marketing bằng token trong link email — không đăng nhập.

Body `token` lấy từ link `VANI_CUSTOMER_UNSUBSCRIBE_URL` (`{token}`) trong email marketing; không hết hạn. Client hỏi lại khách trước khi gọi (trình quét link của hộp thư không được tự huỷ). Token sai → 422 `customer.unsubscribe_invalid` (0.5.163, G34).

- Gửi: `token`*
- 200 → `data`: `channel`

### `POST /auth/email/verify`

Xác minh email sau khi đổi email trong hồ sơ (email + token trong link) — không đăng nhập.

Body `email` và `token` (64 ký tự) từ link trong email (hiệu lực 24 giờ, dùng một lần). Sai/hết hạn hoặc email đã đổi tiếp → 422 `customer.email_link_invalid`.

- Gửi: `email`*, `token`*
- 200 → `data`: `email`, `email_verified`

### `POST /auth/login`

Đăng nhập bằng email + mật khẩu.

`meta.token` là Bearer, chỉ trả một lần. Gửi `cart_id` và `X-Vani-Cart-Token` để gộp giỏ vãng lai; giỏ không hợp lệ → 404 `cart.not_found`, không tạo phiên. Lỗi: 401 `customer.invalid_credentials`, 429 `customer.too_many_attempts`.

- Gửi: `email`*, `password`*, `device`, `cart_id`
- 200 → `data`: `id`, `phone`, `email`, `email_verified`, `phone_verified`, `can_verify_phone`, `full_name`, `birth_date`, `gender`, `registered`, `has_password`, `preferred_locale`; `meta`: `token`, `token_type`, `status`, `cart_id`

### `POST /auth/password/forgot`

Quên mật khẩu — gửi link đặt lại nếu email là tài khoản (luôn 202).

- Gửi: `email`*
- 202 → `data`: `email`

### `POST /auth/password/reset`

Đặt mật khẩu mới bằng email + token trong link email (thu hồi mọi phiên).

- Gửi: `email`*, `token`*, `password`*, `password_confirmation`*
- 204

### `POST /auth/logout`

Đăng xuất.

- 204

### `GET /auth/social`

Nhà cung cấp đăng nhập mạng xã hội đang bật.

Đăng nhập mạng xã hội đang đóng băng (không có nhà cung cấp).

- 200 → `data[]`: `code`, `label`

### `POST /auth/social/{provider}/start`

Bắt đầu đăng nhập mạng xã hội.

`redirect_uri` phải nằm trong `VANI_AUTH_REDIRECT_URIS`. Chuyển khách tới `url`, giữ `state` (10 phút, một lần).

- Gửi: `redirect_uri`*
- 200 → `data`: `url`, `state`

### `POST /auth/social/{provider}/complete`

Hoàn tất đăng nhập mạng xã hội.

Kết quả như `POST /auth/login`, gồm cả gộp giỏ. Tài khoản mới mà thiếu `accept_terms` → 422 `customer.terms_required`; gọi lại với cùng `state` và `params` trong 10 phút.

- Gửi: `state`*, `params`*, `accept_terms`, `device`, `cart_id`
- 200 → `data`: `id`, `phone`, `email`, `email_verified`, `phone_verified`, `can_verify_phone`, `full_name`, `birth_date`, `gender`, `registered`, `has_password`, `preferred_locale`; `meta`: `token`, `token_type`, `status`, `cart_id`

### `GET /me`

Hồ sơ khách.

- 200 → `data`: `id`, `phone`, `email`, `email_verified`, `phone_verified`, `can_verify_phone`, `full_name`, `birth_date`, `gender`, `registered`, `has_password`, `preferred_locale`

### `PATCH /me`

Sửa hồ sơ (một phần).

- Gửi: `full_name`, `email`, `birth_date`, `gender`
- 200 → `data`: `id`, `phone`, `email`, `email_verified`, `phone_verified`, `can_verify_phone`, `full_name`, `birth_date`, `gender`, `registered`, `has_password`, `preferred_locale`

### `PUT /me/password`

Đặt/đổi mật khẩu.

Thu hồi mọi phiên khác của khách (token khác nhận 401); phiên đang gọi được giữ.

- Gửi: `current_password`, `password`*, `password_confirmation`*
- 204

### `POST /me/phone/code`

Gửi mã xác minh số điện thoại trên hồ sơ.

Đã xác minh hoặc chưa có số → 409 `customer.phone_already_verified`; cửa hàng chưa có kênh gửi mã → 422 `customer.otp_unavailable`.

- 202 → `data`: `challenge_id`, `channel`, `expires_in`, `resend_in`

### `POST /me/phone/verify`

Xác minh số điện thoại trên hồ sơ.

Sai hoặc hết hạn mã → 422 `customer.otp_invalid`.

- Gửi: `code`*
- 200 → `data`: `id`, `phone`, `email`, `email_verified`, `phone_verified`, `can_verify_phone`, `full_name`, `birth_date`, `gender`, `registered`, `has_password`, `preferred_locale`

### `POST /me/email/verification`

Gửi lại link xác minh email.

Email chưa xác minh (vừa đổi/thêm trong hồ sơ — `PATCH /me` tự gửi một lần). Đã xác minh hoặc chưa có email → 409 `customer.email_already_verified`.

- 202 → `data`: `email`

### `GET /me/addresses`

Sổ địa chỉ.

- 200 → `data[]`: `id`, `label`, `full_name`, `phone`, `street_line`, `is_default`, `country_code`, `region_code`, `region`, `city_code`, `city`, `postal_code`, `formatted`

### `POST /me/addresses`

Thêm địa chỉ.

Tối đa 20 địa chỉ. Trường theo nước như `shipping_address` khi đặt hàng.

- Gửi: `label`, `full_name`, `phone`, `country_code`, `region_code`, `region`, `city_code`, `city`, `postal_code`, `street_line`, `is_default`
- 201 → `data`: `id`, `label`, `full_name`, `phone`, `street_line`, `is_default`, `country_code`, `region_code`, `region`, `city_code`, `city`, `postal_code`, `formatted`

### `PATCH /me/addresses/{address}`

Sửa địa chỉ (một phần).

- Gửi: `label`, `full_name`, `phone`, `country_code`, `region_code`, `region`, `city_code`, `city`, `postal_code`, `street_line`, `is_default`
- 200 → `data`: `id`, `label`, `full_name`, `phone`, `street_line`, `is_default`, `country_code`, `region_code`, `region`, `city_code`, `city`, `postal_code`, `formatted`

### `DELETE /me/addresses/{address}`

Xoá địa chỉ.

- 204

### `GET /me/consents`

Đồng ý nhận tin.

- 200 → `data[]`: `channel`, `purpose`, `granted`, `granted_at`, `revoked_at`, `source`

### `PUT /me/consents`

Đổi đồng ý nhận tin.

- Gửi: `channel`*, `purpose`*, `granted`*
- 200 → `data[]`: `channel`, `purpose`, `granted`, `granted_at`, `revoked_at`, `source`

### `GET /me/orders`

Đơn của khách.

- Gửi: `page`, `per_page`
- 200 → `data[]`: `id`, `number`, `status{code, label}`, `order_status`, `payment_status`, `fulfillment_status`, `payment_method`, `payment_method_label`, `placed_at`, `can_cancel`, `cancellation_reasons[]{code, label}`, `customer{full_name, phone, email}`, `shipping_address{region_code, region, city_code, city, postal_code, street_line, country_code}`, `shipping_method{label, fee}`, `lines[]{id, variant_id, sku, name, variant_options[], variant_label, quantity, unit_price, discount, total, image_url, compare_at, options[], components[]}`, `adjustments[]{type, code, label, amount}`, `subtotal{amount, currency, formatted}`, `discount{amount, currency, formatted}`, `shipping_fee{amount, currency, formatted}`, `fees[]{code, label, order_line_id, amount}`, `fees_total{amount, currency, formatted}`, `tax_included{amount, currency, formatted}`, `import_duties_excluded`, `total{amount, currency, formatted}`, `due_on_delivery{amount, currency, formatted}`, `pricing{list_amount, markdown, promotion_discount, voucher_discount, other_discount, vouchers[]}`, `timeline[]{type, to, at}`, `shipments[]{carrier, service, tracking_number, status, events[]}`, `returns[]{id, number, order, status, status_label, reason_code, reason, resolution, return_tracking_number, attachments[], can_add_photos, refund, created_at, lines[]}`, `returnable{lines, deadline}`, `receipt{confirmed_at, returns_waived, can_confirm}`, `extensions`, `payment{id, method, status, amount, expires_at, action, error, retryable, switchable_to_cod, order}`; `meta`: `page`, `per_page`, `total`

### `GET /me/orders/{order}`

Một đơn của khách.

- 200 → `data`: `id`, `number`, `status{code, label}`, `order_status`, `payment_status`, `fulfillment_status`, `payment_method`, `payment_method_label`, `placed_at`, `can_cancel`, `cancellation_reasons[]{code, label}`, `customer{full_name, phone, email}`, `shipping_address{region_code, region, city_code, city, postal_code, street_line, country_code}`, `shipping_method{label, fee}`, `lines[]{id, variant_id, sku, name, variant_options[], variant_label, quantity, unit_price, discount, total, image_url, compare_at, options[], components[]}`, `adjustments[]{type, code, label, amount}`, `subtotal{amount, currency, formatted}`, `discount{amount, currency, formatted}`, `shipping_fee{amount, currency, formatted}`, `fees[]{code, label, order_line_id, amount}`, `fees_total{amount, currency, formatted}`, `tax_included{amount, currency, formatted}`, `import_duties_excluded`, `total{amount, currency, formatted}`, `due_on_delivery{amount, currency, formatted}`, `pricing{list_amount, markdown, promotion_discount, voucher_discount, other_discount, vouchers[]}`, `timeline[]{type, to, at}`, `shipments[]{carrier, service, tracking_number, status, events[]}`, `returns[]{id, number, order, status, status_label, reason_code, reason, resolution, return_tracking_number, attachments[], can_add_photos, refund, created_at, lines[]}`, `returnable{lines, deadline}`, `receipt{confirmed_at, returns_waived, can_confirm}`, `extensions`, `payment{id, method, status, amount, expires_at, action, error, retryable, switchable_to_cod, order}`

### `GET /me/returns`

Yêu cầu đổi/trả của khách, mới nhất trước.

Gộp từ mọi đơn. Mỗi phần tử cùng hình dạng `returns[]` của đơn, kèm `order`.

- Gửi: `page`, `per_page`
- 200 → `data[]`: `id`, `number`, `order{id, number}`, `status`, `status_label`, `reason_code`, `reason`, `resolution`, `return_tracking_number`, `attachments[]{id, url}`, `can_add_photos`, `refund{amount, currency, formatted}`, `created_at`, `lines[]{order_line_id, name, quantity}`; `meta`: `page`, `per_page`, `total`

### `POST /me/orders/{order}/cancel`

Huỷ đơn của khách.

- Gửi: `reason_code`, `reason`, `reason_code`*, `reason`*
- 200 → `data`: `id`, `number`, `status{code, label}`, `order_status`, `payment_status`, `fulfillment_status`, `payment_method`, `payment_method_label`, `placed_at`, `can_cancel`, `cancellation_reasons[]{code, label}`, `customer{full_name, phone, email}`, `shipping_address{region_code, region, city_code, city, postal_code, street_line, country_code}`, `shipping_method{label, fee}`, `lines[]{id, variant_id, sku, name, variant_options[], variant_label, quantity, unit_price, discount, total, image_url, compare_at, options[], components[]}`, `adjustments[]{type, code, label, amount}`, `subtotal{amount, currency, formatted}`, `discount{amount, currency, formatted}`, `shipping_fee{amount, currency, formatted}`, `fees[]{code, label, order_line_id, amount}`, `fees_total{amount, currency, formatted}`, `tax_included{amount, currency, formatted}`, `import_duties_excluded`, `total{amount, currency, formatted}`, `due_on_delivery{amount, currency, formatted}`, `pricing{list_amount, markdown, promotion_discount, voucher_discount, other_discount, vouchers[]}`, `timeline[]{type, to, at}`, `shipments[]{carrier, service, tracking_number, status, events[]}`, `returns[]{id, number, order, status, status_label, reason_code, reason, resolution, return_tracking_number, attachments[], can_add_photos, refund, created_at, lines[]}`, `returnable{lines, deadline}`, `receipt{confirmed_at, returns_waived, can_confirm}`, `extensions`, `payment{id, method, status, amount, expires_at, action, error, retryable, switchable_to_cod, order}`

### `GET /me/cart`

Giỏ đang mở của khách.

Khách đăng nhập không cần `X-Vani-Cart-Token`. Giỏ đổi theo thị trường của request.

- 200 → `data`: `id`, `status`, `currency`, `item_count`, `subtotal{amount, currency, formatted}`, `selected_subtotal{amount, currency, formatted}`, `selected_count`, `checkout_ready`, `voucher_codes[]`, `payable_line_ids[]`, `lines[]{id, variant_id, quantity, selected, sku, product, unit_price, compare_at, price_when_added, line_total, issues[], options[], components[]}`, `discount_summary{code, discount, total}`, `promotion_hints[]{name, target, shortfall, message}`, `shipping_discount{amount, currency, formatted}`, `skipped_promotions[]{name, reason, message}`, `notices[]{code, text, tone, variant_ids[]}`, `extensions`

### `GET /me/prices`

Giá riêng của khách (thành viên, ẩn giá).

Dùng cho trang dựng sẵn hoặc cache chung, nơi luôn hiện giá chung. `prices` chỉ có biến thể mà giá theo nhóm thấp hơn giá chung (tối đa 200 id). `products` chỉ có khi cửa hàng ẩn giá với khách chưa đăng nhập (tối đa 100 id). Map rỗng là `{}`. Không cache.

- Gửi: `variant_ids[]`, `product_ids[]`
- 200 → `data`: `group`, `prices`, `products`

### `GET /me/export`

Xuất dữ liệu cá nhân.

`sections` do các tính năng đang bật góp.

- 200 → `data`: `exported_at`, `profile{id, phone, email, full_name, birth_date, gender, registered, has_password, preferred_locale, email_verified, phone_verified, registered_at, created_at}`, `addresses[]{id, label, full_name, phone, street_line, is_default, country_code, region_code, region, city_code, city, postal_code, formatted}`, `orders[]{number, placed_at, status, total, currency, contact, note, shipping_address, lines[]}`, `consents[]{channel, purpose, granted, granted_at, revoked_at, source}`, `linked_accounts[]{provider, linked_at}`, `consent_history[]{channel, purpose, action, policy_version, source, created_at}`, `sections[]{code, label, entries[]}`

### `GET /me/delete`

Kiểm tra xoá tài khoản được không.

Không xoá được khi còn đơn hoặc đổi trả đang mở.

- 200 → `data`: `deletable`, `blockers[]{type, reference, label}`

### `POST /me/delete`

Xoá tài khoản (nhập lại mật khẩu hoặc mã một lần từ POST /me/delete/code).

- Gửi: `password`, `code`
- 204

### `POST /me/delete/code`

Gửi mã một lần xác nhận xoá tài khoản (email trên hồ sơ, hoặc SMS/ZNS khi chưa có email).

Không có kênh gửi mã → 422 `customer.otp_unavailable`.

- 200 → `data`: `channel`, `expires_in`
