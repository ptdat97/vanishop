<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Products;

use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Application\Search\ProductListingProjector;
use Modules\Catalog\Contracts\VariantFieldProvider;
use Modules\Catalog\Contracts\VariantUsage;
use Modules\Catalog\Domain\VariantStatus;
use Modules\Catalog\Events\ProductUpdated;
use Modules\Catalog\Persistence\Models\Product;
use Modules\Catalog\Persistence\Models\Variant;
use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Extension\Contracts\Extensions;
use Modules\Identity\Contracts\AuditLogger;

/**
 * Ma trận biến thể màu × size của Admin (docs/03-domains/variant-matrix.md §3): đọc mọi SKU kèm cột do module/plugin góp
 * (`VariantFieldProvider`) và lưu cả lưới một lần — thứ tự màu, tạo/sửa SKU, tắt ô (chưa phát sinh → xoá, đã phát sinh →
 * ngừng bán, theo `VariantUsage`), rồi giá trị cột góp vào.
 */
final class VariantMatrix
{
    public const string SKU_PATTERN = '/^[A-Z0-9][A-Z0-9._-]*$/';

    public const string BARCODE_PATTERN = '/^[0-9A-Za-z-]+$/';

    public function __construct(
        private readonly Extensions $extensions,
        private readonly AuditLogger $audit,
        private readonly ProductOptions $options,
        private readonly ProductListingProjector $listing,
    ) {}

    /**
     * Cột góp vào và giá trị hiện tại cho màn hình.
     *
     * @param  Closure(string): bool  $can  quyền của người đang xem
     * @return array{columns: list<array{code: string, label: string, editable: bool, fields: list<array<string, mixed>>}>, values: array<int, array<string, array<string, scalar|null>>>}
     */
    public function columns(?Product $product, Closure $can): array
    {
        // Sản phẩm mới (chưa lưu): chỉ có cột, chưa có giá trị.
        $variantIds = $product === null ? [] : $product->variants()->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
        $columns = [];
        $values = [];
        foreach ($this->providers() as $code => $provider) {
            $fields = $this->fields($provider);
            if ($fields === []) {
                continue;
            }
            $columns[] = [
                'code' => $code, 'label' => $provider->label(), 'editable' => $can($provider->permission() ?? 'catalog.manage'),
                'fields' => array_map(fn (FieldDefinition $field): array => [
                    'key' => $field->key, 'label' => $field->label, 'type' => $field->type, 'required' => $field->required,
                    'options' => $field->options, 'help' => $field->help,
                ], $fields),
            ];
            $provided = $product === null || $variantIds === [] ? [] : (array) $this->extensions->call($provider, fn (): array => $provider->values($product->id, $variantIds), [], 'catalog.variant_fields.values');
            foreach ($provided as $variantId => $row) {
                $values[(int) $variantId][$code] = (array) $row;
            }
        }

        return ['columns' => $columns, 'values' => $values];
    }

