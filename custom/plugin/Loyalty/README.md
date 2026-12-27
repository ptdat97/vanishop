# vani.loyalty

Tích điểm và hạng thành viên ([đặc tả](../../../docs/05-plugin/specs/loyalty.md)): tích điểm theo đơn hoàn tất, đổi điểm trừ tiền ở checkout, hạng theo chi tiêu 12 tháng (gán nhóm khách của Core để dùng giá thành viên), điểm hết hạn, thưởng sinh nhật. Cần Core ≥ 0.5.203 (Extension API 1.96: thao tác Admin có ô nhập — K1; trường checkout theo khách — K2).

## Quy tắc (mặc định, đổi ở Admin → Plugin → Tích điểm → Cấu hình)

- **Tích**: mỗi 10.000đ tiền hàng sau mọi giảm giá (không gồm phí giao, phí khác) được 1 điểm × hệ số hạng, làm tròn xuống. Đặt đơn → **điểm chờ**; đơn hoàn tất → **khả dụng**, hạn 12 tháng (mỗi lần nhận là một lô). Khách mua thêm vào đơn trước khi giao → cộng thêm điểm chờ cho phần đó, theo hệ số hạng lúc đặt. Đổi sang mẫu khác thì điểm chờ theo tiền hàng mới, và điểm đã dùng cho phần đổi đi được trả lại. Đơn thay thế của đổi hàng không tích thêm. Chỉ đơn gắn hồ sơ khách.
- **Đổi**: chỉ khách đăng nhập. 1 điểm = 100đ; tối thiểu 100 điểm mỗi lần; tối đa 50% tiền hàng (sau khuyến mãi, không đụng phí giao) và không quá phần còn giảm được theo trần giảm của cửa hàng. Ô "Dùng điểm thưởng" chỉ hiện khi khách dùng được ít nhất mức tối thiểu, kèm số dư và mức tối đa; nhập vượt thì dùng mức tối đa. Tiền giảm phân bổ vào các dòng theo thành tiền, có dòng điều chỉnh `loyalty` để truy vết; `orders.meta["vani.loyalty"]` ghi số điểm/tiền đã đổi.
- **Huỷ/trả**: huỷ cả đơn bỏ điểm chờ và trả lại điểm đã dùng (lô mới, hạn mới). Huỷ một phần / trả hàng thu hồi theo tỷ lệ tiền của phần đó, trả lại điểm đã dùng theo tỷ lệ của phần hàng có giảm giá (hàng mua thêm sau khi đặt không dùng điểm nên không trả lại). Đơn đã hoàn tất → trừ điểm khả dụng, không để âm; phần thiếu (`meta.shortfall`) hiện ở thẻ trên trang đơn và cột ghi chú của sổ điểm để nhân viên xử lý; chi tiêu 12 tháng giảm theo.
- **Hạng** (Member 0 · Silver 3tr ×1,2 · Gold 10tr ×1,5 · Diamond 30tr ×2): theo chi tiêu đơn hoàn tất 12 tháng. Lên hạng ngay khi đơn hoàn tất (và sau khi gộp hồ sơ); xuống hạng khi đã giữ hạng đủ 12 tháng (`vani:loyalty:tiers` hằng ngày). Hạng gắn nhóm khách thì lên/xuống hạng đổi nhóm (`source = system:vani.loyalty`) — giá thành viên, khuyến mãi theo nhóm dùng thẳng bảng giá `member` của Core; khách đang ở nhóm nhân viên gán tay (không thuộc hạng nào) giữ nhóm, tab "Tích điểm" báo cho nhân viên. Đổi hạng ghi audit `loyalty.tier.changed` và báo khách (tin giao dịch `loyalty_tier_changed`).
- **Hết hạn**: lô hết hạn theo FIFO (dùng điểm trừ lô sắp hết hạn trước). Nhắc trước 14 ngày một lần mỗi lô (tin marketing `loyalty_points_expiring` — khách tắt nhận tin thì không gửi).
- **Sinh nhật**: hạng có "điểm sinh nhật" > 0 được cộng một lần mỗi năm trong tháng sinh nhật.

## Quản trị

Quyền `loyalty.view`, `loyalty.manage`, `loyalty.adjust` (preset Marketing).

