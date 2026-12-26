<?php

declare(strict_types=1);

namespace Modules\Shared\Testing;

use Closure;
use Modules\Shared\Contracts\AddressDirectory;
use Modules\Shared\Support\Countries;

/**
 * Contract test cho AddressDirectory. Kiểm tra: mã; danh sách vùng không rỗng, {code, name} chuỗi, mã không trùng; tên
 * hai cấp có chữ; tra mã khớp danh sách; thành phố sai vùng hoặc mã lạ → null. Dữ liệu tĩnh — không I/O mạng.
 */
final class AddressDirectoryContract
{
    /**
     * @param  Closure(): AddressDirectory  $directory
     */
    public static function define(string $label, Closure $directory): void
    {
        describe("AddressDirectory contract: {$label}", function () use ($directory): void {
            it('có mã, mã nước ISO, tên hai cấp; vùng {code, name}, không trùng mã', function () use ($directory): void {
                expect($directory()->code())->toMatch('/^[a-z][a-z0-9_-]*$/');
                expect(Countries::exists($directory()->countryCode()))->toBeTrue();
                expect(trim($directory()->labels()['region']))->not->toBe('')->and(trim($directory()->labels()['city']))->not->toBe('');
                $regions = $directory()->regions();
                expect($regions)->not->toBe([]);
                foreach ($regions as $region) {
                    expect($region['code'])->toBeString()->and($region['code'])->not->toBe('')
                        ->and($region['name'])->toBeString()->and($region['name'])->not->toBe('');
                }
                expect(count(array_unique(array_column($regions, 'code'))))->toBe(count($regions));
            });

            it('tra vùng, thành phố khớp danh sách; sai vùng, mã lạ → null', function () use ($directory): void {
                [$first, $second] = array_slice($directory()->regions(), 0, 2) + [1 => null];
                expect($directory()->region($first['code']))->toBe($first)
                    ->and($directory()->region('ZZZ-KHONG-CO'))->toBeNull();
                $cities = $directory()->cities($first['code']);
                expect($cities)->not->toBe([])
                    ->and($directory()->city($first['code'], $cities[0]['code']))->toBe($cities[0])
                    ->and($directory()->city($first['code'], 'ZZZ-KHONG-CO'))->toBeNull();
                if ($second !== null) {
                    expect($directory()->city($second['code'], $cities[0]['code']))->toBeNull();
                }
                expect($directory()->cities('ZZZ-KHONG-CO'))->toBe([]);
            });
        });
    }
}
