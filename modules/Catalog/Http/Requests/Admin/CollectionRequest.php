<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Requests\Admin;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Catalog\Persistence\Models\ProductCollection;
use Modules\Shared\Contracts\RichText;
use Modules\Shared\Support\StoreLocale;

final class CollectionRequest extends FormRequest
{
    use AuthorizesCatalogManage;
    use ValidatesLocalizedSlugs;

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
                ->where(fn ($query) => $query->when($this->filled('image_mobile_media_id'), fn ($query) => $query->where('mime_type', 'like', 'image/%')))],
            'image_mobile_media_id' => ['nullable', 'integer', Rule::exists('media', 'id')->where(fn ($query) => $query->where('mime_type', 'like', 'image/%'))],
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
     * @return array{slug: string, status: string, position: int, rules?: array{category_ids?: list<int>, brand_ids?: list<int>}|null, image_media_id: int|null, image_mobile_media_id?: int|null, translations: array<string, array{name: string, description?: string|null, meta_title?: string|null, meta_description?: string|null}>}
     */
    public function toData(): array
    {
        return [
            'slug' => (string) $this->validated('slug'),
            'status' => (string) $this->validated('status'),
            'position' => (int) $this->validated('position'),
            ...($this->has('rules') ? ['rules' => $this->validated('rules') === null ? null : self::normalizeRules($this->validated('rules'))] : []),
            'image_media_id' => $this->validated('image_media_id') === null ? null : (int) $this->validated('image_media_id'),
            ...($this->has('image_mobile_media_id') ? ['image_mobile_media_id' => $this->validated('image_mobile_media_id') === null ? null : (int) $this->validated('image_mobile_media_id')] : []),
            'translations' => $this->normalizeLocalizedSlugs(array_filter(
                array_intersect_key((array) $this->validated('translations', []), array_flip(StoreLocale::supported())),
                fn (mixed $fields): bool => is_array($fields) && filled($fields['name'] ?? null),
            )),
        ];
    }

    /** @return array<string, mixed> */
    public static function membershipRules(bool $required = false): array
    {
        return [
            'rules' => [$required ? 'required' : 'nullable', 'array:category_ids,brand_ids', static function (string $attribute, mixed $value, Closure $fail): void {
                if (is_array($value) && empty($value['category_ids']) && empty($value['brand_ids'])) {
                    $fail(__('catalog::messages.collection_rules_required'));
                }
            }],
            'rules.category_ids' => ['sometimes', 'array', 'list', 'max:50'],
            'rules.category_ids.*' => ['required', 'integer', 'distinct', Rule::exists('categories', 'id')],
            'rules.brand_ids' => ['sometimes', 'array', 'list', 'max:50'],
            'rules.brand_ids.*' => ['required', 'integer', 'distinct', Rule::exists('brands', 'id')],
        ];
    }

    /**
     * @param  array{category_ids?: list<int|string>, brand_ids?: list<int|string>}  $rules
     * @return array{category_ids: list<int>, brand_ids: list<int>}
     */
    public static function normalizeRules(array $rules): array
    {
        $categories = array_map('intval', $rules['category_ids'] ?? []);
        $brands = array_map('intval', $rules['brand_ids'] ?? []);
        sort($categories);
        sort($brands);

        return ['category_ids' => $categories, 'brand_ids' => $brands];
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
