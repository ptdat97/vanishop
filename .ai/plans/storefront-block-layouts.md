# Chuẩn hoá block storefront và bố cục sản phẩm

- Ngày: 2026-12-28 · Yêu cầu: dồn block nội dung storefront về StorefrontExtras, Core giữ cơ chế
- Trạng thái: Xong

## Phân tích

- Module/plugin sở hữu: Builder và `BlockLayout` ở `modules/Storefront`; block nội dung ở `custom/plugin-base/StorefrontExtras`; block chuyên biệt Recommendation/PricingCampaign giữ tại plugin sở hữu.
- Tái sử dụng: `Modules\Storefront\Contracts\BlockLayout` đã là `#[PluginApi]`, hỗ trợ `rail`, `grid`, `mosaic`; ProductTabs, Campaign, ForYou, Trending đã dùng API này.
- Hợp đồng bị đụng: schema khối `product_grid`; không đổi chữ ký API Core.
- Rủi ro: giữ nguyên type và khóa cấu hình `product_grid` để Builder đã lưu tiếp tục render; mặc định `grid`.

## Các bước

| # | Việc | File | Test | Trạng thái |
|---|---|---|---|---|
| 1 | Đưa `product_grid` về StorefrontExtras, giữ type/cấu hình cũ và thêm lựa chọn bố cục | `custom/plugin-base/StorefrontExtras/**` | StorefrontExtras feature + contract | ✅ |
| 2 | Khai báo schema và cập nhật tài liệu gốc | schema, OpenAPI, tài liệu storefront/plugin | Architecture | ✅ |
| 3 | Cập nhật snapshot API có chủ ý và chạy lại kiểm tra | `tests/Architecture/*.snapshot` | Architecture | ✅ |

## Kiểm thử

- `php artisan test --compact custom/plugin-base/StorefrontExtras/Tests/Feature/StorefrontExtrasTest.php`
- `php artisan test --compact --testsuite=Architecture`
- `php artisan test --compact modules/Storefront/Tests/Feature/NativeStorefrontTest.php`
- `php artisan test --compact modules/Storefront/Tests/Feature/ProductViewsTest.php`
- `vendor/bin/pint --dirty --format agent`

## Docs cần cập nhật

- `docs/14-storefront/storefront.md`, `docs/05-plugin/specs/storefront-extras.md`, `docs/05-plugin/plugin-catalog.md`, `docs/00-overview/module-features.md`, `docs/04-extension/CHANGELOG-extension.md`.

## Kết quả

Feature StorefrontExtras 104/104; Architecture 149 passed, 1 skipped; NativeStorefront 35/35; ProductViews 6/6; Recommendation 26/26; PricingCampaign 26/26. Pint passed.