- Admin → Marketing → **Tích điểm**: bảng hạng (tên, ngưỡng, hệ số, nhóm khách, điểm sinh nhật, số khách; khoá lạc quan, hạng thấp nhất ngưỡng 0, mỗi nhóm một hạng; audit `loyalty.tiers.updated`) và sổ điểm toàn cửa hàng (lọc SĐT, loại, khoảng ngày). Nằm ở nhóm Marketing vì nhóm Khách hàng của Admin không nhận mục từ plugin.
- Trang khách: tab **Tích điểm** (hạng, khả dụng, chờ, sắp hết hạn 30 ngày, chi tiêu 12 tháng, 10 giao dịch gần nhất) và nút **Cộng/trừ điểm** (số điểm có dấu + lý do bắt buộc; audit `plugin.action` ghi giá trị).
- Trang đơn: thẻ **Tích điểm** (điểm tích, trạng thái, đã thu hồi, đã dùng, đã hoàn).

## Storefront

- Storefront API `/api/storefront/v1/x/vani-loyalty/` (khách đăng nhập; [openapi.json](openapi.json)): `GET me` (hạng, hạng kế tiếp và số tiền còn thiếu, điểm khả dụng/chờ, điểm sắp hết hạn, quy tắc), `GET me/ledger?page=` (lịch sử, 20 dòng/trang).
- Trang tài khoản **Điểm thưởng** (`/tai-khoan/diem-thuong`, `/en/account/rewards`) in cùng dữ liệu.
- Trang sản phẩm: "Tích từ N điểm" theo giá thấp nhất và hạng thấp nhất (trang cache chung cho mọi khách). Cùng số ở Storefront API `GET /products/{slug}` → `extensions["vani.loyalty"] = {estimated_points, tier}` (`StorefrontEnricher`).
- Mẫu tin về đơn (có `order_number`, đơn gắn khách) có thêm biến `{{ loyalty_points_earned }}` (điểm đơn được tích), `{{ loyalty_points_used }}` (điểm đã dùng), `{{ loyalty_points_available }}` (số dư) — sửa mẫu ở Admin → Thông báo → Mẫu tin.
- Khách tự xoá tài khoản khi còn điểm chờ (đơn chưa hoàn tất) bị chặn, thông báo kèm số điểm khả dụng sẽ mất (`vani.customer.before_delete`). Hook của Core chỉ chặn, không có bước "cảnh báo rồi xác nhận".

## Sổ điểm

- `plg_loyalty_ledger` **chỉ ghi thêm** (model chặn update/delete; R17 — `tests/Architecture/MoneyLedgerTest.php`). Loại: `earn` (chờ), `release`, `revert`, `redeem`, `refund`, `expire`, `adjust`, `bonus`. Khoá duy nhất `(type, order_id, reference)` chống event phát lại.
- `plg_loyalty_accounts` giữ số dư (`available`, `pending`, `spend_12m`, hạng). Mọi thay đổi khoá dòng tài khoản (`FOR UPDATE`) trong transaction; đặt hàng khoá tài khoản trong transaction đặt đơn nên hai đơn song song không tiêu chung một số điểm (`custom/plugin/tests/Concurrency/LoyaltyRedeemConcurrencyTest.php`).
- `plg_loyalty_lots`: lô điểm khả dụng (còn lại, hạn, đã nhắc). `plg_loyalty_tiers`: hạng.
- `vani:loyalty:verify` (03:55): đối chiếu số dư với tổng sổ và tổng lô (exit ≠ 0 khi lệch).
- `vani:loyalty:replay`: bù điểm khi listener không chạy (tiến trình chết sau commit, plugin tạm tắt). So đơn mua thêm hàng, đổi mẫu, huỷ, huỷ một phần, trả hàng, hoàn tất với sổ rồi chạy lại thao tác của listener; chạy lại không bù trùng. Plugin tắt quá 7 ngày thì chạy tay với `--days`. Đơn không có dòng `earn` là đơn đặt khi plugin tắt: không tự tích, nhân viên cộng tay.
- Gộp hồ sơ khách: lô (giữ hạn), điểm chờ theo đơn và chi tiêu chuyển sang hồ sơ được giữ. Ẩn danh: điểm về 0, sổ giữ nguyên.

## Lịch

`vani:loyalty:replay` 03:15 (bù điểm bị sót), `vani:loyalty:expire` 03:30 (hết hạn + nhắc), `vani:loyalty:tiers` 03:40 (xuống hạng, thưởng sinh nhật).
