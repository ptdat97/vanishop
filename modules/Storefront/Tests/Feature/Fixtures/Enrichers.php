<?php

declare(strict_types=1);

namespace Modules\Storefront\Tests\Feature\Fixtures;

use Modules\Storefront\Contracts\Data\Badge;
use Modules\Storefront\Contracts\Data\Notice;
use Modules\Storefront\Contracts\StorefrontDisplay;
use Modules\Storefront\Contracts\StorefrontEnricher;
use RuntimeException;

/** Gắn nhãn cho mọi thẻ sản phẩm; đếm số lần gọi để kiểm tra batch. Thêm cả id lạ (Core phải bỏ). */
final class BadgeEnricher implements StorefrontEnricher
{
    public static int $calls = 0;

    public function resource(): string
    {
        return 'product_card';
    }

    public function enrich(array $items, string $locale): array
    {
        self::$calls++;
        $result = ['khong-co-trong-danh-sach' => ['badge' => 'x']];
        foreach ($items as $item) {
            $result[$item['id']] = ['badge' => 'Mới'];
        }

        return $result;
    }
}

final class BrokenEnricher implements StorefrontEnricher
{
    public function resource(): string
    {
        return 'product_card';
    }

    public function enrich(array $items, string $locale): array
    {
        throw new RuntimeException('plugin hỏng');
    }
}

final class CartNoteEnricher implements StorefrontEnricher
{
    public function resource(): string
    {
        return 'cart';
    }

    public function enrich(array $items, string $locale): array
    {
        return [$items[0]['id'] => ['freeship_remaining' => max(0, 500_000 - $items[0]['subtotal']['amount'])]];
    }
}

/** Thẻ sản phẩm: độ dài tên — implementation mẫu đúng hợp đồng (chạy StorefrontEnricherContract). */
final class NameLengthEnricher implements StorefrontEnricher
{
    public function resource(): string
    {
        return 'product_card';
    }

    public function enrich(array $items, string $locale): array
    {
        $result = [];
        foreach ($items as $item) {
            $result[$item['id']] = ['name_length' => mb_strlen((string) ($item['name'] ?? ''))];
        }

        return $result;
    }
}

/** Nhãn ở thẻ, trang sản phẩm; thông báo theo SKU ở trang sản phẩm; thông báo ở giỏ. */
final class SampleDisplay implements StorefrontDisplay
{
    public function resources(): array
    {
        return ['product_card', 'product', 'cart'];
    }

    public function display(string $resource, array $items, string $locale): array
    {
        $result = [];
        foreach ($items as $item) {
            $result[$item['id']] = match ($resource) {
                'product_card' => [new Badge('new', 'Mới <b>'), new Badge('hot', 'Hot', 'danger', '-20%', '#112233', order: 10)],
                'product' => [new Badge('new', 'Mới'), new Notice('left', 'Còn 2 chiếc', 'accent', [$item['variants'][0]['id']]), new Notice('gift', 'Tặng hộp quà', order: 10)],
                default => [new Notice('gift', 'Tặng hộp quà', 'success')],
            };
        }

        return $result;
    }
}

/** Trả sai loại cho giỏ và id lạ: Core bỏ, không hỏng trang. */
final class MisplacedDisplay implements StorefrontDisplay
{
    public function resources(): array
    {
        return ['cart', 'product_card'];
    }

    public function display(string $resource, array $items, string $locale): array
    {
        return [$items[0]['id'] => $resource === 'cart' ? [new Badge('new', 'Mới')] : throw new RuntimeException('plugin hỏng'), 'khong-co' => []];
    }
}
