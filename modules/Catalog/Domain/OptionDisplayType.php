<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain;

/**
 * Cách storefront hiển thị một loại tuỳ chọn (ADR-045): ô màu, nút, danh sách thả xuống, hoặc ảnh (ảnh đầu tiên của SKU mang
 * giá trị; chưa có ảnh thì hiện tên).
 */
enum OptionDisplayType: string
{
    case Swatch = 'swatch';
    case Button = 'button';
    case Dropdown = 'dropdown';
    case Image = 'image';
}
