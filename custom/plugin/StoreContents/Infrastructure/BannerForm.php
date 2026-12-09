<?php

declare(strict_types=1);

namespace Plugin\StoreContents\Infrastructure;

use Illuminate\Validation\ValidationException;
use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Shared\Support\StoreLocale;
use Plugin\StoreContents\Persistence\Banner;

/**
 * Phần form "Banner" trên form tạo/sửa danh mục / thương hiệu / bộ sưu tập (adminFormSection) — cùng bản ghi với màn
 * hình quản lý banner Admin → Nội dung.
 */
final class BannerForm
{
    public const string KEY = 'banner';

    private const array TEXT_FIELDS = ['title', 'markdown', 'button_text'];

    /**
     * @param  'category'|'brand'|'collection'  $subjectType
     */
    public function __construct(private readonly string $subjectType, private readonly ExtraContent $content) {}

    /** @return list<FieldDefinition> */
    public function fields(): array
    {
        $fields = [
            FieldDefinition::bool('active', 'vani-store-contents::admin.banners_form.active', help: 'vani-store-contents::admin.banners_form.form_visibility'),
            FieldDefinition::media('desktop_media_id', 'vani-store-contents::admin.banners_form.desktop_image', help: 'vani-store-contents::admin.banners_form.suggested_1600_480'),
            FieldDefinition::media('mobile_media_id', 'vani-store-contents::admin.banners_form.mobile_image_optional', help: 'vani-store-contents::admin.banners_form.not_chosen_use_desktop_image'),
            FieldDefinition::string('button_url', 'vani-store-contents::admin.banners_form.button_link', help: 'vani-store-contents::admin.banners_form.store_path_https', max: 500),
        ];

        foreach (StoreLocale::supported() as $locale) {
            $language = strtoupper($locale);
            $fields[] = FieldDefinition::string(self::localizedKey('title', $locale), __('vani-store-contents::admin.banners_form.title')." ({$language})", max: 160);
            $fields[] = FieldDefinition::richText(self::localizedKey('markdown', $locale), __('vani-store-contents::admin.banners_form.short_text_markdown')." ({$language})", max: 1000);
            $fields[] = FieldDefinition::string(self::localizedKey('button_text', $locale), __('vani-store-contents::admin.banners_form.button_text')." ({$language})", max: 60);
        }

        return $fields;
    }

    /** @return array<string, bool|int|string|null> */
    public function load(int $subjectId): array
    {
        $banner = Banner::query()->where('subject_type', $this->subjectType)->where('subject_id', $subjectId)->first();
        $values = $this->values($banner);
        foreach ($this->content->bannerEditorContent($banner->content ?? []) as $locale => $texts) {
            $values[self::localizedKey('markdown', $locale)] = $texts['markdown'] ?? null;
        }

        return $values;
    }

    /** @param array<string, mixed> $input */
    public function save(int $subjectId, array $input): void
    {
        if ($input === []) {
            return;
        }

        $banner = Banner::query()->where('subject_type', $this->subjectType)->where('subject_id', $subjectId)->first();
        $current = $this->values($banner);
        $values = array_replace($current, $input);
        if ($values === $current || ($banner === null && ! collect($values)->except('active')->contains(fn (mixed $value): bool => filled($value)))) {
            return;
        }

        $localized = [];
        foreach (StoreLocale::supported() as $locale) {
            foreach (self::TEXT_FIELDS as $field) {
                $localized[$locale][$field] = $values[self::localizedKey($field, $locale)];
            }
        }

        try {
            $this->content->saveBanner($banner, $this->subjectType, $subjectId, [
                'content' => $localized,
                'button_url' => $values['button_url'],
                'desktop_media_id' => isset($values['desktop_media_id']) ? (int) $values['desktop_media_id'] : null,
                'mobile_media_id' => isset($values['mobile_media_id']) ? (int) $values['mobile_media_id'] : null,
                'active' => (bool) $values['active'],
            ]);
        } catch (ValidationException $exception) {
            $errors = collect($exception->errors())->mapWithKeys(fn (array $errors, string $field): array => [
                ($field === 'subject_id' ? 'business' : 'extensions.vani-store-contents.'.self::KEY.'.'.$field) => $errors,
            ]);

            throw ValidationException::withMessages($errors->all());
        }
    }

    /** @return array<string, bool|int|string|null> */
    private function values(?Banner $banner): array
    {
        $values = [
            'active' => $banner->active ?? false,
            'button_url' => $banner?->button_url,
            'desktop_media_id' => $banner?->desktop_media_id,
            'mobile_media_id' => $banner?->mobile_media_id,
        ];
        foreach (StoreLocale::supported() as $locale) {
            foreach (self::TEXT_FIELDS as $field) {
                $values[self::localizedKey($field, $locale)] = $banner->content[$locale][$field] ?? null;
            }
        }

        return $values;
    }

    private static function localizedKey(string $field, string $locale): string
    {
        return $field.'_'.strtolower(str_replace('-', '_', $locale));
    }
}
