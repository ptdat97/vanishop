<?php

// Chuỗi hiển thị từ server (ADR-049): nhãn định nghĩa, thông báo, lỗi — đọc bằng __('<namespace>::texts.<mục>.<khoá>').

return [
    'admin_queries' => [
        'no_customs' => 'Chưa đủ dữ liệu hải quan (chưa bán ra nước ngoài)',
        'no_attributes' => 'Chưa nhập thuộc tính (chất liệu, cách giặt…)',
        'no_origin' => 'Chưa có nước xuất xứ',
        'no_category' => 'Chưa có danh mục',
        'no_description' => 'Chưa có mô tả',
        'no_image' => 'Chưa có ảnh',
        'no_sku' => 'Chưa có SKU',
        'sku_missing_weight' => 'SKU chưa nhập khối lượng (đang dùng mặc định)',
    ],
    'admin_search' => [
        'products' => 'Sản phẩm',
    ],
    'catalog_service_provider' => [
        'default_weight_gram' => 'Khối lượng mặc định mỗi sản phẩm (gram)',
        'default_weight_gram_help' => 'Dùng khi SKU chưa nhập khối lượng: tính phí giao lúc thanh toán và file gửi hãng. Nên nhập khối lượng thật cho từng SKU nếu phí giao tính theo cân.',
        'edit_catalogue_products_brands_categories' => 'Sửa catalog (sản phẩm, thương hiệu, danh mục, thuộc tính, màu, size)',
        'manage_media_library_upload_folders' => 'Quản lý Thư viện ảnh (tải lên, thư mục, đổi tên, xoá ảnh không dùng)',
        'media_library' => 'Thư viện ảnh',
        'placeholder_image' => 'Ảnh thay thế',
        'products' => 'Sản phẩm',
        'shown_products_without_images_product' => 'Hiện thay cho sản phẩm chưa có ảnh (thẻ sản phẩm, Storefront API) và nội dung của plugin khi thiếu ảnh. Để trống: khung trống của theme.',
        'product_code_digits' => 'Số chữ số của mã gợi ý',
        'product_code_digits_help' => 'Độ dài phần số khi dùng tiền tố, vd. 4 → SP0001.',
        'product_code_prefix' => 'Tiền tố mã sản phẩm',
        'product_code_prefix_help' => 'Mã gợi ý khi thêm sản phẩm = tiền tố + số thứ tự, vd. SP → SP0001, SP0002. Để trống: tăng số cuối của mã tạo gần nhất (AO012 → AO013).',
        'view_choose_images_from_media' => 'Xem và chọn ảnh từ Thư viện ảnh',
    ],
    'image_size_controller' => [
        'image_cache_cleared_thumbnails_regenerated' => 'Đã xoá cache ảnh; bản thu nhỏ được tạo lại khi có người xem.',
        'image_sizes_saved_new_images' => 'Đã lưu kích thước ảnh. Ảnh mới được tạo dần khi có người xem.',
    ],
    'image_sizes' => [
        'crop_needs_height' => 'Nhập chiều cao để cắt ảnh theo khung.',
        'custom_code_in_use' => 'Một plugin đã sử dụng mã kích thước này.',
        'keep_original_ratio' => 'Giữ tỉ lệ gốc',
        'product_height_limit' => 'Ở tỉ lệ đã chọn, bề rộng :width px sẽ cho ảnh cao hơn :max px.',
        'product_widthpx' => 'Sản phẩm :widthpx',
        'requires_1' => 'Cần 1–',
        'text_11_square' => '1:1 (vuông)',
        'text_23_portrait_fashion' => '2:3 (dọc, thời trang)',
        'widths' => ' bề rộng.',
    ],
    'product_controller' => [
        'delete' => 'Xoá (chưa có đơn hàng)',
        'export_file' => 'Xuất file',
        'put_sale' => 'Mở bán',
        'stop_selling_hide_from_store' => 'Ngừng bán (ẩn khỏi cửa hàng)',
    ],
    'stale_record' => [
        'data_was_updated_someone_else' => 'Dữ liệu đã được người khác cập nhật. Vui lòng tải lại trang rồi sửa lại.',
    ],
    'tabs' => [
        'media_library' => 'Thư viện ảnh',
        'media_sizes' => 'Kích thước ảnh',
        'catalog_products' => 'Sản phẩm',
        'catalog_categories' => 'Danh mục',
        'catalog_collections' => 'Bộ sưu tập',
        'catalog_brands' => 'Thương hiệu',
        'catalog_option_types' => 'Tuỳ chọn biến thể',
        'catalog_attributes' => 'Thuộc tính',
        'catalog_filters' => 'Bộ lọc',
        'catalog_search' => 'Từ đồng nghĩa',
        'catalog_link_types' => 'Loại liên kết',
    ],
    'operations' => [
        'rebuild_listing' => ['label' => 'Dựng lại danh sách sản phẩm', 'description' => 'Dựng lại dữ liệu trang danh sách, bộ lọc và chỉ mục giá từ dữ liệu gốc. Dùng khi danh sách hiển thị sai.'],
        'refresh_collections' => ['label' => 'Tính lại bộ sưu tập tự động', 'description' => 'Cập nhật sản phẩm thuộc bộ sưu tập tự động có điều kiện theo thời gian. Chạy ngay: tính lại mọi bộ sưu tập.'],
        'search_index' => ['label' => 'Kiểm tra tìm kiếm sản phẩm', 'description' => 'So kết quả tìm kiếm với dữ liệu sản phẩm, sai thì dựng lại chỉ mục. Chạy ngay sau khi khôi phục dữ liệu từ bản sao lưu.'],
        'warm_media' => ['label' => 'Tạo trước ảnh thu nhỏ', 'description' => 'Tạo sẵn mọi kích thước ảnh để khách không phải chờ ở lần xem đầu. Chạy nền, không giới hạn thời gian. Nhiều máy chủ: chạy trên từng máy.'],
    ],
];
