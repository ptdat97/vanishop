<?php

declare(strict_types=1);

namespace Plugin\Cms\Infrastructure;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Contracts\RichText;
use Modules\Shared\Support\StoreLocale;
use Plugin\Cms\Persistence\Category;
use Plugin\Cms\Persistence\Page;
use Plugin\Cms\Persistence\Post;
use Plugin\Cms\Persistence\Translation;

/**
 * Bản dịch trong form Admin của trang, bài viết, chuyên mục: `translations.<ngôn ngữ>.{title,slug,excerpt,body,meta_title,meta_description}`.
 * Mọi ô trống = không có bản dịch.
 */
final class ContentTranslations
{
    private const array FIELDS = ['title', 'slug', 'excerpt', 'body', 'meta_title', 'meta_description'];

    /**
     * @return list<string>
     */
    public static function locales(): array
    {
        return array_values(array_diff(StoreLocale::supported(), [StoreLocale::default()]));
    }

    /**
     * @return array<string, array<string, string>>
     */
    public function forForm(Page|Post|Category|null $item): array
    {
        $forms = [];
        foreach (self::locales() as $locale) {
            $translation = $item?->translation($locale);
            foreach (self::FIELDS as $field) {
                $forms[$locale][$field] = (string) $translation?->getAttribute($field);
            }
            if ($forms[$locale]['body'] !== '' && ! $item instanceof Category) {
                $forms[$locale]['body'] = RichText::sanitize(app(Markdown::class)->html($forms[$locale]['body']));
            }
        }

        return $forms;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(Page|Post|Category $item): array
    {
        $rules = ['translations' => ['sometimes', 'array']];
        foreach (self::locales() as $locale) {
            $prefix = "translations.{$locale}";
            $rules += [
                "{$prefix}.title" => ['nullable', 'string', 'max:'.($item instanceof Category ? 120 : 200)],
                "{$prefix}.slug" => ['nullable', 'string', 'max:120', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                    Rule::unique('plg_cms_translations', 'slug')->where('area', $item::area())->where('locale', $locale)
                        ->where(fn (QueryBuilder $query) => $query->whereNot(fn (QueryBuilder $own) => $own->where('content_type', $item::contentType())->where('content_id', $item->id ?? 0)))],
                "{$prefix}.excerpt" => ['nullable', 'string', 'max:500'],
                "{$prefix}.body" => RichText::rules($item instanceof Category ? 500 : 200000),
                "{$prefix}.meta_title" => ['nullable', 'string', 'max:200'],
                "{$prefix}.meta_description" => ['nullable', 'string', 'max:300'],
            ];
        }

        return $rules;
    }

    /**
     * Chuẩn hoá dữ liệu đã qua rules(). null = form không gửi bản dịch, giữ nguyên bản đang có.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, array<string, string|null>|null>|null ngôn ngữ => các cột, null = xoá bản dịch
     */
    public function validated(Page|Post|Category $item, array $data): ?array
    {
        $this->assertBaseSlugFree($item, (string) $data['slug']);
        if (! array_key_exists('translations', $data)) {
            return null;
        }

        $normalized = [];
        $errors = [];
        foreach (self::locales() as $locale) {
            $fields = [];
            foreach (self::FIELDS as $field) {
                $value = trim((string) ($data['translations'][$locale][$field] ?? ''));
                $fields[$field] = $value === '' ? null : $value;
            }
            if ($fields['body'] !== null) {
                $body = $item instanceof Category ? RichText::sanitize($fields['body']) : Markdown::stored($fields['body']);
                // Trình soạn thảo để trống vẫn gửi thẻ rỗng (`<p></p>`).
                $fields['body'] = preg_replace('/[\s\x{00A0}]+/u', '', html_entity_decode(strip_tags($body, '<img>'))) === '' ? null : $body;
            }
            if (array_filter($fields) === []) {
                $normalized[$locale] = null;

                continue;
            }
            // Không lấy phần còn thiếu từ ngôn ngữ mặc định: trang trộn hai ngôn ngữ vẫn được máy tìm kiếm lập chỉ mục.
            if ($fields['title'] === null) {
                $errors["translations.{$locale}.title"] = __('vani-cms::texts.translations.title_required');
            }
            if ($fields['body'] === null && ! $item instanceof Category) {
                $errors["translations.{$locale}.body"] = __('vani-cms::texts.translations.body_required');
            }
            if ($fields['slug'] !== null && $this->baseSlugTaken($item, $fields['slug'])) {
                $errors["translations.{$locale}.slug"] = __('vani-cms::texts.translations.slug_taken');
            }
            $normalized[$locale] = $fields;
        }

        return $errors === [] ? $normalized : throw ValidationException::withMessages($errors);
    }

    /**
     * Gọi trong transaction lưu nội dung gốc.
     *
     * @param  array<string, array<string, string|null>|null>|null  $translations
     * @return list<string> nội dung của mọi bản dịch, để khai báo ảnh đang dùng
     */
    public function save(Page|Post|Category $item, ?array $translations): array
    {
        foreach ($translations ?? [] as $locale => $fields) {
            $existing = $item->translations()->where('locale', $locale)->first();
            if ($fields === null) {
                $existing?->delete();

                continue;
            }
            ($existing ?? new Translation(['content_type' => $item::contentType(), 'content_id' => $item->id, 'locale' => $locale]))
                ->fill([...$fields, 'area' => $item::area()])->save();
        }
        $item->unsetRelation('translations');

        return array_map(strval(...), array_values(array_filter($item->translations()->pluck('body')->all())));
    }

    /** Đường dẫn gốc cũng mở được dưới ngôn ngữ khác nên không được trùng đường dẫn bản dịch của nội dung khác. */
    private function assertBaseSlugFree(Page|Post|Category $item, string $slug): void
    {
        $taken = Translation::query()->where('area', $item::area())->where('slug', $slug)
            ->whereNot(fn (Builder $query) => $query->where('content_type', $item::contentType())->where('content_id', $item->id ?? 0))->exists();
        if ($taken) {
            throw ValidationException::withMessages(['slug' => __('vani-cms::texts.translations.slug_taken')]);
        }
    }

    private function baseSlugTaken(Page|Post|Category $item, string $slug): bool
    {
        foreach ($item instanceof Page ? [Page::class] : [Post::class, Category::class] as $model) {
            if ($model::query()->where('slug', $slug)->when($item::class === $model && $item->exists, fn (Builder $query) => $query->whereKeyNot($item->id))->exists()) {
                return true;
            }
        }

        return false;
    }
}
