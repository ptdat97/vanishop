<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Collections;

use Closure;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Domain\ProductStatus;
use Modules\Catalog\Persistence\Models\Product;
use Modules\Catalog\Persistence\Models\ProductCollection;
use Modules\Shared\Contracts\PageCacheInvalidator;
use Modules\Shared\Support\StoreCurrency;

/**
 * Điều kiện của bộ sưu tập tự động và thành viên `collection_product` tính từ đó.
 *
 * Điều kiện đánh giá trên read model trang danh sách (`product_listing` + `product_facet_values`) — cùng dữ liệu với bộ lọc
 * Admin/storefront, nên "Đầm" gồm cả danh mục con, "màu đen" theo nhóm màu như khách lọc:
 * - `category` / `brand` / `attribute` (giá trị thuộc tính) / `option` (mã lọc của tuỳ chọn): khớp bất kỳ giá trị đã chọn;
 * - `new_within_days`: sản phẩm tạo trong N ngày gần nhất (lệnh hằng ngày cập nhật — `vani:catalog:refresh-collections`);
 * - `price`: giá bán thấp nhất khách vãng lai thấy lúc này (`product_listing_prices`, tiền tệ cửa hàng, Pricing ghi — gồm sale/chiến dịch đang chạy)
 *   trong khoảng `min`–`max` (đơn vị nhỏ nhất, bỏ trống một đầu được); sản phẩm chưa có giá không khớp;
 * - `match`: `all` = khớp mọi điều kiện, `any` = khớp ít nhất một;
 * - `in_stock_only`: chỉ sản phẩm còn hàng (mặc định giữ cả sản phẩm hết hàng — bộ sưu tập không nhảy theo tồn);
 * - `include` / `exclude`: id sản phẩm thêm/loại bằng tay, ưu tiên hơn điều kiện.
 * Chỉ sản phẩm `active` khớp điều kiện; sản phẩm thêm tay vào được như bộ sưu tập thủ công (storefront vẫn ẩn bản nháp).
 *
 * @phpstan-type Condition array{type: string, ids?: list<int>, attribute_id?: int, option_type_id?: int, tokens?: list<string>, days?: int, min?: int|null, max?: int|null}
 * @phpstan-type Rules array{match: string, conditions: list<Condition>, in_stock_only: bool, include: list<int>, exclude: list<int>}
 */
final class CollectionRules
{
    public const array TYPES = ['category', 'brand', 'attribute', 'option', 'new_within_days', 'price'];

    /** Số sản phẩm thêm/loại tay tối đa mỗi bộ sưu tập. */
    public const int MAX_MANUAL = 500;

    public function __construct(private readonly PageCacheInvalidator $cache) {}

    /**
     * Điều kiện từ form (đã qua validation hình dạng): kiểm id còn tồn tại, đổi mã sản phẩm thêm/loại thành id.
     *
     * @param  array<string, mixed>  $input
     * @return Rules
     *
     * @throws ValidationException
     */
    public function fromInput(array $input): array
    {
        $conditions = [];
        $errors = [];
        foreach (array_values((array) ($input['conditions'] ?? [])) as $index => $raw) {
            $condition = $this->condition((array) $raw);
            if ($condition === null) {
                $errors["rules.conditions.{$index}"] = __('catalog::messages.collection_condition_invalid');

                continue;
            }
            $conditions[] = $condition;
        }
        if ($conditions === [] && $errors === []) {
            $errors['rules'] = __('catalog::messages.collection_rules_required');
        }

        $include = $this->productIds((string) ($input['include'] ?? ''), 'rules.include', $errors);
        $exclude = $this->productIds((string) ($input['exclude'] ?? ''), 'rules.exclude', $errors);
        if (($both = array_intersect($include, $exclude)) !== []) {
            $errors['rules.exclude'] = __('catalog::messages.collection_include_exclude_overlap', ['codes' => implode(', ', Product::query()->whereKey($both)->orderBy('product_code')->pluck('product_code')->all())]);
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'match' => ($input['match'] ?? 'all') === 'any' ? 'any' : 'all',
            'conditions' => $conditions,
            'in_stock_only' => (bool) ($input['in_stock_only'] ?? false),
            'include' => $include,
            'exclude' => $exclude,
        ];
    }

