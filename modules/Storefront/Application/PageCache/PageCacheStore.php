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
 * @phpstan-type RenderStart array{generation: mixed, everything: ?string, at: int}
 * @phpstan-type Shared array{value: mixed, tags: list<string>, expires_at: ?int}
 * @phpstan-type Entry array{content: string, status: int, headers: array<string, string>, tags: list<string>, versions: array<string, string>, stored_at: int, expires_at: int}
 */
final class PageCacheStore
{
    /** Tag của dữ liệu dùng chung phải tính lại sau **mọi** lượt xoá cache trang, không theo tag dữ liệu (giỏ mini). */
    public const string ANY_CHANGE = '~';

    /** Mốc đổi nội dung theo lịch (`nextScheduledChange`). */
    private const string SCHEDULE_KEY = 'vani:page-cache:schedule';

    /** Đổi lịch bảng giá hoặc khung giờ sản phẩm luôn xoá `catalog:listing` (`PriceChanged`, `ProductListingProjected`). */
    private const array SCHEDULE_TAGS = [PageCacheTags::EVERYTHING, PageCacheTags::CATALOG_LISTING];

    /** Dữ liệu dựng trang dùng chung (`SharedPageData`). */
    private const string SHARED_KEY = 'vani:page-cache:shared:';

    private const string ENCODING = 'deflate-base64';

    private const int COMPRESSION_LEVEL = 6;

    private bool $failed = false;

    /** @var RenderStart|null Mốc bắt đầu render (`generation()`), dùng lại cho mọi dữ liệu dùng chung của lượt đó. */
    private ?array $start = null;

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
     * Mốc bắt đầu render: giờ, thế hệ và phiên bản của tag mọi trang ở store (đọc mới) — gọi ngay trước khi render.
     *
     * @return RenderStart
     */
    public function generation(): array
    {
        $at = now()->getTimestamp();

        [$versions, $extra] = $this->guard(fn (): array => $this->versions->current([PageCacheTags::EVERYTHING], [PageCacheTagVersions::GENERATION_KEY]), [[], []]);

        return $this->start = ['generation' => $extra[PageCacheTagVersions::GENERATION_KEY] ?? null, 'everything' => $versions[PageCacheTags::EVERYTHING] ?? null, 'at' => $at];
    }

    /**
     * Mốc của lượt render đang chạy: đọc store một lần. Có lượt xoá giữa chừng thì `put()`, `putShared()` (luôn đọc mới) từ
     * chối lưu dữ liệu mang tag vừa xoá.
     *
     * @return RenderStart
     */
    public function renderGeneration(): array
    {
        return $this->start ?? $this->generation();
    }

    /**
     * Có lượt xoá nào chạm các tag này từ lúc bắt đầu render không.
     *
     * @param  list<string>  $tags
     * @param  RenderStart  $start
     */
    public function changedSince(array $tags, array $start): bool
    {
        return $this->guard(fn (): bool => $this->versionsSince($tags, $start) === null, true);
    }

    /**
     * Phiên bản hiện tại của các tag, null = một tag đã bị xoá từ lúc bắt đầu render (bản dựng có thể đọc dữ liệu cũ).
     *
     * @param  list<string>  $tags
     * @param  RenderStart  $start
     * @return array<string, string>|null
     */
    private function versionsSince(array $tags, array $start): ?array
    {
        $versions = $this->versions->current($tags)[0];
        // Xoá toàn bộ, hoặc store bị xoá trắng giữa chừng (phiên bản vừa được tạo lại).
        if (($versions[PageCacheTags::EVERYTHING] ?? $start['everything']) !== $start['everything']) {
            return null;
        }
        // Chỉ khi có tag xoá sát giờ bắt đầu mới đọc thế hệ: không đổi = các lượt xoá đó xong trước khi render.
        if (PageCacheTagVersions::rotatedSince($versions, $start['at'], $start['generation']) && $this->cache->get(PageCacheTagVersions::GENERATION_KEY) !== $start['generation']) {
            return null;
        }

        return $versions;
    }

    /**
     * Chính tiến trình này vừa xoá cache (event PageCacheTagsInvalidated): lần dùng sau đọc lại thế hệ.
     */
    public function forgetGeneration(): void
    {
        $this->start = null;
    }

