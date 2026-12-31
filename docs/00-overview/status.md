# Trạng thái triển khai

> **Một cửa hàng, một chủ sở hữu, một người bán. Mục tiêu hiện tại: hoàn thiện Core cho cửa hàng SME và website đặt hàng tối giản ([vision](vision.md#giai-đoạn-hiện-tại-tập-trung-core)).** Việc kế tiếp: [roadmap](../20-roadmap/roadmap.md#việc-kế-tiếp). ERP connector vẫn đóng băng ([roadmap](../20-roadmap/roadmap.md)); hạng mục ngoài phạm vi: [ADR-033](../19-adr/ADR-033-out-of-scope.md).
>
> **Đối chiếu source ngày 2026-12-31, Core `0.5.248`, Extension API `1.110.0`**: 17 module, 41 plugin (6 đi cùng Core) — giai đoạn `dev`, chưa cam kết tương thích ngược ([ADR-048](../19-adr/ADR-048-extension-api-version.md)). Đây là snapshot code, không phải xác nhận đã triển khai production. Thay đổi theo từng bản chỉ ghi ở [CHANGELOG-extension](../04-extension/CHANGELOG-extension.md), không chép lại ở đây; backlog: [reference-parity-refactor §6b](../20-roadmap/reference-parity-refactor.md); tách Core/plugin: [core-plugin-extraction](../20-roadmap/core-plugin-extraction.md).
>
> Đếm lại: phiên bản `config/vanishop.php`; module `config/modules.php`; plugin `ls custom/{plugin,plugin-base}/*/vanishop.json | wc -l`; trạng thái plugin `php artisan vani:plugin:list`.

## Kết luận review kiến trúc

Đánh giá mới nhất (2026-12-22): [architecture-assessment](../20-roadmap/architecture-assessment.md); việc tiếp theo: [modernization-roadmap](../20-roadmap/modernization-roadmap.md).

- **Modular Monolith:** 17 module chạy trong một ứng dụng Laravel, theo thứ tự ở `config/modules.php`. Ranh giới namespace, chiều phụ thuộc và quyền sở hữu bảng được kiểm tra bởi `tests/Architecture/ModuleBoundaryTest.php`; bộ `tests/Architecture` có 150 test: 149 đạt, 1 bỏ qua (2026-12-30). Đây là bằng chứng tĩnh, không chứng minh mọi luồng runtime hay triển khai production.
- **DDD thực dụng:** bounded context và contract tách theo nghiệp vụ; `PlaceOrder` là điều phối đồng bộ qua nhiều module trên cùng database. Không có căn cứ từ bộ architecture test hiện tại để kết luận cần viết lại ranh giới module.
- **Microkernel và plugin:** 41 plugin (6 trong `custom/plugin-base/`, 35 trong `custom/plugin/`, repo `vanishop-plugins`) đăng ký implementation qua manifest, contract và extension point. Plugin chạy trong cùng process PHP và có quyền của ứng dụng; đây **không phải sandbox** hay hệ thống tải plugin của bên thứ ba an toàn. Extension API còn ở giai đoạn `dev`.
- **API-first có giới hạn rõ:** Storefront API v1 được dùng chung với storefront native; Integration API v1 có một phần endpoint đọc/ghi; Admin API v1 chưa có code, đang đóng băng. Vì vậy không mô tả toàn bộ sản phẩm là API-first.
- **Database, transaction và concurrency:** MySQL/InnoDB là mục tiêu production; checkout và tồn kho dùng transaction/row locks, còn worker outbox dùng `FOR UPDATE SKIP LOCKED`. Cache và queue mặc định là database; Redis/Horizon dùng khi có nhiều web node, không có dự phòng: Redis lỗi thì gián đoạn ([ADR-056](../19-adr/ADR-056-redis-without-fallback.md)); không có Redis counter cho flash sale. Các cơ chế này có test concurrency, nhưng tải production chưa được đo.
- **Ranh giới event/outbox:** event nghiệp vụ được dispatch sau commit; listener Integration sau đó ghi event feed và fan-out outbox trong transaction riêng. Đây không phải transactional outbox nguyên tử với transaction đặt đơn. Nếu process dừng giữa hai bước, reconciliation định kỳ bù các event thuộc phạm vi hỗ trợ; xem [consistency](../02-architecture/consistency.md) và [integration-platform](../11-integration/integration-platform.md).
- **Phân loại hoàn thiện:** `Completed` nghĩa là hoàn tất trong phạm vi một cửa hàng đã chốt (bán trong nước bằng VND; bán ra nước ngoài theo [ADR-061](../19-adr/ADR-061-cross-border-markets.md)), không có nghĩa mọi tính năng thương mại đã có. Không có module nào được xếp `Needs Refactor` chỉ dựa trên bằng chứng hiện có; các giới hạn cụ thể và việc còn thiếu được ghi ở bảng module, backlog và P0/P1/P2 bên dưới.

## Việc còn mở

Lịch sử thay đổi: [CHANGELOG-extension](../04-extension/CHANGELOG-extension.md), [roadmap §2](../20-roadmap/roadmap.md) và git history.

**Trước khi mở bán:** máy chủ và MySQL thật, diễn tập khôi phục, đo tải, giám sát, rà bảo mật, nhân viên chạy đủ vòng đơn, nội dung chính sách và dữ liệu SKU — [modernization-roadmap](../20-roadmap/modernization-roadmap.md), [go-live-sme](../20-roadmap/go-live-sme.md).

**Code cửa hàng còn cần, theo điều kiện:** giới hạn số tin quảng cáo mỗi khách trước khi gửi quảng cáo thường xuyên (L163); gửi thử Zalo nếu cửa hàng dùng Zalo (L160). Chi tiết: [§6b](../20-roadmap/reference-parity-refactor.md#6b-việc-cửa-hàng-còn-cần-và-việc-không-làm).

**Không phải việc còn mở:** ý tưởng chưa ai cần ([không làm khi chưa có nhu cầu thật](../20-roadmap/reference-parity-refactor.md#không-làm-chỉ-xét-lại-khi-cửa-hàng-gặp-nhu-cầu-thật)); Admin API, AI, mở rộng Integration, ERP và ODO (Owner đóng băng); hạng mục đã loại ([ADR-033](../19-adr/ADR-033-out-of-scope.md)).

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
| CI | Implemented; `main` xanh từ `c0a12b100` (2026-12-30, đủ 11 job) | `.github/workflows/ci.yml`; các job và bước: [testing §8](../17-testing/testing.md#8-ci) |
| Larastan | Implemented | Level 6, không còn baseline (2026-12-18, L51; chỗ cố ý kiểm dữ liệu plugin trả sai kiểu dùng `@phpstan-ignore` có lý do), CI chặn lỗi mới; type coverage 100% (CI `--min=100` từ 2026-12-03); `composer audit` trong CI (ADR-032) |
| Redis, Horizon | Implemented (tuỳ chọn) | Horizon đã cài + cấu hình (hàng đợi ưu tiên, dashboard dưới Admin, quyền `system.monitor`); Redis lỗi thì gián đoạn, không chuyển về database ([ADR-056](../19-adr/ADR-056-redis-without-fallback.md)). Mặc định vẫn là `database`; một web node không cần Redis ([ADR-052](../19-adr/ADR-052-sme-load-targets.md)) |
| Lưu trữ S3 tại VN, backup, metric | Partially Implemented | S3 (`VANI_MEDIA_DISK=s3`, disk `s3_backup`), backup hằng đêm + monitor, Pulse tự host, cảnh báo tự động qua email/plugin (0.3.30); đã diễn tập khôi phục trên staging Docker (2026-12-22), chưa trên hạ tầng thật (ADR-032) |

## Theo bounded context

Tính năng đã có: [module-features](module-features.md). Contract, bảng và bất biến: `modules/<Tên>/README.md`. Bảng này chỉ ghi phần **cửa hàng còn cần**; ý tưởng chưa có nhu cầu nằm ở danh sách [không làm khi chưa có nhu cầu thật](../20-roadmap/reference-parity-refactor.md#không-làm-chỉ-xét-lại-khi-cửa-hàng-gặp-nhu-cầu-thật).

| Context | Trạng thái | Còn thiếu |
|---|---|---|
| **Shared** | Completed | — |
| **Identity** | Completed | — (không dùng 2FA theo ADR-020; quyền không giới hạn theo kho) |
| **Extension** | Completed | — (API còn giai đoạn `dev`; không sandbox plugin, vì plugin chỉ do đội nội bộ viết) |
| **Catalog** | Completed | — |
| **Pricing** | Completed | — (giá theo số lượng ngoài phạm vi, [ADR-033](../19-adr/ADR-033-out-of-scope.md)) |
| **Inventory** | Completed | — |
| **Cart** | Completed | — |
| **Promotion** | Completed | — (kết quả campaign ở plugin `vani.reports`) |
| **Checkout** | Completed | — (phí giao không tính VAT theo quyết định của Owner, 2026-12-30) |
| **Ordering** | Completed | — |
| **Fulfillment** | Completed | — (giao tận nơi, xử lý nội bộ, vận đơn nhập tay hoặc bằng file) |
| **Returns** | Completed | — (đổi hàng hoặc hoàn tiền) |
| **Payment** | Completed | — (COD, chuyển khoản; cổng online chuẩn bị theo [P1-8](../20-roadmap/modernization-roadmap.md#p1-8-chuẩn-bị-cổng-thanh-toán-online)) |
| **Customer** | Completed | — |
| **Notification** | Partial | Giới hạn số tin quảng cáo mỗi khách (L163), cần trước khi gửi quảng cáo thường xuyên |
| **Integration** | Đóng băng | Không mở rộng, không tính là việc còn thiếu ([ADR-007](../19-adr/ADR-007-erp-integration.md)) |
| **Storefront** | Completed | — |
| **Reporting** (plugin `vani.reports`) | Completed | — |
| **Content** (plugin `vani.cms`) | Completed | — |

## API

Danh sách endpoint và hợp đồng: [api](../06-api/api.md) và `docs/api/openapi`.

| API | Trạng thái |
|---|---|
| `/api/storefront/v1` | Implemented; storefront native dùng chung service, đủ cặp cho mỗi trang mua hàng. |
| `/api/payments/{gateway}/callback`, `/api/shipping/{carrier}/webhook` | Implemented |
| `/api/integration/v1` | Partially Implemented (đóng băng) |
| `/api/admin/v1` | Chưa có (đóng băng) |
| Route Admin (web, Inertia) | Implemented dưới `/{đường dẫn Admin}`; theo module ở [module-features](module-features.md) |

## Database

Bảng và cột thật: [schema.generated](../07-database/schema.generated.md) (sinh bằng `php artisan vani:docs:schema`, CI chạy `--check`); bảng theo context và bất biến: [database](../07-database/database.md). Cài mới và dữ liệu demo: [README](../../README.md).

## Plugin

> 41 plugin (6 trong `custom/plugin-base/`, 35 trong `custom/plugin/`, repo `vanishop-plugins`) (2026-12-31). Phân loại dưới đây đánh giá implementation trong source, không khẳng định plugin đã cấu hình hoặc kiểm thử với nhà cung cấp production. Phạm vi, extension point và plugin dự kiến: [plugin-catalog](../05-plugin/plugin-catalog.md).

| Phân loại | Plugin |
|---|---|
| **Completed trong phạm vi đã chốt** (40) | `vani.abandoned-cart`, `vani.back-in-stock`, `vani.bank-statement`, `vani.bank-transfer`, `vani.bundles`, `vani.cms`, `vani.cod`, `vani.cod-risk-guard`, `vani.cod-statement`, `vani.commercial-invoice`, `vani.compliance-vn`, `vani.cost-price`, `vani.coupon-code`, `vani.einvoice`, `vani.lookbook`, `vani.loyalty`, `vani.media-webp`, `vani.phone-vn`, `vani.preorder`, `vani.pricing-campaign`, `vani.product-reviews`, `vani.product-views`, `vani.promotion-rules`, `vani.provinces-vn`, `vani.recommendation`, `vani.reports`, `vani.scarcity-signals`, `vani.search-terms`, `vani.shipping-flat-rate`, `vani.shipping-international`, `vani.size-chart`, `vani.store-contents`, `vani.storefront-extras`, `vani.tax-vn-vat`, `vani.tiptap-editor`, `vani.tracking-pixels`, `vani.video-youtube`, `vani.warehouse`, `vani.wishlist`, `vani.workflow` |
| **Partially Implemented** (1) | `vani.zalo-zns`: gửi tin và mã xác thực đã có code và test giả lập; chưa chạy với Official Account thật (L160) |

Mọi plugin có manifest, provider, README và test; sáu plugin hệ thống tự cài khi `vani:install`: `vani.cod`, `vani.bank-transfer`, `vani.shipping-flat-rate`, `vani.cms`, `vani.tiptap-editor`, `vani.storefront-extras` đi cùng Core trong `custom/plugin-base`. Plugin trong `custom/plugin` cài theo `VANI_INSTALL_PLUGINS`, gồm bốn plugin thị trường Việt Nam ([ADR-064](../19-adr/ADR-064-market-plugins-optional.md)).

## Chất lượng

| Hạng mục | Trạng thái |
|---|---|
| Unit + feature test | Implemented: 330 file test trong module, 11 trong plugin hệ thống, 145 trong `tests/` (2026-12-30; plugin tuỳ chọn tự mang test; đếm: `find modules -name '*Test.php' \| wc -l`); không phải tỷ lệ coverage. Chạy theo hướng dẫn tại [testing](../17-testing/testing.md). |
| Architecture test | Implemented: `tests/Architecture`; luật → test: [boundaries §3](../../.ai/architecture/boundaries.md#3-luật--test-thi-hành) |
| Test trình duyệt (Pest Browser + Playwright) cho Admin và storefront | Implemented: `tests/Browser` (62 file); cần cài Playwright để chạy (`npx playwright install`) |
| Concurrency test | Implemented: `tests/Concurrency` (12 file); phạm vi ở [testing §1](../17-testing/testing.md) |
| Observability | Partially: correlation id, metric, `/health`, 13 điều kiện cảnh báo; chưa có tracing ([observability](../16-observability/observability.md)) |

## Production readiness

**Chưa sẵn sàng mở bán.** Đã có catalog, giá, tồn kho, giỏ hàng, khuyến mãi, đặt hàng, vận đơn, đổi trả, huỷ một phần, storefront native, tài khoản khách, thông báo, nền tảng tích hợp có schema công bố, CMS và báo cáo. Còn cần thử tải staging, diễn tập khôi phục từ bucket thực, pentest và xác nhận điều kiện pháp lý, hạ tầng. [Điều kiện go-live](../20-roadmap/roadmap.md#5-go-live-gate)

`vani:production:check` kiểm tra candidate trước khi chuyển traffic. Chế độ `--runtime` kiểm tra thêm scheduler, outbox và Horizon. `vani:backup:drill --fresh` khôi phục đúng bản vừa tạo để lưu bằng chứng diễn tập. Các kết quả cần được ghi nhận trên hạ tầng triển khai. [Runbook production](../18-operations/production.md#5-quy-trình-mỗi-lần-deploy)

## Ưu tiên trước production

| Mức | Phát hiện / công việc | Bằng chứng và hành động |
|---|---|---|
| **P0** | Phần code của các mục P0 đã xong; còn phần cần hạ tầng và người thật: MySQL managed có PITR (P0-2), đo tải 10 phút (P0-3), gắn cổng deploy (P0-4), giám sát từ bên ngoài (P0-5), nhân viên thật chạy đủ vòng đơn (P0-7). | Trạng thái từng mục: [modernization-roadmap](../20-roadmap/modernization-roadmap.md). |
| **P1** | Chưa có bằng chứng về load test staging, pentest, restore drill trên bucket/hạ tầng thật, pháp lý và hosting Việt Nam. | Go-live gates ở [roadmap §5](../20-roadmap/roadmap.md#5-go-live-gate); chỉ đánh dấu đạt sau khi lưu kết quả trên môi trường đích. |
| **P2** | API Admin chưa có implementation; một số endpoint ghi Integration API còn thiếu. | Chỉ xây Admin/Integration API khi có client và yêu cầu vận hành cụ thể. |
| **P2 / giới hạn đã biết** | Bridge domain event → Integration outbox chạy sau commit trong transaction riêng; process có thể dừng giữa hai bước. Reconciliation bù các loại event hỗ trợ nhưng không tạo tính nguyên tử với transaction nghiệp vụ. | Theo dõi/chạy `vani:integration:reconcile-orders`; không đổi ranh giới transaction nếu chưa có quyết định/ADR mới. |
| **P2 / giới hạn đã biết** | Extension API còn `dev`; plugin không được sandbox; cache/queue mặc định là database, nhiều web node cần cấu hình và kiểm thử Redis/Horizon; Redis counter flash sale chưa triển khai. | Không đưa code plugin không tin cậy vào cùng process. MySQL row lock là cơ chế correctness hiện tại; kiểm thử tải để quyết định nhu cầu tối ưu, không thêm Redis chỉ để thay thế invariant. |

Không có module nào được xếp **Needs Refactor** từ bằng chứng hiện có. Điều này không phủ nhận các backlog tính năng hoặc việc cần kiểm thử triển khai; không có bằng chứng đủ để khuyến nghị refactor module diện rộng.
