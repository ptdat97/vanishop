# Bối cảnh dự án

Bản tóm tắt để định hướng; chi tiết ở các link. Không ghi số liệu dễ trôi — lấy lại bằng lệnh.

## Là gì

- **VaniShop**: microkernel thương mại cho **một cửa hàng thời trang** tại Việt Nam (một website, brand là dữ liệu catalog — [ADR-028](../../docs/19-adr/ADR-028-single-store-brand-as-catalog.md)). Viết mới clean-room thay VaniCommerce ([clean-room](../../docs/01-principles/clean-room-license.md)).
- Định hướng: **SME trước, vận hành trước** (R36). Đang ở giai đoạn đưa SME vào vận hành không kết nối ngoài: [go-live-sme](../../docs/20-roadmap/go-live-sme.md).
- Giai đoạn **dev** của API plugin (R38): đổi Core cho đúng, không giữ tương thích ngược với plugin trong repo — plugin cập nhật sau. Cũng không giữ fallback bản cũ hay dữ liệu SQL cũ; ưu tiên API hiện đại của phiên bản đang cài, refactor tới thiết kế tốt nhất (R39).
- **Bản nội bộ** (R39): không viết fallback cho dữ liệu/cấu hình/hành vi của phiên bản cũ; chỉ giữ fallback nghiệp vụ và hạ tầng lúc chạy (Redis → database, cấu hình → mặc định, xử lý ảnh lỗi → file tải lên…).

## Stack (xác nhận bằng `composer show --direct`, `package.json`)

Laravel 13, PHP 8.4, Inertia v3 + Vue 3 + TypeScript (Admin), Blade theme (storefront), Tailwind v4, Pest 5 (+ Pest Browser), Larastan, Pint, MySQL 8.4 (prod/CI) / SQLite (test nhanh), Redis tuỳ chọn, Pulse.

## Bốn vòng ([commerce-kernel](../../docs/02-architecture/commerce-kernel.md))

| Vòng | Nơi | Ghi chú |
|---|---|---|
| 0 Microkernel | `modules/{Shared,Identity,Extension}` | Primitive, phân quyền, nạp plugin, hook registry |
| 1 Commerce Core | 14 module còn lại trong `modules/` | Bất biến tiền/tồn/đơn, extension point |
| 2 Plugin hệ thống | `custom/plugin-base/{Cod,BankTransfer,ShippingFlatRate,…}` | Bắt buộc cho test Core |
| 3 Plugin nghiệp vụ (tuỳ chọn, có thể vắng mặt) | `custom/plugin/*` | Chỉ dùng API `#[PluginApi]` |

Theme storefront: `custom/theme/vani-base` (Blade + `window.vani.*`).

## Nguồn sự thật — tra ở đâu

| Cần biết | Đọc |
|---|---|
| Module làm gì, màn hình, route, lệnh | [module-features](../../docs/00-overview/module-features.md) |
| Cái gì đã có code / mới thiết kế | [status](../../docs/00-overview/status.md) |
| Cấu trúc mã nguồn, thứ tự nạp module, số liệu | [system-map](../../docs/02-architecture/system-map.md), [request-lifecycle](../../docs/02-architecture/request-lifecycle.md) |
| Luật bắt buộc R1–R39 | [architecture-rules](../../docs/01-principles/architecture-rules.md) |
| Contract / Event / Hook — chọn cơ chế | [extension-model](../../docs/04-extension/extension-model.md), [extension-point-catalog](../../docs/04-extension/extension-point-catalog.md), `php artisan vani:plugin:hooks` |
| Viết plugin | [plugin-system](../../docs/05-plugin/plugin-system.md), [contracts/](../../docs/05-plugin/contracts/README.md) |
| API (Storefront / Admin / Integration) | [api](../../docs/06-api/api.md), OpenAPI `docs/api/openapi/*.json`, schema `docs/api/schemas/` |
| Tiền, nhất quán, transaction | [money](../../docs/02-architecture/money.md), [consistency](../../docs/02-architecture/consistency.md) |
| Schema DB | [database](../../docs/07-database/database.md), `docs/07-database/schema.generated.md` (sinh bằng `vani:docs:schema`) |
| Chiến lược test | [testing](../../docs/17-testing/testing.md) |
| Vì sao làm thế này | [ADR](../../docs/19-adr/README.md) |
| Thuật ngữ đặt tên | [glossary](../../docs/00-overview/glossary.md) |

## Những điều hay hiểu sai

- [coding-conventions §2](../../docs/01-principles/coding-conventions.md) (trạng thái *Designed*) mô tả `Application/Commands|Queries`, `toData()` mọi nơi, API Resource, shared prop `can`. **Code thật khác** — theo [conventions/backend](../conventions/backend.md).
- Không có Eloquent API Resource; Storefront API trả mảng do Presenter/DTO của Application dựng ([api §2](../../docs/06-api/api.md#2-quy-ước-chung)).
- Không có RBAC theo location; không có đa cửa hàng (ADR-028).
- Một số arch test đỏ sẵn trên Windows do dấu phân cách đường dẫn — so với `git stash` trên HEAD sạch trước khi kết luận mình làm hỏng.
