<?php

declare(strict_types=1);

namespace Modules\Storefront\Application\PageCache;

use Closure;
use InvalidArgumentException;
use Modules\Shared\Application\PageCache\RequestPageTags;
use Modules\Shared\Context\CurrentContext;
use Modules\Storefront\Contracts\PublicPageExpiry;
use Modules\Storefront\Contracts\SharedPageData;

/**
 * `SharedPageData` trên store cache trang, khoá theo thị trường và generation (mỗi lượt xoá cache đổi generation). Ghi nhớ thêm trong
 * request. Đăng ký `scoped`.
 */
final class SharedPageDataCache implements SharedPageData
{
    /** @var array<string, array{value: mixed, tags: list<string>, expires_at: ?int}> */
    private array $memo = [];

    /** @var array<string, mixed> */
    private array $requestMemo = [];

    public function __construct(private readonly PageCacheStore $store, private readonly RequestPageTags $tags, private readonly CurrentContext $context) {}

    public function remember(string $key, Closure $compute): mixed
    {
        if (PageCacheMode::current() === PageCacheMode::OFF) {
            $uncacheable = $this->tags->uncacheableReason();
            if ($uncacheable === null && array_key_exists($key, $this->requestMemo)) {
                return $this->requestMemo[$key];
            }

            $value = $compute();
            if ($uncacheable === null && $this->tags->uncacheableReason() === null) {
                $this->requestMemo[$key] = $value;
            }

            return $value;
        }
        $key = url('/').'|'.$this->context->market()?->code.'|'.$this->context->currencyCode().'|'.$key;
        $now = now()->getTimestamp();

        $entry = $this->memo[$key] ?? $this->store->shared($key);
        if ($entry !== null && ($entry['expires_at'] === null || $entry['expires_at'] > $now)) {
            $this->memo[$key] = $entry;
            $this->tags->add(...$entry['tags']);
            if ($entry['expires_at'] !== null) {
                PublicPageExpiry::limit(request(), now()->setTimestamp($entry['expires_at']));
            }

            return $entry['value'];
        }

        $generation = $this->store->renderGeneration();
        $before = $this->tags->tags();
        $uncacheable = $this->tags->uncacheableReason();
        [$value, $expiresAt] = PublicPageExpiry::capture(request(), $compute);
        self::assertPlain($value, $key);
        if ($uncacheable === null && $this->tags->uncacheableReason() !== null) {
            return $value;
        }

        $entry = ['value' => $value, 'tags' => array_values(array_diff($this->tags->tags(), $before)), 'expires_at' => $expiresAt];
        $this->memo[$key] = $entry;
        $ttl = min((int) config('vanishop.storefront.page_cache.ttl', 3600), ($expiresAt ?? PHP_INT_MAX) - $now);
        if ($ttl > 0) {
            $this->store->putShared($key, $entry, $ttl, $generation);
        }

        return $value;
    }

    /**
     * Store cache production không unserialize object (`cache.serializable_classes = false`): object đọc lại thành
     * `__PHP_Incomplete_Class`. Báo lỗi ngay khi tính (cả trong test, nơi store `array` không serialize).
     */
    private static function assertPlain(mixed $value, string $key): void
    {
        if (is_object($value) || is_resource($value)) {
            throw new InvalidArgumentException("SharedPageData [{$key}]: chỉ lưu mảng và giá trị vô hướng, không lưu object (".get_debug_type($value).').');
        }
        if (is_array($value)) {
            foreach ($value as $item) {
                self::assertPlain($item, $key);
            }
        }
    }
}
