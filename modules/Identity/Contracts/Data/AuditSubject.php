<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts\Data;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Một loại đối tượng của nhật ký thao tác (`audit_logs.subject_type`) có trang xem trong Admin. Module sở hữu bản ghi khai báo
 * để màn nhật ký hiện mã quen thuộc (số đơn, mã sản phẩm…) thay cho id, tìm được theo mã đó và dẫn link tới bản ghi còn tồn tại.
 */
final readonly class AuditSubject
{
    /**
     * @param  string  $type  giá trị `subject_type` khi ghi nhật ký (tên hiển thị ở `<module>::audit.subjects`)
     * @param  string  $route  route có đúng một tham số là bản ghi
     * @param  string  $permission  quyền xem trang đó — thiếu quyền thì chỉ hiện mã
     * @param  Closure(): Builder<covariant Model>  $records  bản ghi của module, khoá chính là `subject_id`
     * @param  string|null  $code  cột mã hiển thị và tìm kiếm; null = hiện `#id`
     * @param  string|null  $routeKey  cột đưa vào route; null = khoá chính
     */
    public function __construct(
        public string $type,
        public string $route,
        public string $permission,
        public Closure $records,
        public ?string $code = null,
        public ?string $routeKey = null,
    ) {}
}