    /**
     * Lưu cả lưới (ADR-045). `$input`: axes (1–3: option_type_id, value_ids theo thứ tự), cells (values: id giá trị theo thứ
     * tự trục, enabled, status, sku, barcode, weight_gram, fields: {"<provider>": {"<field>": giá trị}}).
     * Sản phẩm đơn (không màu, size…): axes rỗng + tối đa một ô `values: []` — một SKU không tuỳ chọn.
     * Chuyển sản phẩm đơn sang có biến thể: gửi trục + `adopt_single` (id giá trị theo thứ tự trục) — SKU đơn trở thành ô đó
     * (giữ id, giá, tồn, ảnh), dữ liệu của ô ghi vào chính SKU này.
     * Chuyển ngược về sản phẩm đơn: `axes: []` + một ô `values: []` + `collapse_to` (id SKU giữ lại) — SKU đó bỏ giá trị tuỳ
     * chọn (giữ id và mọi lịch sử), SKU khác bị xoá; chỉ cho phép khi mọi SKU khác chưa phát sinh gì (`VariantUsage`) —
     * không chuyển đổi nào làm mất lịch sử thương mại.
     *
     * @param  array<string, mixed>  $input
     * @param  Closure(string): bool  $can
     * @return array{created: int, updated: int, deleted: int, deactivated: int, field_errors: array<int, string>}
     *
     * @throws ValidationException
     */
    public function save(Product $product, array $input, Closure $can): array
    {
        $product->load('variants.optionValues');
        $existing = $product->variants->keyBy(fn (Variant $variant): string => self::canonical($variant->optionValues->mapWithKeys(fn (mixed $value): array => [$value->option_type_id => $value->id])->all()));
        $providers = array_filter($this->providers(), fn (VariantFieldProvider $provider): bool => $can($provider->permission() ?? 'catalog.manage'));
        [$single, $adopt, $existing] = $this->adoption($product, $input, $existing);
        [$kept, $others, $existing] = $this->collapsing($product, $input, $existing);
        [$axes, $cells] = $this->validate($input, $existing->all(), $providers);
        if ($axes === [] && $kept === null && $product->options()->exists()) {
            throw ValidationException::withMessages(['axes' => __('catalog::messages.single_variant_has_axes')]);
        }
        $typeIds = array_column($axes, 'option_type_id');
        if ($single !== null && ! collect($cells)->contains(fn (array $cell): bool => $cell['enabled'] && $cell['values'] === $adopt)) {
            throw ValidationException::withMessages(['adopt_single' => __('catalog::messages.single_variant_adopt_invalid')]);
        }

        // Read model trang danh sách dựng một lần cuối transaction (thay vì mỗi SKU).
        $result = DB::transaction(fn (): array => $this->listing->deferring(function () use ($product, $axes, $cells, $existing, $typeIds, $single, $adopt, $kept, $others): array {
            // Tắt ô trước khi đổi trục: đổi tập loại tuỳ chọn chỉ được khi không còn SKU nào.
            $toRemove = [];
            foreach ($cells as $cell) {
                $variant = $existing->get(self::canonical(array_combine($typeIds, $cell['values'])));
                if (! $cell['enabled'] && $variant !== null) {
                    $toRemove[] = $variant->id;
                }
            }
            [$deleted, $deactivated] = $this->remove($toRemove);
            if ($kept !== null) {
                // Kiểm tra lại trong transaction: SKU vừa phát sinh (đơn, giữ hàng…) giữa lúc kiểm tra và lúc lưu → huỷ cả lần lưu.
                $late = $this->usedVariantIds($others);
                if ($late !== []) {
                    throw ValidationException::withMessages(['collapse_to' => __('catalog::messages.collapse_used', ['skus' => Variant::query()->whereKey($late)->limit(5)->pluck('sku')->implode(', ')])]);
                }
                [$collapsed] = $this->remove($others);
                $deleted += $collapsed;
                $this->options->collapseToSingle($product, $kept);
            }
            if ($axes !== []) {
                $this->options->syncAxes($product, $axes, fromSingle: $single !== null);
            }
            if ($single !== null) {
                $this->options->adoptSingleVariant($product, $single, $adopt);
            }

            $created = $updated = 0;
            $variantIdsByCell = [];
            foreach ($cells as $index => $cell) {
                if (! $cell['enabled']) {
                    continue;
                }
                $variant = $existing->get(self::canonical(array_combine($typeIds, $cell['values'])));
                $data = ['sku' => $cell['sku'], 'barcode' => $cell['barcode'], 'status' => $cell['status'], 'weight_gram' => $cell['weight_gram']];
                if ($variant === null || in_array($variant->id, $toRemove, true)) {
                    $variant = $this->options->createVariant($product, $cell['values'], $data);
                    $created++;
                } elseif ($variant->fill($data)->isDirty()) {
                    $variant->save();
                    $updated++;
                }
                $variantIdsByCell[$index] = $variant->id;
            }

            $this->audit->record('catalog.variants.matrix_saved', 'product', $product->id, compact('created', 'updated', 'deleted', 'deactivated'));
            event(new ProductUpdated($product->id, $product->product_code));
            $this->listing->project($product->id);

            return ['created' => $created, 'updated' => $updated, 'deleted' => $deleted, 'deactivated' => $deactivated, 'variant_ids' => $variantIdsByCell];
        }));

        // Cột góp vào lưu sau phần Catalog: lỗi của một nhà cung cấp báo theo SKU, không làm mất phần đã lưu.
        $fieldErrors = [];
        foreach ($providers as $code => $provider) {
            $values = [];
            foreach ($cells as $index => $cell) {
                $variantId = $result['variant_ids'][$index] ?? null;
                $own = (array) ($cell['fields'][$code] ?? []);
                if ($variantId !== null && $own !== []) {
                    $values[$variantId] = $own;
                }
            }
            if ($values !== []) {
                $errors = $this->extensions->call($provider, fn (): array => $provider->save($product->id, $values), array_fill_keys(array_keys($values), __('catalog::messages.variant_field_failed', ['label' => $provider->label()])), 'catalog.variant_fields.save');
                foreach ((array) $errors as $variantId => $message) {
                    $fieldErrors[(int) $variantId] = trim(($fieldErrors[(int) $variantId] ?? '').' '.$message);
                }
            }
        }

        return [...array_diff_key($result, ['variant_ids' => true]), 'field_errors' => $fieldErrors];
    }

