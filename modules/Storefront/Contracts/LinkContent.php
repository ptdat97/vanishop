<?php

declare(strict_types=1);

namespace Modules\Storefront\Contracts;

use Modules\Shared\Contracts\PluginApi;

/**
 * Interface tuỳ chọn cho `LinkType` có nội dung chữ (vd. trang nội dung). Core dùng để chụp lại các trang chính sách khi cửa hàng
 * công bố phiên bản mới; loại link không có interface này thì phiên bản chỉ lưu được tên và đường dẫn.
 */
#[PluginApi]
interface LinkContent
{
    /**
     * HTML nội dung theo lô, đúng ngôn ngữ và đúng bản đang hiển thị cho khách; giá trị không có trong kết quả = đối tượng không
     * tồn tại, không hiển thị hoặc trống.
     *
     * @param  list<string>  $values
     * @return array<array-key, string> khoá = giá trị đã chọn
     */
    public function contents(array $values, string $locale): array;
}
