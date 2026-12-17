# ADR-053 — Redis/Horizon có dự phòng

- Trạng thái: **Superseded by [ADR-056](ADR-056-redis-without-fallback.md)** (2026-12-17). Owner yêu cầu ngày 2026-12-03: "củng cố cache tích hợp sâu với Redis/Horizon, có fallback khi chưa có Redis/Horizon". Đã triển khai ở Core 0.5.138.
- Ngày: 2026-12-03 · Người đề xuất: AI agent · Người quyết định: Owner
- Liên quan:
  - [ADR-052](ADR-052-sme-load-targets.md): một web node; nhiều node thì dùng Redis và Horizon (Decision 6).
  - [ADR-051](ADR-051-tagged-page-cache.md): cache trang.
  - [production §1 Bố trí Redis, §6, §10](../18-operations/production.md).

## Context

- Một web node (ADR-052) chạy queue, cache và phiên trên `database`, không cần Redis. Lên nhiều node thì Redis dùng chung: cache, khoá `onOneServer`, queue chạy bằng Horizon.
- Trước 0.5.138, chỉ cache trang (`PageCacheStore`) tự chịu được lỗi store. Mọi chỗ dùng cache khác đều ném lỗi khi Redis không trả lời:
  - cài đặt (`DatabaseSettings`);
  - giới hạn tần suất;
  - bộ đếm lượt xem;
  - khoá scheduler `withoutOverlapping`/`onOneServer`;
  - phiên (`SESSION_DRIVER=redis`);
  - đẩy job lên `QUEUE_CONNECTION=redis`.
- Hệ quả khi Redis chết:
  - cả trang lỗi 500;
  - scheduler ngừng, kéo theo hết hạn thanh toán, gửi outbox và cảnh báo đều ngừng;
  - đơn đã ghi nhưng job sau đơn (email, vận đơn) không vào được queue.
- Kết nối Redis không đặt timeout: host không trả lời thì request treo tới `default_socket_timeout` (60 giây).
- Horizon không chạy (chưa cài supervisor, chết sau deploy) thì job nằm trên Redis không ai xử lý.
- Lịch `horizon:snapshot` chạy cả khi queue là `database`. Máy không có Redis thì lệnh này lỗi 5 phút một lần.

## Problem

Làm sao để Redis/Horizon tăng hiệu năng khi có, nhưng khi chưa có hoặc đang lỗi thì cửa hàng vẫn bán được, không mất job, và sau đó không phục vụ dữ liệu cũ?

## Decision

1. **Store cache `redis` có dự phòng** (`Modules\Shared\Support\ResilientRedisStore`, thay driver `redis` của Laravel).
   - Cấu hình: `CACHE_REDIS_FALLBACK` (mặc định `database`; để trống thì dùng store Redis gốc) và `CACHE_REDIS_RETRY_AFTER` (mặc định 30 giây).
   - Chỉ lỗi Redis mới chuyển store (RedisException, Predis). Lỗi khác ném tiếp.
   - **Cầu dao theo node** (`RedisCacheBreaker`): file `storage/framework/cache/redis-down-<kết nối>`.
     - Lỗi một lần thì cả node dùng store dự phòng trong `retry_after` giây. Request không phải chờ kết nối lỗi ở mỗi thao tác.
     - Hết thời gian đó, một request `PING` để thử lại.
   - **Khoá** (`ResilientRedisLock`): Redis lỗi giữa lúc lấy khoá thì lấy khoá cùng tên, cùng chủ ở store dự phòng.
   - **Mã gọi thẳng kết nối** (Laravel `RateLimiter` lấy `RedisStore::connection()` để tắt serializer): Redis lỗi thì `connection()` trả kết nối giả, nên RateLimiter đi nhánh thường qua store dự phòng.
   - **Không đọc dữ liệu cũ**:
     - Lúc mở cầu dao, xoá store dự phòng (còn bản của lần lỗi trước).
     - Lúc đóng cầu dao, tiến trình đóng được xoá DB cache trên Redis, vì thay đổi trong lúc lỗi chỉ ghi vào store dự phòng (khoá phiên bản cài đặt, phiên bản tag cache trang).
     - Nếu DB cache trùng DB với kết nối `default` (queue, phiên) thì không xoá được, vì FLUSHDB sẽ xoá cả job. Khi đó chỉ ghi log và chờ hết TTL; `vani:security:check` cảnh báo cấu hình này.
   - **Phiên** (`SESSION_DRIVER=redis`) cũng chuyển sang store dự phòng, và không xoá gì khi Redis hồi phục.
2. **Timeout Redis**: `REDIS_TIMEOUT` mặc định 1 giây (kết nối), `REDIS_READ_TIMEOUT` mặc định 5 giây.
3. **Queue `failover`**: nhiều node đặt `QUEUE_CONNECTION=failover`.
   - Chuỗi `redis → database`: job vào Redis cho Horizon xử lý; Redis lỗi lúc đẩy thì job vào bảng `jobs`.
   - `App\Observability\QueueWait::connection()` trả kết nối chính (redis), để các kiểm tra Horizon áp dụng như với `redis`.
