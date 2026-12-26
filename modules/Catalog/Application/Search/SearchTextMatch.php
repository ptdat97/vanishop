<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Search;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Lọc theo `products.search_text` (văn bản không dấu, ProductService ghi khi lưu) — mọi token phải có mặt (AND).
 *
 * MySQL: chỉ mục FULLTEXT `ft_products_search` parser `ngram` (db-refactor §4.1): mỗi token ≥ 2 ký tự là một cụm `+"…"`
 * trong `MATCH … AGAINST (… IN BOOLEAN MODE)` — tìm được chuỗi con như LIKE ("so mi", mã một phần) mà không quét bảng.
 * Token 1 ký tự (ngram 2 ký tự không khớp được) và SQLite (test) dùng `LIKE '%…%'`.
 */
final class SearchTextMatch
{
    /**
     * @param  list<string>  $tokens  từ `VietnameseText::tokens()` (chữ thường, không dấu, chỉ chữ và số)
     */
    public static function apply(Builder $query, array $tokens, string $column = 'products.search_text'): void
    {
        self::applyClauses($query, array_map(fn (string $token): array => [[$token]], $tokens), $column);
    }

    /**
     * Mọi điều kiện phải đúng; mỗi điều kiện đúng khi một cách viết có đủ các từ ({@see SearchSynonyms::expand()}).
     *
     * @param  list<list<list<string>>>  $clauses
     */
    public static function applyClauses(Builder $query, array $clauses, string $column = 'products.search_text'): void
    {
        $fullText = [];
        foreach ($clauses as $clause) {
            $alternatives = [];
            foreach ($clause as $words) {
                $words = array_values(array_filter(array_map(fn (string $word): string => (string) preg_replace('/[^\p{L}\p{N}]+/u', '', $word), $words), fn (string $word): bool => $word !== ''));
                if ($words !== []) {
                    $alternatives[] = $words;
                }
            }
            if ($alternatives === []) {
                continue;
            }
            $indexed = DB::connection()->getDriverName() === 'mysql' && min(array_map(mb_strlen(...), array_merge(...$alternatives))) >= 2;
            if ($indexed) {
                $expressions = array_map(fn (array $words): string => implode(' ', array_map(fn (string $word): string => '+"'.$word.'"', $words)), $alternatives);
                $fullText[] = count($expressions) === 1 ? $expressions[0] : '+('.implode(' ', array_map(fn (string $expression): string => "({$expression})", $expressions)).')';

                continue;
            }
            $query->where(function (Builder $any) use ($alternatives, $column): void {
                foreach ($alternatives as $words) {
                    $any->orWhere(function (Builder $all) use ($words, $column): void {
                        foreach ($words as $word) {
                            $all->where($column, 'like', '%'.$word.'%');
                        }
                    });
                }
            });
        }
        if ($fullText !== []) {
            $query->whereRaw("match({$column}) against (? in boolean mode)", [implode(' ', $fullText)]);
        }
    }
}
