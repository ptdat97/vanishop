<?php

declare(strict_types=1);

namespace Modules\Shared\Application\PageCache;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Str;

/**
 * Phiên bản của từng tag cache trang (ADR-051 §3): `{giây đổi}.{chuỗi ngẫu nhiên}` ở store mặc định. Xoá theo tag = đổi phiên bản; bản
 * cache lưu kèm phiên bản lúc render nên lệch một tag là hết hiệu lực — không phải tìm và xoá từng bản ghi, chạy được trên
 * mọi store (kể cả `database`). Khoá phiên bản bị đẩy ra khỏi store thì sinh phiên bản mới, tức là coi như đã xoá.
 */
final class PageCacheTagVersions
{
    /**
     * Thế hệ cache trang: đổi trong **cùng lượt ghi** với phiên bản tag. Render bắt đầu trước lượt xoá mà lưu sau thì thấy
     * thế hệ khác, khi đó mới xét từng tag ({@see self::rotatedSince()}) — không có khoảng hở để bản đọc dữ liệu cũ được
     * lưu kèm phiên bản tag mới, mà lượt xoá ở nơi khác cũng không làm hỏng trang không liên quan.
     */
    public const string GENERATION_KEY = 'vani:page-cache:generation';

    private const string PREFIX = 'vani:page-cache:tag:';

    /** Khoá phiên bản sống lâu hơn nhiều so với hạn của bản cache trang. */
    private const int TTL_SECONDS = 7 * 86400;

    /** Độ lệch đồng hồ chấp nhận giữa các máy chủ: thừa thì chỉ render lại một lần. */
    private const int CLOCK_SKEW_SECONDS = 5;

    public function __construct(private readonly Cache $cache) {}

    /**
     * Phiên bản hiện tại (một lệnh đọc nhiều khoá); tag chưa có phiên bản thì tạo.
     *
     * @param  list<string>  $tags
     * @param  list<string>  $extraKeys  khoá khác đọc cùng lượt (tránh thêm một lượt đọc store)
     * @return array{0: array<string, string>, 1: array<string, mixed>} [tag => phiên bản, khoá thêm => giá trị]
     */
    public function current(array $tags, array $extraKeys = []): array
    {
        $keys = array_map(fn (string $tag): string => self::PREFIX.$tag, $tags);
        $values = $this->cache->many([...$keys, ...$extraKeys]);

        $versions = [];
        $missing = [];
        foreach ($tags as $tag) {
            $version = $values[self::PREFIX.$tag] ?? null;
            if (! is_string($version)) {
                // Chưa từng xoá → mốc 0.
                $version = self::version(0, Str::random(12));
                $missing[self::PREFIX.$tag] = $version;
            }
            $versions[$tag] = $version;
        }
        // Tag chưa có phiên bản (sau `cache:clear`, tag mới): ghi một lần cho cả trang. Hai request cùng ghi thì bản sau
        // thắng — bản cache lưu với phiên bản của request trước chỉ thành MISS, không bao giờ phục vụ dữ liệu cũ.
        if ($missing !== []) {
            $this->cache->putMany($missing, self::TTL_SECONDS);
        }

        return [$versions, array_intersect_key($values, array_flip($extraKeys))];
    }

    /**
     * Có tag nào bị xoá từ `$since` (Unix timestamp) trở đi không. Lượt xoá mang đúng thế hệ `$generation` (đọc lúc bắt đầu
     * render) đã xảy ra trước khi render nên không tính.
     *
     * @param  array<string, string>  $versions  {@see self::current()}
     */
    public static function rotatedSince(array $versions, int $since, mixed $generation): bool
    {
        return array_any($versions, function (string $version) use ($since, $generation): bool {
            [$at, $rotation] = explode('.', $version, 2) + [1 => ''];

            return (int) $at >= $since - self::CLOCK_SKEW_SECONDS && $rotation !== $generation;
        });
    }

    private static function version(int $at, string $rotation): string
    {
        return $at.'.'.$rotation;
    }

    /**
     * @param  list<string>  $tags
     */
    public function rotate(array $tags): void
    {
        if ($tags === []) {
            return;
        }
        $generation = Str::random(12);
        // Thế hệ đứng đầu: store không ghi nhiều khoá nguyên tử (file) vẫn đổi thế hệ trước phiên bản tag.
        $this->cache->putMany([self::GENERATION_KEY => $generation] + array_combine(
            array_map(fn (string $tag): string => self::PREFIX.$tag, $tags),
            array_map(fn (): string => self::version(now()->getTimestamp(), $generation), $tags),
        ), self::TTL_SECONDS);
    }
}
