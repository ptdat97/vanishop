<?php

use Modules\Shared\Support\ActorLabel;

it('mã người làm → chữ cho người đọc', function (?string $code, ?string $label) {
    expect(ActorLabel::of($code, [2 => 'Bảo Châu']))->toBe($label);
})->with([
    ['staff#2', 'Bảo Châu'],
    'nhân viên đã xoá' => ['staff#9', 'Nhân viên'],
    ['staff', 'Nhân viên'],
    ['guest', 'Khách'],
    'tự động hoá' => ['system:vani.workflow', 'Hệ thống'],
    'plugin tự đặt tên' => ['Trợ lý kho', 'Trợ lý kho'],
    [null, null],
]);

it('gom id nhân viên để tra tên một lần', function () {
    expect(ActorLabel::staffIds(['staff#2', 'guest', null, 'staff', 'staff#2', 'staff#5']))->toBe([2, 5]);
});