    /**
     * Mã sản phẩm thêm/loại tay của bộ sưu tập cho form (mỗi dòng một mã).
     *
     * @param  Rules  $rules
     * @return array{include: string, exclude: string}
     */
    public function manualCodes(array $rules): array
    {
        $codes = Product::query()->whereKey([...$rules['include'], ...$rules['exclude']])->pluck('product_code', 'id');
        $text = fn (array $ids): string => implode("\n", array_values(array_filter(array_map(fn (int $id): ?string => $codes[$id] ?? null, $ids))));

        return ['include' => $text($rules['include']), 'exclude' => $text($rules['exclude'])];
    }

    /**
     * @param  Rules  $rules
     * @return array{total: int, products: list<array{code: string, name: string|null}>}
     */
    public function preview(array $rules): array
    {
        $ids = $this->memberIds($rules);

        return [
            'total' => count($ids),
            'products' => Product::query()->whereKey($ids)->with('translations')->orderBy('product_code')->limit(20)->get()
                ->map(fn (Product $product): array => ['code' => $product->product_code, 'name' => $product->translate('name')])->all(),
        ];
    }

    /** Trường đổi làm mọi bộ sưu tập phải xét lại sản phẩm (trạng thái — chỉ sản phẩm active khớp; sản phẩm mới dựng). */
    public const string ANY_FIELD = '*';

    /**
     * Dựng lại thành viên của các bộ sưu tập tự động cho các sản phẩm vừa đổi — chỉ bộ sưu tập có điều kiện dùng trường đã
     * đổi của sản phẩm (xem {@see self::fields()}); sửa tên, mô tả, ảnh… không chạm bộ sưu tập nào. Gọi sau khi facet của
     * sản phẩm đã ghi.
     *
     * @param  array<int, list<string>>  $changedFields  product id => trường đổi (`ANY_FIELD` = xét mọi bộ sưu tập)
     * @return list<int> sản phẩm vào/ra
     */
    public function refreshChanged(array $changedFields): array
    {
        $changedFields = array_filter($changedFields, fn (array $fields): bool => $fields !== []);
        if ($changedFields === []) {
            return [];
        }
        $collections = ProductCollection::query()->whereNotNull('rules')->orderBy('id')->sharedLock()->get(['id', 'rules']);
        $optionCodes = $this->optionCodes($collections->pluck('rules')->all());

        $touched = [];
        foreach ($collections as $collection) {
            $uses = array_flip([self::ANY_FIELD, ...self::fields($collection->rules, $optionCodes)]);
            $productIds = array_keys(array_filter($changedFields, fn (array $fields): bool => array_intersect_key(array_flip($fields), $uses) !== []));
            if ($productIds !== []) {
                $touched = [...$touched, ...$this->refresh($collection, $productIds)];
            }
        }

        return array_values(array_unique($touched));
    }

    /**
     * Trường dữ liệu sản phẩm điều kiện của bộ sưu tập đọc: `category`, `brand`, `attribute:{id}`, `option:{mã loại}` (tên
     * facet), `created_at`, `price` (giá bán), `stock` (còn hàng).
     *
     * @param  Rules  $rules
     * @param  array<int, string>  $optionCodes  id loại tuỳ chọn => mã
     * @return list<string>
     */
    public static function fields(array $rules, array $optionCodes): array
    {
        $fields = $rules['in_stock_only'] ? ['stock'] : [];
        foreach ($rules['conditions'] as $condition) {
            $fields[] = match ($condition['type']) {
                'attribute' => 'attribute:'.($condition['attribute_id'] ?? 0),
                'option' => 'option:'.($optionCodes[$condition['option_type_id'] ?? 0] ?? ''),
                'new_within_days' => 'created_at',
                default => $condition['type'],
            };
        }

        return array_values(array_unique($fields));
    }

    /**
     * @param  list<Rules|null>  $rulesList
     * @return array<int, string>
     */
    private function optionCodes(array $rulesList): array
    {
        $typeIds = [];
        foreach ($rulesList as $rules) {
            foreach ($rules['conditions'] ?? [] as $condition) {
                if ($condition['type'] === 'option') {
                    $typeIds[] = (int) ($condition['option_type_id'] ?? 0);
                }
            }
        }

        return $typeIds === [] ? [] : DB::table('option_types')->whereIn('id', array_unique($typeIds))->pluck('code', 'id')->map(fn (mixed $code): string => (string) $code)->all();
    }

