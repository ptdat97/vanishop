<?php

// Chuỗi hiển thị từ server (ADR-049): nhãn định nghĩa, thông báo, lỗi — đọc bằng __('<namespace>::texts.<mục>.<khoá>').

return [
    'block_layout' => [
        'grid' => 'Lưới đều',
        'label' => 'Bố cục',
        'mosaic' => 'Một ô lớn và các ô nhỏ',
        'rail' => 'Dải trượt ngang',
    ],
    'brand_link_type' => [
        'brand' => 'Thương hiệu',
    ],
    'catalog_link_type' => [
        'name_hidden' => ':name (đang ẩn)',
    ],
    'category_link_type' => [
        'category' => 'Danh mục',
    ],
    'checkout_request_form' => [
        'value_must_string_number_boolean' => 'Giá trị phải là chuỗi/số/đúng sai.',
    ],
    'collection_link_type' => [
        'collections' => 'Bộ sưu tập',
    ],
    'menu_repository' => [
        'end_time_must_after_start' => 'Thời điểm kết thúc phải sau thời điểm bắt đầu.',
        'invalid_badge' => 'Huy hiệu không hợp lệ.',
        'invalid_display' => 'Kiểu hiển thị không hợp lệ.',
        'invalid_link_link_type_no' => 'Link không hợp lệ hoặc loại link không còn.',
        'invalid_time' => 'Thời điểm không hợp lệ.',
        'items_per_menu' => ' mục mỗi menu.',
        'items_without_link_need_label' => 'Mục không có link cần nhãn (tiêu đề nhóm).',
        'location_allows_most_max_depth' => 'Vị trí này tối đa :max_depth cấp.',
        'most' => 'Tối đa ',
        'theme_has_no_such_menu' => 'Theme không có vị trí menu này.',
        'too_many_banners' => 'Tối đa :max banner mỗi mega-menu.',
        'version_does_not_exist' => 'Không có phiên bản này.',
    ],
    'page_blocks' => [
        'choose_image' => 'Chọn ảnh có trong Thư viện.',
        'choose_video' => 'Chọn video có trong Thư viện.',
        'block_type_does_not_exist' => 'Loại khối không có hoặc plugin đã tắt.',
        'blocks' => ' khối.',
        'most' => 'Tối đa ',
    ],
    'product_link_type' => [
        'products' => 'Sản phẩm',
    ],
    'return_form_presenter' => [
        'unchanged' => ' (như cũ)',
    ],
    'route_link_type' => [
        'account' => 'Tài khoản',
        'all_products' => 'Tất cả sản phẩm',
        'brand' => 'Thương hiệu',
        'cart' => 'Giỏ hàng',
        'category' => 'Danh mục',
        'collection' => 'Bộ sưu tập',
        'home_page' => 'Trang chủ',
        'my_orders' => 'Đơn hàng của tôi',
        'store_page' => 'Trang của cửa hàng',
        'track_order' => 'Tra cứu đơn hàng',
    ],
    'external_storefront' => [
        'mode' => 'Chế độ storefront',
        'native' => 'Blade (mặc định)',
        'headless' => 'Storefront ngoài (Headless)',
        'mode_help' => 'Chọn Blade để dùng giao diện tích hợp hoặc Headless để dùng storefront ngoài.',
        'url' => 'URL storefront ngoài',
        'url_help' => 'Dùng khi chọn Headless. Nhập giao thức, tên miền và cổng nếu có.',
        'keys' => 'Khóa máy chủ storefront',
        'keys_help' => 'Thêm khóa ngẫu nhiên gồm 64 ký tự hexadecimal. Cấu hình cùng khóa đó dưới dạng bí mật máy chủ ở Next.js.',
    ],
    'storefront_service_provider' => [
        'cart_links' => 'Link giỏ hàng',
        'create_cart_links' => 'Tạo link giỏ hàng gửi khách',
        'content_design' => 'Nội dung & giao diện',
        'design_tokens_json' => 'Token giao diện (JSON)',
        'edit_storefront_design_home_page' => 'Sửa giao diện cửa hàng (trang chủ, menu, đầu & chân trang)',
        'everyone' => 'Mọi người',
        'facebook_zalo_image_shown_when' => 'Ảnh Facebook/Zalo hiện khi chia sẻ link trang không có ảnh riêng (trang chủ, danh mục chưa có ảnh…). Nên ảnh ngang 1200 × 630 px.',
        'featured_search_keywords' => 'Từ khoá tìm kiếm nổi bật',
        'link_sharing_image' => 'Ảnh khi chia sẻ link',
        'maintenance_message' => 'Thông báo bảo trì',
        'maintenance_page_text_leave_empty' => 'Nội dung trang bảo trì. Để trống: dùng câu mặc định của theme.',
        'one_keyword_per_line_most' => 'Mỗi dòng một từ khoá (tối đa 10): gợi ý ở ô tìm kiếm và trang tìm kiếm khi chưa gõ.',
        'override_theme_s_tokens_color' => 'Ghi đè token của theme, vd. {"color-primary": "#0f766e", "radius": "0.75rem"} → CSS variables --vani-*.',
        'products_per_page' => 'Số sản phẩm mỗi trang',
        'products_per_page_help' => 'Nhập từ 12 đến 60. Để trống dùng mặc định 24. Áp dụng cho danh mục, thương hiệu, bộ sưu tập, kết quả tìm kiếm và Storefront API khi không chỉ định per_page.',
        'show_prices' => 'Hiện giá',
        'shown_under_store_name_google' => 'Hiện dưới tên cửa hàng trên Google và khi chia sẻ link trang chủ lên Facebook/Zalo; trang không có mô tả riêng cũng dùng câu này. Nên 1–2 câu, dưới 160 ký tự.',
        'signed_customers_only' => 'Chỉ khách đã đăng nhập',
        'signed_customers_only_guests_see' => '"Chỉ khách đã đăng nhập": khách chưa đăng nhập thấy "Đăng nhập để xem giá", không thêm giỏ/đặt hàng được; Storefront API trả giá null, JSON-LD không có giá. Trang đã cache ở CDN còn bản cũ tới khi hết TTL — xoá cache CDN sau khi đổi.',
        'store_description_google_link_sharing' => 'Mô tả cửa hàng (Google, chia sẻ link)',
        'store_maintenance' => 'Bảo trì cửa hàng',
        'store_s_active_theme_custom' => 'Theme đang hoạt động của cửa hàng (custom/theme/*). Theme con chỉ override vài view, còn lại theo theme cha → vani-base.',
        'storefront_design' => 'Giao diện',
        'storefront_storefront_api_return_503' => 'Bật: storefront và Storefront API trả 503. IPN thanh toán, webhook vận chuyển, Integration API, /health vẫn chạy. Nhân viên xem trước qua Admin → Giao diện → "Xem trang" (cookie 12 giờ). Trang đã cache ở CDN còn hiện tới khi hết TTL — xoá cache CDN sau khi đổi.',
        'storefront_theme' => 'Giao diện (theme)',
    ],
    'url_link_type' => [
        'custom_path' => 'Đường dẫn tuỳ chọn',
    ],
    'mail' => [
        'open_link' => 'Mở liên kết',
    ],
    'tabs' => [
        'storefront_builder' => 'Trang chủ',
        'storefront_menus' => 'Menu',
        'storefront_theme_settings' => 'Đầu & chân trang',
    ],
];
