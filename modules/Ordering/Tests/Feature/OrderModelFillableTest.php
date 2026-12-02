<?php

use Illuminate\Support\Facades\Schema;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Ordering\Persistence\Models\OrderLine;
use Modules\Payment\Persistence\Models\Payment;

/*
| Đơn, dòng đơn, thanh toán liệt kê `$fillable` thay vì `$guarded` (§6b L95: `$guarded` đọc danh sách cột từ CSDL ở mỗi
| request đặt hàng). Cột mới phải thêm vào `$fillable`, không thì bị bỏ qua khi tạo bản ghi.
*/

it('fillable của đơn, dòng đơn, thanh toán phủ mọi cột ghi được', function (string $model, array $notFillable) {
    $instance = new $model;
    $columns = Schema::getColumnListing($instance->getTable());

    expect(array_values(array_diff($columns, ['id', 'created_at', 'updated_at', ...$notFillable], $instance->getFillable())))->toBe([])
        ->and(array_values(array_diff($instance->getFillable(), $columns)))->toBe([]);
})->with([
    'đơn' => [Order::class, ['stage']], // cột sinh từ trạng thái
    'dòng đơn' => [OrderLine::class, []],
    'thanh toán' => [Payment::class, []],
]);
