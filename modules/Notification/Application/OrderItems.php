<?php

declare(strict_types=1);

namespace Modules\Notification\Application;

/**
 * Danh sách món trong tin về đơn: chữ cho biến của mẫu, và ảnh từng món cho kênh hiện được ảnh.
 */
final readonly class OrderItems
{
    /**
     * @param  string  $text  mỗi dòng một món, bắt đầu bằng `- `
     * @param  array<string, string>  $images  dòng của món (không có `- `) => URL ảnh
     */
    private function __construct(public string $text, public array $images) {}

    /**
     * @param  list<array{text: string, image: string|null}>  $items
     */
    public static function of(array $items): self
    {
        $images = [];
        foreach ($items as $item) {
            if (($item['image'] ?? '') !== '') {
                $images[trim($item['text'])] = $item['image'];
            }
        }

        return new self(implode("\n", array_map(fn (array $item): string => "- {$item['text']}", $items)), $images);
    }
}
