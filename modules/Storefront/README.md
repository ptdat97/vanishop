# Storefront

> Vòng 1 · Mức domain: **Điều phối** · Tài liệu: [storefront.md](../../docs/14-storefront/storefront.md)

## Trách nhiệm

Tầng ghép storefront: Storefront API v1 + Blade, theme, menu, block trang chủ, link, SEO (ADR-021, ADR-044).

## Bất biến

- API-first: mọi tính năng storefront có endpoint `/api/storefront/v1` (R37); hành vi ở use-case, không ở controller/view.
- Dữ liệu nghiệp vụ đọc/ghi qua contract các module khác; chỉ sở hữu cấu hình Builder trang chủ, menu, theme.
- Theme/menu/block/link là khung mở rộng của Core; trang và bài viết do `vani.cms` sở hữu (C3).

## Bảng sở hữu

Không có bảng riêng: cấu hình Builder trang chủ và menu lưu ở `settings`.

## Contract công bố

| Contract | Loại | Ghi chú |
|---|---|---|
| `CurrentCart` | interface | plugin (0.5.111) |
| `CustomerProductPrices` | interface | plugin |
| `CustomerSignIn` | interface | plugin (experimental) |
| `LinkResolver` | interface | plugin |
| `LinkType` | interface | tag `vani.storefront.link_types`, plugin |
| `MenuLinks` | interface | plugin, chỉ đọc |
| `PageSeo` | interface | plugin |
| `PrefetchesProductCards` | interface | plugin; khối khai báo trước sản phẩm (0.5.125) |
| `ProductCards` | interface | plugin |
| `PublicPageExpiry` | class | plugin |
| `SharedPageData` | interface | plugin |
| `SitemapProvider` | interface | tag `vani.storefront.sitemap`, plugin |
| `StorefrontBlock` | interface | tag `vani.storefront.blocks`, plugin |
| `StorefrontBlockConfig` | interface | plugin (experimental) |
| `StorefrontEnricher` | interface | tag `vani.storefront.enrichers`, plugin |

---

Bảng sở hữu và contract lấy từ code (migration `Schema::create`, `Contracts/`, `#[PluginApi]`); arch test D5 kiểm README liệt kê đủ bảng sở hữu. "plugin" = API cho plugin (ADR-048); "giữa module" = chỉ module khác của Core dùng.