    /**
     * SKU đã phát sinh dữ liệu ở bất kỳ nhà cung cấp `VariantUsage` nào (đơn, giỏ, giữ hàng, tồn, bảng giá, đổi trả…). Nhà
     * cung cấp lỗi → coi mọi SKU là đã phát sinh (an toàn: không xoá).
     *
     * @param  list<int>  $variantIds
     * @return list<int>
     */
    public function usedVariantIds(array $variantIds): array
    {
        if ($variantIds === []) {
            return [];
        }
        $used = [];
        foreach ($this->extensions->implementations(VariantUsage::TAG, VariantUsage::class) as $usage) {
            array_push($used, ...array_map('intval', (array) $this->extensions->call($usage, fn (): array => $usage->used($variantIds), $variantIds, 'catalog.variant_usage.used')));
        }

        return array_values(array_unique(array_intersect($variantIds, $used)));
    }

    /**
     * Chuyển ngược về sản phẩm đơn (`collapse_to`): sản phẩm đang có trục, SKU giữ lại thuộc sản phẩm; mọi SKU khác chưa phát
     * sinh gì (sẽ bị xoá) — có SKU đã phát sinh thì từ chối, kèm danh sách SKU. Trả SKU giữ lại, các SKU sẽ xoá và danh sách
     * SKU hiện có khoá theo ô không tuỳ chọn (để ô đó cập nhật chính SKU giữ lại).
     *
     * @param  array<string, mixed>  $input
     * @param  Collection<string, Variant>  $existing
     * @return array{0: Variant|null, 1: list<int>, 2: Collection<string, Variant>}
     *
     * @throws ValidationException
     */
    private function collapsing(Product $product, array $input, Collection $existing): array
    {
        if (! array_key_exists('collapse_to', $input) || $input['collapse_to'] === null) {
            return [null, [], $existing];
        }
        $kept = is_numeric($input['collapse_to']) ? $existing->first(fn (Variant $variant): bool => $variant->id === (int) $input['collapse_to']) : null;
        if ($kept === null || ($input['axes'] ?? null) !== [] || ! $product->options()->exists()) {
            throw ValidationException::withMessages(['collapse_to' => __('catalog::messages.collapse_invalid')]);
        }
        $others = $existing->reject(fn (Variant $variant): bool => $variant->id === $kept->id);
        $otherIds = $others->pluck('id')->map(fn (mixed $id): int => (int) $id)->values()->all();
        $used = $this->usedVariantIds($otherIds);
        if ($used !== []) {
            $skus = $others->whereIn('id', $used)->pluck('sku')->take(5)->implode(', ').(count($used) > 5 ? '…' : '');
            throw ValidationException::withMessages(['collapse_to' => __('catalog::messages.collapse_used', ['skus' => $skus])]);
        }

        return [$kept, $otherIds, collect(['' => $kept])];
    }

