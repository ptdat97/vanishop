# Trạng thái triển khai

> **Một cửa hàng, một chủ sở hữu, một người bán. Mục tiêu hiện tại: hoàn thiện Core cho cửa hàng SME và website đặt hàng tối giản ([vision](vision.md#giai-đoạn-hiện-tại-tập-trung-core)).** Việc kế tiếp: [roadmap](../20-roadmap/roadmap.md#việc-kế-tiếp). ERP connector vẫn đóng băng ([roadmap](../20-roadmap/roadmap.md)); hạng mục ngoài phạm vi: [ADR-033](../19-adr/ADR-033-out-of-scope.md).
>
> **Đối chiếu source ngày 2026-12-30, Core `0.5.248`, Extension API `1.110.0`**: 17 module, 39 plugin (6 đi cùng Core) — giai đoạn `dev`, chưa cam kết tương thích ngược ([ADR-048](../19-adr/ADR-048-extension-api-version.md)). Đây là snapshot code, không phải xác nhận đã triển khai production. Thay đổi theo từng bản chỉ ghi ở [CHANGELOG-extension](../04-extension/CHANGELOG-extension.md), không chép lại ở đây; backlog: [reference-parity-refactor §6b](../20-roadmap/reference-parity-refactor.md); tách Core/plugin: [core-plugin-extraction](../20-roadmap/core-plugin-extraction.md).
>
> Đếm lại: phiên bản `config/vanishop.php`; module `config/modules.php`; plugin `ls custom/{plugin,plugin-base}/*/vanishop.json | wc -l`; trạng thái plugin `php artisan vani:plugin:list`.

## Kết luận review kiến trúc

Đánh giá mới nhất (2026-12-22): [architecture-assessment](../20-roadmap/architecture-assessment.md); việc tiếp theo: [modernization-roadmap](../20-roadmap/modernization-roadmap.md).

- **Modular Monolith:** 17 module chạy trong một ứng dụng Laravel, theo thứ tự ở `config/modules.php`. Ranh giới namespace, chiều phụ thuộc và quyền sở hữu bảng được kiểm tra bởi `tests/Architecture/ModuleBoundaryTest.php`; bộ `tests/Architecture` có 150 test: 147 đạt, 1 bỏ qua, 2 đỏ ([CI đang đỏ](#ci-đang-đỏ), 2026-12-30). Đây là bằng chứng tĩnh, không chứng minh mọi luồng runtime hay triển khai production.
- **DDD thực dụng:** bounded context và contract tách theo nghiệp vụ; `PlaceOrder` là điều phối đồng bộ qua nhiều module trên cùng database. Không có căn cứ từ bộ architecture test hiện tại để kết luận cần viết lại ranh giới module.
- **Microkernel và plugin:** 39 plugin (6 trong `custom/plugin-base/`, 33 trong `custom/plugin/`, repo `vanishop-plugins`) đăng ký implementation qua manifest, contract và extension point. Plugin chạy trong cùng process PHP và có quyền của ứng dụng; đây **không phải sandbox** hay hệ thống tải plugin của bên thứ ba an toàn. Extension API còn ở giai đoạn `dev`.
- **API-first có giới hạn rõ:** Storefront API v1 được dùng chung với storefront native; Integration API v1 có một phần endpoint đọc/ghi; Admin API v1 còn ở mức Designed. Vì vậy không mô tả toàn bộ sản phẩm là API-first.
- **Database, transaction và concurrency:** MySQL/InnoDB là mục tiêu production; checkout và tồn kho dùng transaction/row locks, còn worker outbox dùng `FOR UPDATE SKIP LOCKED`. Cache và queue mặc định là database; Redis/Horizon dùng khi có nhiều web node, không có dự phòng: Redis lỗi thì gián đoạn ([ADR-056](../19-adr/ADR-056-redis-without-fallback.md)); không có Redis counter cho flash sale. Các cơ chế này có test concurrency, nhưng tải production chưa được đo.
- **Ranh giới event/outbox:** event nghiệp vụ được dispatch sau commit; listener Integration sau đó ghi event feed và fan-out outbox trong transaction riêng. Đây không phải transactional outbox nguyên tử với transaction đặt đơn. Nếu process dừng giữa hai bước, reconciliation định kỳ bù các event thuộc phạm vi hỗ trợ; xem [consistency](../02-architecture/consistency.md) và [integration-platform](../11-integration/integration-platform.md).
- **Phân loại hoàn thiện:** `Completed` nghĩa là hoàn tất trong phạm vi một cửa hàng đã chốt (bán trong nước bằng VND; bán ra nước ngoài theo [ADR-061](../19-adr/ADR-061-cross-border-markets.md)), không có nghĩa mọi tính năng thương mại đã có. Không có module nào được xếp `Needs Refactor` chỉ dựa trên bằng chứng hiện có; các giới hạn cụ thể và việc còn thiếu được ghi ở bảng module, backlog và P0/P1/P2 bên dưới.

## Việc còn mở

Lịch sử thay đổi: [CHANGELOG-extension](../04-extension/CHANGELOG-extension.md), [roadmap §2](../20-roadmap/roadmap.md) và git history.

**Chưa xong** (backlog [§6b](../20-roadmap/reference-parity-refactor.md)): L24, L37, L41, L47 (chạy đủ tải staging), L51 (phần còn lại của rà soát kiến trúc), L68, L76, L77, L108, L110, L117 (sửa đơn đã xong; còn đơn quốc tế, webhook), L160 (Zalo chưa chạy với tài khoản thật). Kết nối dịch vụ ngoài chưa dùng đã bỏ hẳn ([ADR-033](../19-adr/ADR-033-out-of-scope.md) mục 8); Admin API đóng băng theo Owner.

## Thang trạng thái

| Trạng thái | Nghĩa |
|---|---|
| **Implemented** | Code đã có, có test pass, dùng được theo đúng tài liệu |
| **Partially Implemented** | Đã có code nhưng thiếu phần đã thiết kế (ghi rõ thiếu gì) |
| **Designed** | Có thiết kế chi tiết trong `docs/`, chưa có code |
| **Planned** | Mới có ý định hoặc phác thảo, chưa có thiết kế chi tiết |
| **Completed** | Hoàn tất trong phạm vi sản phẩm đã chốt; không hàm ý mọi tính năng tương tự thị trường |
| **Partial** | Đã có implementation nhưng còn giới hạn hoặc backlog |
| **Missing** | Chưa có implementation trong source |
| **Needs Refactor** | Có bằng chứng xác nhận về vấn đề cấu trúc cần refactor, không chỉ là thiếu tính năng |

## Tổng quan

Đã có code: nền tảng (slice 0), Catalog → Order → Payment → Fulfillment → Returns (slice 1–9b), plugin chứng minh kiến trúc (slice 10), Integration platform phần lõi (slice 11), một cửa hàng — brand là thuộc tính catalog ([ADR-028](../19-adr/ADR-028-single-store-brand-as-catalog.md), slice 12), microkernel với chính sách thương mại là plugin hệ thống ([ADR-029](../19-adr/ADR-029-commerce-microkernel.md), slice 12d), Customer, Notification; vận hành nhiều kho là plugin `vani.warehouse` ([ADR-042](../19-adr/ADR-042-inventory-warehouse-plugins.md)). Trạng thái từng phần ở bảng bên dưới; lịch sử theo slice ở [roadmap §2](../20-roadmap/roadmap.md) và git history.

## Nền tảng

| Hạng mục | Trạng thái | Bằng chứng / Ghi chú |
|---|---|---|
| Laravel 13, PHP 8.4 | Implemented | `laravel/framework` 13.48; `composer.json` yêu cầu `php ^8.4`, lock giải theo 8.4.28 |
| `modules/` + autoload `Modules\`, `ModuleServiceProvider`, `config/modules.php` | Implemented | `app/Providers/ModuleServiceProvider.php` |
| `custom/plugin-base/`, `custom/plugin/` + autoload `Plugin\`; theme `custom/theme/vani-base` | Implemented | |
| MySQL | Implemented (dev) | `.env` dùng database `vanishop`; mức cô lập `READ COMMITTED` (ADR-016). **Máy dev đang chạy MySQL 9.7.2** (DBngin); CI dùng MySQL 8.4 theo ADR-016 |
| Locale `vi` (mới cài chỉ tiếng Việt; bật `en` ở Admin → Cài đặt → Cửa hàng, test chạy `vi,en`), tiền `VND`, `APP_NAME=VaniShop` | Implemented | `.env`, `.env.example` |
| Inertia v3 + Vue 3 + TypeScript 5.9 (Admin) | Implemented | `resources/js/admin.ts`; build + `vue-tsc` pass |
| Bộ component Admin trên Reka UI ([ADR-039](../19-adr/ADR-039-admin-ui-reka.md)) | Implemented | `AdminButton`, `AdminPanel`, `ProgressBar`, `PageHeader`, bảng, phân trang, ô nhập và hộp thoại dùng chung. `AdminUiTest` kiểm tra quy ước của trang module và plugin. |
| CI | Implemented, **đang đỏ từ 2026-12-28** ([lý do](#ci-đang-đỏ)) | `.github/workflows/ci.yml`; các job và bước: [testing §8](../17-testing/testing.md#8-ci) |
| Larastan | Implemented | Level 6, không còn baseline (2026-12-18, L51; chỗ cố ý kiểm dữ liệu plugin trả sai kiểu dùng `@phpstan-ignore` có lý do), CI chặn lỗi mới; type coverage 100% (CI `--min=100` từ 2026-12-03); `composer audit` trong CI (ADR-032) |
| Redis, Horizon | Implemented (tuỳ chọn) | Horizon đã cài + cấu hình (hàng đợi ưu tiên, dashboard dưới Admin, quyền `system.monitor`); Redis lỗi thì gián đoạn, không chuyển về database ([ADR-056](../19-adr/ADR-056-redis-without-fallback.md)). Mặc định vẫn là `database`; một web node không cần Redis ([ADR-052](../19-adr/ADR-052-sme-load-targets.md)) |
| Lưu trữ S3 tại VN, backup, metric | Partially Implemented | S3 (`VANI_MEDIA_DISK=s3`, disk `s3_backup`), backup hằng đêm + monitor, Pulse tự host, cảnh báo tự động qua email/plugin (0.3.30); đã diễn tập khôi phục trên staging Docker (2026-12-22), chưa trên hạ tầng thật (ADR-032) |

## Theo bounded context

Tính năng đã có: [module-features](module-features.md). Contract, bảng và bất biến: `modules/<Tên>/README.md`. Bảng này chỉ ghi mức hoàn thiện và phần còn thiếu.

| Context | Trạng thái | Còn thiếu |
|---|---|---|
| **Shared** | Completed | — |
| **Identity** | Partial | SSO; gửi thông báo khi đăng nhập từ IP mới (đã ghi audit + log). Theo quyết định: không dùng 2FA (ADR-020), quyền không giới hạn theo kho |
| **Extension** | Partial | Xuất metric `hook_duration_ms` (hiện chỉ đo trong request và cảnh báo hook chậm vào log); API còn giai đoạn `dev`, không sandbox plugin |
| **Catalog** | Partial | Loại điều kiện bộ sưu tập tự động do plugin góp (L108), chuyển mã video (L24) |
| **Pricing** | Completed | — (giá theo số lượng ngoài phạm vi, [ADR-033](../19-adr/ADR-033-out-of-scope.md)) |
| **Inventory** | Partial | Nhập lưới tồn bằng `.xlsx` (mới nhận CSV; phiếu nhập và kiểm kê đã nhận `.xlsx`), counter Redis cho flash sale ([inventory](../08-inventory/inventory.md)) |
| **Cart** | Completed | — |
| **Promotion** | Partial | Báo cáo campaign chưa tính đơn chỉ hưởng giá bảng giá ([promotion](../03-domains/promotion.md)) |
| **Checkout** | Completed | — (phí giao không tính VAT theo quyết định của Owner, 2026-12-30) |
| **Ordering** | Partial | Sửa đơn quốc tế, webhook sửa đơn (L117) |
| **Fulfillment** | Partial | Nhận tại cửa hàng (`FulfillmentMethod`, Designed), chuyển giữ hàng giữa kho, chế độ external, hãng thật (plugin, chưa chốt hãng) |
| **Returns** | Partial | Store credit, nhãn trả hàng ([order §7](../09-order/order.md#7-returns-rma)) |
| **Payment** | Partial | Phê duyệt hoàn tiền 2 bước, hết hạn giữ tiền phía cổng ([payment](../10-payment/payment.md)) |
| **Customer** | Partial | `/me/returns` ([customer](../03-domains/customer.md)) |
| **Notification** | Partial | Email HTML theo theme, chiến dịch marketing, kênh dự phòng cho tin giao dịch ([notification §7](../03-domains/notification.md)) |
| **Integration** | Partial (đóng băng) | Một số endpoint ghi; connector thật ([integration-platform](../11-integration/integration-platform.md)) |
| **Storefront** | Partial | L24, L68 ([storefront](../14-storefront/storefront.md)) |
| **Reporting** (plugin `vani.reports`) | Partial | Báo cáo khách hàng, `vani.advanced-reports` |
| **Content** (plugin `vani.cms`) | Partial | Thẻ bài viết |

## API

Danh sách endpoint và hợp đồng: [api](../06-api/api.md) và `docs/api/openapi`.

| API | Trạng thái |
|---|---|
| `/api/storefront/v1` | Implemented; storefront native dùng chung service, đủ cặp cho mỗi trang mua hàng. Riêng `/me/returns` chưa có |
| `/api/payments/{gateway}/callback`, `/api/shipping/{carrier}/webhook` | Implemented |
| `/api/integration/v1` | Partially Implemented (đóng băng) |
| `/api/admin/v1` | Designed |
| Route Admin (web, Inertia) | Implemented dưới `/{đường dẫn Admin}`; theo module ở [module-features](module-features.md) |

## Database

Bảng và cột thật: [schema.generated](../07-database/schema.generated.md) (sinh bằng `php artisan vani:docs:schema`, CI chạy `--check`); bảng theo context và bất biến: [database](../07-database/database.md). Cài mới và dữ liệu demo: [README](../../README.md).

## Plugin

> 39 plugin (6 trong `custom/plugin-base/`, 33 trong `custom/plugin/`, repo `vanishop-plugins`) (2026-12-30). Phân loại dưới đây đánh giá implementation trong source, không khẳng định plugin đã cấu hình hoặc kiểm thử với nhà cung cấp production. Phạm vi, extension point và plugin dự kiến: [plugin-catalog](../05-plugin/plugin-catalog.md).

| Phân loại | Plugin |
|---|---|
| **Completed trong phạm vi đã chốt** (38) | `vani.abandoned-cart`, `vani.back-in-stock`, `vani.bank-statement`, `vani.bank-transfer`, `vani.bundles`, `vani.cms`, `vani.cod`, `vani.cod-risk-guard`, `vani.compliance-vn`, `vani.cost-price`, `vani.coupon-code`, `vani.einvoice`, `vani.lookbook`, `vani.loyalty`, `vani.media-webp`, `vani.phone-vn`, `vani.preorder`, `vani.pricing-campaign`, `vani.product-reviews`, `vani.product-views`, `vani.promotion-rules`, `vani.provinces-vn`, `vani.recommendation`, `vani.reports`, `vani.scarcity-signals`, `vani.search-terms`, `vani.shipping-flat-rate`, `vani.shipping-international`, `vani.size-chart`, `vani.store-contents`, `vani.storefront-extras`, `vani.tax-vn-vat`, `vani.tiptap-editor`, `vani.tracking-pixels`, `vani.video-youtube`, `vani.warehouse`, `vani.wishlist`, `vani.workflow` |
| **Partially Implemented** (1) | `vani.zalo-zns`: gửi tin và mã xác thực đã có code và test giả lập; chưa chạy với Official Account thật (L160) |

Mọi plugin có manifest, provider, README và test; mười plugin `bundled` tự cài khi `vani:install`: `vani.cod`, `vani.bank-transfer`, `vani.shipping-flat-rate`, `vani.cms`, `vani.tiptap-editor`, `vani.storefront-extras` đi cùng Core; `vani.tax-vn-vat`, `vani.provinces-vn`, `vani.phone-vn`, `vani.compliance-vn` khi có `custom/plugin` ([ADR-064](../19-adr/ADR-064-market-plugins-optional.md)).

## Chất lượng

| Hạng mục | Trạng thái |
|---|---|
| Unit + feature test | Implemented: 330 file test trong module, 11 trong plugin hệ thống, 145 trong `tests/` (2026-12-30; plugin tuỳ chọn tự mang test; đếm: `find modules -name '*Test.php' \| wc -l`); không phải tỷ lệ coverage. Chạy theo hướng dẫn tại [testing](../17-testing/testing.md). |
| Architecture test | Implemented: `tests/Architecture`; luật → test: [boundaries §3](../../.ai/architecture/boundaries.md#3-luật--test-thi-hành) |
| Test trình duyệt (Pest Browser + Playwright) cho Admin và storefront | Implemented: `tests/Browser` (62 file); cần cài Playwright để chạy (`npx playwright install`) |
| Concurrency test | Implemented: `tests/Concurrency` (12 file); phạm vi ở [testing §1](../17-testing/testing.md) |
| Observability | Partially: correlation id, metric, `/health`, 13 điều kiện cảnh báo; chưa có tracing ([observability](../16-observability/observability.md)) |

## CI đang đỏ

Đo 2026-12-30 trên SQLite: 2.905 đạt, 16 đỏ, 5 bỏ qua; kết quả như nhau khi có hay không có `custom/plugin`. Chưa thấy lỗi nào khách gặp phải trong nhóm này.

| Nhóm | Số | Nguyên nhân | Hướng sửa |
|---|---|---|---|
| Đổi dữ liệu rồi vẫn thấy bản cũ (`SeoShareTest`, `LocalizedSeoTest`, `ProductLinkTest`…) | 8 | Bản tối ưu truy vấn 2026-12-28 ghi nhớ sản phẩm trong một request. Test gửi nhiều request trong một tiến trình nên dùng lại bản nhớ; bỏ bản nhớ giữa các request thì cả 8 đạt | `Tests\TestCase::call()` bỏ bản nhớ như đang làm với giỏ |
| Test chưa theo code mới (`MediaLibraryTest`, `CatalogIsolationTest`, `VariantSelectorTest`) | 4 | Cài đặt "Ảnh thay thế" chuyển sang giao diện, SEO thương hiệu lưu theo ngôn ngữ, đổi tên lớp CSS | Sửa test theo hành vi mới |
| Cache trang khi đổi giá (`PageCacheTest`) | 2 | Đổi giá ít sản phẩm nay xoá cache ngay thay vì chờ lô mỗi phút | Owner giữ hành vi mới (2026-12-30); sửa test theo |
| Luật view và bản dịch (`InlineScriptTest`, `TranslationKeysTest`) | 2 | File của `vendor:publish` (`resources/views/mcp`, `resources/views/vendor/mcp`, `errors/402`) | Gỡ file không dùng |

Ngoài ra: Pint đỏ ở `config/debugbar.php`, khiến CI bỏ qua PHPStan, type coverage, build và `composer audit`; PHPStan báo một lỗi ở `ThemeSettings::save()`; `StorefrontMobileBudgetTest` đỏ vì tỉ lệ ảnh thẻ là 2:3 thay vì 3:4. Vài lượt CI không chạy vì thanh toán GitHub, không liên quan tới code.

## Production readiness

**Chưa sẵn sàng mở bán.** Đã có catalog, giá, tồn kho, giỏ hàng, khuyến mãi, đặt hàng, vận đơn, đổi trả, huỷ một phần, storefront native, tài khoản khách, thông báo, nền tảng tích hợp có schema công bố, CMS và báo cáo. Còn cần thử tải staging, diễn tập khôi phục từ bucket thực, pentest và xác nhận điều kiện pháp lý, hạ tầng. [Điều kiện go-live](../20-roadmap/roadmap.md#5-go-live-gate)

`vani:production:check` kiểm tra candidate trước khi chuyển traffic. Chế độ `--runtime` kiểm tra thêm scheduler, outbox và Horizon. `vani:backup:drill --fresh` khôi phục đúng bản vừa tạo để lưu bằng chứng diễn tập. Các kết quả cần được ghi nhận trên hạ tầng triển khai. [Runbook production](../18-operations/production.md#5-quy-trình-mỗi-lần-deploy)

## Ưu tiên trước production

| Mức | Phát hiện / công việc | Bằng chứng và hành động |
|---|---|---|
| **P0** | CI của `main` phải xanh lại trước ([CI đang đỏ](#ci-đang-đỏ)). Phần code của các mục P0 đã xong; còn phần cần hạ tầng và người thật: MySQL managed có PITR (P0-2), đo tải 10 phút (P0-3), gắn cổng deploy (P0-4), giám sát từ bên ngoài (P0-5), nhân viên thật chạy đủ vòng đơn (P0-7). | Trạng thái từng mục: [modernization-roadmap](../20-roadmap/modernization-roadmap.md). |
| **P1** | Chưa có bằng chứng về load test staging, pentest/CSP, restore drill trên bucket/hạ tầng thật, pháp lý và hosting Việt Nam. | Go-live gates ở [roadmap §5](../20-roadmap/roadmap.md#5-go-live-gate); chỉ đánh dấu đạt sau khi lưu kết quả trên môi trường đích. |
| **P2** | API Admin chưa có implementation; một số endpoint ghi Integration API còn thiếu. | Chỉ xây Admin/Integration API khi có client và yêu cầu vận hành cụ thể. |
| **P2 / giới hạn đã biết** | Bridge domain event → Integration outbox chạy sau commit trong transaction riêng; process có thể dừng giữa hai bước. Reconciliation bù các loại event hỗ trợ nhưng không tạo tính nguyên tử với transaction nghiệp vụ. | Theo dõi/chạy `vani:integration:reconcile-orders`; không đổi ranh giới transaction nếu chưa có quyết định/ADR mới. |
| **P2 / giới hạn đã biết** | Extension API còn `dev`; plugin không được sandbox; cache/queue mặc định là database, nhiều web node cần cấu hình và kiểm thử Redis/Horizon; Redis counter flash sale chưa triển khai. | Không đưa code plugin không tin cậy vào cùng process. MySQL row lock là cơ chế correctness hiện tại; kiểm thử tải để quyết định nhu cầu tối ưu, không thêm Redis chỉ để thay thế invariant. |

Không có module nào được xếp **Needs Refactor** từ bằng chứng hiện có. Điều này không phủ nhận các backlog tính năng hoặc việc cần kiểm thử triển khai; không có bằng chứng đủ để khuyến nghị refactor module diện rộng.
