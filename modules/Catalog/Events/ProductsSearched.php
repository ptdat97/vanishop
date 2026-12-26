<?php

declare(strict_types=1);

namespace Modules\Catalog\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Modules\Shared\Contracts\PluginApi;

/**
 * Khách vừa mở trang kết quả tìm kiếm (beacon sau khi trang tải, đã lọc trùng cùng người + cùng từ khoá trong 30 phút).
 * `$term` đã viết thường và gộp khoảng trắng, tối đa 80 ký tự, không phải email hay số điện thoại; `$results` là số sản phẩm
 * server tự đếm. Không mang định danh người tìm. Phát ngoài transaction, đồng bộ trong request beacon — listener phải nhẹ.
 */
#[PluginApi]
final readonly class ProductsSearched
{
    use Dispatchable;

    public function __construct(
        public string $term,
        public int $results,
    ) {}
}
