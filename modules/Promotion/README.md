# Promotion

> Vòng 1 · Mức domain: **Rich** · Tài liệu: [promotion.md](../../docs/03-domains/promotion.md)

## Trách nhiệm

Khuyến mãi, mã giảm giá, chiến dịch (khuyến mãi + bảng giá chạy chung lịch), engine tính giảm.

## Bất biến

- Tổng giảm không vượt mức trần cấu hình (VN: 50%) và không làm giá âm.
- Lượt dùng mã (tổng, theo voucher, theo khách) đếm trong transaction đặt hàng; huỷ đơn trả lượt.
- Trần giảm tính theo giá gốc của dòng: phần đã giảm bằng bảng giá sale/thành viên dùng chung trần với khuyến mãi.
- Chiến dịch sở hữu lịch; kết quả chiến dịch do plugin báo cáo dựng (M3).

## Bảng sở hữu

- `promotions`
- `promotion_rules`
- `vouchers`
- `promotion_usages`
- `promotion_customer_usages`
- `campaigns`
- `campaign_price_lists`

## Contract công bố

| Contract | Loại | Ghi chú |
|---|---|---|
| `Campaigns` | interface | plugin (experimental) |
| `CartContentRule` | interface | plugin |
| `ContextualPromotionAction` | interface | plugin |
| `DescribesPromotionActionConfig` | interface | plugin |
| `ExplainsIneligibility` | interface | plugin (0.5.109) |
| `ManagedPromotions` | interface | plugin |
| `OrderPromotionAction` | interface | tag `vani.promotion.actions`, plugin |
| `PromotionAction` | interface | tag `vani.promotion.actions`, plugin |
| `PromotionEngine` | interface | plugin |
| `PromotionRule` | interface | tag `vani.promotion.rules`, plugin |
| `ShippingPromotionAction` | interface | tag `vani.promotion.actions`, plugin |
| `PromotionUnavailable` | class | plugin |
| `Vouchers` | interface | plugin (0.5.109) |
| `VoucherPromotions` | interface (chỉ đọc) | plugin (0.5.200) |

---

Bảng sở hữu và contract lấy từ code (migration `Schema::create`, `Contracts/`, `#[PluginApi]`); arch test D5 kiểm README liệt kê đủ bảng sở hữu. "plugin" = API cho plugin (ADR-048); "giữa module" = chỉ module khác của Core dùng.