    /**
     * @param  list<int>|null  $productIds  null = cả bộ sưu tập
     * @return list<int> sản phẩm vào/ra
     */
    public function refresh(ProductCollection $collection, ?array $productIds = null): array
    {
        if ($collection->rules === null) {
            return [];
        }

        $scope = DB::table('collection_product')->where('collection_id', $collection->id)
            ->when($productIds !== null, fn (Builder $pivot) => $pivot->whereIntegerInRaw('product_id', $productIds));
        $before = $scope->pluck('product_id')->map('intval')->all();
        $matching = $this->memberIds($collection->rules, $productIds);

        $removed = array_values(array_diff($before, $matching));
        $added = array_values(array_diff($matching, $before));
        if ($removed !== []) {
            $scope->whereIntegerInRaw('product_id', $removed)->delete();
        }
        foreach (array_chunk($added, 500) as $batch) {
            DB::table('collection_product')->insertOrIgnore(array_map(fn (int $id): array => [
                'collection_id' => $collection->id, 'product_id' => $id, 'position' => 0,
            ], $batch));
        }

        if ($added !== [] || $removed !== []) {
            $this->cache->invalidate('collection:'.$collection->id);
        }

        return [...$added, ...$removed];
    }

    /**
     * Bộ sưu tập có điều kiện theo thời gian (`new_within_days`) — lệnh hằng ngày dựng lại.
     *
     * @param  array<string, mixed>  $rules
     */
    public static function usesTime(array $rules): bool
    {
        return in_array('new_within_days', array_column($rules['conditions'] ?? [], 'type'), true);
    }

    /**
     * Danh mục sắp xoá: gỡ khỏi điều kiện (xem {@see self::release()}).
     *
     * @return list<int>
     */
    public function releaseCategory(int $categoryId): array
    {
        return $this->release('category', fn (array $condition): array => $this->without($condition, 'ids', $categoryId), 'category');
    }

    /**
     * Thương hiệu sắp xoá.
     *
     * @return list<int>
     */
    public function releaseBrand(int $brandId): array
    {
        return $this->release('brand', fn (array $condition): array => $this->without($condition, 'ids', $brandId), 'brand');
    }

    /**
     * Giá trị thuộc tính sắp xoá (cả thuộc tính: mọi giá trị).
     *
     * @param  list<int>  $valueIds
     * @return list<int>
     */
    public function releaseAttributeValues(int $attributeId, array $valueIds): array
    {
        return $this->release('attribute', fn (array $condition): array => ($condition['attribute_id'] ?? null) === $attributeId
            ? [...$condition, 'ids' => array_values(array_diff($condition['ids'] ?? [], $valueIds))] : $condition, 'attribute');
    }

    /**
     * Mã lọc của loại tuỳ chọn đổi (đổi mã/nhóm màu, đổi kiểu hiển thị của loại, xoá giá trị): mã không còn giá trị nào
     * mang được thay bằng mã mới của các giá trị từng mang nó, hoặc gỡ khi không còn (xem {@see self::release()}).
     *
     * @param  array<string, list<string>>  $mapping  mã cũ đã biến mất => mã mới thay thế (rỗng = gỡ)
     * @return list<int>
     */
    public function retokenOption(int $optionTypeId, array $mapping, string $errorKey): array
    {
        if ($mapping === []) {
            return [];
        }

        return $this->release('option', function (array $condition) use ($optionTypeId, $mapping): array {
            if (($condition['option_type_id'] ?? null) !== $optionTypeId) {
                return $condition;
            }
            $tokens = [];
            foreach ($condition['tokens'] ?? [] as $token) {
                array_push($tokens, ...($mapping[$token] ?? [$token]));
            }
            $tokens = array_values(array_unique($tokens));
            sort($tokens);

            return [...$condition, 'tokens' => $tokens];
        }, $errorKey);
    }

    /**
     * Loại tuỳ chọn sắp xoá.
     *
     * @return list<int>
     */
    public function releaseOptionType(int $optionTypeId): array
    {
        return $this->release('option', fn (array $condition): array => ($condition['option_type_id'] ?? null) === $optionTypeId
            ? [...$condition, 'tokens' => []] : $condition, 'option_type');
    }

