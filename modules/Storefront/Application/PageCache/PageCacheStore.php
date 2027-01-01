<?php

declare(strict_types=1);

namespace Modules\Storefront\Application\PageCache;

use Closure;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\Log;
use Modules\Shared\Application\PageCache\BatchedPageCacheInvalidator;
use Modules\Shared\Application\PageCache\PageCacheTagVersions;
use Modules\Shared\Contracts\PageCacheTags;
use Modules\Shared\Support\CacheLocks;
use Throwable;

/**
 * Bản HTML đã cache ở store mặc định (mất thì chỉ render lại, ADR-051 §1). Mỗi bản lưu kèm phiên bản của mọi tag lúc
 * render; đọc thấy lệch một tag là coi như không có (§3).
 *
 * **Lỗi store không làm hỏng trang** (Redis mất kết nối, bảng `cache` lỗi): đọc lỗi = không có bản cache, ghi lỗi = không
 * lưu, khoá lỗi = render luôn; `failed()` cho biết để trả `X-Vani-Cache-Reason: cache_error`. Mỗi request log một lần.
 *
 * **Nội dung nén** (deflate + base64): HTML/JSON nén ~7 lần (trang chủ demo 165 KB → 23 KB) — store cache của SME (Redis nhỏ
 * hoặc bảng `cache`) chứa được nhiều trang hơn, đọc từ store ít byte hơn; giải nén ~0,1 ms. base64 vì store `database` trên
 * MySQL lưu vào cột văn bản (byte nhị phân không hợp lệ utf8mb4). Bản lưu không đúng định dạng = không có cache.
 *
 * @phpstan-type Entry array{content: string, status: int, headers: array<string, string>, tags: list<string>, versions: array<string, string>, stored_at: int, expires_at: int}
 */
final class PageCacheStore
{
    /** Mốc đổi nội dung theo lịch, nhớ theo generation (`nextScheduledChange`). */
    private const string SCHEDULE_KEY = 'vani:page-cache:schedule:';

    /** Dữ liệu dựng trang dùng chung (`SharedPageData`), theo generation. */
    private const string SHARED_KEY = 'vani:page-cache:shared:';

    private const string ENCODING = 'deflate-base64';

    private const int COMPRESSION_LEVEL = 6;

    private bool $failed = false;

    /** Thế hệ đọc lúc bắt đầu render (`generation()`), dùng lại cho mọi dữ liệu dùng chung của lượt đó. */
    private mixed $generation = null;

    private bool $generationRead = false;

    public function __construct(private readonly Cache $cache, private readonly PageCacheTagVersions $versions) {}

    public function failed(): bool
    {
        return $this->failed;
    }

    /**
     * Bản còn hiệu lực, hoặc null. `$schedulerStale` = lô xoá đã lâu không chạy (không có cron).
     *
     * @return Entry|null
     */
    public function get(string $key, ?bool &$schedulerStale = null): ?array
    {
        $schedulerStale = false;

        return $this->guard(function () use ($key, &$schedulerStale): ?array {
            return $this->read($key, $schedulerStale);
        }, null);
    }

    /**
     * @return Entry|null
     */
    private function read(string $key, ?bool &$schedulerStale): ?array
    {
        $entry = $this->cache->get($key);
        if (! is_array($entry) || ! isset($entry['content'], $entry['tags'], $entry['versions'], $entry['expires_at']) || ($entry['encoding'] ?? null) !== self::ENCODING) {
            return null;
        }
        // Hết hạn theo mốc đã tính lúc lưu (lịch bảng giá, khung giờ sản phẩm), không chỉ dựa vào TTL của store.
        if ((int) $entry['expires_at'] <= now()->getTimestamp()) {
            return null;
        }
        [$current, $extra] = $this->versions->current($entry['tags'], [BatchedPageCacheInvalidator::PROCESSED_AT_KEY]);
        $processedAt = $extra[BatchedPageCacheInvalidator::PROCESSED_AT_KEY] ?? null;
        $schedulerStale = ! is_numeric($processedAt) || now()->getTimestamp() - (int) $processedAt > BatchedPageCacheInvalidator::STALE_AFTER_SECONDS;

        if ($current !== $entry['versions']) {
            return null;
        }
        $content = self::decode((string) $entry['content']);
        unset($entry['encoding']);

        return $content === null ? null : ['content' => $content] + $entry;
    }

    /**
     * Thế hệ hiện tại ở store (đọc mới) — gọi ngay trước khi render.
     */
    public function generation(): mixed
    {
        $this->generationRead = true;

        return $this->generation = $this->guard(fn (): mixed => $this->cache->get(PageCacheTagVersions::GENERATION_KEY), null);
    }

    /**
     * Thế hệ của lượt render đang chạy: đọc store một lần. Có lượt xoá giữa chừng thì thế hệ này cũ đi — dữ liệu lưu theo nó
     * không còn ai đọc, và `put()` (luôn đọc mới) từ chối lưu trang.
     */
    public function renderGeneration(): mixed
    {
        return $this->generationRead ? $this->generation : $this->generation();
    }

    /**
     * Chính tiến trình này vừa xoá cache (event PageCacheTagsInvalidated): lần dùng sau đọc lại thế hệ.
     */
    public function forgetGeneration(): void
    {
        [$this->generation, $this->generationRead] = [null, false];
    }

