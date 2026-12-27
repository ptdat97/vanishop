<?php

// Chuỗi hiển thị từ server (ADR-049): nhãn định nghĩa, thông báo, lỗi — đọc bằng __('<namespace>::texts.<mục>.<khoá>').

return [
    'inventory_service_provider' => [
        'adjust_count_inventory' => 'Điều chỉnh/kiểm kê tồn kho',
        'below_sellable_quantity_admin_highlights' => 'Số bán được từ mức này trở xuống: Admin tô cảnh báo, Tổng quan đếm vào "Sắp hết hàng", storefront báo "sắp hết hàng". 0 = chỉ báo khi hết.',
        'edit_main_warehouse_details_create' => 'Sửa thông tin Kho chính, tạo Kho chính (cấp Owner)',
        'inventory' => 'Tồn kho',
        'low_stock_threshold' => 'Ngưỡng "sắp hết hàng"',
        'default_safety_stock' => 'Tồn an toàn mặc định',
        'default_safety_stock_help' => 'Áp dụng khi khởi tạo tồn cho một SKU tại một kho. Mức đã đặt riêng cho từng ô kho được giữ lại.',
        'sellable_quantity_calculation_ats' => 'Cách tính số bán được (ATS)',
        'sellable_stock_strategy' => 'Chiến lược tồn bán được',
        'strategy_only_reduce_ats_compared' => 'Strategy chỉ giảm được ATS so với công thức chuẩn.',
        'view_inventory' => 'Xem tồn kho',
    ],
    'not_stock_authority' => [
        'not_stock_authority_location_location' => 'Không phải authority tồn kho của location :location_code.',
    ],
    'product_list_stock' => [
        'out_stock' => 'Hết hàng',
        'sellable_low_stock' => ':sellable · sắp hết',
        'sellable_stock' => 'Tồn bán được',
        'stock_not_tracked' => 'Không theo dõi tồn',
    ],
    'reconciliation_queries' => [
        'external_source_source' => 'Nguồn ngoài: :source',
        'internal_reconciliation_vaniinventoryverify' => 'Đối soát nội bộ (vani:inventory:verify)',
        'orphan_holds' => 'Hàng giữ cho đơn đã đóng (vani:orders:verify-holds)',
    ],
    'stock_dashboard_tasks' => [
        'mismatch' => 'Lệch tồn kho',
        'mismatch_holds' => 'Hàng còn giữ cho đơn đã đóng',
        'mismatch_ledger' => 'Số tồn không khớp sổ kho',
        'low_stock' => 'Sắp hết hàng',
        'most' => 'Còn ≤ ',
        'out_stock' => 'Hết hàng',
        'sellable_products' => ' sản phẩm bán được',
        'variants_sale_updated_every_5' => 'Biến thể đang bán · cập nhật 5 phút/lần',
    ],
    'stock_unavailable' => [
        'not_enough_stock_variant_variant' => 'Không đủ hàng cho variant #:variant_id: cần :requested, còn :available.',
    ],
    'tabs' => [
        'inventory_stock' => 'Tồn kho',
        'inventory_receipts' => 'Phiếu nhập',
        'inventory_counts' => 'Kiểm kê',
        'inventory_reconciliations' => 'Đối soát tồn',
    ],
    'operations' => [
        'release_expired' => ['label' => 'Trả hàng giữ hết hạn', 'description' => 'Giải phóng số lượng đang giữ cho giỏ hàng, đơn hàng đã hết hạn giữ.'],
        'verify' => ['label' => 'Đối soát tồn kho', 'description' => 'Kiểm tra tồn khớp sổ biến động, số đang giữ khớp hàng giữ và không có tồn âm. Chỉ ghi kết quả, không tự sửa.'],
        'notice_low_stock' => ['label' => 'Báo hàng sắp hết', 'description' => 'Tìm SKU đang bán vừa sắp hết hoặc hết hàng rồi gửi email cho nhân viên. Mỗi SKU chỉ báo một lần cho tới khi có hàng lại.'],
        'sync_grid' => ['label' => 'Tính lại lưới tồn', 'description' => 'Tính lại số bán được trên lưới tồn kho trong Admin cho mọi SKU.'],
        'repair_reserved' => ['label' => 'Sửa số đang giữ', 'description' => 'Tính lại số đang giữ theo các lượt giữ hàng còn hiệu lực và ghi vào sổ biến động. Dùng khi Đối soát tồn kho báo lệch số đang giữ. Tồn thực tế không đổi; lệch tồn thực tế thì phải kiểm kê.'],
    ],
];
