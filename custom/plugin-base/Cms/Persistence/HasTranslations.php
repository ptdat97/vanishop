<?php

declare(strict_types=1);

namespace Plugin\Cms\Persistence;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Shared\Support\StoreLocale;

/**
 * Bản dịch theo ADR-038 §4–5: ngôn ngữ mặc định đọc cột của chính model và không truy vấn thêm; ngôn ngữ khác đọc
 * `plg_cms_translations`, chưa dịch thì dùng bản mặc định.
 *
 * @property string $slug
 * @property-read Collection<int, Translation> $translations
 */
trait HasTranslations
{
    public const string AREA_PAGE = 'page';

    public const string AREA_NEWS = 'news';

    /** `page` | `post` | `category`. */
    abstract public static function contentType(): string;

    public static function area(): string
    {
        return static::contentType() === 'page' ? self::AREA_PAGE : self::AREA_NEWS;
    }

    public static function bootHasTranslations(): void
    {
        static::deleted(fn (self $content) => $content->translations()->delete());
    }

    /**
     * @return HasMany<Translation, $this>
     */
    public function translations(): HasMany
    {
        return $this->hasMany(Translation::class, 'content_id')->where('content_type', static::contentType());
    }

    /**
     * Nạp sẵn chữ của ngôn ngữ cần hiển thị cho danh sách.
     *
     * @param  Builder<static>  $query
     */
    public function scopeWithTexts(Builder $query, string $locale): void
    {
        if ($locale !== StoreLocale::default()) {
            $query->with('translations');
        }
    }

    public function translation(string $locale): ?Translation
    {
        return $locale === StoreLocale::default() ? null : $this->translations->firstWhere('locale', $locale);
    }

    /** Chữ ở một ngôn ngữ. Đã dịch thì ô để trống là trống, không lấy lại chữ của ngôn ngữ mặc định. */
    public function text(string $field, string $locale): ?string
    {
        $translation = $this->translation($locale);

        return $translation === null ? $this->getAttribute($field) : $translation->getAttribute(static::translatedColumn($field));
    }

    public function slugIn(string $locale): string
    {
        return $this->translation($locale)->slug ?? $this->slug;
    }

    /**
     * Đường dẫn ở mọi ngôn ngữ đang bật; chưa dịch thì là đường dẫn gốc.
     *
     * @return array<string, string>
     */
    public function slugs(): array
    {
        $slugs = [];
        foreach (StoreLocale::supported() as $locale) {
            $slugs[$locale] = $this->slugIn($locale);
        }

        return $slugs;
    }

    /**
     * Ngôn ngữ có bản dịch, gồm ngôn ngữ mặc định.
     *
     * @return list<string>
     */
    public function translatedLocales(): array
    {
        return array_values(array_filter(StoreLocale::supported(), fn (string $locale): bool => $locale === StoreLocale::default() || $this->translation($locale) !== null));
    }

    /**
     * Tìm theo đường dẫn ở một ngôn ngữ: đường dẫn của bản dịch trước, rồi đường dẫn gốc.
     *
     * @param  Builder<static>  $query
     */
    public static function findBySlug(Builder $query, string $slug, string $locale): ?static
    {
        $translated = $locale === StoreLocale::default() ? null
            : (clone $query)->whereHas('translations', fn (Builder $translation) => $translation->where('locale', $locale)->where('slug', $slug))->first();

        return $translated ?? $query->where('slug', $slug)->first();
    }

    protected static function translatedColumn(string $field): string
    {
        return $field;
    }
}
