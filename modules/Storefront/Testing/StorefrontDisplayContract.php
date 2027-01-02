<?php

declare(strict_types=1);

namespace Modules\Storefront\Testing;

use Closure;
use Modules\Storefront\Contracts\StorefrontDisplay;

/**
 * Contract test cho StorefrontDisplay: tài nguyên hợp lệ; chỉ trả nhãn, thông báo đúng loại cho phần tử được đưa vào; chữ
 * thuần, không rỗng, không phải khoá dịch; xác định. Phần tử mẫu phải làm plugin trả dữ liệu ở mọi tài nguyên đã khai.
 *
 *   StorefrontDisplayContract::define('vani.reviews', fn () => app(ReviewDisplay::class), items: fn () => ['product' => [['id' => 1]]]);
 */
final class StorefrontDisplayContract
{
    /**
     * @param  Closure(): StorefrontDisplay  $display
     * @param  Closure(): array<string, list<array<string, mixed>>>  $items  tài nguyên → phần tử mẫu (có `id`)
     */
    public static function define(string $label, Closure $display, Closure $items): void
    {
        describe("StorefrontDisplay contract: {$label}", function () use ($display, $items): void {
            it('khai tài nguyên hợp lệ, không trùng', function () use ($display): void {
                $resources = $display()->resources();
                expect($resources)->not->toBe([])
                    ->and(array_diff($resources, array_keys(StorefrontDisplay::RESOURCES)))->toBe([])
                    ->and(array_unique($resources))->toBe($resources);
            });

            it('trả nhãn, thông báo đúng loại, chữ thuần, xác định cho phần tử được đưa vào', function () use ($display, $items): void {
                $samples = $items();
                $instance = $display();
                expect(array_diff($instance->resources(), array_keys($samples)))->toBe([], 'Thiếu phần tử mẫu cho tài nguyên đã khai');

                foreach ($instance->resources() as $resource) {
                    $result = $instance->display($resource, $samples[$resource], 'vi');
                    $ids = array_map(fn (array $item): string => (string) $item['id'], $samples[$resource]);
                    expect(array_filter($result))->not->toBe([], "Phần tử mẫu của {$resource} phải làm plugin trả dữ liệu")
                        ->and(array_diff(array_map('strval', array_keys($result)), $ids))->toBe([])
                        ->and($instance->display($resource, $samples[$resource], 'vi'))->toEqual($result)
                        ->and($instance->display($resource, [], 'vi'))->toBe([]);

                    foreach (array_merge(...array_values($result)) as $entry) {
                        expect($entry::class)->toBeIn(StorefrontDisplay::RESOURCES[$resource]);
                        $text = $entry->label ?? $entry->text;
                        expect(trim($text))->not->toBe('')
                            ->and($text)->not->toMatch('/^[a-z0-9-]+::/')
                            ->and(strip_tags($text))->toBe($text);
                    }
                }
            });
        });
    }
}
