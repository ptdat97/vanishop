<?php

declare(strict_types=1);

namespace Modules\Catalog\Contracts;

use Modules\Catalog\Events\ProductsSearched;

/**
 * Service contract giữa module: nhận từ khoá khách tìm, lượt được tính thì phát {@see ProductsSearched}.
 */
interface SearchTermRecorder
{
    /**
     * Cùng `$viewer` (định danh phiên ẩn danh, không lưu xuống DB) + cùng từ khoá trong 30 phút chỉ tính một lượt. Bỏ qua
     * từ khoá ngắn hơn 2 ký tự và từ khoá có địa chỉ email hay số điện thoại.
     */
    public function record(string $text, string $viewer): bool;
}
