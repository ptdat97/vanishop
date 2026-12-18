<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Taxonomy;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Application\Collections\CollectionRules;
use Modules\Catalog\Application\Search\ListingCacheVersion;
use Modules\Catalog\Application\Search\ProductListingProjector;
use Modules\Catalog\Domain\ColorFamily;
use Modules\Catalog\Persistence\Models\OptionType;
use Modules\Catalog\Persistence\Models\OptionValue;
use Modules\Identity\Contracts\AuditLogger;

/**
 * Danh mục loại tuỳ chọn dùng chung và giá trị của chúng (ADR-045). Không xoá loại/giá trị đang được sản phẩm dùng.
 */
final class OptionTypeService
{
    public function __construct(private readonly AuditLogger $audit, private readonly ProductListingProjector $listing) {}

    /**
     * @param  array{code: string, display_type: string, is_filterable: bool, position: int, translations: array<string, array{name: string}>}  $data
     */
    public function saveType(array $data, ?OptionType $type = null): OptionType
    {
        return DB::transaction(function () use ($data, $type): OptionType {
            $type ??= new OptionType;
            $type->fill(['code' => $data['code'], 'display_type' => $data['display_type'], 'is_filterable' => $data['is_filterable'], 'position' => $data['position']]);
            $retoken = $type->exists && $type->isDirty(['code', 'display_type']);
            $before = $retoken ? $this->filterTokens($type->id) : [];
            $type->save();
            if ($type->wasChanged('is_filterable')) {
                app(ListingCacheVersion::class)->bump(); // số đếm đã nhớ không có (hoặc thừa) facet của loại này
            }
            if ($retoken) {
                // Mã lọc và tên facet (`option:<mã loại>`) đổi theo → ghi lại mã lọc, dựng lại sản phẩm dùng loại này.
                foreach (OptionValue::query()->where('option_type_id', $type->id)->get() as $value) {
                    $value->setRelation('type', $type)->save();
                }
                $this->listing->projectLater($this->listing->productsUsingOptionType($type->id));
                $this->retokenCollections($type->id, $before, 'option_type');
            }
            $type->syncTranslations($data['translations']);
            $this->audit->record($type->wasRecentlyCreated ? 'catalog.option_type.created' : 'catalog.option_type.updated', 'option_type', $type->id, ['code' => $type->code]);

            return $type->refresh();
        });
    }

    /**
     * Số sản phẩm dùng mỗi loại (làm trục) và mỗi giá trị — màn hình danh mục tuỳ chọn.
     *
     * @return array{types: array<int, int>, values: array<int, int>}
     */
    public function usage(): array
    {
        $count = fn (string $table, string $column): array => DB::table($table)->select($column, DB::raw('count(*) as total'))->groupBy($column)
            ->pluck('total', $column)->mapWithKeys(fn (mixed $total, mixed $id): array => [(int) $id => (int) $total])->all();

        return ['types' => $count('product_options', 'option_type_id'), 'values' => $count('product_option_values', 'option_value_id')];
    }

    public function deleteType(OptionType $type): void
    {
        if (DB::table('product_options')->where('option_type_id', $type->id)->exists()) {
            throw ValidationException::withMessages(['option_type' => __('catalog::messages.option_type_in_use')]);
        }
        DB::transaction(function () use ($type): void {
            // Loại không còn sản phẩm dùng: gỡ khỏi điều kiện bộ sưu tập không đổi thành viên, chỉ dọn tham chiếu.
            app(CollectionRules::class)->releaseOptionType($type->id);
            OptionValue::query()->where('option_type_id', $type->id)->delete();
            $type->delete();
        });
        $this->audit->record('catalog.option_type.deleted', 'option_type', $type->id, ['code' => $type->code]);
    }

    /**
     * @param  array{code: string, group: string|null, hex: string|null, family: string|null, position: int, translations: array<string, array{name: string}>}  $data
     */
    public function saveValue(OptionType $type, array $data, ?OptionValue $value = null): OptionValue
    {
        return DB::transaction(function () use ($type, $data, $value): OptionValue {
            $before = $this->filterTokens($type->id);
            $value ??= new OptionValue(['option_type_id' => $type->id]);
            $value->fill([
                'code' => $data['code'], 'group' => $data['group'], 'hex' => $data['hex'] === null ? null : strtoupper($data['hex']),
                // Không chọn nhóm màu mà có mã hex → nhóm gần nhất (vẫn lọc được ở danh mục).
                'family' => $data['family'] ?? ($data['hex'] === null ? null : ColorFamily::nearest($data['hex'])?->value), 'position' => $data['position'],
            ])->setRelation('type', $type)->save();
            if ($value->wasChanged('filter_token')) {
                $this->listing->projectLater($this->listing->productsUsingOptionValue($value->id));
                $this->retokenCollections($type->id, $before, 'option_value');
            }
            $value->syncTranslations($data['translations']);
            $this->audit->record($value->wasRecentlyCreated ? 'catalog.option_value.created' : 'catalog.option_value.updated', 'option_value', $value->id, ['type' => $type->code, 'code' => $value->code]);

            return $value->refresh();
        });
    }

    public function deleteValue(OptionValue $value): void
    {
        if (DB::table('product_option_values')->where('option_value_id', $value->id)->exists()) {
            throw ValidationException::withMessages(['option_value' => __('catalog::messages.option_value_in_use_by_products')]);
        }
        DB::transaction(function () use ($value): void {
            $before = $this->filterTokens($value->option_type_id);
            $value->delete();
            $this->retokenCollections($value->option_type_id, $before, 'option_value');
        });
        $this->audit->record('catalog.option_value.deleted', 'option_value', $value->id, ['code' => $value->code]);
    }

    /**
     * @return array<int, string> giá trị id => mã lọc (bỏ giá trị không có mã)
     */
    private function filterTokens(int $optionTypeId): array
    {
        return OptionValue::query()->where('option_type_id', $optionTypeId)->whereNotNull('filter_token')->where('filter_token', '!=', '')
            ->pluck('filter_token', 'id')->map(fn (mixed $token): string => (string) $token)->all();
    }

    /**
     * Điều kiện tuỳ chọn của bộ sưu tập tự động lưu mã lọc: mã không còn giá trị nào mang → thay bằng mã mới của các giá
     * trị từng mang nó (đổi mã, nhóm màu, kiểu hiển thị) hoặc gỡ (giá trị bị xoá). Điều kiện hết mã thì chặn thao tác.
     *
     * @param  array<int, string>  $before  mã lọc trước khi đổi
     */
    private function retokenCollections(int $optionTypeId, array $before, string $errorKey): void
    {
        $after = $this->filterTokens($optionTypeId);
        $remaining = array_flip($after);
        $mapping = [];
        foreach ($before as $valueId => $token) {
            if (isset($remaining[$token])) {
                continue;
            }
            $mapping[$token] ??= [];
            if (isset($after[$valueId])) {
                $mapping[$token][] = $after[$valueId];
            }
        }
        $this->listing->projectLater(app(CollectionRules::class)->retokenOption($optionTypeId, $mapping, $errorKey));
    }
}
