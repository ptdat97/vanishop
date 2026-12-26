<?php

// Chuỗi hiển thị từ server (ADR-049): nhãn định nghĩa, thông báo, lỗi — đọc bằng __('<namespace>::texts.<mục>.<khoá>').

return [
    'account_lifecycle' => [
        'customer_cannot_merged_itself' => 'Không thể hợp nhất khách với chính nó.',
        'only_two_active_customers_merged' => 'Chỉ hợp nhất được hai khách đang hoạt động.',
    ],
    'admin_search' => [
        'customers' => 'Khách hàng',
    ],
    'customer_controller' => [
        'target_customer_not_found' => 'Không tìm thấy khách đích.',
    ],
    'customer_service_provider' => [
        'anonymise_customers_deletion_requests' => 'Ẩn danh hoá khách hàng theo yêu cầu xoá',
        'customers' => 'Khách hàng',
        'export_customer_personal_data' => 'Xuất dữ liệu cá nhân của khách ra file',
        'manage_customer_groups_assign_groups' => 'Quản lý nhóm khách và gán nhóm/tag cho khách',
        'merge_duplicate_customers' => 'Hợp nhất khách hàng trùng',
        'otp_delivery_channel' => 'Kênh gửi OTP',
        'view_customers_owner_level' => 'Xem khách hàng (cấp Owner)',
    ],
    'insights' => [
        'average_order' => 'Giá trị TB mỗi đơn',
        'last_order' => 'Gần nhất: :date',
        'monthly_spend' => 'Chi tiêu theo tháng (:months tháng gần nhất)',
        'orders' => 'Số đơn',
        'since' => 'Từ :date',
        'total_spent' => 'Tổng chi tiêu',
    ],
    'order_customer_notes_panel' => [
        'add_customer_service_note' => 'Thêm ghi chú CSKH',
        'customer_profile' => 'Hồ sơ khách',
        'customer_service_notes' => 'Ghi chú CSKH',
        'no_notes_yet' => 'Chưa có ghi chú',
        'note_customer_pick_up_after' => 'Ghi chú (vd. khách hẹn nhận sau 18h)',
    ],
    'personal_data' => [
        'group' => 'Nhóm',
        'item' => 'Mục',
        'content' => 'Nội dung',
        'profile' => 'Hồ sơ',
        'exported_at' => 'Thời điểm xuất',
        'full_name' => 'Họ tên',
        'phone' => 'Số điện thoại',
        'email' => 'Email',
        'birth_date' => 'Ngày sinh',
        'gender' => 'Giới tính',
        'genders' => ['female' => 'Nữ', 'male' => 'Nam', 'other' => 'Khác'],
        'registered_at' => 'Ngày đăng ký tài khoản',
        'created_at' => 'Ngày tạo hồ sơ',
        'addresses' => 'Sổ địa chỉ',
        'address' => 'Địa chỉ',
        'consents' => 'Đồng ý của khách',
        'consent_terms' => 'Điều khoản và chính sách của cửa hàng',
        'consent_on' => 'Đang đồng ý',
        'consent_off' => 'Không đồng ý',
        'policy_version' => 'phiên bản :number',
        'consent_history' => 'Lịch sử đồng ý',
        'consent_actions' => ['granted' => 'Đồng ý', 'revoked' => 'Rút đồng ý'],
        'linked_accounts' => 'Tài khoản liên kết',
        'orders' => 'Đơn hàng',
        'order_address' => ':number: người nhận',
        'order_note' => ':number: ghi chú',
        'order_line' => ':number: sản phẩm',
    ],
    'phone_login' => [
        'label' => 'Đăng nhập bằng mã gửi tới số điện thoại',
        'help' => 'Khách nhập số điện thoại, nhận mã và đăng nhập không cần mật khẩu; số chưa có tài khoản thì được tạo tài khoản sau khi nhập đúng mã. Cần plugin gửi được mã tới số điện thoại; chưa có thì lựa chọn này không hiện với khách.',
    ],
    'registration_verification' => [
        'label' => 'Xác minh khi khách đăng ký',
        'none' => 'Không — tạo tài khoản ngay khi điền đủ thông tin',
        'email' => 'Email — gửi link xác minh',
        'otp' => 'OTP — gửi mã tới số điện thoại (cần plugin gửi tin tới số điện thoại)',
        'help' => 'Khách điền họ tên, email, SĐT, mật khẩu. Email hoặc SĐT trùng khách đã đặt hàng thì luôn phải xác minh trước khi nhận lịch sử đơn. Chọn OTP mà chưa có plugin gửi mã tới SĐT thì dùng link email.',
    ],
    'operations' => [
        'replay' => ['label' => 'Chuyển nốt dữ liệu hồ sơ đã gộp', 'description' => 'Chuyển điểm, voucher, lượt dùng mã còn kẹt ở hồ sơ khách đã gộp sang hồ sơ được giữ, và huỷ phần của khách đã ẩn danh.'],
    ],
    'tabs' => [
        'customers_customers' => 'Khách hàng',
        'customers_groups' => 'Nhóm khách hàng',
    ],
];
