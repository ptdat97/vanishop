<?php

/*
| Hook công khai của module Checkout. Danh mục tổng: docs/04-extension/extension-point-catalog.md
*/

return [
    'vani.checkout.before_validate' => [
        'type' => 'validate',
        'visibility' => 'public',
        'since' => '0.1',
        'transaction' => true,
        'args' => ['request' => 'Modules\\Checkout\\Contracts\\Data\\CheckoutRequest'],
        'description' => 'Kiểm tra bổ sung trước validator Core (chống bom hàng, quy tắc riêng của cửa hàng). Trả list<string> lỗi. Chạy trong transaction đặt hàng, không I/O mạng.',
    ],
    'vani.checkout.after_validate' => [
        'type' => 'validate',
        'visibility' => 'public',
        'since' => '0.1',
        'transaction' => true,
        'args' => ['request' => 'Modules\\Checkout\\Contracts\\Data\\CheckoutRequest', 'totals' => 'Modules\\Checkout\\Contracts\\Data\\Totals'],
        'description' => 'Kiểm tra dựa trên tổng đã tính (vd. giá trị đơn tối thiểu cho COD). Trả list<string> lỗi.',
    ],
    'vani.checkout.context' => [
        'type' => 'filter',
        'visibility' => 'public',
        'since' => '0.3.4',
        'transaction' => true,
        'args' => ['attributes' => 'array<string, mixed>', 'request' => 'Modules\\Checkout\\Contracts\\Data\\CheckoutRequest'],
        'description' => 'Bổ sung thuộc tính ngữ cảnh cho khuyến mãi (PromotionContext::$attributes) từ request — mã giới thiệu, nguồn chiến dịch. Khoá nên bắt đầu bằng id plugin. Chạy cả khi quote và trong transaction đặt hàng: không I/O mạng.',
    ],
    'vani.checkout.payment_methods' => [
        'type' => 'filter',
        'visibility' => 'public',
        'since' => '0.1',
        'transaction' => true,
        'args' => ['methods' => 'list<array{code: string, label: string}>', 'totals' => 'Modules\\Checkout\\Contracts\\Data\\Totals'],
        'description' => 'Ẩn/hiện phương thức thanh toán (vd. tắt COD cho đơn lớn).',
    ],
    'vani.checkout.shipping_options' => [
        'type' => 'filter',
        'visibility' => 'public',
        'since' => '0.1',
        'transaction' => true,
        'args' => ['options' => 'list<Modules\\Checkout\\Contracts\\Data\\ShippingOption>', 'context' => 'Modules\\Checkout\\Contracts\\Data\\TotalsContext'],
        'description' => 'Sửa danh sách phương thức giao (lọc, đổi phí). Không gọi mạng.',
    ],
    'vani.service.checkout.totals' => [
        'type' => 'filter',
        'visibility' => 'public',
        'since' => '0.3.47',
        'transaction' => true,
        'args' => ['context' => 'Modules\\Checkout\\Contracts\\Data\\TotalsContext'],
        'description' => 'Kết quả totals pipeline sau giá, khuyến mãi, phí giao và phí dịch vụ; trước chốt chặn guard và thuế (0.5.190). Trả TotalsContext mới qua with*() — thêm giảm giá dòng (withLines), Adjustment, đổi phí giao (withShipping). Guard cắt giảm giá vượt thành tiền dòng hoặc trần giảm của cửa hàng và phí giao âm; giảm giá ở đây không tính lượt/ngân sách khuyến mãi — ưu đãi có điều kiện, lượt, ngân sách nên làm PromotionRule/PromotionAction. Chạy cả khi quote và trong transaction đặt hàng: không I/O mạng. Lỗi listener → đặt hàng thất bại.',
    ],
    'vani.service.checkout.quote' => [
        'type' => 'filter',
        'visibility' => 'public',
        'since' => '0.3.47',
        'on_error' => 'skip',
        'args' => ['quote' => 'Modules\\Checkout\\Contracts\\Data\\CheckoutQuote', 'request' => 'Modules\\Checkout\\Contracts\\Data\\CheckoutRequest'],
        'description' => 'Kết quả xem trước checkout (tổng, phương thức giao/thanh toán) trước khi trả về khách. Chỉ để hiển thị: tiền phải sửa ở vani.service.checkout.totals, nếu không tổng khi đặt hàng sẽ khác (totals_changed).',
    ],
    'vani.order.after_create' => [
        'type' => 'action',
        'visibility' => 'public',
        'since' => '0.1',
        'transaction' => true,
        'args' => ['order' => 'Modules\\Ordering\\Contracts\\Data\\PlacedOrder'],
        'description' => 'Chạy TRONG transaction đặt hàng: plugin chỉ ghi DB của mình (attribution, điểm chờ…), không I/O mạng. Lỗi → đơn rollback.',
    ],
];
