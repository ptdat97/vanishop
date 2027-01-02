<?php

declare(strict_types=1);

namespace Modules\Storefront\Application\Theme;

use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use JsonException;
use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Shared\Contracts\Settings;

/**
 * Theme của native storefront (storefront §2, ADR-025): một theme đang hoạt động cho cả cửa hàng (cấu hình
 * `core.theme`), view tìm theo chuỗi theme đang hoạt động → theme cha → … → `vani-base`.
 */
final class Themes
{
    public const string BASE = 'vani-base';

    /** Giới hạn độ sâu chuỗi theme cha (chống vòng lặp do khai báo sai). */
    private const int MAX_DEPTH = 5;

    /** @var array<string, Theme>|null */
    private ?array $themes = null;

    public function __construct(
        private readonly string $path,
        private readonly Settings $settings,
        private readonly string $default,
    ) {}

    /**
     * @return array<string, Theme>
     */
    public function all(): array
    {
        if ($this->themes !== null) {
            return $this->themes;
        }

        $this->themes = [];
        foreach (glob($this->path.'/*/theme.json') ?: [] as $file) {
            try {
                $data = json_decode((string) file_get_contents($file), true, 16, JSON_THROW_ON_ERROR);
            } catch (JsonException $exception) {
                Log::warning('Bỏ qua theme có theme.json lỗi.', ['file' => $file, 'error' => $exception->getMessage()]);

                continue;
            }

            $name = basename(dirname($file));
            $this->themes[$name] = new Theme(
                name: $name,
                label: (string) ($data['label'] ?? $name),
                parent: isset($data['parent']) && $data['parent'] !== '' ? (string) $data['parent'] : null,
                path: dirname($file),
                tokens: array_filter(array_map('strval', (array) ($data['tokens'] ?? [])), self::safeValue(...)),
                menus: isset($data['menus']) ? self::parseMenus((array) $data['menus']) : null,
                settings: isset($data['settings']) ? self::parseSettings($name, (array) $data['settings']) : null,
            );
        }
        ksort($this->themes);

        return $this->themes;
    }

    /**
     * Theme đang hoạt động; cấu hình trỏ tới theme không có → mặc định → `vani-base`.
     */
    public function active(): Theme
    {
        $themes = $this->all();
        $name = (string) $this->settings->get('core', 'theme', $this->default);

        return $themes[$name] ?? $themes[$this->default] ?? $themes[self::BASE]
            ?? throw new \RuntimeException('Không tìm thấy theme '.self::BASE.' trong '.$this->path);
    }

    /**
     * Chuỗi theme để tìm view: theme đang hoạt động → cha → … (luôn kết thúc ở `vani-base`).
     *
     * @return list<Theme>
     */
    public function chain(?Theme $theme = null): array
    {
        $themes = $this->all();
        $chain = [];
        $current = $theme ?? $this->active();

        while ($current !== null && count($chain) < self::MAX_DEPTH && ! isset($chain[$current->name])) {
            $chain[$current->name] = $current;
            $current = $current->parent === null ? null : ($themes[$current->parent] ?? null);
        }

        if (! isset($chain[self::BASE]) && isset($themes[self::BASE])) {
            $chain[self::BASE] = $themes[self::BASE];
        }

        return array_values($chain);
    }

