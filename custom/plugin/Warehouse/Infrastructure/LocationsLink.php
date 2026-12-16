<?php

declare(strict_types=1);

namespace Plugin\Warehouse\Infrastructure;

use Illuminate\Support\Facades\Gate;
use Modules\Inventory\Contracts\StockPageLink;

/**
 * Plugin quản lý danh sách kho: Core ẩn form "Kho chính", cảnh báo trên trang Tồn kho trỏ tới trang "Kho & cửa hàng".
 */
final class LocationsLink implements StockPageLink
{
    public function url(): ?string
    {
        return Gate::allows('warehouse.locations.manage') ? route('admin.plugins.vani-warehouse.locations.index') : null;
    }

    public function managesLocations(): bool
    {
        return true;
    }
}