    /**
     * Chuyển sản phẩm đơn sang có biến thể (`adopt_single`): chỉ khi sản phẩm chưa có trục và có đúng một SKU không tuỳ chọn.
     * Trả SKU đơn, tổ hợp đích và danh sách SKU hiện có khoá lại theo tổ hợp đích (để ô đích cập nhật chính SKU đó).
     *
     * @param  array<string, mixed>  $input
     * @param  Collection<string, Variant>  $existing
     * @return array{0: Variant|null, 1: list<int>, 2: Collection<string, Variant>}
     *
     * @throws ValidationException
     */
    private function adoption(Product $product, array $input, Collection $existing): array
    {
        if (! array_key_exists('adopt_single', $input) || $input['adopt_single'] === null) {
            return [null, [], $existing];
        }
        $single = $existing->get('');
        $adopt = is_array($input['adopt_single']) ? array_values(array_map('intval', array_filter($input['adopt_single'], 'is_numeric'))) : [];
        $typeIds = array_map('intval', array_column(array_filter((array) ($input['axes'] ?? []), 'is_array'), 'option_type_id'));
        if ($single === null || $existing->count() !== 1 || $product->options()->exists() || $adopt === [] || count($adopt) !== count($typeIds) || count($adopt) !== count((array) $input['adopt_single'])) {
            throw ValidationException::withMessages(['adopt_single' => __('catalog::messages.single_variant_adopt_invalid')]);
        }

        return [$single, $adopt, collect([self::canonical(array_combine($typeIds, $adopt)) => $single])];
    }

    /**
     * Khoá tổ hợp không phụ thuộc thứ tự trục: "loại:giá trị|…" sắp theo id loại.
     *
     * @param  array<int, int>  $valueByType
     */
    private static function canonical(array $valueByType): string
    {
        ksort($valueByType);

        return implode('|', array_map(fn (int $type, int $value): string => "{$type}:{$value}", array_keys($valueByType), $valueByType));
    }

    /**
     * @return array<string, VariantFieldProvider>
     */
    public function providers(): array
    {
        return $this->extensions->implementations(VariantFieldProvider::TAG, VariantFieldProvider::class);
    }

