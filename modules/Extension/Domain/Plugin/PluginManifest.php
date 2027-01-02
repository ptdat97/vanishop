<?php

declare(strict_types=1);

namespace Modules\Extension\Domain\Plugin;

/**
 * Nội dung vanishop.json của một plugin.
 *
 * @see docs/05-plugin/plugin-system.md §3
 */
final readonly class PluginManifest
{
    public const string ID_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*\.[a-z0-9]+(?:-[a-z0-9]+)*$/';

    private const string VERSION_PATTERN = '/^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?$/';

    /** Icon hiển thị trong Admin → Plugin: file ảnh trong thư mục plugin (không ra ngoài thư mục). */
    private const string ICON_PATTERN = '/^(?!.*\.\.)[A-Za-z0-9_\/-]+\.(?:svg|png|webp|jpe?g)$/';

    /**
     * Loại plugin (ADR-030 §4.H). Loại gắn với một extension point (vd. `payment_gateway`) được module sở hữu contract
     * khai báo qua `Extensions::kindContract()`; doctor cảnh báo khi plugin không đóng góp contract đó.
     */
    public const array KINDS = [
        'payment_gateway', 'shipping_carrier', 'shipping_rate', 'tax', 'promotion', 'notification_channel', 'search',
        'integration', 'image_format', 'video', 'marketing', 'analytics', 'customer_service', 'content', 'theme_extension', 'language', 'feature',
    ];

    /** Thư mục của plugin hệ thống, đi cùng Core (ADR-063). */
    private const string SYSTEM_DIRECTORY = 'plugin-base';

    /**
     * @param  array<string, string>  $name  locale => tên hiển thị
     * @param  array<string, string>  $requiresPlugins  plugin id => ràng buộc phiên bản
     * @param  list<string>  $conflicts
     * @param  list<string>  $permissions
     */
    public function __construct(
        public string $id,
        public array $name,
        public string $version,
        public string $kind,
        public string $provider,
        /** `requires.vanishop` (tuỳ chọn từ 0.5.1, ADR-048): chỉ khi plugin cần một bản sửa lỗi cụ thể của Core. */
        public ?string $requiresCore,
        public array $requiresPlugins,
        public array $conflicts,
        public array $permissions,
        public string $path,
        /** Khai báo dữ liệu (owned / references / retained) — 0.3.24. */
        public PluginDataDeclaration $data = new PluginDataDeclaration,
        /**
         * Capability cần có (0.3.33, `requires.capabilities`): tag extension point mà plugin cần ít nhất một implementation
         * đang bật (của Core hoặc plugin bất kỳ) — vd. `vani.payment.gateways`. Khác `requires.plugins` (cần đúng plugin).
         *
         * @var list<string>
         */
        public array $requiresCapabilities = [],
        /**
         * Mô tả ngắn cho Admin → Plugin (0.3.52), locale => nội dung; chuỗi không gắn ngôn ngữ dùng khoá `*`.
         *
         * @var array<string, string>
         */
        public array $description = [],
        public ?string $author = null,
        /** Đường dẫn tương đối tới file icon trong thư mục plugin (0.3.52). */
        public ?string $icon = null,
        /** Thư mục tài nguyên tĩnh (0.3.69, `assets`), tương đối trong thư mục plugin — publish sang public/plugins/<id>/. */
        public ?string $assets = null,
        /** `requires.extension_api` (ADR-048): ràng buộc semver với version API cho plugin (`vanishop.extension_api`). */
        public ?string $requiresExtensionApi = null,
        /** Tên tính năng trên Storefront API (ADR-065); null = plugin chưa khai, client thấy id plugin. */
        public ?StorefrontDeclaration $storefront = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data, string $path): self
    {
        foreach (['id', 'name', 'version', 'kind', 'provider', 'requires'] as $field) {
            if (! array_key_exists($field, $data)) {
                throw InvalidManifest::because($path, "thiếu trường [{$field}]");
            }
        }

        $id = (string) $data['id'];
        if (preg_match(self::ID_PATTERN, $id) !== 1) {
            throw InvalidManifest::because($path, "id [{$id}] phải có dạng vendor.name (chữ thường, số, gạch ngang)");
        }

        $version = (string) $data['version'];
        if (preg_match(self::VERSION_PATTERN, $version) !== 1) {
            throw InvalidManifest::because($path, "version [{$version}] không phải SemVer");
        }

        $kind = (string) $data['kind'];
        if (! in_array($kind, self::KINDS, true)) {
            throw InvalidManifest::because($path, "kind [{$kind}] không hợp lệ (".implode(', ', self::KINDS).')');
        }

        $requires = is_array($data['requires']) ? $data['requires'] : [];
        foreach (['vanishop', 'extension_api'] as $key) {
            if (isset($requires[$key]) && ! is_string($requires[$key])) {
                throw InvalidManifest::because($path, "requires.{$key} phải là chuỗi ràng buộc semver");
            }
        }
        if (! isset($requires['extension_api']) && ! isset($requires['vanishop'])) {
            throw InvalidManifest::because($path, 'thiếu requires.extension_api (ADR-048)');
        }

        $capabilities = array_values(array_unique(array_map('strval', (array) ($requires['capabilities'] ?? []))));
        foreach ($capabilities as $tag) {
            if (preg_match('/^[a-z0-9]+(?:[.-][a-z0-9]+)+$/', $tag) !== 1) {
                throw InvalidManifest::because($path, "requires.capabilities: tag [{$tag}] không hợp lệ (dạng vani.payment.gateways)");
            }
        }

        // Tên dạng chuỗi không gắn ngôn ngữ: khoá `*` dùng cho mọi locale.
        $name = is_array($data['name']) ? $data['name'] : ['*' => (string) $data['name']];
        $description = $data['description'] ?? [];
        $description = is_array($description) ? $description : ['*' => (string) $description];

        $icon = isset($data['icon']) ? (string) $data['icon'] : null;
        if ($icon !== null && preg_match(self::ICON_PATTERN, $icon) !== 1) {
            throw InvalidManifest::because($path, "icon [{$icon}] phải là đường dẫn tương đối tới file svg/png/webp/jpg trong thư mục plugin");
        }

        $assets = isset($data['assets']) ? trim((string) $data['assets'], '/') : null;
        if ($assets !== null && preg_match('#^[A-Za-z0-9_-]+(/[A-Za-z0-9_-]+)*$#', $assets) !== 1) {
            throw InvalidManifest::because($path, "assets [{$assets}] phải là thư mục tương đối trong thư mục plugin");
        }

        return new self(
            id: $id,
            name: array_map('strval', $name),
            version: $version,
            kind: $kind,
            provider: (string) $data['provider'],
            requiresCore: $requires['vanishop'] ?? null,
            requiresPlugins: array_map('strval', (array) ($requires['plugins'] ?? [])),
            conflicts: array_values(array_map('strval', (array) ($data['conflicts'] ?? []))),
            permissions: array_values(array_map('strval', (array) ($data['permissions'] ?? []))),
            path: $path,
            data: PluginDataDeclaration::fromArray(is_array($data['data'] ?? null) ? $data['data'] : [], $path),
            requiresCapabilities: $capabilities,
            description: array_map('strval', $description),
            author: isset($data['author']) ? (string) $data['author'] : null,
            icon: $icon,
            assets: $assets,
            requiresExtensionApi: $requires['extension_api'] ?? null,
            storefront: StorefrontDeclaration::fromManifest($data['storefront'] ?? null, $path),
        );
    }

    /** Plugin hệ thống: nằm trong `custom/plugin-base`; `vani:install` tự cài và bật (ADR-064). */
    public function isSystem(): bool
    {
        return basename(dirname($this->path)) === self::SYSTEM_DIRECTORY;
    }

    /**
     * Tên theo locale; thiếu → tên không gắn ngôn ngữ → tên đầu tiên trong manifest → id.
     */
    public function displayName(?string $locale = null): string
    {
        return ($locale === null ? null : $this->name[$locale] ?? null) ?? $this->name['*'] ?? array_values($this->name)[0] ?? $this->id;
    }

    /** Mô tả theo locale, cùng thứ tự dự phòng như tên; không có → null. */
    public function displayDescription(?string $locale = null): ?string
    {
        return ($locale === null ? null : $this->description[$locale] ?? null) ?? $this->description['*'] ?? array_values($this->description)[0] ?? null;
    }

    /** Đường dẫn tuyệt đối tới file icon nếu có và tồn tại. */
    public function iconPath(): ?string
    {
        return $this->icon !== null && is_file("{$this->path}/{$this->icon}") ? "{$this->path}/{$this->icon}" : null;
    }
}
