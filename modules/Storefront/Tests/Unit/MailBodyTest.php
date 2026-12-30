<?php

use Modules\Storefront\Application\Mail\MailBody;

$hosts = ['shop.test'];

it('dòng "Nhãn (ghi chú): link cửa hàng" thành nút, câu đứng trước giữ là đoạn văn, chỉ nút đầu là nút chính', function () use ($hosts) {
    $blocks = MailBody::blocks("Xem đơn (nhập số điện thoại): https://shop.test/a\nCần trao đổi thì liên hệ nhé. Xem yêu cầu: https://SHOP.test/b", $hosts);

    expect($blocks)->toBe([
        ['type' => 'button', 'label' => 'Xem đơn', 'hint' => 'nhập số điện thoại', 'url' => 'https://shop.test/a', 'primary' => true],
        ['type' => 'text', 'segments' => [['text' => 'Cần trao đổi thì liên hệ nhé.', 'url' => null]]],
        ['type' => 'button', 'label' => 'Xem yêu cầu', 'hint' => null, 'url' => 'https://SHOP.test/b', 'primary' => false],
    ]);
});

it('dòng chỉ có link, hoặc nhãn dài thành câu: nút dùng nhãn chung', function () use ($hosts) {
    $blocks = MailBody::blocks("https://shop.test/a\nGửi xong hàng rồi thì bạn mở đơn để báo mã vận đơn: https://shop.test/b", $hosts);

    expect(array_column($blocks, 'type'))->toBe(['button', 'text', 'button'])
        ->and($blocks[0]['label'])->toBeNull()
        ->and($blocks[1]['segments'][0]['text'])->toBe('Gửi xong hàng rồi thì bạn mở đơn để báo mã vận đơn:')
        ->and($blocks[2]['label'])->toBeNull();
});

it('link ngoài cửa hàng không bao giờ thành nút (chữ khách nhập có thể chứa link)', function (string $url) use ($hosts) {
    $blocks = MailBody::blocks("Lý do: {$url}", $hosts);

    expect(array_column($blocks, 'type'))->toBe(['text']);
})->with(['https://evil.test/x', 'https://shop.test@evil.test/x', 'https://shop.test.evil.test/', 'https://evil.test/?u=https://shop.test/', 'javascript:alert(1)']);

it('dòng "- " liền nhau gộp một danh sách; dòng trống bỏ; dấu câu sau link không thuộc link', function () use ($hosts) {
    expect(MailBody::blocks("Gồm:\n- 1 × Đầm lụa\n\n- 2 × Áo\nTheo dõi ở https://hang.test/VN1.", $hosts))->toBe([
        ['type' => 'text', 'segments' => [['text' => 'Gồm:', 'url' => null]]],
        ['type' => 'list', 'items' => ['1 × Đầm lụa', '2 × Áo']],
        ['type' => 'text', 'segments' => [['text' => 'Theo dõi ở ', 'url' => null], ['text' => 'https://hang.test/VN1', 'url' => 'https://hang.test/VN1'], ['text' => '.', 'url' => null]]],
    ]);
});

it('sau dòng "—" là chữ nhỏ: link huỷ nhận tin không thành nút', function () use ($hosts) {
    expect(array_column(MailBody::blocks("Ưu đãi mới\n\n—\nHuỷ nhận tin tại: https://shop.test/huy", $hosts), 'type'))->toBe(['text', 'small']);
});
