<?php

declare(strict_types=1);

namespace Modules\Storefront\Contracts;

use Modules\Shared\Contracts\PluginApi;
use Modules\Storefront\Contracts\Data\LinkTarget;

/**
 * Service contract, chỉ đọc: menu đang hiện cho khách có những link nào, để plugin báo nội dung của mình thiếu link.
 */
#[PluginApi]
interface MenuLinks
{
    /**
     * Link của mọi cấp ở một vị trí menu, theo thứ tự hiện; chỉ bản đã xuất bản, bỏ mục đang tắt hoặc ngoài khung giờ hiển thị
     * (kèm nhánh con). Không tra đối tượng của link có còn hiện không. Vị trí chưa có menu, hoặc theme không khai báo → rỗng.
     *
     * @return list<LinkTarget>
     */
    public function shownAt(string $location): array;
}
