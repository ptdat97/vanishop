<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Requests\Admin;

use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Catalog\Application\Collections\CollectionRules;
use Modules\Catalog\Persistence\Models\ProductCollection;
use Modules\Shared\Contracts\RichText;
use Modules\Shared\Support\StoreLocale;

final class CollectionRequest extends FormRequest
{
    use AuthorizesCatalogManage;
    use ValidatesLocalizedSlugs;

    /** Mốc giá lớn nhất của điều kiện khoảng giá (đơn vị nhỏ nhất) — bằng giới hạn số tiền của bảng giá. */
    private const int MAX_PRICE = 1_000_000_000_000;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $collection = $this->route('collection');

        return [
            'slug' => ['required', 'string', 'max:128', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('collections', 'slug')->ignore($collection instanceof ProductCollection ? $collection->id : null)],
            'status' => ['required', Rule::in(['active', 'hidden'])],
            'position' => ['required', 'integer', 'min:0'],
            'image_media_id' => ['nullable', 'integer', 'required_with:image_mobile_media_id', Rule::exists('media', 'id')
                ->where(fn (Builder $query) => $query->when($this->filled('image_mobile_media_id'), fn (Builder $query) => $query->where('mime_type', 'like', 'image/%')))],
            'image_mobile_media_id' => ['nullable', 'integer', Rule::exists('media', 'id')->where(fn (Builder $query) => $query->where('mime_type', 'like', 'image/%'))],
            // Khoá lạc quan khi sửa: hai người sửa cùng bộ sưu tập → người lưu sau được báo, không ghi đè im lặng.
            'lock_version' => [$collection instanceof ProductCollection ? 'required' : 'nullable', 'integer', 'min:0'],
            'translations.'.StoreLocale::default().'.name' => ['required', 'string', 'max:255'],
            'translations.*.name' => ['nullable', 'string', 'max:255'],
            'translations.*.description' => RichText::rules(5000),
            'translations.*.meta_title' => ['nullable', 'string', 'max:255'],
            'translations.*.meta_description' => ['nullable', 'string', 'max:512'],
            'product_codes' => ['nullable', 'string', 'max:20000'],
            ...self::membershipRules(),
            ...$this->localizedSlugRules('collections', 'collection_translations', 'collection_id', $collection instanceof ProductCollection ? $collection->id : null),
        ];
    }

    /**
     * @return array{slug: string, status: string, position: int, rules?: array<string, mixed>|null, image_media_id: int|null, image_mobile_media_id?: int|null, translations: array<string, array{name: string, description?: string|null, meta_title?: string|null, meta_description?: string|null}>}
     */
    public function toData(): array
    {
        return [
            'slug' => (string) $this->validated('slug'),
            'status' => (string) $this->validated('status'),
            'position' => (int) $this->validated('position'),
            ...($this->has('rules') ? ['rules' => $this->validated('rules') === null ? null : (array) $this->validated('rules')] : []),
            'image_media_id' => $this->validated('image_media_id') === null ? null : (int) $this->validated('image_media_id'),
            ...($this->has('image_mobile_media_id') ? ['image_mobile_media_id' => $this->validated('image_mobile_media_id') === null ? null : (int) $this->validated('image_mobile_media_id')] : []),
            'translations' => $this->normalizeLocalizedSlugs(array_filter(
                array_intersect_key((array) $this->validated('translations', []), array_flip(StoreLocale::supported())),
                fn (mixed $fields): bool => is_array($fields) && filled($fields['name'] ?? null),
            )),
        ];
    }

    /**
     * Hình dạng điều kiện bộ sưu tập tự động; id còn tồn tại và mã sản phẩm thêm/loại kiểm ở `CollectionRules::fromInput()`.
     *
     * @return array<string, mixed>
     */
    public static function membershipRules(bool $required = false): array
    {
        return [
            'rules' => [$required ? 'required' : 'nullable', 'array:match,conditions,in_stock_only,include,exclude'],
            'rules.match' => ['sometimes', Rule::in(['all', 'any'])],
            'rules.conditions' => ['required_with:rules', 'array', 'list', 'max:10'],
            'rules.conditions.*' => ['array:type,ids,attribute_id,option_type_id,tokens,days,min,max'],
            'rules.conditions.*.type' => ['required', Rule::in(CollectionRules::TYPES)],
            'rules.conditions.*.ids' => ['sometimes', 'array', 'list', 'max:50'],
            'rules.conditions.*.ids.*' => ['integer'],
            'rules.conditions.*.attribute_id' => ['sometimes', 'integer'],
            'rules.conditions.*.option_type_id' => ['sometimes', 'integer'],
            'rules.conditions.*.tokens' => ['sometimes', 'array', 'list', 'max:50'],
            'rules.conditions.*.tokens.*' => ['string', 'max:32'],
            'rules.conditions.*.days' => ['sometimes', 'integer', 'min:1', 'max:365'],
            'rules.conditions.*.min' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:'.self::MAX_PRICE],
            'rules.conditions.*.max' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:'.self::MAX_PRICE],
            'rules.in_stock_only' => ['sometimes', 'boolean'],
            'rules.include' => ['nullable', 'string', 'max:20000'],
            'rules.exclude' => ['nullable', 'string', 'max:20000'],
        ];
    }

    /**
     * Mỗi dòng (hoặc dấu phẩy) một mã sản phẩm, theo thứ tự hiển thị.
     *
     * @return list<string>
     */
    public function productCodes(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', (string) $this->validated('product_codes')) ?: [])));
    }
}
