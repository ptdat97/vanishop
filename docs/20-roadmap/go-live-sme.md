# Roadmap go-live cho SME (không kết nối bên ngoài)

> Trạng thái: **Partially Implemented** — lập 2026-12-03; giai đoạn 1 xong phần code, giai đoạn 3 đã chạy thử tự động trên Docker. Còn nội dung và dữ liệu thật (O1, O2, G2), nhân viên thật thao tác, hạ tầng và pháp lý. Mục tiêu: **một cửa hàng SME mở bán và vận hành được bằng nhân viên**, chưa dùng kết nối bên ngoài nào (cổng thanh toán online, API hãng vận chuyển, SMS, pixel quảng cáo, ERP); phần không làm: [ADR-033](../19-adr/ADR-033-out-of-scope.md) mục 8. Tài liệu này cụ thể hoá [go-live gate](roadmap.md#5-go-live-gate) cho giai đoạn đầu; nguồn tính năng: [module-features](../00-overview/module-features.md), [plugin-catalog](../05-plugin/plugin-catalog.md), [kế hoạch production storefront](../14-storefront/ke-hoach-production.md), [runbook production](../18-operations/production.md).

## 1. Mô hình vận hành khi không có kết nối ngoài

| Mảng | Cách làm lúc mở bán | Module / plugin |
|---|---|---|
| Thanh toán | COD và chuyển khoản. Nhân viên xác nhận tiền về, hoặc nhập file sao kê ngân hàng để khớp tự động | `vani.cod`, `vani.bank-transfer`, `vani.bank-statement` |
| Vận chuyển | Vận đơn nhập tay (`manual`), phí giao cố định có ngưỡng miễn phí. Xuất file gửi hãng, nhập mã vận đơn bằng file, cập nhật trạng thái hàng loạt (G1), nhập bảng kê COD của hãng | Fulfillment, `vani.cod-statement`, `vani.shipping-flat-rate` |
| Thông báo | Chỉ email (SMTP). SMTP là hạ tầng bắt buộc: đăng ký, quên mật khẩu, lời mời nhân viên và cảnh báo đều cần email | Notification |
| Đăng nhập khách | Email + mật khẩu | Customer |
| Chống bom hàng COD | Danh sách đen SĐT, tín hiệu rủi ro, nhãn khi đơn hoàn về | `vani.cod-risk-guard` |

## 2. Ma trận plugin lúc mở bán

Ma trận này cần repo `vanishop-plugins`. Giai đoạn hiện tại tập trung Core ([vision](../00-overview/vision.md#giai-đoạn-hiện-tại-tập-trung-core)); cài Core một mình chỉ có `vani.cod`, `vani.bank-transfer`, `vani.shipping-flat-rate`, `vani.cms`, `vani.storefront-extras`, `vani.tiptap-editor`, chưa đủ để mở bán ở Việt Nam.

| Bật | Để sau go-live | Không cần |
|---|---|---|
| **Hệ thống:** `vani.cod`, `vani.bank-transfer`, `vani.shipping-flat-rate`, `vani.tiptap-editor`<br>**Thị trường Việt Nam:** `vani.tax-vn-vat`, `vani.provinces-vn`, `vani.phone-vn`, `vani.compliance-vn` | **Cần kết nối ngoài:** `vani.tracking-pixels`, `vani.zalo-zns` (L160) | `vani.warehouse` (cửa hàng một kho) |
| **Vận hành:** `vani.cod-statement`, `vani.reports`, `vani.cod-risk-guard`, `vani.bank-statement`, `vani.cost-price` | **Bán hàng nâng cao:** `vani.abandoned-cart`, `vani.preorder`, `vani.bundles`, `vani.lookbook`, `vani.recommendation`, `vani.video-youtube`, `vani.workflow`, `vani.product-views`; `vani.loyalty` (sau cổng D) | **Chỉ khi bán ra nước ngoài:** `vani.shipping-international`, `vani.commercial-invoice` |
| **Bán hàng:** `vani.promotion-rules` + `vani.coupon-code`, `vani.pricing-campaign` | **Hỏi kế toán trước:** `vani.einvoice` (hiện chỉ nhập tay số hoá đơn lập ở phần mềm khác) | |
| **Storefront:** `vani.cms` (trang chính sách — yêu cầu pháp lý), `vani.storefront-extras`, `vani.size-chart`, `vani.media-webp`, `vani.scarcity-signals`, `vani.wishlist` (tuỳ chọn), `vani.store-contents`, `vani.product-reviews`, `vani.back-in-stock`, `vani.search-terms` | | |

Ma trận gồm đủ 41 plugin (Owner bổ sung phần còn thiếu ngày 2027-01-02).

Cài mới: `php artisan vani:install` cài + bật plugin hệ thống rồi danh sách ở `VANI_INSTALL_PLUGINS` (theo thứ tự phụ thuộc). `vani.coupon-code` khai báo `requires.plugins: vani.promotion-rules ^0.5` — bật `vani.promotion-rules` trước. Kiểm tra bằng `php artisan vani:plugin:list` và `vani:plugin:doctor` (dev 2026-12-03: cả hai `enabled`, compat `ok`).

## 3. Các giai đoạn

Ký hiệu: ✅ xong · ⬜ chưa làm.

### Giai đoạn 0 — Chốt phạm vi với Owner (≈ 1 tuần)

| # | Việc | Trạng thái |
|---|---|---|
| O1 | Duyệt ma trận plugin §2, phí giao và ngưỡng miễn phí, tài khoản nhận chuyển khoản, hạn đổi trả, trần khuyến mãi. **Đã duyệt 2026-12-03:** ma trận §2 (bật `vani.wishlist`); phí giao 30.000 đ, miễn phí từ 300.000 đ; đổi trả 7 ngày; trần khuyến mãi 50%. Danh sách plugin ghi sẵn ở `.env.example` (`VANI_INSTALL_PLUGINS`); phí giao, đổi trả, trần khuyến mãi đặt ở Admin → Cài đặt, mặc định đúng các mức đã duyệt. Còn: tài khoản nhận chuyển khoản — Owner nhập ở Admin → Cài đặt → `vani.bank-transfer` | 🟡 còn tài khoản CK |
| O2 | Nội dung chính sách giao hàng, thanh toán, đổi trả, bảo mật; thông tin pháp nhân, liên hệ | ⬜ |
| O3 | Phân vai nhân viên theo 4 vai trò mẫu (Vận hành đơn, Marketing, Nội dung, Phân tích dữ liệu); quyết định ai giữ các quyền ngoài vai trò mẫu: hoàn tiền, sửa giá, đổi trạng thái đơn ngoài thứ tự ([hướng dẫn nhân viên §1](../../modules/Extension/resources/guides/vi/1-staff.md#1-vai-trò-và-quyền)). **Đã duyệt 2026-12-03:** hoàn tiền, sửa giá, đổi trạng thái ngoài thứ tự chỉ Owner giữ; nhân viên dùng 4 vai trò mẫu | ✅ 2026-12-03 |
| O4 | **Ngưỡng tải cho SME** — [ADR-052](../19-adr/ADR-052-sme-load-targets.md): đỉnh đơn dự kiến do Owner chốt × 3 (sàn 30 đơn/phút), giữ p95 và 0 oversell, CDN không bắt buộc, khả dụng 99,5%. Đã chốt **500 đơn/phút** (bằng NFR gốc). Trang 200 req/s, API 50 req/s (Owner chốt 2026-12-03) | ✅ 2026-12-03 (Accepted) |

### Giai đoạn 1 — Hoàn thiện cho vận hành tay (1–2 tuần, dev)

| # | Việc | Lý do | Trạng thái |
|---|---|---|---|
| G1 | Cập nhật trạng thái vận đơn hàng loạt: chọn nhiều hoặc dán mã vận đơn (`shipments/bulk-status`) | Trước đây chỉ đổi được từng vận đơn; nhập mã vận đơn không đổi trạng thái; bảng kê COD báo `not_delivered` khi vận đơn chưa `delivered` — thu COD, đối soát, tự hoàn tất đơn phụ thuộc thao tác từng đơn. Chi tiết: [fulfillment](../09-order/fulfillment.md) | ✅ 2026-12-03 |
| G2 | Nhập đủ khối lượng SKU. Không cần code: Catalog → Sản phẩm lọc được "SKU chưa nhập khối lượng (đang dùng mặc định)"; xuất/nhập file sản phẩm có cột "Khối lượng (g)". Làm cùng giai đoạn 2. | Phí giao và file gửi hãng | ⬜ (nhập dữ liệu) |
| G3 | Sửa tài liệu lệch code ghi ở [module-features](../00-overview/module-features.md) | Tránh hiểu sai khi vận hành | ✅ 2026-12-03 |
| G4 | Hướng dẫn thao tác theo vai trò, theo ba chốt có người ([ADR-046](../19-adr/ADR-046-staffed-operations-vietnam.md)): [hướng dẫn nhân viên](../../modules/Extension/resources/guides/vi/1-staff.md) | Đào tạo nhân viên | ✅ 2026-12-03 |

### Giai đoạn 2 — Dữ liệu thật (song song giai đoạn 1)

- Nhập sản phẩm, giá, tồn bằng file (nhập nền cho file lớn). Tồn đầu kỳ qua **phiếu nhập**, không sửa tồn tay, để sổ biến động có điểm xuất phát.
- Ảnh vào thư viện media (điểm lấy nét), danh mục, thương hiệu, bộ lọc storefront.
- Admin → Cài đặt → SEO & tìm kiếm: mô tả cửa hàng và ảnh chia sẻ link (ngang, ≥ 1200 px). Thiếu thì link trang chủ, danh mục dán vào Zalo/Facebook không có ảnh; `vani:production:check` cảnh báo. Sau khi có tên miền, dán thử link trang chủ và một sản phẩm vào Zalo, Facebook.
- Menu, trang chủ bằng Builder, trang chính sách bằng CMS, mẫu email.

### Giai đoạn 3 — Diễn tập end-to-end trên staging với nhân viên thật (1–2 tuần)

Bản cho nhân viên cầm làm, có phiếu ghi kết quả: [staff-trial](../18-operations/staff-trial.md). Mỗi kịch bản lưu mã đơn và đối chiếu sổ (ma trận nghiệm thu ở [kế hoạch production storefront](../14-storefront/ke-hoach-production.md#ma-trận-nghiệm-thu-staging)):

1. COD: đặt → CSKH xác nhận → đóng gói, xuất file gửi hãng → nhập mã vận đơn → bàn giao → "Đã giao" hàng loạt (G1) → nhập bảng kê COD → đối soát.
2. Chuyển khoản: đặt → nhập file sao kê → khớp tự động; một dòng lệch vào đối soát.
3. Huỷ cả đơn, huỷ một phần, huỷ đơn có mã giảm giá (trả lượt dùng mã).
4. Đổi size, trả hàng hoàn tiền, phí ship trả hàng, hoàn tay ("Đã chuyển trả"); hàng hoàn về theo mã vận đơn (G1) nhập lại kho.
5. Kiểm kê, `vani:inventory:verify`, màn đối soát tồn.
6. SĐT danh sách đen bị chặn xác nhận.
7. Test concurrency trên MySQL (tranh SKU cuối, gửi lặp đơn, callback trùng).

**Diễn tập trước trên local (2026-12-03)** — mỗi kịch bản đã có test tự động (test trong `custom/plugin` chạy bằng `custom/plugin/pest`); trên staging chỉ còn phần nhân viên thật thao tác và đối chiếu sổ:

| Kịch bản | Test tự động |
|---|---|
| 1. COD vận hành tay | `modules/Fulfillment/Tests/Feature/FulfillmentFlowTest.php` — "vận hành tay COD (go-live SME kịch bản 1)": xuất file → nhập mã bằng file → bàn giao hàng loạt → "Đã giao" theo mã dán → tự hoàn tất → `vani:inventory:verify` sạch. Bảng kê COD: `CodStatementTest` của `vani.cod-statement` |
| 2. Chuyển khoản + sao kê | `custom/plugin/BankStatement/Tests/Feature/BankStatementTest.php` |
| 3. Huỷ cả đơn, một phần, trả lượt mã | `modules/Ordering/Tests/Feature/PartialCancellation*Test.php`, `modules/Promotion/Tests/Feature/CustomerVouchersTest.php` |
| 4. Đổi size, trả hoàn tiền, phí ship trả, hàng hoàn về | `modules/Returns/Tests/Feature/{ExchangeTest,ReturnFlowTest}.php`; hoàn về theo mã dán: `FulfillmentFlowTest` (G1) |
| 5. Kiểm kê, đối soát tồn | `modules/Inventory/Tests/Feature/{StockVerifyTest,ReconciliationTest}.php` |
| 6. Chặn danh sách đen | `custom/plugin/CodRiskGuard/Tests/Feature/CodRiskGuardTest.php` (chặn ở lệnh xác nhận, mọi nguồn đơn) |
| 7. Concurrency | `DB_CONNECTION=mysql DB_DATABASE=vanishop_testing vendor/bin/pest --group=concurrency tests/Concurrency` — 18/18 đạt trên MySQL local; chạy lại trên DB kiểm thử staging theo release |

**Chạy thử trên staging Docker (2026-12-23)** — trình duyệt tự động làm theo [hướng dẫn nhân viên](../../modules/Extension/resources/guides/vi/1-staff.md) bằng tài khoản "Vận hành đơn", dữ liệu demo. Chưa thay được nhân viên thật thao tác. Staging đã khôi phục về dữ liệu trước buổi chạy, các đơn dưới đây không còn.

| Kịch bản | Kết quả |
|---|---|
| 1. COD | Đạt từ xác nhận đến bảng kê COD: VN2612-000050 khớp, VN2612-000051 lệch 100.000 ₫ vào Đối soát lệch; kiện hoàn về và huỷ đơn chạy đúng |
| 2. Chuyển khoản | VN2612-000053: sao kê ghi `VN2612000053` (không có dấu gạch) không khớp được đơn. Đã sửa, thử lại khớp và đơn sang Chờ đóng gói |
| 3. Huỷ | Huỷ cả đơn, huỷ một phần, trả lượt dùng mã: đạt |
| 4. Đổi/trả | VN2612-000057 trả một bộ 1.290.000 ₫, khách chịu ship 30.000 ₫, hoàn 1.260.000 ₫; VN2612-000058 đổi size ra đơn thay thế VN2612-000061 giá 0 ₫ |
| 5. Kho | Kiểm kê KK2612-0003 ghi đúng sổ (24 → 21). Màn phiên đã áp dụng cộng phần chênh hai lần và chọn sẵn sai kho. Đã sửa cả hai |
| 6. Chặn danh sách đen | SĐT trong danh sách đen bị chặn lúc xác nhận, có báo lý do |
| 7. Concurrency | Chạy trên MySQL trong CI, không chạy lại trên staging |

Sau cùng `vani:inventory:verify`, `vani:orders:verify-holds`, `vani:payment:verify` đều 0 chênh lệch. Nhiều chỗ hiện mã kỹ thuật cho nhân viên (lịch sử đơn, đổi/trả, sổ kho, đối soát, hoàn tiền); đã đổi thành chữ.

**Chạy lại trên Docker (2026-12-26):** phát hiện đơn chuyển khoản được xác nhận khi chưa nhận tiền. Đã sửa: đơn trả trước chỉ xác nhận được sau khi nhận đủ tiền ([order](../09-order/order.md)).

### Giai đoạn 4 — Hạ tầng và pháp lý (song song giai đoạn 3)

- Hosting tại Việt Nam ([ADR-018](../19-adr/ADR-018-infrastructure-vietnam.md)), 1 web node (`VANI_WEB_NODES=1`), MySQL 8.4, scheduler, queue worker `queue:work` (queue `database`). Redis/Horizon khi lên nhiều node ([production §6](../18-operations/production.md#6-tiến-trình-nền)); Redis lỗi thì gián đoạn, không có dự phòng ([ADR-056](../19-adr/ADR-056-redis-without-fallback.md)). **Staging chạy bằng Docker** cùng cấu hình một node (`compose.yaml`, [production §13](../18-operations/production.md#13-staging-và-dev-bằng-docker)): đã kiểm cài đặt, đặt đơn, email vào Mailpit, backup + diễn tập khôi phục, k6 từ container; production vẫn VPS thường (ADR-018).
- Backup và **diễn tập khôi phục thật** (`vani:backup:drill`), `vani:security:check`, đổi đường dẫn Admin, giám sát `/health` mỗi 1–5 phút, `VANI_ALERT_EMAILS`.
- Thông báo website bán hàng với Bộ Công Thương, trang chính sách, consent ([vietnam-localization](../03-domains/vietnam-localization.md)).
- Load test theo ngưỡng O4 ([ADR-052 Decision 5](../19-adr/ADR-052-sme-load-targets.md#decision)): `ORDERS_PER_MIN=500 PAGE_RPS=200 API_RPS=50` trên staging một node. Mức này áp cho mở chính thức, mở mềm dùng 30/50/20 ([ADR-060](../19-adr/ADR-060-launch-gates.md)). Không đạt → nhiều node + Redis + Horizon (ADR-052 Decision 6) trước khi mở chính thức; khi đó hạ tầng giai đoạn 4 đổi theo.
  - **Đo sớm trên local (2026-12-03, Herd trên Mac, PHP-FPM chỉ 5 tiến trình, MySQL cùng máy, cache trang bật, debug tắt, DB dev):**

    | Lần đo | Kết quả |
    |---|---|
    | 500 đơn/phút + 50 trang/s + 20 API/s, 3 phút, 2 worker `queue:work` chạy cùng | **Đạt mọi threshold**: 1.500/1.500 đơn, 0 lỗi, 0 lượt bị bỏ; p95 checkout 63 ms, trang 16 ms, API 23 ms; hàng đợi không ùn; `vani:inventory:verify` sạch, 0 SKU âm |
    | 1.000 đơn/phút + 200 trang/s + 50 API/s, 2 phút | **Không đạt** (34–45% request lỗi). Nguyên nhân là môi trường: hết cổng TCP tạm khi nối MySQL qua `127.0.0.1`, rồi PHP-FPM 5 tiến trình từ chối kết nối. Ứng dụng không phát sinh lỗi nào khác |

    Một node có khả năng đạt 500 đơn/phút; khoảng dư phụ thuộc số tiến trình PHP-FPM và cách nối MySQL ([production §2, §12](../18-operations/production.md)). Lần đo staging vẫn quyết định; mức trang 200 req/s đã chốt vượt giới hạn Herd nên chưa đo được trên local.

### Giai đoạn 5 — Mở bán mềm → chính thức

- Mở bán mềm 1–2 tuần cho nhóm khách quen. Theo dõi hằng ngày: "Cần xác nhận", khoản chờ thanh toán, đối soát lệch, queue, cảnh báo.
- Mở bán chính thức khi đã chạy hết một vòng đơn đầy đủ (đặt → giao → thu COD → đối soát → đổi trả) không lệch sổ.

## 4. Điều kiện mở bán

Áp cho cổng A (mở bán mềm), cùng các việc P0 ở [modernization-roadmap](modernization-roadmap.md#3-p0--trước-mở-bán-mềm-must-have). Ngưỡng tải lúc mở mềm là 30 đơn/phút + 50 trang/giây + 20 API/giây; mức 500/200/50 áp cho mở chính thức ([ADR-060](../19-adr/ADR-060-launch-gates.md)).

- [ ] Giai đoạn 0–4 xong; G1–G4 ✅ (còn G2 — nhập dữ liệu).
- [ ] Bảy kịch bản giai đoạn 3 đạt trên staging, có mã đơn và đối chiếu sổ.
- [ ] Nếu mở bán bằng Next.js, nghiệm thu làm mới cache sau khi sửa nội dung, sitemap/robots trên origin chính thức và đích link email đã cấu hình. Xem [runbook storefront headless](../18-operations/production.md#cache-và-seo-của-storefront-headless).
- [ ] Có bằng chứng khôi phục backup, binlog và media trên môi trường độc lập, đạt RPO ≤ 5 phút và RTO ≤ 2 giờ. Có người nhận cảnh báo. [Quy trình diễn tập](../18-operations/production.md#diễn-tập-mất-vps-trước-khi-mở-bán)
- [ ] Pháp lý và nội dung chính sách đã duyệt.

## 5. Sau go-live (bật dần, mỗi mục thử trên staging trước)

1. Marketing: `vani.tracking-pixels`, `vani.abandoned-cart`, `vani.lookbook`, `vani.bundles`, `vani.preorder`.
2. Kỹ thuật: CDN, Redis/Horizon khi nhiều node.
