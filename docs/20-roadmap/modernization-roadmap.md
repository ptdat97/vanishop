# Roadmap hiện đại hoá và mở bán

> Trạng thái: **Planned** — Owner chốt thứ tự và điều kiện 2026-12-22 ([ADR-060](../19-adr/ADR-060-launch-gates.md)). Căn cứ: [đánh giá kiến trúc](architecture-assessment.md). Việc vận hành và dữ liệu của cửa hàng nằm ở [go-live-sme](go-live-sme.md); tài liệu này chỉ dẫn tới, không chép lại.

## 1. Quyết định của Owner

| Chủ đề | Đã chốt |
|---|---|
| Mốc mở bán | Theo điều kiện, không đặt ngày |
| Sao lưu DB | MySQL 8.4 managed tại Việt Nam, có PITR |
| Ngưỡng tải | Mở mềm 30/50/20; chính thức 500/200/50 (đơn/phút, trang/giây, API/giây) |
| Pentest | Trước khi bật cổng thanh toán online |
| Sửa đơn L117 | Owner duyệt làm ngay (2026-12-25): sửa phí giao ✅, thêm hàng ✅, đổi mẫu ✅ |

## 2. Bốn cổng

```mermaid
flowchart LR
  P0[P0-1 → P0-7] --> A{{A. Mở bán mềm}}
  A --> P1[P1-2, P1-5, P1-6 + một vòng đơn sạch] --> B{{B. Mở chính thức}}
  B --> C1[P1-4, P1-8] --> C{{C. Cổng online}}
  B --> L[P1-1] --> D{{D. Loyalty}}
```

