<?php

return [
    'delete_otp_body' => 'Mã xác nhận xoá tài khoản của bạn là :code (hiệu lực 5 phút). Nếu bạn không yêu cầu xoá tài khoản, hãy bỏ qua thư này và đổi mật khẩu.',
    'delete_otp_subject' => 'Mã xác nhận xoá tài khoản :store',
    'unauthenticated' => 'Vui lòng đăng nhập.',
    'otp_invalid' => 'Mã xác thực không đúng hoặc đã hết hạn.',
    'otp_rate_limited' => 'Vui lòng đợi :seconds giây rồi yêu cầu mã mới.',
    'otp_unavailable' => 'Hiện chưa gửi được mã xác thực tới số điện thoại này.',
    'otp_subject' => 'Mã xác thực :store',
    'otp_body' => 'Mã xác thực của bạn là :code (hiệu lực 5 phút). Không chia sẻ mã này với bất kỳ ai.',
    'phone_login_disabled' => 'Cửa hàng chưa bật đăng nhập bằng mã gửi tới số điện thoại.',
    'terms_required' => 'Bạn cần đồng ý với điều khoản và chính sách của cửa hàng để mở tài khoản.',
    'terms_required_again' => 'Bạn cần đồng ý với điều khoản và chính sách mới để tiếp tục dùng tài khoản.',
    'terms_outdated' => 'Chính sách vừa có phiên bản mới. Vui lòng đọc lại trước khi đồng ý.',
    'policy_empty' => 'Chưa có tài liệu nào có nội dung để công bố. Hãy thêm trang chính sách vào menu Chính sách.',
    'policy_unchanged' => 'Nội dung không khác phiên bản đang áp dụng.',
    'phone_not_verified' => 'Số điện thoại này thuộc một tài khoản chưa xác minh số. Hãy đăng nhập bằng email và mật khẩu, rồi xác minh số trong Hồ sơ.',
    'phone_already_verified' => 'Số điện thoại đã được xác minh, hoặc tài khoản chưa có số điện thoại.',
    'phone_verified' => 'Đã xác minh số điện thoại.',
    'invalid_credentials' => 'Email hoặc mật khẩu không đúng.',
    'email_taken' => 'Email đã được dùng cho tài khoản khác.',
    'phone_taken' => 'SĐT đã có tài khoản — hãy đăng nhập hoặc dùng SĐT khác.',
    'registration_expired' => 'Phiên đăng ký đã hết hạn — vui lòng đăng ký lại.',
    'phone_invalid' => 'Số điện thoại không hợp lệ.',
    'country_unavailable' => 'Cửa hàng chưa giao tới nước này.',
    'address_invalid' => 'Tỉnh/thành hoặc phường/xã không hợp lệ. Vui lòng chọn lại theo danh mục hành chính hiện hành.',
    'address_limit' => 'Sổ địa chỉ tối đa :max địa chỉ.',
    'not_found' => 'Không tìm thấy khách hàng.',
    'password_mismatch' => 'Mật khẩu hiện tại không đúng.',
    'merged' => 'Đã hợp nhất khách hàng.',
    'anonymized' => 'Đã ẩn danh hoá khách hàng.',
    'social_unknown' => 'Phương thức đăng nhập không có.',
    'social_state' => 'Phiên đăng nhập hết hạn hoặc không hợp lệ. Vui lòng thử lại.',
    'social_redirect' => 'Địa chỉ quay về không được phép.',
    'social_failed' => 'Không đăng nhập được bằng tài khoản này. Vui lòng thử lại hoặc dùng email.',
    'social_email_required' => 'Tài khoản này chưa có email đã xác minh. Vui lòng đăng ký bằng email.',
    'registration_link_invalid' => 'Link xác minh không đúng hoặc đã hết hạn. Vui lòng đăng ký lại.',
    'email_link_invalid' => 'Link xác minh email không đúng hoặc đã hết hạn. Vào Hồ sơ để gửi lại link.',
    'unsubscribe_invalid' => 'Link huỷ nhận tin không đúng. Vào Hồ sơ để tắt nhận ưu đãi qua email.',
    'email_verification_sent' => 'Đã gửi link xác minh tới :email. Vui lòng kiểm tra hộp thư.',
    'email_verified' => 'Đã xác minh email.',
    'email_already_verified' => 'Email đã được xác minh, hoặc tài khoản chưa có email.',
    'password_reset_invalid' => 'Link đặt lại mật khẩu không đúng hoặc đã hết hạn. Vui lòng yêu cầu link mới.',
    'password_required' => 'Tài khoản chưa có mật khẩu. Vui lòng đặt mật khẩu trước.',
    'too_many_attempts' => 'Bạn thử quá nhiều lần. Vui lòng thử lại sau.',
    'verify_email_subject' => 'Xác minh email đăng ký tài khoản',
    'verify_email_body' => 'Chào :name,

Bấm vào link sau để hoàn tất đăng ký tài khoản (hiệu lực :hours giờ):
:url

Nếu bạn không đăng ký, hãy bỏ qua email này.',
    'verify_email_change_subject' => 'Xác minh email tài khoản',
    'verify_email_change_body' => 'Chào :name,

Bấm vào link sau để xác minh email này cho tài khoản của bạn (hiệu lực :hours giờ):
:url

Nếu bạn không đổi email, hãy bỏ qua email này.',
    'reset_password_subject' => 'Đặt lại mật khẩu',
    'reset_password_body' => 'Chào :name,

Bấm vào link sau để đặt mật khẩu mới (hiệu lực :minutes phút):
:url

Nếu bạn không yêu cầu, hãy bỏ qua email này — mật khẩu hiện tại vẫn giữ nguyên.',
    'group_in_use' => 'Nhóm còn khách — chuyển khách sang nhóm khác trước khi xoá.',
    'group_not_found' => 'Nhóm khách không tồn tại.',
    'too_many_tags' => 'Tối đa :max tag cho một khách.',
    'segment_saved' => 'Đã lưu nhóm và tag của khách.',
    'group_saved' => 'Đã lưu nhóm khách.',
    'group_deleted' => 'Đã xoá nhóm khách.',
    'deletion_blocked' => 'Chưa xoá được tài khoản vì còn việc đang xử lý: :items. Vui lòng chờ hoàn tất hoặc liên hệ cửa hàng.',
    'note_added' => 'Đã thêm ghi chú.',
];
