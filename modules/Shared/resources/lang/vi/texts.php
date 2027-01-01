<?php

// Chuỗi hiển thị từ server (ADR-049): nhãn định nghĩa, thông báo, lỗi — đọc bằng __('<namespace>::texts.<mục>.<khoá>').

return [
    // Người/nguồn làm việc trong lịch sử (ActorLabel).
    'actors' => ['staff' => 'Nhân viên', 'customer' => 'Khách', 'guest' => 'Khách', 'system' => 'Hệ thống', 'carrier' => 'Hãng vận chuyển', 'gateway' => 'Cổng thanh toán', 'integration' => 'Hệ thống kết nối'],
    'alert' => [
        'high' => 'CAO',
        'mail_details' => 'Mức độ: :severity · Mã: :key',
        'mail_since' => 'Bắt đầu: :at (:timezone)',
        'mail_website' => 'Website: :url',
        'normal' => 'THƯỜNG',
        'ongoing_level' => '[CÒN] [:level]',
        'resolved_level' => '[ĐÃ ỔN] [:level]',
        'urgent' => 'KHẨN',
    ],
    'app_service_provider' => [
        'phone_number_format' => 'Định dạng số điện thoại',
        'phone_policy_inactive' => 'Luật số điện thoại đã chọn (:code) không có hiệu lực vì plugin cung cấp chưa bật: vẫn nhận số trong nước nhưng không kiểm đầu số. Bật plugin, hoặc đặt VANI_PHONE_POLICY=international.',
        'view_operations_dashboard_queues_performance' => 'Xem dashboard vận hành (queue, hiệu năng)',
    ],
    'external_calls' => [
        'external_service_call_call_inside' => 'Gọi dịch vụ ngoài [:call] trong transaction DB chưa commit — chuyển lời gọi ra ngoài transaction hoặc dùng DB::afterCommit().',
    ],
    'idempotency_conflict' => [
        'idempotency_key_was_already_used' => 'Idempotency-Key đã được dùng cho một yêu cầu khác.',
        'request_idempotency_key_being_processed' => 'Yêu cầu với Idempotency-Key này đang được xử lý. Vui lòng thử lại sau.',
    ],
    'weekly_schedule_invalid' => 'Lịch lặp theo tuần không hợp lệ: chọn ít nhất một ngày, giờ dạng HH:MM, tối đa 3 khung.',
    'timezone' => [
        'label' => 'Múi giờ cửa hàng',
        'help' => 'Giờ hiển thị và nhập trong Admin, email, số đơn theo tháng, kỳ báo cáo và giờ chạy tác vụ hằng đêm. Dữ liệu đã lưu không đổi (lưu theo UTC). Để trống: dùng múi giờ mặc định.',
    ],
    'languages' => [
        'label' => 'Bật ngôn ngữ :language',
        'help' => 'Thêm trang :language cho khách và ô nhập bản dịch trong Admin. Tắt thì các trang đó không mở được; bản dịch đã nhập vẫn giữ.',
    ],
    'markets' => [
        'unknown_country' => 'Mã nước không hợp lệ: :countries.',
        'not_editable' => 'Không sửa được thị trường này.',
        'country_taken' => 'Đã thuộc thị trường khác: :countries.',
        'country_required' => 'Chọn ít nhất một nước trước khi bật.',
        'locale_unsupported' => 'Cửa hàng chưa bật ngôn ngữ mặc định của thị trường này (:locale).',
        'rate_required' => 'Nhập tỷ giá :currency trước khi bật.',
        'currency_invalid' => 'Chọn tiền tệ khác :currency (tiền tệ của cửa hàng).',
        'currency_locked' => 'Tắt thị trường trước khi đổi tiền tệ.',
        'delete_active' => 'Tắt thị trường trước khi xoá.',
        'rate_currency' => 'Tỷ giá phải quy về :currency.',
    ],
    'operations' => [
        'page_cache' => ['label' => 'Làm mới cache trang', 'description' => 'Áp dụng các thay đổi dữ liệu đang chờ lên cache trang công khai. Chạy ngay: xoá toàn bộ cache trang.'],
        'prune_models' => ['label' => 'Dọn dữ liệu cũ', 'description' => 'Xoá dữ liệu quá hạn giữ của mọi module và plugin đang bật (model:prune): giỏ hàng bỏ quên, nhật ký gửi tin, lịch sử tác vụ vận hành, Idempotency-Key hết hạn, mã OTP hết hạn, lịch sử tự động hoá…'],
        'alerts' => ['label' => 'Kiểm tra cảnh báo', 'description' => 'Đánh giá điều kiện cảnh báo vận hành và báo cho người trực qua email hoặc kênh cảnh báo.'],
        'metrics' => ['label' => 'Chụp số liệu vận hành', 'description' => 'Ghi số thanh toán chờ, outbox tồn đọng… vào Pulse và nhịp tim scheduler cho /health.'],
        'durable_cache' => ['label' => 'Dọn cache hết hạn', 'description' => 'Xoá dòng hết hạn của bảng cache và cache_durable (token, bản xem trước nhập file).'],
        'backup' => ['label' => 'Sao lưu', 'description' => 'Sao lưu cơ sở dữ liệu và file dữ liệu lên kho sao lưu. Chạy ngay tạo một bản sao lưu đầy đủ.'],
        'backup_monitor' => ['label' => 'Kiểm tra bản sao lưu', 'description' => 'Kiểm tra kho sao lưu có bản mới và chưa vượt dung lượng. Báo lỗi khi bản mới nhất quá cũ: chạy tác vụ Sao lưu rồi kiểm tra lại.'],
        'backup_clean' => ['label' => 'Dọn bản sao lưu cũ', 'description' => 'Xoá bản sao lưu quá thời hạn giữ. Bản mới nhất luôn được giữ lại.'],
        'backup_drill' => ['label' => 'Diễn tập khôi phục', 'description' => 'Tạo một bản sao lưu đầy đủ, nạp vào cơ sở dữ liệu tạm rồi so với dữ liệu thật; không đụng dữ liệu đang chạy. Nên chạy mỗi quý, ngoài giờ cao điểm. Chạy nền, không giới hạn thời gian.'],
    ],
    'cache_groups' => [
        'pages_all' => ['label' => 'Mọi trang cửa hàng', 'description' => 'Dựng lại mọi trang khách xem, menu và sitemap. Dùng khi nhiều trang cùng hiện nội dung cũ.'],
        'settings' => ['label' => 'Cài đặt và thị trường', 'description' => 'Đọc lại cài đặt, tiền tệ, thị trường từ cơ sở dữ liệu, rồi dựng lại mọi trang. Dùng khi đã lưu cài đặt mà cửa hàng chưa đổi.'],
    ],
];