    /**
     * Gỡ giá trị sắp bị xoá khỏi điều kiện của bộ sưu tập tự động và cập nhật thành viên. Không gỡ được khi điều kiện chỉ còn
     * giá trị đó — bộ sưu tập sẽ âm thầm nới ra (vd. chỉ còn điều kiện thương hiệu) — nên báo nhân viên sửa bộ sưu tập trước.
     * Gọi trong transaction của thao tác xoá.
     *
     * @param  Closure(Condition): Condition  $prune
     * @return list<int> sản phẩm vào/ra bộ sưu tập (cần dựng lại read model)
     */
    private function release(string $type, Closure $prune, string $errorKey): array
    {
        $changed = [];
        $blocking = [];
        foreach (ProductCollection::query()->whereNotNull('rules')->orderBy('id')->lockForUpdate()->get() as $collection) {
            $rules = $collection->rules;
            $conditions = [];
            $dirty = false;
            foreach ($rules['conditions'] as $condition) {
                $pruned = $condition['type'] === $type ? $prune($condition) : $condition;
                if ($pruned !== $condition) {
                    $dirty = true;
                    if (($pruned['ids'] ?? $pruned['tokens'] ?? null) === []) {
                        $blocking[$collection->id] = $collection->translate('name') ?? $collection->slug;
                    }
                }
                $conditions[] = $pruned;
            }
            if ($dirty) {
                $changed[] = [$collection, [...$rules, 'conditions' => $conditions]];
            }
        }
        if ($blocking !== []) {
            throw ValidationException::withMessages([$errorKey => __('catalog::messages.used_by_collection_rules', ['collections' => implode(', ', $blocking)])]);
        }

        $touched = [];
        foreach ($changed as [$collection, $rules]) {
            $collection->forceFill(['rules' => $rules, 'lock_version' => $collection->lock_version + 1])->save();
            $touched = [...$touched, ...$this->refresh($collection)];
        }

        return array_values(array_unique($touched));
    }

    /**
     * @param  Condition  $condition
     * @return Condition
     */
    private function without(array $condition, string $key, int $id): array
    {
        return [...$condition, $key => array_values(array_filter($condition[$key] ?? [], fn (int $value): bool => $value !== $id))];
    }

    /**
     * Id thành viên: khớp điều kiện (sản phẩm active) + thêm tay − loại tay.
     *
     * @param  Rules  $rules
     * @param  list<int>|null  $productIds  chỉ xét các sản phẩm này
     * @return list<int>
     */
    private function memberIds(array $rules, ?array $productIds = null): array
    {
        $matching = $this->matching($rules)
            ->when($productIds !== null, fn (Builder $query) => $query->whereIntegerInRaw('pl.product_id', $productIds))
            ->pluck('pl.product_id')->map('intval')->all();
        $include = $rules['include'];
        if ($include !== []) {
            // Thêm tay: sản phẩm còn tồn tại (đã xoá thì bỏ qua).
            $include = DB::table('products')->whereIntegerInRaw('id', $productIds === null ? $include : array_values(array_intersect($include, $productIds)))
                ->pluck('id')->map('intval')->all();
        }

        $ids = array_values(array_diff(array_unique([...$matching, ...$include]), $rules['exclude']));
        sort($ids);

        return $ids;
    }

    /**
     * @param  Rules  $rules
     */
    private function matching(array $rules): Builder
    {
        $optionCodes = DB::table('option_types')->whereIn('id', array_column(array_filter($rules['conditions'], fn (array $condition): bool => $condition['type'] === 'option'), 'option_type_id'))
            ->pluck('code', 'id');
        $any = $rules['match'] === 'any';

        return DB::table('product_listing as pl')
            ->where('pl.status', ProductStatus::Active->value)
            ->when($rules['in_stock_only'], fn (Builder $query) => $query->where('pl.in_stock', true))
            ->where(function (Builder $query) use ($rules, $optionCodes, $any): void {
                foreach ($rules['conditions'] as $condition) {
                    $query->{$any ? 'orWhere' : 'where'}(fn (Builder $inner) => $this->applyCondition($inner, $condition, $optionCodes->all()));
                }
            });
    }

