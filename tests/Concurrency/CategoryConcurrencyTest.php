<?php

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Application\Categories\CategoryInput;
use Modules\Catalog\Application\Categories\CategoryService;
use Modules\Catalog\Domain\Category\CategoryHasChildren;
use Modules\Catalog\Domain\CategoryStatus;
use Modules\Catalog\Persistence\Models\Category;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Tests\Support\KeepsReferenceData;

/*
| Hai nhân viên cùng lúc: một người xoá danh mục, người kia tạo danh mục con trong nó. Một trong hai thắng, người còn lại nhận
| lỗi nghiệp vụ (còn danh mục con / không thấy danh mục cha) — không lỗi khoá ngoại.
*/

uses(DatabaseTruncation::class, KeepsReferenceData::class)->group('concurrency');

beforeEach(function () {
    if (DB::getDriverName() !== 'mysql') {
        $this->markTestSkipped('Concurrency test cần MySQL (SQLite in-memory không chia sẻ giữa tiến trình).');
    }
});

/**
 * Tác vụ tạo ngoài test (closure không gắn scope class test của Pest → tiến trình con unserialize được).
 *
 * @return list<Closure>
 */
function categoryDeleteVersusCreateTasks(int $parentId, int $childCount): array
{
    $run = static function (Closure $work): string {
        try {
            app(CurrentContext::class)->runAs(ContextScope::system('concurrency test'), $work);

            return 'ok';
        } catch (CategoryHasChildren) {
            return 'has_children';
        } catch (ValidationException) {
            return 'parent_not_found';
        } catch (Throwable $error) {
            return 'error: '.$error::class;
        }
    };
    $tasks = [static fn (): string => $run(fn () => app(CategoryService::class)->delete(Category::query()->findOrFail($parentId)))];
    foreach (range(1, $childCount) as $index) {
        $tasks[] = static fn (): string => $run(fn () => app(CategoryService::class)->create(
            new CategoryInput("con-{$index}", CategoryStatus::Active, ['vi' => ['name' => "Con {$index}"]], parentId: $parentId),
        ));
    }

    return $tasks;
}

it('xoá danh mục song song với tạo danh mục con trong nó → không lỗi khoá ngoại, không danh mục con mồ côi', function () {
    $parent = app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(CategoryService::class)
        ->create(new CategoryInput('cha', CategoryStatus::Active, ['vi' => ['name' => 'Cha']])));

    $results = Concurrency::driver('process')->run(categoryDeleteVersusCreateTasks($parent->id, 4));

    expect(array_filter($results, fn (string $result): bool => str_starts_with($result, 'error')))->toBe([])
        ->and(Category::query()->whereNotNull('parent_id')->whereNotIn('parent_id', Category::query()->select('id'))->exists())->toBeFalse();
});
