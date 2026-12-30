<?php

declare(strict_types=1);

namespace Modules\Storefront\Application\Theme;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Contracts\MediaDirectory;
use Modules\Catalog\Contracts\MediaUrls;
use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Shared\Contracts\RichText;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Support\StoreLocale;

/**
 * Giá trị cấu hình đầu/chân trang… theo schema theme khai báo (reference-parity §3.16-3). Core không biết trường nào:
 * chỉ validate theo schema và đưa giá trị cho layout (`$themeSettings`). Trường dịch lưu `{locale: giá trị}`, đọc theo
 * ngôn ngữ trang, thiếu thì rơi về ngôn ngữ mặc định.
 */
final class ThemeSettings
{
    private const string SETTING = 'storefront.theme_settings.';

    /** Chủ sở hữu ảnh trong Thư viện ảnh (id = crc32 mã theme): ảnh đang dùng ở đây thì không xoá được. */
    public const string MEDIA_OWNER = 'storefront.theme';

    /** Logo và ảnh thay thế lưu ở cấu hình `core`: cùng chủ sở hữu (id = crc32 `namespace.key`) với cấu hình kiểu `media` của Catalog. */
    private const string BRANDING_MEDIA_OWNER = 'setting';

    /** @var array<string, string> Form key => system setting key. */
    private const array BRANDING_SETTINGS = [
        'admin_logo' => 'admin.logo',
        'storefront_logo' => 'storefront.logo',
        'placeholder_image' => 'storefront.placeholder_image',
    ];

    /** Bề rộng ảnh trả cho layout và API. */
    private const int IMAGE_WIDTH = 400;

    public function __construct(
        private readonly Themes $themes,
        private readonly Settings $settings,
        private readonly MediaUrls $mediaUrls,
        private readonly MediaDirectory $mediaDirectory,
    ) {}

    /**
     * @return array<string, ThemeSettingSection>
     */
    public function sections(): array
    {
        return $this->themes->settingsSchema()['sections'] ?? [];
    }

    /**
     * Giá trị đã lưu (trường dịch là mảng theo ngôn ngữ) — cho form Admin.
     *
     * @return array<string, array<string, mixed>>
     */
    public function stored(): array
    {
        $schema = $this->themes->settingsSchema();
        $stored = $schema === null ? null : $this->settings->get('core', self::SETTING.$schema['theme']);

        return is_array($stored) ? $stored : [];
    }

    /** @return array{admin_logo: int|null, storefront_logo: int|null, placeholder_image: int|null} */
    public function branding(): array
    {
        $branding = [];
        foreach (self::BRANDING_SETTINGS as $field => $key) {
            $value = $this->settings->get('core', $key);
            $branding[$field] = is_numeric($value) && (int) $value > 0 ? (int) $value : null;
        }

        return $branding;
    }

    /**
     * Giá trị cho layout theo ngôn ngữ: mọi trường của schema đều có khoá (chưa nhập = null, bool = false). Trường `media`: URL ảnh,
     * null khi ảnh không còn.
     *
     * @return array<string, array<string, mixed>>
     */
    public function values(string $locale): array
    {
        $stored = $this->stored();
        $values = [];
        foreach ($this->sections() as $code => $section) {
            foreach ($section->fields as $field) {
                $value = $stored[$code][$field->key] ?? null;
                if ($section->isTranslatable($field->key)) {
                    $value = is_array($value) ? (self::filled($value[$locale] ?? null) ? $value[$locale] : ($value[StoreLocale::default()] ?? null)) : null;
                }
                $values[$code][$field->key] = match ($field->type) {
                    'bool' => (bool) $value,
                    'media' => $value === null ? null : $this->mediaUrls->url((int) $value, self::IMAGE_WIDTH),
                    default => $value,
                };
            }
        }

        return $values;
    }

    /**
     * JSON Schema (draft 2020-12) của `GET /store` → `theme.settings` cho theme đang bật (0.5.171, G10): sinh từ `settings`
     * trong theme.json — cùng các section dùng cho form Admin và `values()`. Mỗi nhóm/trường đều có khoá (chưa nhập = null,
     * bool = false); trường dịch đã chọn theo ngôn ngữ của request. Chỉ dùng từ khoá chuẩn (client validate strict được).
     *
     * @return array{theme: string|null, schema: array<string, mixed>}
     */
    public function jsonSchema(): array
    {
        $settings = $this->themes->settingsSchema();
        $properties = [];
        foreach ($settings['sections'] ?? [] as $code => $section) {
            $fields = [];
            foreach ($section->fields as $field) {
                $fields[$field->key] = self::fieldSchema($field, $section->formats[$field->key] ?? null);
            }
            $properties[$code] = ['type' => 'object', 'title' => (string) __($section->label), 'required' => array_keys($fields), 'additionalProperties' => false, 'properties' => (object) $fields];
        }

        return ['theme' => $settings['theme'] ?? null, 'schema' => [
            '$schema' => 'https://json-schema.org/draft/2020-12/schema',
            'type' => 'object',
            'required' => array_keys($properties),
            'additionalProperties' => false,
            'properties' => (object) $properties,
        ]];
    }

