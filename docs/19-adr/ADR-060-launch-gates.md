# ADR-060 — Điều kiện mở bán theo bốn cổng, MySQL managed, thời điểm pentest

- Trạng thái: **Accepted** (2026-12-22) · Người quyết định: Owner
- Sửa đổi: [ADR-052](ADR-052-sme-load-targets.md) (thời điểm áp ngưỡng tải), [ADR-018](ADR-018-infrastructure-vietnam.md) (chốt nơi chạy MySQL). Các phần khác của hai ADR giữ nguyên.
- Liên quan: [đánh giá kiến trúc](../20-roadmap/architecture-assessment.md), [roadmap hiện đại hoá](../20-roadmap/modernization-roadmap.md), [go-live gate](../20-roadmap/roadmap.md#5-go-live-gate).

## Context

- ADR-052 đòi 500 đơn/phút + 200 trang/giây + 50 API/giây trước mọi hình thức mở bán, kể cả khi chỉ bán cho nhóm khách quen.
- RPO ≤ 5 phút đã chốt, nhưng ứng dụng chỉ chạy `backup:run` một lần mỗi ngày. Runbook cho phép MySQL chung VPS hoặc MySQL managed, chưa chọn.
- Go-live gate đòi pentest bên thứ ba nhưng không nói trước giai đoạn nào. Lúc mở bán chỉ có COD và chuyển khoản.

## Problem

Điều kiện nào phải đạt trước từng bước mở bán, để không chặn việc bán thử nhưng cũng không bỏ qua rủi ro về tiền, dữ liệu và bảo mật?

## Decision

1. **Mở theo điều kiện, không theo ngày.** Có bốn cổng: A mở bán mềm, B mở chính thức, C bật cổng thanh toán online, D bật `vani.loyalty`. Điều kiện từng cổng ghi ở [modernization-roadmap §2](../20-roadmap/modernization-roadmap.md#2-bốn-cổng).
2. **Ngưỡng tải hai mức:**

   | Cổng | Đơn/phút | Trang/giây | API/giây |
   |---|---:|---:|---:|
   | A. Mở bán mềm | 30 | 50 | 20 |
   | B. Mở chính thức | 500 | 200 | 50 |

   Cả hai mức chạy 10 phút trên staging và giữ nguyên yêu cầu latency, lỗi < 1%, 0 oversell, sổ khớp của ADR-052.
3. **Production dùng MySQL 8.4 managed tại Việt Nam** có khôi phục theo thời điểm (PITR). `backup:run` hằng ngày vẫn chạy, làm bản sao độc lập với nhà cung cấp DB. RPO ≤ 5 phút và RTO ≤ 2 giờ không đổi, phải đạt trước cổng A.
4. **Pentest bên thứ ba xong trước cổng C.** Trước cổng A, tự rà theo checklist bảo mật.

## Alternatives

| Phương án | Vì sao không chọn |
|---|---|
| Giữ 500 đơn/phút cho cả mở bán mềm | Có thể buộc dựng nhiều node trước khi có khách |
| Tự đẩy binlog từ VPS | Rẻ hơn nhưng Owner phải tự dựng, giám sát và diễn tập |
| Nới RPO lên 1 giờ lúc mở mềm | Vẫn là đơn và tiền thật của khách |
| Pentest trước mở bán mềm | Tốn thời gian và chi phí khi chưa có thanh toán online |

## Consequences

- (+) Bán thử được sớm mà vẫn giữ điều kiện về tiền, tồn và khôi phục dữ liệu.
- (−) Thêm phí MySQL hằng tháng và độ trễ mạng giữa ứng dụng với DB. Bài đo tải phải chạy trên đúng cách nối này.
- Trong thời gian mở mềm phải theo dõi đỉnh đơn/phút. Vượt 15 đơn/phút (50% mức cổng A) thì phải đạt cổng B trước khi mời thêm khách.
- `vani:backup:drill` cần quyền `CREATE`/`DROP` database. Nếu tài khoản managed không có, chạy lệnh từ staging trỏ tới cùng bucket.

## Trade-offs

Chấp nhận chưa chứng minh mức 500 đơn/phút trong giai đoạn mở mềm, đổi lại lượng khách phải được giới hạn.