    /**
     * @param  Condition  $condition
     * @param  array<int, string>  $optionCodes
     */
    private function applyCondition(Builder $query, array $condition, array $optionCodes): void
    {
        $facet = fn (string $name, array $tokens) => $query->whereExists(fn (Builder $exists) => $exists->selectRaw('1')->from('product_facet_values as f')
            ->whereColumn('f.product_id', 'pl.product_id')->where('f.facet', $name)->whereIn('f.token', array_map('strval', $tokens)));

        match ($condition['type']) {
            // Facet danh mục lưu cả danh mục cha: chọn "Đầm" khớp sản phẩm của "Đầm maxi".
            'category' => $facet('category', $condition['ids'] ?? []),
            'brand' => $query->whereIntegerInRaw('pl.brand_id', $condition['ids'] ?? []),
            'attribute' => $facet('attribute:'.($condition['attribute_id'] ?? 0), $condition['ids'] ?? []),
            'option' => $facet('option:'.($optionCodes[$condition['option_type_id'] ?? 0] ?? ''), $condition['tokens'] ?? []),
            'new_within_days' => $query->where('pl.created_at', '>=', now()->subDays((int) ($condition['days'] ?? 0))),
            // Theo giá ở tiền tệ cửa hàng: bộ sưu tập giống nhau ở mọi thị trường (ADR-061).
            'price' => $query->whereExists(fn (Builder $exists) => $exists->selectRaw('1')->from('product_listing_prices as lp')
                ->whereColumn('lp.product_id', 'pl.product_id')->where('lp.currency_code', StoreCurrency::code())
                ->when(($condition['min'] ?? null) !== null, fn (Builder $inner) => $inner->where('lp.sale_price_min', '>=', $condition['min']))
                ->when(($condition['max'] ?? null) !== null, fn (Builder $inner) => $inner->where('lp.sale_price_min', '<=', $condition['max']))),
            default => $query->whereRaw('1 = 0'),
        };
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return Condition|null
     */
    private function condition(array $raw): ?array
    {
        $ids = array_values(array_unique(array_map('intval', array_filter((array) ($raw['ids'] ?? []), 'is_numeric'))));
        sort($ids);

        return match ($raw['type'] ?? null) {
            'category' => $ids !== [] && DB::table('categories')->whereIn('id', $ids)->count() === count($ids) ? ['type' => 'category', 'ids' => $ids] : null,
            'brand' => $ids !== [] && DB::table('brands')->whereIn('id', $ids)->count() === count($ids) ? ['type' => 'brand', 'ids' => $ids] : null,
            'attribute' => $ids !== [] && DB::table('attribute_values')->where('attribute_id', (int) ($raw['attribute_id'] ?? 0))->whereIn('id', $ids)->count() === count($ids)
                ? ['type' => 'attribute', 'attribute_id' => (int) $raw['attribute_id'], 'ids' => $ids] : null,
            'option' => $this->optionCondition($raw),
            'price' => $this->priceCondition($raw),
            'new_within_days' => is_numeric($raw['days'] ?? null) && (int) $raw['days'] >= 1 && (int) $raw['days'] <= 365
                ? ['type' => 'new_within_days', 'days' => (int) $raw['days']] : null,
            default => null,
        };
    }

    /**
     * Khoảng giá: ít nhất một đầu, không âm, `min` ≤ `max`.
     *
     * @param  array<string, mixed>  $raw
     * @return Condition|null
     */
    private function priceCondition(array $raw): ?array
    {
        $bound = fn (string $key): ?int => is_numeric($raw[$key] ?? null) && (int) $raw[$key] >= 0 ? (int) $raw[$key] : null;
        [$min, $max] = [$bound('min'), $bound('max')];
        if (($min === null && $max === null) || ($min !== null && $max !== null && $min > $max)) {
            return null;
        }

        return ['type' => 'price', 'min' => $min, 'max' => $max];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return Condition|null
     */
    private function optionCondition(array $raw): ?array
    {
        $typeId = (int) ($raw['option_type_id'] ?? 0);
        $tokens = array_values(array_unique(array_filter(array_map('strval', (array) ($raw['tokens'] ?? [])), fn (string $token): bool => $token !== '')));
        sort($tokens);
        $known = DB::table('option_values')->where('option_type_id', $typeId)->whereIn('filter_token', $tokens)->distinct()->count('filter_token');

        return $tokens !== [] && $known === count($tokens) ? ['type' => 'option', 'option_type_id' => $typeId, 'tokens' => $tokens] : null;
    }

    /**
     * @param  array<string, array<mixed>|string>  $errors  thông báo theo khoá (`__()` có thể trả mảng)
     * @return list<int>
     */
    private function productIds(string $text, string $key, array &$errors): array
    {
        $codes = array_values(array_unique(array_filter(array_map('trim', preg_split('/[\s,;]+/', $text) ?: []), fn (string $code): bool => $code !== '')));
        if ($codes === []) {
            return [];
        }
        if (count($codes) > self::MAX_MANUAL) {
            $errors[$key] = __('catalog::messages.collection_manual_too_many', ['max' => self::MAX_MANUAL]);

            return [];
        }
        $found = Product::query()->whereIn('product_code', $codes)->pluck('id', 'product_code');
        $missing = array_values(array_diff($codes, $found->keys()->all()));
        if ($missing !== []) {
            $errors[$key] = __('catalog::messages.product_codes_not_found', ['codes' => implode(', ', $missing)]);
        }
        $ids = $found->values()->map('intval')->all();
        sort($ids);

        return $ids;
    }
}
