<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Requests\Admin;

use DateTimeImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Modules\Catalog\Application\Products\ProductCustoms;
use Modules\Catalog\Application\Products\ProductIdentifiers;
use Modules\Catalog\Application\Products\ProductInput;
use Modules\Catalog\Application\Products\VariantImages;
use Modules\Catalog\Domain\ProductStatus;
use Modules\Catalog\Persistence\Models\Product;
use Modules\Shared\Contracts\RichText;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Support\Countries;
use Modules\Shared\Support\StoreLocale;

final class ProductRequest extends FormRequest
{
    use AuthorizesCatalogManage;
    use ValidatesLocalizedSlugs;

    /**
     * Bớt nhập tay: mã sản phẩm viết hoa (trống khi thêm mới → mã gợi ý); slug trống → theo tên (không trùng), slug gõ có
     * dấu/khoảng trắng → chuẩn hoá; chỉ chọn một danh mục mà chưa chọn danh mục chính → lấy danh mục đó.
     */
    protected function prepareForValidation(): void
    {
        $product = $this->route('product');
        $productId = $product instanceof Product ? $product->id : null;
        $code = strtoupper(trim((string) $this->input('product_code')));
        if ($code === '' && $productId === null) {
            $code = ProductIdentifiers::suggestProductCode($this->container->make(Settings::class));
        }
        $slug = Str::slug((string) $this->input('slug'));
        $categoryIds = array_values(array_filter((array) $this->input('category_ids', []), 'is_numeric'));

        if ($this->filled('customs.hs_code')) {
            // Mã HS hay viết có dấu chấm (6204.43.40): lưu chữ số.
            $this->merge(['customs' => [...(array) $this->input('customs'), 'hs_code' => str_replace(['.', ' '], '', (string) $this->input('customs.hs_code'))]]);
        }

        $this->merge([
            'product_code' => $code,
            'slug' => $slug !== '' ? $slug : ProductIdentifiers::uniqueSlug((string) $this->input('translations.'.StoreLocale::default().'.name'), $code, $productId),
            'primary_category_id' => $this->input('primary_category_id') ?? (count($categoryIds) === 1 ? (int) $categoryIds[0] : null),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $product = $this->route('product');
        $ignore = $product instanceof Product ? $product->id : null;

        return [
            'product_code' => ['required', 'string', 'max:64', 'regex:/^[A-Z0-9][A-Z0-9._-]*$/', Rule::unique('products', 'product_code')->ignore($ignore)],
            'slug' => ['required', 'string', 'max:160', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('products', 'slug')->ignore($ignore)],
            'status' => ['required', Rule::enum(ProductStatus::class)],
            'brand_id' => ['nullable', 'integer', 'exists:brands,id'],
            'published_from' => ['nullable', 'date'],
            'published_to' => ['nullable', 'date'],
            'lock_version' => [$product instanceof Product ? 'required' : 'nullable', 'integer', 'min:0'],
            'category_ids' => ['array', 'max:20'],
            'category_ids.*' => ['integer', 'distinct'],
            'primary_category_id' => ['nullable', 'integer'],
            'translations.'.StoreLocale::default().'.name' => ['required', 'string', 'max:255'],
            'translations.*.name' => ['nullable', 'string', 'max:255'],
            'translations.*.description' => RichText::rules(20000),
            'translations.*.care_instructions' => RichText::rules(5000),
            'translations.*.meta_title' => ['nullable', 'string', 'max:255'],
            'translations.*.meta_description' => ['nullable', 'string', 'max:512'],
            'attributes' => ['array'],
            'track_inventory' => ['sometimes', 'boolean'],
            'customs' => ['sometimes', 'array'],
            'customs.hs_code' => ['nullable', 'string', 'regex:/^\d{6,10}$/'],
            'customs.origin_country' => ['nullable', 'string', Rule::in(Countries::codes())],
            // In lên chứng từ hải quan nên chỉ nhận chữ không dấu.
            'customs.description' => ['nullable', 'string', 'max:255', 'ascii'],
            // Ảnh chọn khi thêm mới (Thư viện ảnh, theo thứ tự): gắn cho mọi SKU khi lưu lần đầu.
            'common_media_ids' => ['sometimes', 'array', 'list', 'max:'.VariantImages::MAX_IMAGES],
            'common_media_ids.*' => ['integer', 'min:1', 'distinct'],
            // Ảnh theo giá trị tuỳ chọn (thường là màu) chọn trong ma trận khi thêm mới: gắn cho mọi SKU mang giá trị đó.
            'variants.images' => ['sometimes', 'array', 'max:50'],
            'variants.images.*.value_id' => ['required', 'integer', 'distinct'],
            'variants.images.*.media_ids' => ['required', 'array', 'min:1', 'max:'.VariantImages::MAX_IMAGES],
            'variants.images.*.media_ids.*' => ['integer', 'distinct'],
            ...$this->localizedSlugRules('products', 'product_translations', 'product_id', $ignore),
        ];
    }

    public function toInput(): ProductInput
    {
        $translations = array_filter(
            array_intersect_key((array) $this->input('translations', []), array_flip(StoreLocale::supported())),
            fn (mixed $fields): bool => is_array($fields) && filled($fields['name'] ?? null),
        );

        return new ProductInput(
            productCode: (string) $this->validated('product_code'),
            slug: (string) $this->validated('slug'),
            status: ProductStatus::from((string) $this->validated('status')),
            translations: $this->normalizeLocalizedSlugs($translations),
            publishedFrom: $this->dateTimeInput('published_from'),
            publishedTo: $this->dateTimeInput('published_to'),
            categoryIds: array_map('intval', (array) $this->validated('category_ids', [])),
            primaryCategoryId: $this->validated('primary_category_id') === null ? null : (int) $this->validated('primary_category_id'),
            attributes: $this->attributeValues(),
            brandId: $this->validated('brand_id') === null ? null : (int) $this->validated('brand_id'),
            trackInventory: $this->has('track_inventory') ? $this->boolean('track_inventory') : null,
            commonMediaIds: $this->has('common_media_ids') ? array_map('intval', $this->validated('common_media_ids')) : null,
            customs: $this->has('customs') ? new ProductCustoms($this->validated('customs.hs_code'), $this->validated('customs.origin_country'), $this->validated('customs.description')) : null,
        );
    }

    /**
     * Chuẩn hoá giá trị thuộc tính từ form: số → int, mảng → list<int>, "true"/"false" → bool.
     *
     * @return array<int, mixed>
     */
    private function attributeValues(): array
    {
        $values = [];
        foreach ((array) $this->input('attributes', []) as $attributeId => $value) {
            $values[(int) $attributeId] = match (true) {
                is_array($value) => array_map('intval', array_values($value)),
                is_bool($value) => $value,
                is_int($value) => $value,
                is_string($value) && ctype_digit($value) => (int) $value,
                $value === null => null,
                default => (string) $value,
            };
        }

        return $values;
    }

    private function dateTimeInput(string $key): ?DateTimeImmutable
    {
        $value = $this->validated($key);

        return $value === null ? null : new DateTimeImmutable((string) $value);
    }
}
