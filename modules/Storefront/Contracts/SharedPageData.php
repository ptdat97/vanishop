<?php

declare(strict_types=1);

namespace Modules\Storefront\Contracts;

use Closure;
use Modules\Shared\Contracts\PluginApi;

/**
 * Dữ liệu dựng trang công khai giống nhau ở mọi trang và mọi khách (menu, danh sách mã giảm giá công khai…): tính một lần,
 * các lượt dựng trang sau (cache trang MISS) dùng lại tới khi tag ghi trong lúc tính bị xoá, tới mốc `PublicPageExpiry`
 * đặt trong lúc tính, hoặc hết hạn tối đa của cache trang (§6b L91).
 *
 * Tag (`PageCacheTags::add`) và mốc `PublicPageExpiry` ghi trong lúc tính được lưu kèm và ghi lại cho trang dùng lại.
 * **Nên ghi tag**: không ghi tag nào thì lượt xoá cache trang bất kỳ cũng làm tính lại, kể cả của dữ liệu không liên quan.
 * Điều kiện như với trang đã cache: dữ liệu đổi thì phải xoá cache trang theo tag (`PageCacheInvalidator`). Gọi
 * `PageCacheTags::uncacheable()` trong lúc tính = không nhớ. Cache trang tắt (`off`) hoặc store lỗi: không đọc/ghi
 * cache giữa các request; dữ liệu an toàn vẫn được ghi nhớ trong request hiện tại.
 */
#[PluginApi]
interface SharedPageData
{
    /**
     * @template T
     *
     * @param  string  $key  duy nhất toàn hệ thống, gồm mọi tham số đổi kết quả (vd. ngôn ngữ); plugin thêm tiền tố mã plugin
     * @param  Closure(): T  $compute  chỉ mảng và giá trị vô hướng: store cache production không đọc lại object (có object → InvalidArgumentException)
     * @return T
     */
    public function remember(string $key, Closure $compute): mixed;
}
