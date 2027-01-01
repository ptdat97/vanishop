<?php

declare(strict_types=1);

namespace Modules\Shared\Application\PageCache;

/**
 * Tag của riêng một địa chỉ trang: nhân viên dán địa chỉ để làm mới đúng trang đó, mọi biến thể (phân trang, bộ lọc, thị
 * trường) cùng hết hiệu lực. Băm ngắn vì đường dẫn có thể dài, có dấu phẩy, và tag đi vào header của CDN.
 */
final class PagePathTag
{
    public static function for(string $path): string
    {
        return 'path:'.substr(sha1('/'.trim(rawurldecode($path), '/')), 0, 16);
    }
}