    /**
     * @return array<string, mixed>
     */
    private static function fieldSchema(FieldDefinition $field, ?string $format): array
    {
        $schema = match ($field->type) {
            'string', 'text', 'rich_text' => ['type' => ['string', 'null'], 'maxLength' => $field->max] + match ($format) {
                'url' => ['format' => 'uri'],
                'email' => ['format' => 'email'],
                default => [],
            },
            'int', 'money', 'video' => ['type' => ['integer', 'null']],
            // Admin lưu id của Thư viện ảnh, API trả URL ảnh.
            'media' => ['type' => ['string', 'null']],
            'bool' => ['type' => 'boolean'],
            'select' => ['enum' => [...array_map('strval', array_keys($field->options)), null]],
            'date' => ['type' => ['string', 'null'], 'format' => 'date'],
            'repeater' => ['type' => ['array', 'null']],
            // FieldDefinition đã chặn kiểu ngoài TYPES lúc tạo; kiểu mới thêm vào TYPES phải có schema ở đây.
            default => throw new \LogicException("Kiểu trường [{$field->type}] chưa có JSON schema."),
        };

        return ['title' => (string) __($field->label)] + ($field->help === null ? [] : ['description' => (string) __($field->help)]) + $schema;
    }

    /**
     * Lưu theo schema: bỏ khoá lạ, validate từng trường (trường dịch: từng ngôn ngữ, chỉ ngôn ngữ mặc định theo `required`).
     * Lỗi có khoá `settings.<nhóm>.<trường>[.<ngôn ngữ>]`.
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $branding  id ảnh theo khoá của `BRANDING_SETTINGS`; khoá vắng mặt giữ nguyên
     *
     * @throws ValidationException
     */
    public function save(array $input, array $branding = []): void
    {
        $brandingRules = array_fill_keys(array_map(fn (string $field): string => "branding.{$field}", array_keys(self::BRANDING_SETTINGS)), ['nullable', 'integer']);
        $validatedBranding = Validator::make(['branding' => $branding], $brandingRules)->validate()['branding'] ?? [];
        $imageIds = array_values(array_unique(array_filter(array_map('intval', $validatedBranding))));
        $availableImages = $this->mediaDirectory->find($imageIds);
        $invalidImages = [];
        foreach ($validatedBranding as $field => $value) {
            if ($value === null) {
                continue;
            }

            $image = $availableImages[(int) $value] ?? null;
            if ($image === null || $image->isVideo()) {
                $invalidImages["branding.{$field}"] = __('storefront::messages.branding_image_invalid');
            }
        }
        if ($invalidImages !== []) {
            throw ValidationException::withMessages($invalidImages);
        }
        $schema = $this->themes->settingsSchema() ?? throw ValidationException::withMessages(['settings' => __('storefront::messages.theme_settings_none')]);

        $data = [];
        $rules = [];
        $clean = [];
        $images = [];
        foreach ($schema['sections'] as $code => $section) {
            foreach ($section->fields as $field) {
                $raw = $input[$code][$field->key] ?? null;
                if (! $section->isTranslatable($field->key)) {
                    $data[$code][$field->key] = $raw;
                    $rules["{$code}.{$field->key}"] = $section->rules($field);
                    $clean[$code][$field->key] = $this->cast($field, $raw);
                    if ($field->type === 'media') {
                        $images["{$code}.{$field->key}"] = $clean[$code][$field->key];
                    }

                    continue;
                }

                foreach (StoreLocale::supported() as $locale) {
                    $value = is_array($raw) ? ($raw[$locale] ?? null) : null;
                    $data[$code][$field->key][$locale] = $value;
                    $rules["{$code}.{$field->key}.{$locale}"] = $locale === StoreLocale::default() ? $section->rules($field) : self::optional($section->rules($field));
                    $clean[$code][$field->key][$locale] = $this->cast($field, $value);
                }
            }
        }

        $validator = Validator::make($data, $rules);
        if ($validator->fails()) {
            throw ValidationException::withMessages(collect($validator->errors()->messages())->mapWithKeys(fn (array $messages, string $key): array => ["settings.{$key}" => $messages])->all());
        }

        $this->settings->set('core', self::SETTING.$schema['theme'], $clean);
        foreach (self::BRANDING_SETTINGS as $field => $key) {
            if (array_key_exists($field, $validatedBranding)) {
                $mediaId = $validatedBranding[$field] === null ? null : (int) $validatedBranding[$field];
                $this->settings->set('core', $key, $mediaId);
                $this->mediaDirectory->syncUsages(self::BRANDING_MEDIA_OWNER, crc32("core.{$key}"), mb_substr($key, -32), $mediaId === null ? [] : [$mediaId]);
            }
        }
        foreach ($images as $role => $mediaId) {
            $this->mediaDirectory->syncUsages(self::MEDIA_OWNER, crc32($schema['theme']), mb_substr($role, -32), $mediaId === null ? [] : [$mediaId]);
        }
    }

    private function cast(FieldDefinition $field, mixed $value): mixed
    {
        return match ($field->type) {
            'bool' => filter_var($value, FILTER_VALIDATE_BOOL),
            'int', 'money', 'media' => is_numeric($value) ? (int) $value : null,
            'rich_text' => self::filled($value) ? RichText::sanitize(trim((string) $value)) : null,
            default => self::filled($value) ? trim((string) $value) : null,
        };
    }

    /**
     * @param  list<mixed>  $rules
     * @return list<mixed>
     */
    private static function optional(array $rules): array
    {
        return array_map(fn (mixed $rule): mixed => $rule === 'required' ? 'nullable' : $rule, $rules);
    }

    private static function filled(mixed $value): bool
    {
        return is_scalar($value) && trim((string) $value) !== '';
    }
}
