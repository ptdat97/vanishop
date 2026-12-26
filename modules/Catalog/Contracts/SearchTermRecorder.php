<?php

declare(strict_types=1);

namespace Modules\Catalog\Contracts;

/**
 * Service contract giữa module: đếm từ khoá khách tìm cho Admin → Sản phẩm → Tìm kiếm.
 */
interface SearchTermRecorder
{
    /**
     * Cùng `$viewer` (định danh phiên ẩn danh, không lưu xuống DB) + cùng từ khoá trong 30 phút chỉ tính một lượt. Bỏ qua
     * từ khoá ngắn hơn 2 ký tự và từ khoá có địa chỉ email hay số điện thoại.
     */
    public function record(string $text, string $viewer): bool;
}
