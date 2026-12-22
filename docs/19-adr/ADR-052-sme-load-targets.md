# ADR-052 — Ngưỡng tải và khả dụng cho giai đoạn mở bán SME

- Trạng thái: **Accepted** — Owner duyệt 2026-12-03; chốt 500 đơn/phút cùng ngày (§Số liệu đã chốt). Sửa đổi 2026-12-03 (Owner): ngưỡng lấy từ đỉnh dự kiến do Owner chốt
- Bổ sung bởi [ADR-060](ADR-060-launch-gates.md) (2026-12-22): 30/50/20 cho mở bán mềm, 500/200/50 cho mở chính thức
- Ngày: 2026-12-03 · Người đề xuất: AI agent · Người quyết định: Owner
- Liên quan: [overview §7 NFR](../02-architecture/overview.md#7-thuộc-tính-chất-lượng-nfr), [roadmap §5 go-live gate](../20-roadmap/roadmap.md#5-go-live-gate), [go-live-sme O4](../20-roadmap/go-live-sme.md), [ADR-018](ADR-018-infrastructure-vietnam.md) (hạ tầng VN), [ADR-051](ADR-051-tagged-page-cache.md) (cache trang không cần CDN), [production](../18-operations/production.md), [kế hoạch production storefront](../14-storefront/ke-hoach-production.md), backlog L47.

## Context

- NFR trong [overview §7](../02-architecture/overview.md#7-thuộc-tính-chất-lượng-nfr) đặt từ khi thiết kế cho doanh nghiệp nhiều thương hiệu: **500 đơn/phút** giờ cao điểm, **5.000 req/s qua CDN**, khả dụng **99,9%/tháng**.
- Định hướng hiện tại là **bắt đầu từ SME** ([vision §2.1](../00-overview/vision.md#21-định-hướng-giai-đoạn-bắt-đầu-từ-sme-mở-rộng-khi-doanh-nghiệp-lớn-lên)): một cửa hàng, một web node, không bắt buộc CDN. Runbook production ghi một web node là cấu hình đã kiểm chứng; nhiều node cần Redis dùng chung, media trên S3 và cân nhắc CDN ([production §12](../18-operations/production.md#12-chưa-có-cần-biết-khi-vận-hành)).
- Gate "Load test đạt NFR" ([roadmap §5](../20-roadmap/roadmap.md#5-go-live-gate)) và bước 5 của [kế hoạch production storefront](../14-storefront/ke-hoach-production.md) yêu cầu chứng minh 500 đơn/phút và 5.000 req/s ở edge. Muốn đạt mức đó phải có nhiều node, Redis/Horizon và CDN — chi phí hạ tầng và vận hành mà một shop SME chưa cần, nên gate **chặn go-live vô thời hạn**.
- Những gì đã có bằng chứng: latency đạt ở origin không CDN (đo lần 2, P95 trang 43–91 ms, API 43–58 ms trên dev); concurrency test không oversell trên MySQL; kịch bản k6 `scripts/load/storefront.js` nhận tham số tải (`ORDERS_PER_MIN`, `PAGE_RPS`, `API_RPS`, `DURATION`).
- Owner ước tính được đỉnh đơn dự kiến theo kế hoạch kinh doanh và chiến dịch, nên ngưỡng có căn cứ, không phải con số tuỳ ý.

## Problem

Ngưỡng tải và khả dụng nào đủ để mở bán một cửa hàng SME trên một web node, vẫn bảo vệ được những gì không được phép sai (tiền, tồn), và khi nào phải quay lại mục tiêu NFR gốc?

## Decision

1. **Ngưỡng tải mở bán SME** — lấy từ số liệu thật, có sàn tối thiểu:

   | Chỉ số | Công thức | Sàn tối thiểu (dùng khi chưa có số liệu) |
   |---|---|---|
   | Đơn/phút đỉnh | Đỉnh đơn/phút dự kiến do Owner ước tính (hoặc đơn/giờ đỉnh ÷ 60), **× 3** | **30 đơn/phút** |
   | Trang HTML ở origin | Lượt xem trang đỉnh/giây × 3 | **50 req/s** |
   | Storefront API | Theo tỷ lệ đọc API/trang của storefront native | **20 req/s** |

   Owner ghi con số đã chốt vào mục *Số liệu đã chốt* ở cuối ADR. Hệ số × 3 để chịu được đợt sale và lượng khách tăng trong năm đầu.
2. **Giữ nguyên, không hạ**:
   - Latency: P95 trang < 300 ms, API < 200 ms, checkout < 1 s, lỗi < 1%.
   - **0 oversell** và đúng tiền: concurrency test trên MySQL (tranh SKU cuối, gửi lặp đơn, callback trùng) phải đạt; sau load test đối soát tồn (`vani:inventory:verify`) không lệch.
3. **CDN không bắt buộc** khi mở bán. Cache trang chạy trong ứng dụng ([ADR-051](ADR-051-tagged-page-cache.md)). Mục "5.000 req/s qua CDN" không còn là điều kiện go-live giai đoạn SME.
4. **Khả dụng mục tiêu 99,5%/tháng** (≈ 3,6 giờ gián đoạn), phù hợp một web node có backup và khôi phục đã diễn tập (RPO ≤ 5 phút, RTO ≤ 2 giờ theo kế hoạch production). 99,9% giữ là mục tiêu khi lên nhiều node.
5. **Cách chứng minh** trên staging cấu hình giống production (PHP-FPM + OPcache, MySQL 8.4, một web node), dữ liệu catalog thật, tồn đủ lớn:

   ```bash
   k6 run -e BASE="$STAGING_BASE_URL" -e ORDERS_PER_MIN=30 -e PAGE_RPS=50 -e API_RPS=20 -e DURATION=10m scripts/load/storefront.js
   ```

   Thay 30/50/20 bằng số đã chốt ở Decision 1. Đạt khi mọi threshold của kịch bản pass (gồm `dropped_iterations{scenario:checkout} == 0`), đối soát tồn không lệch, và kết quả lưu cùng mã release ([kế hoạch production — hồ sơ phát hành](../14-storefront/ke-hoach-production.md#lệnh-và-hồ-sơ-phát-hành)).
6. **Điều kiện quay lại NFR gốc** — khi một trong các điều sau xảy ra, mở lại mục tiêu 500 đơn/phút, CDN và nhiều node:
   - Đỉnh đơn thực tế (đo trong vận hành) vượt **50%** ngưỡng đã chốt.
   - Lên kế hoạch chiến dịch dự kiến vượt ngưỡng (flash sale lớn, quảng cáo TV/KOL).
   - P95 production vượt ngưỡng latency ở Decision 2 trong giờ cao điểm hai tuần liên tiếp.

## Alternatives

| Phương án | Vì sao không chọn |
|---|---|
| Giữ NFR gốc làm gate go-live | Cần nhiều node + Redis + CDN trước khi có khách; chặn mở bán, chi phí không tương xứng quy mô SME |
| Bỏ hẳn gate tải | Không có bằng chứng hệ thống chịu được đợt sale đầu tiên; lỗi tiền/tồn dưới tải chỉ lộ ra khi có tải |
| Một con số cố định không dựa số liệu | Dễ đặt quá thấp (sập ngày sale) hoặc quá cao (lại chặn go-live); Owner ước tính được đỉnh theo kế hoạch kinh doanh |

## Consequences

- Gate tải ở [roadmap §5](../20-roadmap/roadmap.md#5-go-live-gate) cho giai đoạn SME đo theo ADR này; NFR gốc ở overview §7 giữ làm mục tiêu khi mở rộng.
- Không cần CDN, Redis/Horizon hay node thứ hai để mở bán. Queue `database` một node chấp nhận được.
- Cần theo dõi đỉnh đơn/phút và P95 sau go-live để biết khi nào chạm điều kiện ở Decision 6 (metric và thẻ Pulse "Thương mại" đã có — [observability](../16-observability/observability.md)).
- Backlog L47 (k6 có ghi đơn trên staging) đóng được bằng lần chạy theo Decision 5.
- Cấu hình `VANI_WEB_NODES` (mặc định 1, Core 0.5.135): một node thì `vani:security:check` không khuyên Redis cho queue/cache/session (chỉ cảnh báo `sync`/`array`), `vani:production:check --runtime` nhận queue `database` + `queue:work` thay Horizon, cảnh báo `queue.wait` đo cả queue `database`. Lên nhiều node (Decision 6) thì đặt `VANI_WEB_NODES` > 1 để các kiểm tra yêu cầu Redis dùng chung.

## Trade-offs

- Một web node là một điểm lỗi: sự cố server làm dừng bán tới khi khôi phục (RTO ≤ 2 giờ). Chấp nhận ở quy mô SME, bù bằng backup + diễn tập khôi phục và giám sát `/health` từ bên ngoài.
- Không có CDN thì đợt tăng truy cập đột ngột (bài viral) dồn hết vào origin; cache trang trong ứng dụng giảm tải đọc nhưng không thay được edge. Rate limit storefront (240 req/phút/IP) giới hạn một nguồn, không chặn được nhiều nguồn.
- Hệ số × 3 là ước lượng, không dựa trên mô hình tăng trưởng; Decision 6 là chốt chặn khi ước lượng sai.

## Số liệu đã chốt

*Owner chốt 2026-12-03. Ô chưa có số dùng mức sàn ở Decision 1.*

| Chỉ số | Giá trị | Nguồn số liệu |
|---|---|---|
| Đơn/phút đỉnh (đã × 3) | **500** | Owner chốt 2026-12-03 |
| Trang HTML ở origin (req/s) | **200** | Owner chốt 2026-12-03 (≈ chuyển đổi 2% ở 500 đơn/phút) |
| Storefront API (req/s) | **50** | Owner chốt 2026-12-03 |

**Hệ quả của mức 500 đơn/phút** — bằng mục tiêu NFR gốc ([overview §7](../02-architecture/overview.md#7-thuộc-tính-chất-lượng-nfr)), gấp gần 17 lần mức sàn:

- Một web node chưa có bằng chứng chịu được 500 đơn/phút có ghi đơn; số đo đã có chỉ là latency đọc trang/API. Lần chạy Decision 5 trên staging một node quyết định: đạt thì giữ một node; không đạt thì theo Decision 6 — nhiều node, Redis dùng chung (`VANI_WEB_NODES` > 1), Horizon — trước khi mở bán.
- Lệnh Decision 5: `k6 run -e BASE="$STAGING_BASE_URL" -e ORDERS_PER_MIN=500 -e PAGE_RPS=200 -e API_RPS=50 -e DURATION=10m scripts/load/storefront.js`.
- Decision 6 (đỉnh thực tế vượt 50% ngưỡng) tính trên 500: báo động khi đỉnh vận hành vượt 250 đơn/phút.