    /**
     * @param  list<string>  $tags
     * @param  array<string, string>  $headers
     * @param  RenderStart  $start
     */
    public function put(string $key, string $content, int $status, array $headers, array $tags, int $expiresAt, array $start): bool
    {
        $tags = array_values(array_unique([PageCacheTags::EVERYTHING, ...$tags]));

        return $this->guard(function () use ($key, $content, $status, $headers, $tags, $expiresAt, $start): bool {
            if ($expiresAt <= now()->getTimestamp()) {
                return false;
            }

            $versions = $this->versionsSince($tags, $start);
            if ($versions === null) {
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
     * lại cho các lượt render sau tới khi mốc qua hoặc lịch có thể đã đổi ({@see self::SCHEDULE_TAGS}). Store lỗi = tính mỗi lần.
     *
     * @param  Closure(): ?int  $compute  Unix timestamp, null = không có mốc
     */
    public function nextScheduledChange(int $now, int $maxTtl, Closure $compute): ?int
    {
        // Phiên bản đọc **trước** khi tính: lịch đổi trong lúc tính thì mốc này không còn ai dùng.
        [$versions, $extra] = $this->guard(fn (): array => $this->versions->current(self::SCHEDULE_TAGS, [self::SCHEDULE_KEY]), [[], []]);
        $cached = $extra[self::SCHEDULE_KEY] ?? null;
        if (is_array($cached) && array_key_exists('at', $cached) && ($cached['versions'] ?? null) === $versions
            && ($cached['from'] ?? PHP_INT_MAX) <= $now && ($cached['until'] ?? 0) > $now) {
            return $cached['at'] === null ? null : (int) $cached['at'];
        }

        $at = $compute();
        $until = min($at ?? PHP_INT_MAX, $now + max(1, $maxTtl));
        $ttl = $until - now()->getTimestamp();
        if ($ttl > 0 && $versions !== []) {
            $this->guard(fn (): bool => $this->cache->put(self::SCHEDULE_KEY, ['at' => $at, 'from' => $now, 'until' => $until, 'versions' => $versions], $ttl), false);
        }

        return $at;
    }

    /**
     * Dữ liệu dùng chung còn hiệu lực. Có tag thì theo phiên bản tag như trang đã cache; không ghi tag nào, hoặc ghi
     * {@see self::ANY_CHANGE}, thì theo thế hệ: lượt xoá bất kỳ cũng làm tính lại.
     *
     * @return Shared|null
     */
    public function shared(string $key): ?array
    {
        return $this->guard(function () use ($key): ?array {
            $entry = $this->cache->get(self::sharedKey($key));
            if (! is_array($entry) || ! array_key_exists('value', $entry) || ! is_array($entry['tags'] ?? null) || ! array_key_exists('expires_at', $entry)) {
                return null;
            }
            $valid = self::followsAnyChange($entry['tags'])
                ? array_key_exists('generation', $entry) && $entry['generation'] === $this->renderGeneration()['generation']
                : ($entry['versions'] ?? null) === $this->versions->current([PageCacheTags::EVERYTHING, ...$entry['tags']])[0];

            return $valid ? ['value' => $entry['value'], 'tags' => $entry['tags'], 'expires_at' => $entry['expires_at']] : null;
        }, null);
    }

    /**
     * Có lượt xoá chạm dữ liệu này trong lúc tính thì bản lưu không ai đọc (theo thế hệ) hoặc không được lưu (theo tag).
     *
     * @param  Shared  $entry
     * @param  RenderStart  $start  mốc lấy **trước** khi tính
     */
    public function putShared(string $key, array $entry, int $ttl, array $start): void
    {
        $this->guard(function () use ($key, $entry, $ttl, $start): bool {
            if (self::followsAnyChange($entry['tags'])) {
                return $this->cache->put(self::sharedKey($key), $entry + ['generation' => $start['generation']], $ttl);
            }
            $versions = $this->versionsSince([PageCacheTags::EVERYTHING, ...$entry['tags']], $start);

            return $versions !== null && $this->cache->put(self::sharedKey($key), $entry + ['versions' => $versions], $ttl);
        }, false);
    }

    /** @param  list<string>  $tags */
    private static function followsAnyChange(array $tags): bool
    {
        return $tags === [] || in_array(self::ANY_CHANGE, $tags, true);
    }

    /** Mã bản build trong khoá: lúc deploy, bản cũ và bản mới cùng chạy không đọc dữ liệu dựng bằng code của nhau. */
    private static function sharedKey(string $key): string
    {
        return self::SHARED_KEY.md5($key.'|'.PageCacheKey::build());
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
