<?php

declare(strict_types=1);

namespace Modules\Shared\Http;

use Illuminate\Http\Request;

/**
 * Bộ lọc đang xem của một danh sách Admin, để dựng URL quay lại từ trang chi tiết (`listUrl`): các khoá lọc được phép,
 * phân trang (`page`, `per_page`) và bộ lọc do plugin thêm (`ext[...]`). Bỏ giá trị rỗng và giá trị không phải scalar.
 */
final class ListFilters
{
    /**
     * @param  list<string>  $keys  khoá lọc của màn hình
     * @return array<string, mixed> query cho `route()`
     */
    public static function retained(Request $request, array $keys): array
    {
        $query = [];
        foreach ([...$keys, 'page', 'per_page'] as $key) {
            $value = $request->query($key);
            if (self::filled($value)) {
                $query[$key] = $value;
            }
        }

        $extensionFilters = $request->query('ext');
        if (is_array($extensionFilters)) {
            $extensionFilters = array_filter($extensionFilters, self::filled(...));
            if ($extensionFilters !== []) {
                $query['ext'] = $extensionFilters;
            }
        }

        return $query;
    }

    private static function filled(mixed $value): bool
    {
        return is_scalar($value) && (string) $value !== '';
    }
}