| Cổng | Điều kiện |
|---|---|
| **A. Mở bán mềm** (nhóm khách quen) | P0-1 đến P0-7 xong; [điều kiện mở bán](go-live-sme.md#4-điều-kiện-mở-bán) đạt |
| **B. Mở chính thức** | P1-2, P1-5, P1-6 xong; đủ một vòng đặt → giao → thu COD → đối soát → đổi trả, sổ không lệch |
| **C. Bật thanh toán online** | Qua cổng B; P1-4 và P1-8 xong; thử sandbox thật của từng cổng |
| **D. Bật `vani.loyalty`** | Qua cổng B; P1-1 xong |

Cổng C và D độc lập với nhau.

## 3. P0 — trước mở bán mềm (Must Have)

Cách làm và bảng ghi kết quả của phần còn lại: [gate-a-runbook](../18-operations/gate-a-runbook.md). Bắt đầu bằng P0-1 và P0-4 vì không phải chờ hạ tầng. P0-3, P0-5 và P0-7 cần P0-2 hoặc staging có trước.

### P0-1. Ghi bền lệnh hoàn tiền

> ✅ Code và test xong 2026-12-22 (`modules/Payment/Tests/Feature/RefundDurabilityTest.php`). Còn thử tắt tiến trình thật trên staging cùng P0-2.

- **Vấn đề:** lệnh hoàn cho khoản thu trùng hoặc về muộn chỉ nằm trong callback sau commit, có thể mất ([đánh giá §5](architecture-assessment.md#5-lỗ-hổng-hoàn-tiền-sau-commit)).
- **Giải pháp:** trong `PaymentSettlement::capture()`, gọi `refundRemaining` ngay trong transaction, như `settleCancelledOrder` đang làm. Hàm này đã tự hoãn lệnh gọi cổng tới sau commit, và `vani:payment:refunds` nhặt lại lệnh dở. Thêm luật kiểm tra "đơn đã huỷ mà còn giữ tiền" và "đơn thu trùng chưa hoàn" vào hàng đợi đối soát (`UnrefundedPayments`, chạy trong `vani:payment:verify`). Lệnh hoàn chưa kịp gửi tới cổng `TracksRefunds` thì gửi lại thay vì hỏi trạng thái.
- **Phạm vi:** `modules/Payment` (`PaymentSettlement`, `RefundService`, `UnrefundedPayments`). Không đổi hợp đồng plugin.
- **Độ phức tạp:** Medium · **Giá trị:** không giữ nhầm tiền của khách.
- **Rủi ro:** lỗi khi tạo lệnh hoàn sẽ rollback luôn việc ghi nhận tiền; thứ tự ghi trạng thái thanh toán của đơn thay đổi.
- **Xong khi:** tiến trình chết ngay sau commit vẫn còn đúng một lệnh hoàn, và khoản lệch luôn hiện trong hàng đợi đối soát.
- **Test:** IPN về muộn, thu trùng, xác nhận tay khoản chuyển khoản đã hết hạn, mỗi ca đều cho listener sau commit lỗi; chạy lặp; tranh chấp trên MySQL.

### P0-2. MySQL managed và diễn tập khôi phục

> 🟡 Đã chọn Viettel Cloud 2026-12-22, có hướng dẫn dựng và kiểm instance ([production §4.4a](../18-operations/production.md#44a-mysql-managed-viettel-cloud)). Đã thử 2026-12-22 trên staging Docker (MySQL 8.4.13, `90cdfe6e`): `vani:backup:drill --fresh --with-files` đạt; tắt nóng ứng dụng rồi MySQL khi đang nhận 240 đơn/phút, 161 đơn báo thành công đều có trong DB, tồn và hàng giữ không lệch. Còn PITR và RPO, RTO: phải đo trên instance Viettel.

- **Vấn đề:** backup mỗi ngày một lần không đạt RPO ≤ 5 phút.
- **Giải pháp:** thuê MySQL 8.4 managed có PITR; giữ `backup:run` làm bản sao độc lập; diễn tập theo [quy trình mất VPS](../18-operations/production.md#diễn-tập-mất-vps-trước-khi-mở-bán).
- **Phạm vi:** hạ tầng, [production](../18-operations/production.md), [operations §8](../18-operations/operations.md#8-sao-lưu--khôi-phục).
- **Độ phức tạp:** Medium · **Giá trị:** không mất đơn khi hỏng máy.
- **Rủi ro:** phí hằng tháng, độ trễ mạng tới DB, tài khoản managed thiếu quyền cho `vani:backup:drill`.
- **Xong khi:** có biên bản đạt RPO ≤ 5 phút và RTO ≤ 2 giờ trên máy độc lập.
- **Test:** khôi phục tới một giao dịch đánh dấu; ngắt kết nối DB trước, trong và sau commit của đơn thử, rồi đối chiếu đơn, tồn và tiền.

### P0-3. Đo tải mức mở bán mềm

> 🟡 Số đo tạm trên Docker 2026-12-24 (SHA `7e73c45b`, đủ 10 phút): đạt mọi ngưỡng. p95 trang 6 ms, API 29 ms, đặt đơn 96 ms; 0 request lỗi, 0 lượt rớt; 301 đơn, `vani:inventory:verify` và `vani:orders:verify-holds` 0 chênh lệch. Chưa tính là nghiệm thu: cần chạy lại trên hạ tầng Viettel.
>
> Môi trường: Mac M4, k6 chạy cùng máy; app 4 CPU/4 GB, 30 tiến trình PHP-FPM; MySQL 2 CPU/2 GB; cache, session, queue `database`; Pulse ghi thẳng MySQL. Dữ liệu `vani:bench:seed`: 5.000 sản phẩm (50.000 SKU, không ảnh), 200.000 đơn, 50.000 khách.

- **Vấn đề:** chưa biết sức chịu tải trên cấu hình thật.
- **Giải pháp:** chạy `scripts/load/storefront.js` với `ORDERS_PER_MIN=30 PAGE_RPS=50 API_RPS=20 DURATION=10m` trên staging nối MySQL managed.
- **Phạm vi:** staging, `scripts/load`. **Cần:** P0-2.
- **Độ phức tạp:** Low · **Giá trị:** biết giới hạn trước khi có khách.
- **Rủi ro:** độ trễ tới DB managed làm checkout chậm hơn số đo ở máy dev.
- **Xong khi:** đạt mọi threshold, 0 oversell, `vani:inventory:verify` sạch, kết quả lưu cùng SHA.
- **Test:** chính bài đo tải.

### P0-4. Chỉ deploy commit có CI xanh

> 🟡 CI xong 2026-12-22: hai lượt đầu trên `main` đạt trong 11 và 8 phút (trước là 49 phút). `scripts/ci/deploy-gate.sh` đã thử với SHA xanh, đỏ và đang chạy. Còn gắn cổng vào script deploy khi dựng máy chủ.
>
> 2026-12-25: `main` đỏ nhiều lượt liền trong ngày, xanh lại từ `00deb1dd` (đủ 11 job, `deploy-gate.sh` cho phép). Lượt này mất 19 phút, job trình duyệt lâu nhất, sát mức 20 phút ở "Xong khi"; thêm test trình duyệt nữa thì nên chia job này thành hai phần. Chạy như CI trước khi push: [testing](../17-testing/testing.md).
>
> 2026-12-30: `main` đỏ lại từ 2026-12-28, nên cổng deploy từ chối mọi bản; xanh lại từ `c0a12b100` cùng ngày (đủ 11 job).

- **Vấn đề:** `main` nhận commit trực tiếp và có lúc đỏ nhiều lượt liền; một job CI mất 49 phút.
- **Giải pháp:** giữ cách commit thẳng `main`. Tách CI thành các job song song (kiểm tĩnh, SQLite, MySQL + tranh chấp, Redis, trình duyệt). Bước deploy từ chối SHA chưa có CI đạt.
- **Phạm vi:** `.github/workflows/ci.yml`, [quy trình deploy](../18-operations/production.md#5-quy-trình-mỗi-lần-deploy).
- **Độ phức tạp:** Low · **Giá trị:** bản đang chạy luôn đã được kiểm.
- **Rủi ro:** job song song dùng nhiều phút CI hơn.
- **Xong khi:** CI ≤ 20 phút và thử deploy một SHA đỏ bị từ chối.
- **Test:** chạy bước chặn với một SHA đỏ và một SHA xanh.

### P0-5. Giám sát từ bên ngoài

- **Vấn đề:** ứng dụng không tự báo được khi cả máy chết.
- **Giải pháp:** dịch vụ ngoài gọi `/health` mỗi 1–5 phút, báo tới người trực.
- **Phạm vi:** hạ tầng; `/health` đã có.
- **Độ phức tạp:** Low · **Giá trị:** biết sự cố trước khách · **Rủi ro:** báo động giả.
- **Xong khi:** tắt máy thử và người trực nhận báo trong 10 phút.
- **Test:** diễn tập tắt máy, dừng worker và dừng scheduler.

### P0-6. Tự rà bảo mật

> 🟡 Secret scan trong CI xong 2026-12-22: đã quét toàn bộ lịch sử, không có khoá còn hiệu lực; khoá giả bị chặn khi thử trên bản clone. Rà trên staging Docker 2026-12-23: quyền từng vai trò, cookie, header, tệp nhạy cảm và đơn của người khác đều đạt; đã bổ sung giới hạn đăng nhập Admin theo IP ([security §5.1](../15-security/security.md#51-rà-soát-trước-go-live-2026-10-08)). Còn hai lệnh kiểm tra và HTTPS, HSTS trên máy chủ production.

- **Vấn đề:** mở bán mềm chưa có pentest, và tài liệu ghi CI có secret scan nhưng CI chưa có.
- **Giải pháp:** thêm secret scan vào CI; chạy `vani:security:check` và `vani:production:check`; rà quyền từng vai trò, HTTPS, cookie và đường dẫn Admin trên staging.
- **Phạm vi:** CI, [security](../15-security/security.md), staging. Công cụ quét là dependency mới của CI, cần duyệt khi làm.
- **Độ phức tạp:** Low · **Giá trị:** chặn lộ khoá và cấu hình sai · **Rủi ro:** báo nhầm khoá giả trong test.
- **Xong khi:** hai lệnh kiểm tra đạt, CI chặn được khoá giả, tài liệu khớp code.
- **Test:** đẩy khoá giả vào nhánh thử và thấy CI đỏ.

### P0-7. Nhân viên chạy đủ vòng đơn

> 🟡 Đã chạy thử bằng trình duyệt tự động trên staging Docker 2026-12-23 với tài khoản vai trò "Vận hành đơn", bước hoàn tiền dùng Owner ([bảng kết quả](go-live-sme.md#3-các-giai-đoạn)). **Chưa có nhân viên thật thao tác**, nên mục này chưa xong.

- **Vấn đề:** test tự động không chứng minh nhân viên thao tác được.
- **Giải pháp:** làm bảy kịch bản ở [go-live-sme giai đoạn 3](go-live-sme.md#3-các-giai-đoạn) trên staging.
- **Phạm vi:** nhân viên, staging, dữ liệu thật đã ẩn thông tin khách.
- **Độ phức tạp:** Medium · **Giá trị:** lộ vướng mắc trước khi có khách · **Rủi ro:** phát sinh việc sửa giao diện.
- **Xong khi:** mỗi kịch bản có mã đơn và sổ khớp.
- **Test:** đối chiếu tay theo ma trận nghiệm thu.

## 4. P1 — sau mở bán mềm

### P1-1. Đối chiếu và bù điểm Loyalty

> ✅ Xong 2026-12-22: `vani:loyalty:replay` hằng ngày, thêm `ReturnStatistics::resolvedByOrders` ở Core (`custom/plugin/Loyalty/Tests/Feature/MissedEventsTest.php`).

- **Loại:** Must Have trước cổng D.
- **Vấn đề:** mất sự kiện huỷ đơn thì điểm đã dùng không được trả, và `vani:loyalty:verify` vẫn báo đạt.
- **Giải pháp:** lệnh kiểm tra so đơn đã huỷ, hoàn tất và hoàn tiền với sổ điểm, rồi bù bằng thao tác idempotent sẵn có.
- **Phạm vi:** `custom/plugin/Loyalty`. Nếu thiếu cách đọc đơn từ plugin thì đề xuất sửa Core trước.
- **Độ phức tạp:** Medium · **Giá trị:** đúng quyền lợi khách · **Rủi ro:** trả điểm hai lần.
- **Xong khi:** mất listener thì lần chạy kế tiếp bù đúng một lần.
- **Test:** mất sự kiện huỷ, hoàn tất và hoàn tiền; chạy bù hai lần.

### P1-2. Phát hiện hàng giữ mồ côi

> ✅ Xong 2026-12-22: `vani:orders:verify-holds` hằng ngày, kết quả ở màn Đối soát tồn kho (`modules/Ordering/Tests/Feature/OrphanedHoldsTest.php`). 2026-12-23: thêm nút **Nhả hàng** (đơn đã huỷ) và **Trừ kho** (đơn đã giao hoặc hoàn tất) cho nhân viên có quyền sửa tồn.

- **Loại:** Must Have trước cổng B.
- **Vấn đề:** hàng còn giữ cho đơn đã đóng không bị phát hiện, làm giảm hàng bán được.
- **Giải pháp:** lệnh kiểm tra đối chiếu reservation đang giữ với trạng thái đơn, đưa dòng lệch vào đối soát, không tự nhả.
- **Phạm vi:** đặt ở lớp được phép đọc cả Ordering và Inventory; Inventory không phụ thuộc Ordering.
- **Độ phức tạp:** Low · **Giá trị:** tồn bán được đúng · **Rủi ro:** báo nhầm giỏ đang đặt dở.
- **Xong khi:** dữ liệu lệch cố ý được báo, dữ liệu bình thường không bị báo.
- **Test:** đơn đã huỷ, đã giao, đang đặt, đặt trước và set.

### P1-3. Test người dùng của hook và sửa tài liệu lệch

> ✅ Xong 2026-12-22 (`tests/Architecture/ModuleBoundaryTest.php`): 10 hook chưa ai dùng nằm trong danh sách đóng.

- **Loại:** Should Have.
- **Vấn đề:** luật R26 đòi mỗi điểm mở rộng có người dùng, nhưng test chỉ kiểm contract gắn tag. R39 lệch code (tên bước Larastan trong CI đã sửa cùng P0-4).
- **Giải pháp:** mở rộng test sang hook, kèm danh sách ngoại lệ dẫn ADR-055. Không gỡ hook nào. Sửa chỗ tài liệu lệch.
- **Phạm vi:** `tests/Architecture`, `docs/01-principles`.
- **Độ phức tạp:** Low · **Giá trị:** bề mặt hợp đồng không phình âm thầm · **Rủi ro:** danh sách ngoại lệ bị bỏ quên.
- **Xong khi:** hook mới không người dùng làm test đỏ.
- **Test:** chính arch test.

### P1-4. CSP chế độ báo cáo

- **Loại:** Should Have, phải xong trước cổng C.
- **Vấn đề:** chưa có CSP để giảm thiệt hại từ XSS.
- **Giải pháp:** `Content-Security-Policy-Report-Only`, script chỉ từ file cùng nguồn ([security §5.1](../15-security/security.md)); hết báo cáo sai thì chuyển sang chặn. Không dùng nonce như dự kiến ban đầu: trang công khai được cache nên mọi khách nhận cùng một nonce.
- **Phạm vi:** middleware `SecurityHeaders`, layout storefront và Admin, plugin có script.
- **Độ phức tạp:** Medium · **Giá trị:** thêm lớp bảo vệ khi có thanh toán online · **Rủi ro:** chặn nhầm script của plugin.
- **Xong khi:** một vòng mua hàng và các trang Admin chính không có báo cáo sai.
- **Test:** `tests/Feature/Security/ContentSecurityPolicyTest.php`, `tests/Browser/ContentSecurityPolicyTest.php`, `tests/Architecture/InlineScriptTest.php`.

> ✅ Chế độ báo cáo xong 2026-12-22. Còn trước khi chuyển sang chặn: rà thẻ GTM (L130) và theo dõi log `csp.violation` trên staging.

### P1-5. Diễn tập nâng cấp và rollback

> 🟡 Đã thử trên staging Docker 2026-12-23, dữ liệu demo. Khách giả lập đặt 90 đơn/phút trong lúc nâng `d7481db0` → `027be66e`, quay lui mã (giữ schema mới), rồi nâng lại. 151 đơn được xác nhận đều có trong DB, không trùng, tiền và hàng giữ khớp; các lệnh đối soát và `vani:plugin:doctor` không báo lỗi. Mỗi lần đổi container gián đoạn 1,1–2,2 giây. Tắt rồi bật lại 15 plugin có dữ liệu: bảng `plg_*` không đổi, trang khách và trang Admin chính vẫn mở; `vani.warehouse` từ chối tắt khi còn phiếu chuyển kho đang đi đường (đúng thiết kế, `--force` tắt được). Chưa thử: migration không tương thích ngược. Còn lặp lại trên máy chủ Viettel theo quy trình đổi `current` trước cổng B.

- **Loại:** Must Have trước cổng B.
- **Vấn đề:** chưa thử nâng cấp với đúng bộ plugin mở bán.
- **Giải pháp:** nâng cấp staging từ SHA đang chạy, tạo đơn trong lúc chuyển, rollback; tắt rồi bật lại từng plugin có dữ liệu.
- **Phạm vi:** staging, [quy trình rollback](../18-operations/production.md#8-rollback).
- **Độ phức tạp:** Medium · **Giá trị:** sửa lỗi production mà không sợ mất đơn · **Rủi ro:** migration không đảo được.
- **Xong khi:** không mất đơn, `vani:plugin:doctor` sạch, có biên bản.
- **Test:** đối chiếu đơn, tiền và tồn trước và sau.

### P1-6. Đo tải mức chính thức

> 🟡 Đo tạm trên Docker 2026-12-24: **chưa đạt bài 10 phút, và máy đo không đủ sức để kết luận**. Đơn vị tải: đơn/phút, trang/giây, API/giây = 500/200/50. Máy: MacBook Air M4 (không quạt), chạy pin; app 7 CPU, Pulse qua Redis; dữ liệu như [P0-3](#p0-3-đo-tải-mức-mở-bán-mềm).
>
> | Lượt | p95 trang | p95 API | p95 đặt đơn | Lượt rớt |
> |---|---|---|---|---|
> | Ngưỡng ADR-052 | 300 ms | 200 ms | 1 giây | 0 |
> | 10 phút, lần 1 | 571 ms | 633 ms | 2,85 giây | 280 |
> | 10 phút, lần 2 | 304 ms | 329 ms | 1,59 giây | 68 |
> | 10 phút, lần 3 (bớt bản ghi Pulse) | 1,08 giây | 1,11 giây | 4,89 giây | 325 |
>
> Không lượt nào có request lỗi. Lần 2 và 3 tạo 5.001 và 4.989 đơn; tồn kho, hàng giữ và thanh toán 0 chênh lệch.
>
> **Vì sao không đạt:** máy đo quá nhiệt. Trong một lượt 5 phút có theo dõi, áp lực nhiệt macOS báo đi từ 0 lên 2 sau khoảng 1,5 phút; một bài PHP cố định không dính tới app chậm từ 63 lên 100–130 ms CPU, và p95 trang từ khoảng 12 ms vượt 1 giây ở phút cuối. Hai phút đầu của lần 2 và 3 (máy còn nguội) p95 trang phần lớn 11–20 ms, đặt đơn khoảng 180–240 ms, riêng đầu phút cao hơn. Vì vậy không dùng ba lượt trên để so các bản mã với nhau.
>
> **Đã đo riêng:**
> - Mỗi request tốn khoảng 5 ms CPU kể cả khi trúng cache trang, trong đó khoảng 3,5 ms là khởi động app. Với 4 CPU, app chạm trần ở khoảng 310 request/giây; bài đo cần khoảng 480.
> - Đầu mỗi phút có đợt việc nền và xoá cache trang theo lô. Máy nguội: p95 trang trong 10 giây đó khoảng 40 ms, đặt đơn 330–405 ms, vẫn dưới ngưỡng — chưa cần giãn lệnh nền.
> - Bỏ khoá cache request nào cũng đọc khỏi Pulse (so cũ–mới–mới–cũ, mỗi lượt 60 giây, máy nguội): bản ghi giảm khoảng 78%, `vani:pulse:digest` từ 6–8 còn khoảng 2 giây; tổng CPU và độ trễ không đổi rõ rệt.
> - Pulse ghi thẳng MySQL làm các request chờ khoá của nhau; đặt `PULSE_INGEST_DRIVER=redis` ([production §2](../18-operations/production.md#2-biến-môi-trường-production)) thì hết.
> - Tranh một SKU: tồn 50, 100 khách, 300 lượt → đúng 50 đơn, không bán quá, 0 chênh lệch. Một số lượt đầu bị từ chối vì khoá idempotency của kịch bản quá ngắn, không phải vì hết hàng.
> - Tăng đột biến 10% → 100% trong 5 giây, giữ 60 giây: p95 trang 11–44 ms, đặt đơn 150–398 ms. Ở 150%: quá tải (trang khoảng 1,5 giây, đặt đơn 6,5 giây, tổng 3.655 lượt rớt) nhưng không có request lỗi, hồi phục sau 5–10 giây, 0 chênh lệch.
>
> **Còn lại:** chạy đủ 10 phút, tăng đột biến và tranh một SKU trên Viettel với app khoảng 8 vCPU (ước lượng). Không đo lại bài 10 phút trên máy này.

- **Loại:** Must Have trước cổng B.
- **Vấn đề:** chưa chứng minh 500/200/50.
- **Giải pháp:** chạy lại P0-3 với mức đầy đủ. Không đạt thì tối ưu theo số đo; vẫn không đạt mới làm P3-1.
- **Phạm vi:** staging. **Độ phức tạp:** Medium · **Giá trị:** chịu được đợt sale · **Rủi ro:** có thể phải tăng chi phí hạ tầng.
- **Xong khi:** đạt mọi threshold của ADR-052, sổ khớp.
- **Test:** tải ổn định, tăng đột biến và nhiều khách cùng mua một SKU.

### P1-7. Luật cho tác vụ sau commit

> ✅ Xong 2026-12-24: đã có luật R40, danh sách đóng (`tests/Architecture/AfterCommitRecoveryTest.php`) và `vani:fulfillment:verify-shipments` cho vận đơn cũ của đơn đã huỷ hoặc đổi size; giá set và giá chiến dịch được tính lại mỗi đêm (L126); hàng đang về của Preorder được bù hằng giờ (L129); điểm, voucher của hồ sơ khách đã gộp hoặc ẩn danh được chuyển nốt mỗi ngày (L125); hoá đơn điện tử bị thiếu được rà mỗi ngày (L127). voucher và luật tự động bị lỡ được chạy bù hằng giờ (L128). Huỷ và thu khoản giữ tiền có lệnh ghi bền (P1-8). Điểm chờ của đơn mới ghi trong transaction đặt hàng (L123). Giới hạn chấp nhận: luật tự động đặt "mỗi lần xảy ra" không bù được ([L128](reference-parity-refactor.md)).

- **Loại:** Should Have.
- **Vấn đề:** mỗi nơi tự xử lý tác vụ bị mất theo một cách.
- **Giải pháp:** thêm luật: tác vụ sau commit ảnh hưởng tiền, hàng hoặc điểm phải để lại bản ghi hoặc có lệnh quét bù. Lập danh sách `DB::afterCommit` và listener thuộc nhóm này.
- **Phạm vi:** [architecture-rules](../01-principles/architecture-rules.md), `tests/Architecture`.
- **Độ phức tạp:** Low · **Giá trị:** không lặp lại loại lỗi của P0-1 · **Rủi ro:** danh sách phải cập nhật tay.
- **Xong khi:** mọi điểm trong danh sách có cơ chế bù và test.
- **Test:** arch test đếm điểm mới; test mất listener cho từng điểm.

### P1-8. Chuẩn bị cổng thanh toán online

- **Loại:** Must Have trước cổng C.
- **Vấn đề:** huỷ giữ tiền còn nằm trong callback sau commit; chưa có pentest.
- **Giải pháp:** ghi bền ý định huỷ giữ tiền và quét lại; thuê pentest; thử sandbox thật.
- **Phạm vi:** `modules/Payment` và plugin cổng được chọn (hiện chưa có; cổng nhận USD theo [ADR-061](../19-adr/ADR-061-cross-border-markets.md)).
- **Độ phức tạp:** Medium · **Giá trị:** bật thanh toán online an toàn · **Rủi ro:** pentest phát sinh việc mới.
- **Xong khi:** không còn lỗi mức cao hoặc nghiêm trọng từ pentest; mọi nhánh huỷ giữ tiền chạy lại được.
- **Test:** chết trước khi huỷ giữ tiền; callback trùng, muộn và sai thứ tự trên sandbox.

> Đang làm (2026-12-24): phần ghi bền đã xong — lệnh thu và huỷ khoản giữ tiền được ghi trước khi gọi cổng, `vani:payment:authorizations` gửi lại ([BB28](../07-database/database.md#2-danh-mục-bất-biến)). Còn pentest và thử sandbox thật.

## 5. P2 — khi có số liệu vận hành

| Việc | Vấn đề → giải pháp | Phạm vi | Độ phức tạp | Giá trị / rủi ro | Xong khi, test | Loại |
|---|---|---|---|---|---|---|
| P2-1. Thêm hàng vào đơn (L117) ✅ 2026-12-25 | Nhân viên phải huỷ và tạo lại → sửa thẳng trên đơn ([order §2.4–2.6](../09-order/order.md)); tranh chấp trên MySQL: `tests/Concurrency/OrderEditConcurrencyTest.php`. Lý do huỷ `recreated` (2026-12-23) vẫn giữ, xem ở báo cáo huỷ đơn; chỉ đếm huỷ cả đơn, không đếm huỷ một phần | Ordering, Payment, Pricing, Inventory | High | Bớt thao tác / dễ sai tiền, tồn, quota | Tiền, tồn và suất giá khớp; test hai người cùng sửa | Should |
| P2-2. Tách file lớn | `ProductFile`, `CartService`, `Orders/Index.vue`, `VariantMatrixEditor.vue` khó sửa → tách khi có việc chạm tới | Catalog, Cart, Ordering | Medium | Dễ bảo trì / hồi quy | Hành vi không đổi, test cũ đạt | Could |
| P2-3. Danh sách toàn catalog | Chậm khi catalog rất lớn → cache hoặc giới hạn số đếm bộ lọc | Catalog | Medium | Trang nhanh hơn / số đếm cũ | Chỉ làm khi p95 thật vượt 300 ms; đo lại trước và sau | Could |

## 6. P3 — chỉ khi chạm điều kiện

| Việc | Vấn đề → giải pháp | Phạm vi | Độ phức tạp | Giá trị / rủi ro | Xong khi, test | Loại |
|---|---|---|---|---|---|---|
| P3-1. Nhiều node | Một node không đạt P1-6 → thêm node, Redis dùng chung, Horizon | Hạ tầng | Medium | Thêm công suất / thêm vận hành | Tắt một node vẫn đặt được đơn | Could |
| P3-2. Integration | Có hệ thống nhận thật và Owner mở đóng băng → bật và bù đủ sự kiện | Integration | Medium | Đồng bộ dữ liệu / thiếu sự kiện trung gian | Phát lại không trùng | Could |

Danh sách **không làm** ở [đánh giá §8](architecture-assessment.md#8-kiến-trúc-đích-23-năm).

## 7. Còn chờ Owner

| Việc | Cần trước |
|---|---|
| Chọn gói máy chủ và MySQL managed ở Viettel Cloud; xác nhận có PITR ≤ 5 phút, bản 8.4 và quyền tạo DB tạm ([câu hỏi cho nhà cung cấp](../18-operations/gate-a-runbook.md#2-cần-có-trước-khi-bắt-đầu)) | P0-2 |
| Người nhận cảnh báo và khung giờ trực | P0-5 |
| Số khách mời tối đa lúc mở bán mềm | Cổng A |
| Nhà cung cấp và ngân sách pentest | P1-8 |

Tài khoản nhận chuyển khoản, chính sách và pháp lý theo dõi ở [go-live-sme](go-live-sme.md).
