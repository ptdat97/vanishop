<?php

use Plugin\BankTransfer\Domain\Banks;
use Plugin\BankTransfer\Domain\VietQrPayload;

it('khớp từng ký tự với mã VietQR mẫu đã công bố (ACB, 1.000 ₫)', function () {
    expect(VietQrPayload::build('970416', '257678859', 1_000, 'Chuyen tien'))
        ->toBe('00020101021238530010A0000007270123000697041601092576788590208QRIBFTTA5303704540410005802VN62150811Chuyen tien6304BBB8');
});

it('bỏ dấu cách, chấm, gạch trong số tài khoản; mã đơn giữ nguyên dấu gạch', function () {
    expect(VietQrPayload::build('970436', '0123 456.7-89', 330_000, 'VN2612-000053'))
        ->toBe(VietQrPayload::build('970436', '0123456789', 330_000, 'VN2612-000053'))
        ->toContain('01100123456789')->toContain('5406330000')->toContain('0813VN2612-000053');
});

it('dữ liệu không đưa vào mã được nguyên vẹn thì không có mã', function (string $bin, string $account, int $amount, string $content) {
    expect(VietQrPayload::build($bin, $account, $amount, $content))->toBeNull();
})->with([
    'mã ngân hàng sai' => ['9704', '0123456789', 1_000, 'VN-1'],
    'không có số tài khoản' => ['970436', '', 1_000, 'VN-1'],
    'số tài khoản quá dài' => ['970436', str_repeat('1', 20), 1_000, 'VN-1'],
    'số tiền 0' => ['970436', '0123456789', 0, 'VN-1'],
    'nội dung quá 25 ký tự' => ['970436', '0123456789', 1_000, str_repeat('A', 26)],
    'nội dung có dấu' => ['970436', '0123456789', 1_000, 'ĐƠN-1'],
]);

it('mọi ngân hàng trong danh sách có mã BIN 6 số, không trùng nhau', function () {
    $bins = array_map(Banks::bin(...), array_keys(Banks::options()));

    expect($bins)->each->toMatch('/^\d{6}$/')
        ->and(array_unique($bins))->toHaveCount(count($bins))
        ->and(Banks::bin('khong-co'))->toBeNull();
});
