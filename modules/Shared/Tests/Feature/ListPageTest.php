<?php

use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Modules\Shared\Http\ListPage;

/*
| Phân trang chung của danh sách Admin: một bộ lựa chọn số dòng, giá trị lạ về mặc định (không lỗi), một kiểu props.
*/

it('số dòng/trang chỉ nhận lựa chọn hợp lệ, còn lại về lựa chọn đầu', function (string $query, int $expected) {
    expect(ListPage::perPage(Request::create("/admin/x?{$query}")))->toBe($expected);
})->with([
    'mặc định' => ['', 30],
    'hợp lệ' => ['per_page=100', 100],
    'ngoài danh sách' => ['per_page=7', 30],
    'quá lớn' => ['per_page=100000', 30],
    'không phải số' => ['per_page=abc', 30],
]);

it('props từ paginator và từ danh sách tự đếm có cùng kiểu', function () {
    $page = new LengthAwarePaginator(array_fill(0, 1, 'x'), 31, 30, 2);

    expect(ListPage::props($page))->toBe(['current' => 2, 'last' => 2, 'from' => 31, 'to' => 31, 'total' => 31, 'per_page' => 30, 'per_page_options' => [30, 50, 100]])
        ->and(ListPage::counted(2, 30, 31))->toBe(ListPage::props($page))
        ->and(ListPage::counted(9, 30, 31)['current'])->toBe(2)
        ->and(ListPage::counted(1, 30, 0))->toMatchArray(['current' => 1, 'last' => 1, 'from' => null, 'to' => null, 'total' => 0]);
});
