<?php

declare(strict_types=1);

namespace Modules\Extension\Testing;

use Closure;
use Illuminate\Support\Facades\DB;
use Modules\Extension\Contracts\AdminSearchProvider;
use Modules\Extension\Contracts\Data\SearchResult;

/**
 * Contract test cho AdminSearchProvider. Kiểm tra: mã snake_case và tên nhóm khác rỗng; `search()` trả list SearchResult có
 * tiêu đề + URL, không quá `$limit`; từ khoá không khớp trả mảng rỗng, không ném lỗi.
 */
final class AdminSearchProviderContract
{
    /**
     * @param  Closure(): AdminSearchProvider  $provider
     * @param  Closure(): string  $seed  tạo dữ liệu (đăng nhập nhân viên nếu cần) và trả từ khoá chắc chắn khớp ít nhất một kết quả
     */
    public static function define(string $label, Closure $provider, Closure $seed): void
    {
        describe("AdminSearchProvider contract: {$label}", function () use ($provider, $seed): void {
            it('khai báo mã snake_case và tên nhóm', function () use ($provider): void {
                $instance = $provider();
                expect($instance->key())->toMatch('/^[a-z][a-z0-9_]*$/')
                    ->and($instance->label())->not->toBe('');
            });

            it('trả list SearchResult có tiêu đề + URL, không quá giới hạn; không khớp thì rỗng', function () use ($provider, $seed): void {
                $term = $seed();
                $results = $provider()->search($term, 1);
                expect($results)->toBeList()->toHaveCount(1)
                    ->and($results[0])->toBeInstanceOf(SearchResult::class)
                    ->and($results[0]->title)->not->toBe('')
                    ->and($results[0]->url)->not->toBe('');

                expect($provider()->search('zzqx khong khop', 5))->toBe([]);
            })->skip(
                fn (): bool => DB::getDriverName() === 'mysql',
                'Tìm FULLTEXT trên MySQL không thấy dữ liệu chưa commit — xem tests/Mysql.',
            );
        });
    }
}
