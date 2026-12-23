<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Search;

use Illuminate\Support\Facades\DB;

/**
 * Chỉ mục FULLTEXT `ft_products_search` có trả đúng như `LIKE` không, và dựng lại khi sai. MySQL chụp thiết lập stopword lúc dựng
 * chỉ mục: nạp bản sao lưu bằng client `mysql` (không đặt `innodb_ft_enable_stopword = OFF` như kết nối của ứng dụng) thì
 * mọi cụm chứa "a" hoặc "i" bị bỏ — "đầm", "áo", "váy" tìm không ra mà không có lỗi nào.
 */
final class SearchTextIndex
{
    /** Cụm hai chữ hay gặp trong tên tiếng Việt không dấu; phần lớn chứa stopword mặc định của InnoDB, `so`/`lu` thì không. */
    private const array PROBES = ['an', 'ao', 'am', 'ay', 'la', 'in', 'mi', 'so', 'lu'];

    /**
     * @return list<string> cụm có số sản phẩm tìm thấy khác `LIKE`; rỗng = chỉ mục đúng (hoặc không phải MySQL)
     */
    public function drift(): array
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return [];
        }

        return array_values(array_filter(self::PROBES, function (string $probe): bool {
            $found = DB::table('products');
            SearchTextMatch::apply($found, [$probe]);

            return $found->count() !== DB::table('products')->where('search_text', 'like', "%{$probe}%")->count();
        }));
    }

    /**
     * Chép lại bảng để InnoDB chụp lại thiết lập stopword: bỏ rồi thêm chỉ mục trong CÙNG một ALTER giữ nguyên thiết lập cũ, còn
     * tách hai lệnh thì tìm kiếm lỗi ở giữa. Trong lúc chép (vài giây) lưu sản phẩm phải chờ, đọc vẫn chạy.
     */
    public function rebuild(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }
        DB::statement('SET SESSION innodb_ft_enable_stopword = OFF');
        DB::statement('ALTER TABLE products FORCE, ALGORITHM=COPY');
    }
}
