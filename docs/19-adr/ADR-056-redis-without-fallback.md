# ADR-056 — Redis/Horizon không dự phòng

- Trạng thái: **Accepted** (2026-12-17) · Người quyết định: Owner · Thay [ADR-053](ADR-053-redis-with-fallback.md)
- Yêu cầu của Owner: "đơn giản hoá hạ tầng vận hành: Redis fallback, queue fallback và worker phục hồi làm tăng số nhánh cần kiểm thử; chấp nhận gián đoạn, không cần fallback".
- Liên quan: [ADR-052](ADR-052-sme-load-targets.md) (một node chạy `database`, nhiều node dùng Redis + Horizon), [production §1, §6, §10](../18-operations/production.md).

## Context

ADR-053 thêm ba lớp dự phòng để cửa hàng vẫn bán được khi Redis lỗi:

- store cache `ResilientRedisStore`: cầu dao theo node, khoá dự phòng, kết nối giả cho RateLimiter, xoá dữ liệu cũ khi hồi phục;
- queue `failover` (`redis → database`);
- worker phục hồi `vani:queue:fallback-work`, chạy mỗi phút để xử lý job đã rơi sang `database` và job trên Redis khi Horizon không chạy.

Mỗi lớp nhân đôi đường chạy của cache, khoá, phiên và queue: một đường khi Redis sống, một đường khi Redis lỗi, thêm bước chuyển qua lại. Diễn tập ngày 2026-12-03 đã tìm ra ba lỗi chỉ xuất hiện ở đường dự phòng (mutex scheduler luôn bị coi là đang khoá, RateLimiter trả 500, Horizon không có supervisor trên `staging`). Bộ test và cấu hình phải giữ các nhánh này dù chúng hiếm khi chạy thật.

## Decision

1. **Cache `redis` là driver gốc của Laravel.** Gỡ `ResilientRedisStore`, `ResilientRedisLock`, `RedisCacheBreaker`, cấu hình `CACHE_REDIS_FALLBACK`, `CACHE_REDIS_RETRY_AFTER`, store `failover` của cache.
2. **Queue nhiều node là `QUEUE_CONNECTION=redis`** (Horizon). Gỡ kết nối `failover` và lệnh `vani:queue:fallback-work`. Một node vẫn dùng `database` + `queue:work` (ADR-052).
3. **Redis lỗi thì cửa hàng gián đoạn** cho tới khi Redis chạy lại: request cần cache, phiên Redis hoặc đẩy job trả lỗi 500; scheduler bỏ lượt chạy. Không có dữ liệu cũ phải dọn khi hồi phục.
4. **Giữ timeout Redis** (`REDIS_TIMEOUT` 1 giây, `REDIS_READ_TIMEOUT` 5 giây): lỗi trả nhanh, không treo request 60 giây.
5. **Quan sát**: `/health` báo `cache: fail` (HTTP 503) khi không ghi/đọc được cache; gỡ cảnh báo `redis.fallback`. `vani:production:check --runtime` vẫn yêu cầu Horizon chạy khi queue là Redis.
6. Giữ phần không phải dự phòng: kiểm tra `noeviction` cho Redis của queue/phiên, cảnh báo DB cache trùng DB `default` (nút "Xoá cache" ở Admin sẽ FLUSHDB cả job), cache trang tự bỏ qua store lỗi (có từ trước ADR-053).

## Alternatives

- **Giữ ADR-053**: sẵn sàng cao hơn, đổi lại phải giữ và kiểm thử ba lớp dự phòng. Không chọn.
- **Chỉ giữ queue `failover`**: job không mất khi Redis lỗi, nhưng vẫn cần worker phục hồi và nhánh quan sát riêng; cache/phiên vẫn lỗi nên trang vẫn gián đoạn. Không chọn.

## Consequences

- (+) Bớt 3 class, 1 lệnh, 1 cảnh báo, 2 file test và các nhánh `failover` trong `QueueWait`, `OperationTaskOverview`, `composer run dev`.
- (−) Redis chết là trang lỗi và đơn không đặt được cho tới khi Redis hồi phục. Job đẩy lúc Redis lỗi bị mất cùng request (request trả lỗi, giao dịch DB đã rollback nếu đẩy job trong transaction; job đẩy sau commit thì thao tác đã ghi nhưng việc nền không chạy).
- (−) Horizon dừng thì job nằm trên Redis tới khi Horizon chạy lại; không có worker thay.
- Một node (`database`) không đổi gì.

## Trade-offs

Chọn hạ tầng đơn giản, ít nhánh, đổi lấy việc chấp nhận gián đoạn khi Redis hoặc Horizon lỗi. Giám sát (`/health`, `vani:production:check`, cảnh báo queue chờ lâu) phải báo sớm để ops khởi động lại.
