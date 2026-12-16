<?php

declare(strict_types=1);

namespace Modules\Inventory\Contracts;

use Modules\Shared\Contracts\PluginApi;

/**
 * Extension point (tag `vani.inventory.stock_links`, 0.3.88): plugin quản lý danh sách kho (vd. `vani.warehouse`). Chỉ
 * plugin đang bật mới tính. `managesLocations()` = plugin quản lý danh sách kho → Core ẩn form "Kho chính" và trỏ cảnh báo
 * "chưa có kho giao online" tới `url()`. Trang của plugin hiện thành tab dưới menu Kho (`PluginServiceProvider::adminMenuTab()`),
 * không còn là nút trên trang Tồn kho.
 */
#[PluginApi]
interface StockPageLink
{
    public const string TAG = 'vani.inventory.stock_links';

    /**
     * URL; null = ẩn (vd. nhân viên không có quyền).
     */
    public function url(): ?string;

    public function managesLocations(): bool;
}
