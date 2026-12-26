<?php

return [
    'action_done' => 'Đã thực hiện ":action".',
    'action_failed' => 'Không thực hiện được ":action". Vui lòng thử lại hoặc liên hệ quản trị.',
    'bulk_done' => '":action": :done thành công, :failed lỗi.',
    'cache_cleared' => 'Đã xoá cache. Trang và dữ liệu được dựng lại ở lượt xem kế tiếp.',
    'cache_shares_redis_database' => 'Không xoá được: store cache dùng chung database Redis với phiên đăng nhập/queue. Đặt REDIS_CACHE_DB riêng (docs/18-operations/production.md).',
    'cache_shares_durable_store' => 'Không xoá được: store cache mặc định trùng store durable (CACHE_DURABLE_STORE) — xoá sẽ mất token và bản xem trước nhập file.',
    'operations_done' => 'Đã chạy xong: :tasks.',
    'operations_failed' => 'Chạy lỗi: :tasks — xem lịch sử của tác vụ.',
    'operations_queued' => 'Đang chạy ngầm :count tác vụ, kết quả hiện trên trang khi chạy xong.',
    'operations_skipped' => 'Bỏ qua (đang chờ, đang chạy hoặc không chạy tay được): :tasks.',
    'operations_nothing_run' => 'Không có tác vụ nào được chạy: :tasks đang chờ, đang chạy hoặc không chạy tay được.',
    'failed_jobs_retried' => 'Đã xếp hàng chạy lại :count việc. Việc vẫn lỗi sẽ hiện lại ở đây.',
    'failed_jobs_none_retried' => 'Không có việc nào được chạy lại: đã được người khác xử lý, hoặc là việc không chạy lại được.',
    'failed_jobs_dismissed' => 'Đã bỏ :count việc khỏi danh sách.',
];
