<?php

declare(strict_types=1);

namespace Modules\Shared\Console;

use Illuminate\Database\Console\PruneCommand;
use Illuminate\Support\Collection;

/**
 * `model:prune` của Laravel, thêm nguồn model: chạy không có `--model`/`--path` thì dọn các model module và plugin đang
 * bật đã khai (`ModuleServiceProvider::prunableModels()`, `PluginServiceProvider::prunableModels()`), thay vì chỉ quét
 * `app/Models`. Logic xoá nằm ở `prunable()` của từng model (`MassPrunable`).
 */
final class PruneModelsCommand extends PruneCommand
{
    /** Tag container chứa class model cần dọn. */
    public const string TAG = 'vani.prunable-models';

    /**
     * @return Collection<int, class-string>
     */
    protected function models(): Collection
    {
        if ($this->option('model') !== [] || $this->option('path') !== []) {
            return parent::models();
        }

        /** @var Collection<int, class-string> */
        return (new Collection(iterator_to_array($this->laravel->tagged(self::TAG), false)))
            ->map(fn (object $model): string => $model::class)
            ->reject(fn (string $model): bool => in_array($model, (array) $this->option('except'), true))
            ->unique()
            ->values();
    }
}