    /**
     * @param  list<string>  $tags
     * @param  array<string, string>  $headers
     */
    public function put(string $key, string $content, int $status, array $headers, array $tags, int $expiresAt, mixed $generation): bool
    {
        $tags = array_values(array_unique([PageCacheTags::EVERYTHING, ...$tags]));

        return $this->guard(function () use ($key, $content, $status, $headers, $tags, $expiresAt, $generation): bool {
            if ($expiresAt <= now()->getTimestamp()) {
                return false;
            }

            [$versions] = $this->versions->current($tags);
            if ($this->cache->get(PageCacheTagVersions::GENERATION_KEY) !== $generation) {
                return false;
            }

            $encoded = self::encode($content);
            $storedAt = now()->getTimestamp();
            if ($encoded === null || $expiresAt <= $storedAt) {
                return false;
            }

            return $this->cache->put($key, [
                'content' => $encoded, 'encoding' => self::ENCODING, 'status' => $status, 'headers' => $headers, 'tags' => $tags, 'versions' => $versions, 'stored_at' => $storedAt,
                'expires_at' => $expiresAt,
            ], $expiresAt - $storedAt);
        }, false);
    }

    /**
     * Mốc đổi nội dung theo lịch chung mọi trang (bảng giá bắt đầu/kết thúc, khung giờ bán sản phẩm): tính một lần rồi dùng
     * lại cho các lượt render sau tới khi mốc qua hoặc có lượt xoá cache. Đổi lịch luôn kéo theo xoá cache (`PriceChanged`,
     * `ProductListingProjected`) → generation đổi → tính lại. Store lỗi = tính mỗi lần.
     *
     * @param  Closure(): ?int  $compute  Unix timestamp, null = không có mốc
     */
    public function nextScheduledChange(int $now, int $maxTtl, Closure $compute): ?int
    {
        $key = self::SCHEDULE_KEY.md5(serialize($this->renderGeneration()));
        $cached = $this->guard(fn (): mixed => $this->cache->get($key), null);
        if (is_array($cached) && array_key_exists('at', $cached) && ($cached['from'] ?? PHP_INT_MAX) <= $now && ($cached['until'] ?? 0) > $now) {
            return $cached['at'] === null ? null : (int) $cached['at'];
        }

        $at = $compute();
        $until = min($at ?? PHP_INT_MAX, $now + max(1, $maxTtl));
        $ttl = $until - now()->getTimestamp();
        if ($ttl > 0) {
            $this->guard(fn (): bool => $this->cache->put($key, ['at' => $at, 'from' => $now, 'until' => $until], $ttl), false);
        }

        return $at;
    }

    /**
     * @return array{value: mixed, tags: list<string>, expires_at: ?int}|null
     */
    public function shared(string $key): ?array
    {
        $entry = $this->guard(fn (): mixed => $this->cache->get(self::sharedKey($key, $this->renderGeneration())), null);

        return is_array($entry) && array_key_exists('value', $entry) && is_array($entry['tags'] ?? null) && array_key_exists('expires_at', $entry) ? $entry : null;
    }

    /**
     * Lưu theo generation đọc **trước** khi tính: có lượt xoá trong lúc tính thì bản này không còn ai đọc.
     *
     * @param  array{value: mixed, tags: list<string>, expires_at: ?int}  $entry
     */
    public function putShared(string $key, array $entry, int $ttl, mixed $generation): void
    {
        $this->guard(fn (): bool => $this->cache->put(self::sharedKey($key, $generation), $entry, $ttl), false);
    }

    /** Mã bản build trong khoá: lúc deploy, bản cũ và bản mới cùng chạy không đọc dữ liệu dựng bằng code của nhau. */
    private static function sharedKey(string $key, mixed $generation): string
    {
        return self::SHARED_KEY.md5($key.'|'.PageCacheKey::build().'|'.serialize($generation));
    }

    /**
     * Chống dồn tải (§6): một request render, request khác cùng trang chờ ngắn rồi đọc lại; chờ quá hạn thì tự render.
     *
     * @param  Closure(bool $owner): mixed  $render  `$owner` = request này giữ khoá (được lưu bản cache)
     * @param  Closure(): (array<string, mixed>|null)  $reread
     */
    public function rendering(string $key, Closure $render, Closure $reread): mixed
    {
        $lock = $this->guard(function () use ($key) {
            $lock = CacheLocks::lock($this->cache, $key.':lock', (int) config('vanishop.storefront.page_cache.lock_seconds', 10));

            return $lock->get() ? $lock : false;
        }, null);
        if ($lock === null) {
            return $render(true); // store lỗi: render luôn (lưu cũng sẽ lỗi, không sao)
        }
        if ($lock !== false) {
            try {
                return $render(true);
            } finally {
                $this->guard(fn () => $lock->release(), null);
            }
        }

        $deadline = microtime(true) + ((int) config('vanishop.storefront.page_cache.lock_wait_ms', 3000)) / 1000;
        while (microtime(true) < $deadline) {
            usleep(100_000);
            $entry = $reread();
            if ($entry !== null) {
                return $entry;
            }
        }

        return $render(false);
    }

    private static function encode(string $content): ?string
    {
        $compressed = gzdeflate($content, self::COMPRESSION_LEVEL);

        return $compressed === false ? null : base64_encode($compressed);
    }

    private static function decode(string $stored): ?string
    {
        $compressed = base64_decode($stored, true);
        $content = $compressed === false ? false : @gzinflate($compressed);

        return $content === false ? null : $content;
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $operation
     * @param  T  $fallback
     * @return T
     */
    private function guard(Closure $operation, mixed $fallback): mixed
    {
        try {
            return $operation();
        } catch (Throwable $exception) {
            if (! $this->failed) {
                Log::warning('Cache trang: store lỗi, phục vụ không cache.', ['error' => $exception->getMessage()]);
            }
            $this->failed = true;

            return $fallback;
        }
    }
}