    /**
     * Token giao diện: mặc định của chuỗi theme (cha trước, con ghi đè) rồi cấu hình `theme.tokens` của cửa hàng.
     *
     * @return array<string, string>
     */
    public function tokens(): array
    {
        $tokens = [];
        foreach (array_reverse($this->chain()) as $theme) {
            $tokens = [...$tokens, ...$theme->tokens];
        }

        $configured = $this->settings->get('core', 'theme.tokens');
        if (is_string($configured) && $configured !== '') {
            try {
                $configured = json_decode($configured, true, 4, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                $configured = [];
            }
        }

        foreach ((array) $configured as $name => $value) {
            if (is_string($name) && preg_match('/^[a-z0-9-]{1,40}$/', $name) === 1 && is_scalar($value) && self::safeValue((string) $value)) {
                $tokens[$name] = (string) $value;
            }
        }

        return $tokens;
    }

    /**
     * Vị trí menu của theme đang hoạt động (theme gần nhất trong chuỗi có khai báo `menus`).
     *
     * @return array<string, array{label: string, depth: int, image_depth: int, mega: bool, banners: int}>
     */
    public function menuLocations(): array
    {
        foreach ($this->chain() as $theme) {
            if ($theme->menus !== null) {
                return $theme->menus;
            }
        }

        return [];
    }

    /**
     * Schema cấu hình của theme đang hoạt động (theme gần nhất trong chuỗi có khai báo `settings`). Giá trị lưu theo
     * theme khai báo schema → theme con dùng schema của cha thì dùng luôn giá trị đã nhập.
     *
     * @return array{theme: string, sections: array<string, ThemeSettingSection>}|null
     */
    public function settingsSchema(): ?array
    {
        foreach ($this->chain() as $theme) {
            if ($theme->settings !== null) {
                return ['theme' => $theme->name, 'sections' => $theme->settings];
            }
        }

        return null;
    }

    /**
     * `settings` trong theme.json: `{"footer": {"label": "Chân trang", "fields": [{"key": "copyright", "label": "…",
     * "type": "string", "translatable": true}]}}`. Kiểu: kiểu của FieldDefinition hoặc `url`/`email`. Trường sai bị bỏ.
     *
     * @param  array<mixed>  $sections
     * @return array<string, ThemeSettingSection>
     */
    private static function parseSettings(string $theme, array $sections): array
    {
        $parsed = [];
        foreach ($sections as $code => $section) {
            if (! is_string($code) || preg_match('/^[a-z][a-z0-9_]{0,31}$/', $code) !== 1 || ! is_array($section)) {
                continue;
            }

            $fields = [];
            $translatable = [];
            $formats = [];
            foreach ((array) ($section['fields'] ?? []) as $field) {
                if (! is_array($field)) {
                    continue;
                }
                $type = (string) ($field['type'] ?? 'string');
                $format = in_array($type, ThemeSettingSection::FORMATS, true) ? $type : null;
                try {
                    $definition = new FieldDefinition(
                        key: (string) ($field['key'] ?? ''),
                        label: (string) ($field['label'] ?? ($field['key'] ?? '')),
                        type: $format === null ? $type : 'string',
                        required: (bool) ($field['required'] ?? false),
                        options: array_map('strval', (array) ($field['options'] ?? [])),
                        help: isset($field['help']) ? (string) $field['help'] : null,
                        max: max(1, min(5000, (int) ($field['max'] ?? ($type === 'text' ? 2000 : 255)))),
                    );
                } catch (InvalidArgumentException $exception) {
                    Log::warning('Bỏ qua trường cấu hình theme khai báo sai.', ['theme' => $theme, 'section' => $code, 'error' => $exception->getMessage()]);

                    continue;
                }
                $fields[] = $definition;
                if ($format !== null) {
                    $formats[$definition->key] = $format;
                }
                if (($field['translatable'] ?? false) === true && in_array($definition->type, ['string', 'text', 'rich_text'], true)) {
                    $translatable[] = $definition->key;
                }
            }

            $parsed[$code] = new ThemeSettingSection($code, (string) ($section['label'] ?? $code), $fields, $translatable, $formats);
        }

        return $parsed;
    }

    /**
     * `menus` trong theme.json: `{"header": {"label": "Menu chính", "depth": 3, "image_depth": 1, "mega": true}}`; mã `[a-z][a-z0-9_]*`,
     * độ sâu 1–3; `image_depth` = mục tới cấp này được gắn ảnh (mặc định 1, tối đa bằng `depth`); `mega` = mục cấp 1
     * được chọn kiểu mega-menu có banner (mặc định không); `banners` = số banner tối đa gắn được vào mỗi mục cấp 1 mà không
     * cần kiểu mega-menu (0–10, mặc định 0).
     *
     * @param  array<mixed>  $menus
     * @return array<string, array{label: string, depth: int, image_depth: int, mega: bool, banners: int}>
     */
    private static function parseMenus(array $menus): array
    {
        $locations = [];
        foreach ($menus as $code => $menu) {
            if (is_string($code) && preg_match('/^[a-z][a-z0-9_]{0,31}$/', $code) === 1 && is_array($menu)) {
                $depth = max(1, min(3, (int) ($menu['depth'] ?? 1)));
                $locations[$code] = ['label' => (string) ($menu['label'] ?? $code), 'depth' => $depth, 'image_depth' => max(1, min($depth, (int) ($menu['image_depth'] ?? 1))), 'mega' => ($menu['mega'] ?? false) === true, 'banners' => max(0, min(10, (int) ($menu['banners'] ?? 0)))];
            }
        }

        return $locations;
    }

    /**
     * Giá trị token đi vào `<style>`: chỉ cho ký tự của màu/độ dài/font, chặn `;{}<>` để không thoát khỏi khai báo CSS.
     */
    private static function safeValue(string $value): bool
    {
        return preg_match('/^[#\w\s.,%()\'"\/-]{1,120}$/u', $value) === 1;
    }
}
