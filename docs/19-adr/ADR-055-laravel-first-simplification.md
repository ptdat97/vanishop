# ADR-055 — Laravel trước, thủ tục hợp đồng theo giai đoạn, gộp Tenancy vào Shared, gỡ hook chưa dùng

- Trạng thái: **Accepted** · Ngày: 2026-12-13 · Người đề xuất: AI agent · Người quyết định: Owner (2026-12-13)
- Code: **Implemented** (2026-12-13, Core 0.5.248 — giai đoạn dev không tăng version): §3 thủ tục theo giai đoạn, §1 + §4 bỏ `action` hook và gỡ 15 hook, §2 gộp Tenancy. Tiến độ các đợt khác: [architecture-simplification §6](../20-roadmap/architecture-simplification.md#6-lộ-trình).
- Sửa đổi: [ADR-048](ADR-048-extension-api-version.md) phần "sửa đổi 2026-11-20" (giai đoạn dev chỉ hạ major xuống minor) và [R38](../01-principles/architecture-rules.md) về thủ tục version. Giữ nguyên quy tắc version của ADR-048 §5 cho giai đoạn `stable`.

## Context

[Đánh giá kiến trúc 2026-12](../20-roadmap/architecture-simplification.md) cho thấy chi phí lớn nhất không nằm ở ranh giới module mà ở thủ tục. Có ba cơ chế cùng làm việc "báo đã xảy ra": Laravel Event, `action` hook và `onAction`. Mỗi lần đổi hợp đồng nhỏ đều phải tăng `vanishop.version`, `extension_api`, version plugin và ghi CHANGELOG, trong khi Core và toàn bộ plugin nằm chung một repo, một chủ, chưa phát hành. Có 101 hook, trong đó 25 hook chưa ai đăng ký. Module `Tenancy` thuộc vòng 0 chỉ giữ Settings, pháp nhân và múi giờ cho một cửa hàng duy nhất.

## Decision

1. **Laravel trước.** "Đã xảy ra" dùng Laravel Event. Phụ thuộc giữa các class dùng service container. "Plugin cung cấp một cài đặt" dùng tagged binding và interface `#[PluginApi]`. Hook chỉ còn ba loại: `filter` (sửa giá trị), `validate` (chặn thao tác) và `slot` (giao diện). `action` hook bị bỏ: `vani.order.after_create` thành Event phát trong transaction đặt hàng, `vani.product.after_save` bị gỡ vì đã có `ProductCreated`/`ProductUpdated`.
2. **Gộp `Tenancy` vào `Shared`.** Settings, pháp nhân và múi giờ chuyển sang `Modules\Shared`, bỏ một module vòng 0. Không giữ alias namespace cũ (giai đoạn dev).
3. **Thủ tục hợp đồng theo giai đoạn** (`vanishop.contract_stage`, env `VANI_CONTRACT_STAGE`, thay `extension_api_stage`):
   - `dev` (mặc định, hiện tại): snapshot trong `tests/Architecture` vẫn đỏ khi hợp đồng đổi, để thay đổi luôn có chủ ý và hiện trong diff. **Không bắt tăng** `vanishop.version`, `extension_api` hay version plugin (`PluginVersionTest` bỏ qua). Thay đổi ghi vào mục **"Chưa phát hành"** đầu [CHANGELOG-extension](../04-extension/CHANGELOG-extension.md), có mục "Plugin cần cập nhật" khi phá vỡ.
   - `stable` (khi phát hành): bật lại đầy đủ. Tăng `vanishop.version`, tăng `extension_api` đúng mức của ADR-048 §5 (xoá/đổi phần stable → major), gom mục "Chưa phát hành" thành mục version, tăng version mọi plugin đổi code so với `plugin-versions.snapshot` của lần phát hành trước.
4. **Gỡ 15 hook chưa ai đăng ký** và trùng cơ chế đã có:
   - Trùng `StorefrontEnricher` (storefront) hoặc slot (Admin): `vani.service.catalog.search`, `vani.service.catalog.products_by_ids`, `vani.service.catalog.product_detail`, `vani.service.catalog.brands`, `vani.service.catalog.brand`, `vani.service.catalog.category_tree`, `vani.service.checkout.quote`, `vani.service.ordering.order_detail`, `vani.service.payment.view`, `vani.service.returns.view`.
   - Trùng cơ chế khác: `vani.product.after_save` (Event), `vani.service.pricing.prices` (`PricingStrategy`, bảng giá), `vani.order.cancellation_reasons` (cài đặt Admin), `vani.admin.rich_text.editor` (tag `RichTextEditor`), `vani.service.catalog.suggestions` (ít giá trị).
   - **Giữ** 8 hook có plugin cụ thể dùng được: `vani.cart.validate_line`, `vani.product.before_save`, `vani.payment.before_refund`, `vani.returns.before_approve`, `vani.checkout.payment_methods`, `vani.checkout.shipping_options`, `vani.catalog.listing.query`, `vani.service.customer.profile_attributes`. **Giữ** `vani.service.fulfillment.shipment_data` và `vani.integration.order_payload` cho tới khi phần kết nối ngoài hết đóng băng.

## Alternatives

- **Giữ thủ tục version đầy đủ ở mọi commit:** an toàn cho plugin bên thứ ba, nhưng hiện chưa có plugin nào ngoài repo. 50 trên 584 commit chỉ để tăng version. Loại.
- **Tắt hẳn snapshot ở giai đoạn dev:** nhanh hơn, nhưng mất tín hiệu "hợp đồng vừa đổi" khi review. Loại.
- **Giữ hook "phòng khi cần":** mỗi hook là một hợp đồng có snapshot, test và tài liệu. Hook được thêm lại khi có plugin thật cần, theo [plugin-system §10a](../05-plugin/plugin-system.md#10a-thiếu-điểm-mở-rộng--đề-xuất-sửa-core). Loại.

## Consequences

- Đợt việc ở giai đoạn dev: sửa code, ghi một dòng "Chưa phát hành", chạy `VANI_UPDATE_API_SNAPSHOT=1` cho snapshot. Không tăng version.
- Phát hành là một bước có chủ đích: đặt `VANI_CONTRACT_STAGE=stable` và làm theo [contract-changes](../../.ai/workflows/contract-changes.md#phát-hành).
- Plugin muốn chạy code trong transaction đặt hàng nghe Event thay vì `onAction`.

## Trade-offs

- Giai đoạn dev, `requires.extension_api` của plugin không phân biệt được các bản API khác nhau. Chấp nhận được vì plugin trong repo luôn cập nhật cùng Core.