    /**
     * @return list<FieldDefinition>
     */
    private function fields(VariantFieldProvider $provider): array
    {
        return $this->extensions->call($provider, fn (): array => $provider->fields(), [], 'catalog.variant_fields.fields');
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, Variant>  $existing  khoá tổ hợp chuẩn => SKU
     * @param  array<string, VariantFieldProvider>  $providers  nhà cung cấp người lưu được sửa
     * @return array{0: list<array{option_type_id: int, value_ids: list<int>}>, 1: list<array{values: list<int>, enabled: bool, status: string, sku: string, barcode: string|null, weight_gram: int|null, fields: array<string, array<string, scalar|null>>}>}
     */
    private function validate(array $input, array $existing, array $providers): array
    {
        $rules = [
            'axes' => ['present', 'array', 'max:'.ProductOptions::MAX_AXES],
            'axes.*.option_type_id' => ['required', 'integer', Rule::exists('option_types', 'id')],
            'axes.*.value_ids' => ['required', 'array', 'min:1', 'max:100'],
            'axes.*.value_ids.*' => ['integer', 'distinct'],
            'cells' => ['present', 'array', 'max:1000'],
            'cells.*.values' => ['present', 'array'],
            'cells.*.values.*' => ['integer'],
            'cells.*.enabled' => ['required', 'boolean'],
            'cells.*.status' => ['required_if:cells.*.enabled,true', 'nullable', Rule::enum(VariantStatus::class)],
            'cells.*.sku' => ['required_if:cells.*.enabled,true', 'nullable', 'string', 'max:64', 'regex:'.self::SKU_PATTERN],
            'cells.*.barcode' => ['nullable', 'string', 'max:32', 'regex:'.self::BARCODE_PATTERN],
            'cells.*.weight_gram' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'cells.*.fields' => ['nullable', 'array'],
        ];
        $labels = [];
        foreach ($providers as $code => $provider) {
            foreach ($this->fields($provider) as $field) {
                $rules["cells.*.fields.{$code}.{$field->key}"] = array_map(fn (mixed $rule) => $rule === 'required' ? 'nullable' : $rule, $field->rules());
                $labels["cells.*.fields.{$code}.{$field->key}"] = $field->label;
            }
        }
        // SKU nhập tay: bỏ khoảng trắng, viết hoa trước khi kiểm tra dạng.
        $input['cells'] = array_map(fn (mixed $cell) => is_array($cell) && is_string($cell['sku'] ?? null) ? [...$cell, 'sku' => strtoupper(trim($cell['sku']))] : $cell, (array) ($input['cells'] ?? []));
        $data = Validator::make($input, $rules, [], $labels)->validate();

        $axes = array_map(fn (array $axis): array => ['option_type_id' => (int) $axis['option_type_id'], 'value_ids' => array_values(array_map('intval', $axis['value_ids']))], array_values($data['axes']));
        $typeIds = array_column($axes, 'option_type_id');
        if ($axes === [] && count($data['cells']) > 1) {
            throw ValidationException::withMessages(['cells' => __('catalog::messages.single_variant_one')]);
        }
        $cells = [];
        $seen = [];
        $errors = [];
        foreach ($data['cells'] as $index => $cell) {
            $values = array_values(array_map('intval', $cell['values']));
            $valid = count($values) === count($axes);
            foreach ($values as $position => $valueId) {
                $valid = $valid && in_array($valueId, $axes[$position]['value_ids'] ?? [], true);
            }
            if (! $valid) {
                $errors["cells.{$index}.values"] = __('catalog::messages.option_value_invalid');

                continue;
            }
            $key = self::canonical(array_combine($typeIds, $values));
            if (isset($seen[$key])) {
                $errors["cells.{$index}.values"] = __('catalog::messages.variant_cell_duplicate');
            }
            $seen[$key] = true;
            $cells[$index] = [
                'values' => $values, 'enabled' => (bool) $cell['enabled'],
                'status' => (string) ($cell['status'] ?? VariantStatus::Active->value), 'sku' => strtoupper(trim((string) ($cell['sku'] ?? ''))),
                'barcode' => ($barcode = trim((string) ($cell['barcode'] ?? ''))) === '' ? null : $barcode,
                'weight_gram' => isset($cell['weight_gram']) ? (int) $cell['weight_gram'] : null,
                // Chỉ giữ trường của nhà cung cấp người lưu được sửa: {"<provider>": {"<field>": giá trị}}.
                'fields' => array_intersect_key(array_filter((array) ($cell['fields'] ?? []), 'is_array'), $providers),
            ];
        }

        // SKU không trùng trong lưới và với SKU của sản phẩm khác.
        $skus = [];
        foreach ($cells as $index => $cell) {
            if (! $cell['enabled']) {
                continue;
            }
            if (isset($skus[$cell['sku']])) {
                $errors["cells.{$index}.sku"] = __('catalog::messages.sku_taken', ['sku' => $cell['sku']]);
            }
            $skus[$cell['sku']] = $existing[self::canonical(array_combine($typeIds, $cell['values']))]->id ?? 0;
        }
        $taken = $skus === [] ? collect() : Variant::query()->withoutGlobalScopes()->whereIn('sku', array_keys($skus))->pluck('id', 'sku');
        foreach ($cells as $index => $cell) {
            if ($cell['enabled'] && $taken->has($cell['sku']) && (int) $taken[$cell['sku']] !== $skus[$cell['sku']]) {
                $errors["cells.{$index}.sku"] = __('catalog::messages.sku_taken', ['sku' => $cell['sku']]);
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [$axes, $cells];
    }

    /**
     * Ô bị tắt: SKU đã phát sinh ở bất kỳ nhà cung cấp `VariantUsage` nào → ngừng bán; còn lại → nhà cung cấp dọn dữ liệu
     * phụ thuộc rồi xoá hẳn.
     *
     * @param  list<int>  $variantIds
     * @return array{0: int, 1: int} [đã xoá, đã ngừng bán]
     */
    private function remove(array $variantIds): array
    {
        if ($variantIds === []) {
            return [0, 0];
        }
        $usages = $this->extensions->implementations(VariantUsage::TAG, VariantUsage::class);
        $used = $this->usedVariantIds($variantIds);
        $keep = array_values(array_intersect($variantIds, $used));
        $delete = array_values(array_diff($variantIds, $used));

        Variant::query()->whereIn('id', $keep)->update(['status' => VariantStatus::Inactive]);
        if ($delete !== []) {
            foreach ($usages as $usage) {
                $usage->release($delete);
            }
            Variant::query()->whereIn('id', $delete)->delete();
        }

        return [count($delete), count($keep)];
    }
}
