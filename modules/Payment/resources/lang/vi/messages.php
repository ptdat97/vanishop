<?php

return [
    'reconciliations_resolved' => 'Đã xử lý :count dòng đối soát, bỏ qua :skipped dòng không còn mở.',
    'reconciliation_skip_matched' => 'Dòng đã khớp với đơn hàng, không cần xử lý.',
    'reconciliation_skip_resolved' => 'Dòng đã được đánh dấu xử lý từ trước.',
    'reconciliation_skip_missing' => 'Dòng đối soát không còn tồn tại.',
    'gateway_unavailable' => 'Phương thức thanh toán không khả dụng.',
    'not_found' => 'Không tìm thấy thanh toán.',
    'invalid_state' => 'Thanh toán đang ở trạng thái :status, không thực hiện được thao tác này.',
    'refund_exceeds' => 'Số tiền hoàn vượt số còn có thể hoàn (:amount).',
    'initiate_failed' => 'Không kết nối được cổng thanh toán. Vui lòng thử lại hoặc chọn phương thức khác.',
    'confirmed' => 'Đã xác nhận nhận tiền.',
    'refund_created' => 'Đã tạo yêu cầu hoàn tiền.',
    'refund_completed' => 'Đã ghi nhận hoàn tiền.',
    'capture_failed' => 'Cổng thanh toán từ chối thu khoản đã giữ. Kiểm tra lại với cổng hoặc liên hệ khách.',
    'captured' => 'Đã thu tiền.',
    'expired' => 'Đơn đã hết hạn thanh toán.',
    'cod_collected' => 'Đã ghi nhận thu tiền khi giao.',
    'refund_blocked' => 'Chưa hoàn tiền được: :reasons',
    'payout_failed' => 'Chuyển trả qua :channel không thành công: :message',
    'payout_done' => 'Đã chuyển trả qua :channel (mã :reference).',
    'reconciliation_resolved' => 'Đã đánh dấu xử lý dòng đối soát.',
];