4. **Worker dự phòng** `vani:queue:fallback-work`: scheduler chạy mỗi phút khi queue chính là Redis (`withoutOverlapping`, `onOneServer`, chạy nền). Lệnh xử lý:
   - job đã rơi sang `database`;
   - job trên Redis khi không có master supervisor nào của Horizon (`horizon:pause` vẫn còn master nên không bị xử lý thay).
   Thứ tự queue lấy theo `config/horizon.php`.
5. **Lịch Horizon** (`horizon:snapshot`, worker dự phòng) chỉ đăng ký khi queue chính là Redis.
6. **Quan sát**:
   - `/health` → `cache: degraded` khi cầu dao đang mở.
   - Cảnh báo `redis.fallback` (mức cao) khi cầu dao mở hoặc queue dự phòng có job.
   - `vani:production:check --runtime` vẫn yêu cầu Horizon chạy. Worker dự phòng chỉ là lưới an toàn, không thay Horizon.

## Alternatives

- **Store `failover` của Laravel** (`redis → database`): thử Redis ở mỗi thao tác, nên Redis treo là mỗi thao tác chờ timeout. Khoá lấy từ Redis vẫn lỗi lúc `get()`. Không xoá dữ liệu cũ khi hồi phục. Không chọn.
- **Dự phòng bằng `array`** (mỗi request một cache riêng): không cần dọn dữ liệu cũ, nhưng mất khoá giữa các tiến trình (scheduler chạy chồng, chống dồn tải cache trang) và mất giới hạn tần suất. Không chọn.
- **Cầu dao dùng chung qua DB**: mỗi request phải đọc DB thêm một lần. File theo node đủ dùng, vì mỗi node tự phát hiện lỗi kết nối của chính nó.
- **Bắt buộc Redis**: trái với ADR-052 (một node không cần Redis). Không chọn.

## Consequences

- Redis chết: trang vẫn bán được, chỉ chậm hơn vì cache trên MySQL. Job không mất. Ops nhận cảnh báo `redis.fallback` và thấy `/health` báo degraded.
- Redis hồi phục: tối đa `retry_after` giây sau mới quay lại Redis. Cache Redis bị xoá một lần nên tải tăng ngắn trong lúc dựng lại cache trang. Bộ đếm giới hạn tần suất về 0.
- Khách đăng nhập trong lúc Redis lỗi (`SESSION_DRIVER=redis`) phải đăng nhập lại khi Redis hồi phục.
- Sau khi xoá cache Redis, nhịp tim scheduler cũng mất. `/health` và `vani:production:check --runtime` báo `scheduler` chưa có nhịp cho tới lượt `schedule:run` kế tiếp (≤ 1 phút).
- Trong lúc Redis lỗi:
  - Horizon và `horizon:snapshot` lỗi (ghi log), vì cả hai cần Redis.
  - Pulse ingest qua Redis bị bỏ qua (Pulse tự nuốt lỗi), nên mất số liệu của khoảng thời gian đó.
- Nhiều node mà chỉ một node mất kết nối Redis: node đó dùng store dự phòng; xoá cache do node đó gây ra chỉ đến được node khác khi Redis của node đó hồi phục (cache bị xoá) hoặc hết TTL.

## Trade-offs

- Chọn sẵn sàng thay vì nhất quán tuyệt đối của cache trong lúc lỗi. Dữ liệu tiền/tồn không nằm trong cache, nên không bị ảnh hưởng.
- Worker dự phòng chạy tối đa 50 giây mỗi phút trên node chạy scheduler. Đủ cho lúc sự cố, không đủ thay Horizon lúc cao điểm.

## Bài học thực tế

Diễn tập ngày 2026-12-03 trên staging Docker: profile `redis`, `QUEUE_CONNECTION=failover`, Horizon; k6 đặt 60 đơn/phút, dừng Redis giữa lượt chạy.

- **Kết quả**:
  - 60/61 đơn đặt thành công. Lượt còn lại bị 409 vì hết hàng demo.
  - Trang p95 15 ms, đặt đơn p95 49 ms.
  - Job rơi sang `database` được xử lý hết.
  - Redis bật lại thì sau 30 giây quay về Redis, log ghi cả hai mốc.
  - `vani:inventory:verify` không lệch.
- **Lỗi tìm ra và đã sửa**:
  - `ResilientRedisLock::getCurrentOwner()` trả chuỗi rỗng thay vì `null`. `isLocked()` (mutex `withoutOverlapping` của scheduler) vì thế luôn đúng, và mọi lệnh mỗi phút bị bỏ qua.
  - RateLimiter gọi thẳng kết nối Redis, nên beacon lượt xem trả 500 trong lúc Redis lỗi.
  - `config/horizon.php` chỉ khai báo `production`/`local`: môi trường `staging` có master mà không có supervisor, nên job nằm yên trên Redis. Đã thêm mục `'*'`. Worker dự phòng giờ xét có supervisor chứ không chỉ có master.

