<?php

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Modules\Shared\Application\DatabaseSettings;
use Modules\Shared\Application\MarketDirectory;
use Modules\Shared\Application\PageCache\RequestPageTags;
use Modules\Shared\Support\VersionedCache;

/*
| Cache nhớ dữ liệu dùng chung: bản tính từ dữ liệu cũ không sống sót qua lần đổi; store lỗi thì để lại dấu vết.
*/

it('tính một lần rồi dùng lại, kể cả giá trị null; rotate thì tính lại', function () {
    $runs = 0;
    $read = function () use (&$runs): ?string {
        return VersionedCache::remember(Cache::store(), 'test:versioned', 60, function () use (&$runs): ?string {
            return ++$runs === 1 ? null : "lần {$runs}";
        });
    };

    expect([$read(), $read(), $runs])->toBe([null, null, 1]);
    VersionedCache::rotate(Cache::store(), 'test:versioned');
    expect([$read(), $read(), $runs])->toBe(['lần 2', 'lần 2', 2]);
});

it('dữ liệu đổi trong lúc đang tính: bản cũ được ghi sau nhưng không ai đọc', function () {
    $value = 'cũ';
    $first = VersionedCache::remember(Cache::store(), 'test:versioned', 60, function () use (&$value): string {
        $read = $value;
        $value = 'mới';
        VersionedCache::rotate(Cache::store(), 'test:versioned');

        return $read;
    });

    expect($first)->toBe('cũ')
        ->and(VersionedCache::remember(Cache::store(), 'test:versioned', 60, fn (): string => $value))->toBe('mới');
});

it('store cache lỗi khi làm mới: thao tác không hỏng nhưng ghi log lỗi', function (string $class) {
    Log::spy();
    $class::invalidate(new Repository(new class extends ArrayStore
    {
        public function forever($key, $value): bool
        {
            throw new RuntimeException('Connection refused');
        }
    }));

    Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context): bool => str_contains($message, 'cache:clear') && $context['error'] === 'Connection refused');
})->with(['cài đặt' => DatabaseSettings::class, 'thị trường' => MarketDirectory::class]);

it('bộ tag riêng giữ cả tag trang đã có; lồng nhau và lỗi giữa chừng vẫn trả đủ tag cho trang', function () {
    $tags = new RequestPageTags;
    $tags->add('chung', 'trang');

    [$inner, $outerTags] = $tags->capture(function () use ($tags): array {
        $tags->add('ngoài');

        return $tags->capture(function () use ($tags): string {
            $tags->add('chung', 'trong');

            return 'kết quả';
        });
    });
    expect($inner)->toBe(['kết quả', ['chung', 'trong']])
        ->and($outerTags)->toBe(['chung', 'ngoài', 'trong'])
        ->and($tags->tags())->toBe(['chung', 'ngoài', 'trang', 'trong']);

    expect(fn () => $tags->capture(function () use ($tags): never {
        $tags->add('lỗi');
        throw new RuntimeException('hỏng');
    }))->toThrow(RuntimeException::class)
        ->and($tags->tags())->toBe(['chung', 'lỗi', 'ngoài', 'trang', 'trong']);
});
