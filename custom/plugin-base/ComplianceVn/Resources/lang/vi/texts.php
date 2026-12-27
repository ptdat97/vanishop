<?php

return [
    'settings' => [
        'company_name' => 'Tên chủ quản website (:language)',
        'company_name_help' => 'Tên doanh nghiệp, hộ kinh doanh hoặc cá nhân như trên giấy đăng ký. Bắt buộc công khai (Điều 4 Nghị định 248/2026/NĐ-CP).',
        'company_address' => 'Địa chỉ trụ sở chính (:language)',
        'company_address_help' => 'Cá nhân kinh doanh: nhập địa chỉ cư trú.',
        'legal_representative' => 'Người đại diện theo pháp luật',
        'legal_representative_help' => 'Chỉ cần với doanh nghiệp, tổ chức.',
        'registration_number' => 'Số đăng ký doanh nghiệp hoặc mã số thuế',
        'registration_number_help' => 'Doanh nghiệp: số giấy chứng nhận, kèm ngày cấp và nơi cấp. Hộ kinh doanh, cá nhân: chỉ nhập mã số thuế.',
        'registration_date' => 'Ngày cấp',
        'registration_date_help' => 'Dạng ngày/tháng/năm, ví dụ 09/03/2025.',
        'registration_place' => 'Nơi cấp (:language)',
        'registration_place_help' => 'Cơ quan cấp giấy chứng nhận đăng ký doanh nghiệp.',
        'moit_url' => 'Link xác nhận của Bộ Công Thương',
        'moit_url_help' => 'Link tới thông tin website trên online.gov.vn, nhận được sau khi hồ sơ thông báo được xác nhận. Chưa có thì để trống.',
        'moit_badge' => 'Biểu tượng xác nhận của Bộ Công Thương',
        'moit_badge_help' => 'Ảnh biểu tượng lấy từ tài khoản của cửa hàng trên online.gov.vn. Chỉ hiện khi đã nhập link xác nhận; để trống thì hiện nhãn chữ.',
    ],
    'checks' => [
        'owner' => 'Chân trang còn thiếu thông tin chủ quản website: :fields. Nhập ở cài đặt của plugin này.',
        'company_name' => 'tên',
        'company_address' => 'địa chỉ trụ sở',
        'registration_number' => 'số đăng ký hoặc mã số thuế',
        'terms' => 'Khách mở tài khoản chưa được hỏi đồng ý điều khoản. Vào Nội dung → Trang, đánh dấu các trang khách phải đồng ý, rồi công bố ở tab Chính sách.',
    ],
];
