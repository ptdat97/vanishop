<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Shared\Contracts\RichText;
use Modules\Shared\Support\StoreLocale;

final class BrandRequest extends FormRequest
{
    use AuthorizesCatalogManage;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $brand = $this->route('brand');
        $ignore = $brand instanceof Brand ? $brand->id : null;

        return [
            'code' => ['required', 'string', 'max:32', 'regex:/^[A-Z0-9][A-Z0-9-]*$/', Rule::unique('brands', 'code')->ignore($ignore)],
            'slug' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('brands', 'slug')->ignore($ignore)],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => RichText::rules(5000),
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:512'],
            'translations.'.StoreLocale::default().'.name' => ['required_without:name', 'string', 'max:255'],
            'translations.*.name' => ['nullable', 'string', 'max:255'],
            'translations.*.description' => RichText::rules(5000),
            'translations.*.meta_title' => ['nullable', 'string', 'max:255'],
            'translations.*.meta_description' => ['nullable', 'string', 'max:512'],
            'logo_media_id' => ['nullable', 'integer', Rule::exists('media', 'id')],
            'status' => ['required', Rule::in([Brand::ACTIVE, Brand::HIDDEN])],
            'position' => ['required', 'integer', 'min:0'],
            // Khoá lạc quan khi sửa: hai người sửa cùng thương hiệu → người lưu sau được báo, không ghi đè im lặng.
            'lock_version' => [$brand instanceof Brand ? 'required' : 'nullable', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array{code: string, slug: string, translations: array<string, array{name: string, description?: string|null, meta_title?: string|null, meta_description?: string|null}>, logo_media_id: int|null, status: string, position: int}
     */
    public function toData(): array
    {
        $data = $this->validated();
        $translations = array_filter(
            array_intersect_key((array) ($data['translations'] ?? []), array_flip(StoreLocale::supported())),
            fn (mixed $translation): bool => is_array($translation) && filled($translation['name'] ?? null),
        );
        if ($translations === [] && isset($data['name'])) {
            $translations[StoreLocale::default()] = [
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'meta_title' => $data['meta_title'] ?? null,
                'meta_description' => $data['meta_description'] ?? null,
            ];
        }

        return [
            'code' => $data['code'],
            'slug' => $data['slug'],
            'translations' => $translations,
            'logo_media_id' => isset($data['logo_media_id']) ? (int) $data['logo_media_id'] : null,
            'status' => $data['status'],
            'position' => (int) $data['position'],
        ];
    }
}
