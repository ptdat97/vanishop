# Catalog

> Vòng 1 · Mức domain: **Rich (biến thể) + CRUD (thuộc tính, thương hiệu)** · Tài liệu: [catalog-pricing.md](../../docs/03-domains/catalog-pricing.md)

## Trách nhiệm

Sản phẩm, SKU (variant) theo 1–3 trục tuỳ chọn, danh mục, bộ sưu tập, thương hiệu, thuộc tính, media, tìm kiếm SQL.

## Bất biến

Bất biến thương mại: [danh mục](../../docs/07-database/database.md#2-danh-mục-bất-biến), cột *Sở hữu* = Catalog. Dưới đây chỉ ghi luật riêng của module.

- SKU đã phát sinh dữ liệu (đơn, tồn, giá…) không xoá được (`VariantUsage`).
- Chuyển sản phẩm đơn ⇄ có biến thể giữ id SKU và lịch sử thương mại.
- Tìm kiếm chỉ bằng SQL (provider `database`).
- Set bán một SKU (ADR-059): món thuộc sản phẩm khác, không bao giờ là set khác; SKU đang là món của set không xoá được. `variants.set_discount_percent` khác null: Pricing tự tính giá set.

## Bảng sở hữu

- `brands`
- `brand_translations`
- `categories`
- `category_translations`
- `attributes`
- `attribute_translations`
- `attribute_values`
- `attribute_value_translations`
- `media`
- `mediables`
- `products`
- `product_translations`
- `category_product`
- `product_attribute_values`
- `collections`
- `collection_translations`
- `collection_product`
- `variants`
- `media_folders`
- `link_types`
- `link_type_translations`
- `product_link_groups`
- `product_link_group_items`
- `videos`
- `product_video`
- `option_types`
- `option_type_translations`
- `option_values`
- `option_value_translations`
- `product_options`
- `product_option_values`
- `variant_option_values`
- `variant_components`
- `slug_redirects`
- `product_listing`
- `product_listing_prices`
- `product_facet_values`

Bảng đã xoá (migration cũ vẫn tạo, migration sau xoá): `product_view_stats` — 0.5.183, lượt xem chuyển sang plugin `vani.product-views`; `search_term_daily` — 2026-12-26, từ khoá khách tìm chuyển sang plugin `vani.search-terms`.

## Contract công bố

| Contract | Loại | Ghi chú |
|---|---|---|
| `CatalogImporter` | interface | giữa module |
| `CatalogLookup` | interface | plugin |
| `CatalogReader` | interface | plugin |
| `CategoryDirectory` | interface | plugin (0.5.110) |
| `CollectionDirectory` | interface | plugin |
| `CollectionPages` | interface | giữa module |
| `CustomsDirectory` | interface | giữa module |
| `ImageFormat` | interface | tag `catalog.image-format`, plugin |
| `ImageSizeProvider` | interface | tag `vani.catalog.image_sizes`, plugin |
| `ListingAvailability` | interface | giữa module |
| `ListPrices` | interface | giữa module |
| `MediaDirectory` | interface | plugin |
| `MediaUrls` | interface | plugin |
| `ProductLinks` | interface | plugin |
| `ProductViewRecorder` | interface | giữa module |
| `PublicationSchedule` | interface | giữa module |
| `SearchTermRecorder` | interface | giữa module |
| `VariantComponents` | interface | giữa module (ADR-059) |
| `VariantDirectory` | interface | plugin |
| `VariantFieldProvider` | interface | tag `vani.catalog.variant_fields`, plugin |
| `VariantUsage` | interface | tag `vani.catalog.variant_usage`, plugin |
| `VideoDriver` | interface | tag `catalog.video-driver`, plugin |

## Event

`ProductArchived`, `ProductCreated`, `ProductDuplicated`, `ProductListingProjected`, `ProductUpdated`, `ProductViewed`, `ProductsSearched`, `VariantCreated`

---

Bảng sở hữu và contract lấy từ code (migration `Schema::create`, `Contracts/`, `#[PluginApi]`); arch test D5 kiểm README liệt kê đủ bảng sở hữu. "plugin" = API cho plugin (ADR-048); "giữa module" = chỉ module khác của Core dùng.
