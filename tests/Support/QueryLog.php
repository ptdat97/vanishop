<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

/**
 * Nhật ký truy vấn cho test đếm truy vấn, cùng một dạng trên SQLite và MySQL: tên bảng/cột MySQL bọc `…` được đổi về "…"
 * như SQLite, để mẫu `from "carts"` khớp trên cả hai (CI chạy cả bộ test trên MySQL 8.4).
 */
final class QueryLog
{
    /**
     * @return list<array{query: string, bindings: array<int, mixed>, time: float|null}>
     */
    public static function entries(): array
    {
        return array_values(array_map(
            fn (array $entry): array => ['query' => self::normalize($entry['query'])] + $entry,
            DB::getQueryLog(),
        ));
    }

    /**
     * @return list<string>
     */
    public static function queries(): array
    {
        return array_column(self::entries(), 'query');
    }

    public static function normalize(string $sql): string
    {
        return str_replace('`', '"', $sql);
    }
}
