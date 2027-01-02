<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Settings;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\Extension\Contracts\Extensions;
use Modules\Extension\Contracts\SettingPermissions;
use Modules\Identity\Contracts\AuditLogger;
use Modules\Identity\Contracts\PermissionRegistry;
use Modules\Shared\Application\StoreLanguages;
use Modules\Shared\Contracts\Data\SettingDefinition;
use Modules\Shared\Contracts\Data\SettingGroup;
use Modules\Shared\Contracts\RichText;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Support\InstalledLocales;
use Modules\Shared\Support\StorefrontKeys;
use Modules\Shared\Support\StorefrontOrigin;
use Modules\Shared\Support\StoreLocale;

/**
 * Màn hình cấu hình của cửa hàng: dữ liệu form (giá trị đã đặt + giá trị hiệu lực) và lưu có audit.
 * Secret không bao giờ trả về giao diện.
 */
final class SettingsAdmin
{
    public function __construct(
        private readonly Settings $settings,
        private readonly Extensions $extensions,
        private readonly AuditLogger $audit,
        private readonly PermissionRegistry $permissions,
    ) {}

    /**
     * @return list<string>
     */
    public function namespaces(): array
    {
        $namespaces = array_values(array_unique(array_map(fn (SettingDefinition $definition): string => $definition->namespace, $this->settings->definitions())));
        usort($namespaces, fn (string $a, string $b): int => ($a === 'core' ? -1 : 0) <=> ($b === 'core' ? -1 : 0) ?: strcmp($a, $b));

        return $namespaces;
    }

    /**
     * Nhóm của Cài đặt hệ thống (namespace `core`) có ít nhất một cấu hình, theo thứ tự của SettingGroup.
     *
     * @return list<array{group: SettingGroup, labels: list<string>, count: int, customized: int}>
     */
    public function systemGroups(): array
    {
        $explicit = $this->settings->explicit('core');
        $groups = [];
        foreach ($this->definitionsInDisplayOrder('core') as $definition) {
            if (! $this->canViewField($definition)) {
                continue;
            }

            $group = $definition->group ?? SettingGroup::Other;
            $groups[$group->value] ??= ['group' => $group, 'labels' => [], 'count' => 0, 'customized' => 0];
            $groups[$group->value]['labels'][] = self::text($definition->label, $definition->key);
            $groups[$group->value]['count']++;
            $groups[$group->value]['customized'] += array_key_exists($definition->key, $explicit) ? 1 : 0;
        }

        return array_values(array_filter(array_map(fn (SettingGroup $group): ?array => $groups[$group->value] ?? null, SettingGroup::cases())));
    }

    /**
     * Namespace của plugin có cấu hình (không gồm `core`).
     *
     * @return list<string>
     */
    public function pluginNamespaces(): array
    {
        return array_values(array_filter($this->namespaces(), fn (string $namespace): bool => $namespace !== 'core'));
    }

    /**
     * Plugin có cấu hình mà người dùng hiện tại sửa được.
     *
     * @return list<string>
     */
    public function configurablePlugins(): array
    {
        return array_values(array_filter($this->pluginNamespaces(), fn (string $namespace): bool => $this->canManage($namespace)));
    }

    /**
     * @param  SettingGroup|null  $group  chỉ cấu hình của nhóm này (Cài đặt hệ thống; cấu hình không khai nhóm = `Other`)
     * @return list<array<string, mixed>>
     */
    public function form(string $namespace, ?SettingGroup $group = null): array
    {
        $explicit = $this->settings->explicit($namespace);

        $fields = [];
        foreach ($this->definitionsInDisplayOrder($namespace) as $definition) {
            if (! $this->canViewField($definition) || self::belongsToDisabledLocale($definition) || ($group !== null && ($definition->group ?? SettingGroup::Other) !== $group)) {
                continue;
            }
            $secret = $definition->type === 'secret';
            $storefrontKeys = $namespace === 'core' && $definition->key === StorefrontOrigin::KEYS_SETTING;
            $value = $explicit[$definition->key] ?? null;
            if ($definition->type === 'rich_text' && is_string($value)) {
                $value = RichText::renderMarkdown($value);
            }
            $fields[] = [
                'key' => $definition->key,
                'label' => self::text($definition->label, $definition->key),
                'type' => $definition->type,
                'help' => $definition->help === null ? null : self::text($definition->help, $definition->key),
                'options' => $this->options($definition),
                'is_set' => $storefrontKeys ? StorefrontOrigin::trustedKeyHashes() !== [] : array_key_exists($definition->key, $explicit),
                'value' => $secret ? null : $value,
                'effective' => $secret ? null : $this->settings->get($namespace, $definition->key),
                // Ô bí mật (mật khẩu, khoá API) chỉ người có toàn quyền cài đặt sửa được.
                'editable' => ((! $secret && ! $this->isStorefrontRoutingField($definition)) || $this->canEditSecrets()) && $this->holdsFieldPermission($definition),
                // Tên quyền còn thiếu của ô khai quyền riêng, để giao diện nói đúng lý do khoá ô.
                'missing_permission' => $this->holdsFieldPermission($definition) ? null : ($this->permissions->all()[$definition->permission] ?? $definition->permission),
            ] + ($storefrontKeys && $this->canEditSecrets() ? ['storefront_keys' => array_map(fn (string $hash): array => [
                'id' => StorefrontKeys::id($hash),
                'last_used_at' => StorefrontKeys::lastUsed($hash),
                'revoke_url' => route('admin.settings.storefront-key.revoke', StorefrontKeys::id($hash)),
            ], StorefrontOrigin::trustedKeyHashes())] : []);
        }

        return $fields;
    }

    /** @return list<SettingDefinition> */
    private function definitionsInDisplayOrder(string $namespace): array
    {
        $definitions = $this->settings->definitions($namespace);
        if ($namespace !== 'core') {
            return $definitions;
        }

        $first = [
            StorefrontOrigin::MODE_SETTING => 0,
            StorefrontOrigin::URL_SETTING => 1,
            StorefrontOrigin::KEYS_SETTING => 2,
        ];
        usort($definitions, static fn (SettingDefinition $left, SettingDefinition $right): int => ($first[$left->key] ?? PHP_INT_MAX) <=> ($first[$right->key] ?? PHP_INT_MAX));

        return $definitions;
    }

    /**
     * Người đang đăng nhập sửa được cấu hình này: `settings.manage`, hoặc quyền của nhóm (Cài đặt hệ thống) / của plugin.
     */
    public function canManage(string $namespace, ?SettingGroup $group = null): bool
    {
        if (Gate::allows(SettingPermissions::ALL)) {
            return true;
        }

        return $namespace === 'core'
            ? $group !== null && Gate::allows(SettingPermissions::forGroup($group))
            : Gate::allows(SettingPermissions::forPlugin($namespace));
    }

    public function canEditSecrets(): bool
    {
        return Gate::allows(SettingPermissions::ALL);
    }

    /** Có ít nhất một nhóm Cài đặt hệ thống sửa được (menu Cài đặt). Cấu hình plugin mở từ trang plugin. */
    public function canOpenAny(): bool
    {
        if ($this->canManageMarkets() || $this->canManageCache()) {
            return true;
        }
        foreach ($this->systemGroups() as $group) {
            if ($this->canManage('core', $group['group'])) {
                return true;
            }
        }

        return false;
    }

    public function canManageMarkets(): bool
    {
        return Gate::any([SettingPermissions::ALL, SettingPermissions::MARKETS]);
    }

    public function canManageCache(): bool
    {
        return Gate::any([SettingPermissions::ALL, SettingPermissions::CACHE]);
    }

    private function canViewField(SettingDefinition $definition): bool
    {
        return ! $this->isStorefrontRoutingField($definition) || $this->canManage('core', SettingGroup::Store);
    }

    private function holdsFieldPermission(SettingDefinition $definition): bool
    {
        return $definition->permission === null || Gate::allows($definition->permission);
    }

    private function isStorefrontRoutingField(SettingDefinition $definition): bool
    {
        return $definition->namespace === 'core' && in_array($definition->key, [
            StorefrontOrigin::MODE_SETTING, StorefrontOrigin::URL_SETTING,
        ], true);
    }

    /**
     * Từng khoá gửi lên phải thuộc nhóm/plugin người dùng sửa được; ô bí mật có giá trị mới cần `settings.manage`; ô khai
     * `permission` cần thêm quyền đó.
     *
     * @param  array<string, mixed>  $values
     *
     * @throws AuthorizationException
     */
    public function authorizeSave(string $namespace, array $values): void
    {
        foreach ($this->settings->definitions($namespace) as $definition) {
            if (! array_key_exists($definition->key, $values)) {
                continue;
            }
            $group = $this->isStorefrontRoutingField($definition) ? SettingGroup::Store : ($definition->group ?? SettingGroup::Other);
            if (! $this->canManage($namespace, $group) || ! $this->holdsFieldPermission($definition)) {
                throw new AuthorizationException;
            }
            if ($this->isStorefrontRoutingField($definition) && ! $this->canEditSecrets()) {
                throw new AuthorizationException;
            }
            if ($definition->type === 'secret' && ! in_array($values[$definition->key], [null, ''], true) && ! $this->canEditSecrets()) {
                throw new AuthorizationException;
            }
        }
    }

    /**
     * @param  array<string, mixed>  $values  key => giá trị; null = xoá (về mặc định). Secret rỗng = giữ nguyên.
     */
    public function save(string $namespace, array $values): void
    {
        $definitions = [];
        foreach ($this->settings->definitions($namespace) as $definition) {
            $definitions[$definition->key] = $definition;
        }

        $changes = [];
        foreach ($values as $key => $value) {
            $definition = $definitions[$key] ?? throw ValidationException::withMessages(["values.{$key}" => __('extension::texts.settings_admin.setting_does_not_exist')]);
            if ($value === null || $value === '') {
                if ($definition->type !== 'secret') {
                    $changes[$key] = null;
                }

                continue;
            }

            $value = $this->cast($definition, $value);
            if ($definition->type === 'rich_text') {
                $value = RichText::storeMarkdown((string) $value);
            }
            if ($definition->rules !== []) {
                // `min`/`max` chỉ so theo giá trị khi có rule `integer`; không có thì Laravel so số ký tự.
                $rules = is_int($value) ? ['integer', ...$definition->rules] : $definition->rules;
                $validator = Validator::make(['value' => $value], ['value' => $rules], [], ['value' => self::text($definition->label, $definition->key)]);
                if ($validator->fails()) {
                    throw ValidationException::withMessages(["values.{$key}" => $validator->errors()->first('value')]);
                }
            }
            $changes[$key] = $value;
        }

        if ($namespace === 'core') {
            $this->validateStorefront($changes);
        }

        $persist = fn () => DB::transaction(function () use ($namespace, $changes, $definitions): void {
            foreach ($changes as $key => $value) {
                if ($value === null) {
                    $this->settings->forget($namespace, $key);
                    $this->audit->record('settings.reset', 'setting', "{$namespace}.{$key}");

                    continue;
                }

                if ($namespace === 'core' && $key === StorefrontOrigin::KEYS_SETTING) {
                    $current = StorefrontOrigin::trustedKeyHashes();
                    $added = array_diff(StorefrontKeys::hashes($value), $current);
                    $hashes = [...$current, ...$added];
                    if (count($hashes) > 8) {
                        throw ValidationException::withMessages(["values.{$key}" => __('extension::texts.settings_admin.storefront_keys_limit')]);
                    }
                    $value = ['sha256' => $hashes];
                    foreach ($added as $hash) {
                        $this->audit->record('settings.storefront_key_added', 'setting', $key, ['key_id' => StorefrontKeys::id($hash)]);
                    }
                }
                $this->settings->set($namespace, $key, $value);
                $this->audit->record('settings.updated', 'setting', "{$namespace}.{$key}", [
                    'value' => $definitions[$key]->type === 'secret' ? '***' : $value,
                ]);
            }
        });

        if ($namespace === 'core' && array_key_exists(StorefrontOrigin::KEYS_SETTING, $changes)) {
            $this->withStorefrontKeyLock($persist);
        } else {
            $persist();
        }
    }

    public function revokeStorefrontKey(string $id): void
    {
        $this->withStorefrontKeyLock(fn () => DB::transaction(function () use ($id): void {
            $current = StorefrontOrigin::trustedKeyHashes();
            $remaining = array_values(array_filter($current, fn (string $hash): bool => StorefrontKeys::id($hash) !== $id));
            if ($current === $remaining) {
                return;
            }
            $this->settings->set('core', StorefrontOrigin::KEYS_SETTING, ['sha256' => $remaining]);
            $this->audit->record('settings.storefront_key_revoked', 'setting', StorefrontOrigin::KEYS_SETTING, ['key_id' => $id]);
        }));
    }

    private function withStorefrontKeyLock(callable $operation): void
    {
        try {
            Cache::lock('vani:storefront-key:settings', 15)->block(5, $operation);
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages(['values.'.StorefrontOrigin::KEYS_SETTING => __('extension::texts.settings_admin.storefront_keys_busy')]);
        }
    }

    /** @param  array<string, mixed>  $changes */
    private function validateStorefront(array $changes): void
    {
        $modeKey = StorefrontOrigin::MODE_SETTING;
        $urlKey = StorefrontOrigin::URL_SETTING;
        if (! array_key_exists($modeKey, $changes) && ! array_key_exists($urlKey, $changes)) {
            return;
        }

        $mode = array_key_exists($modeKey, $changes)
            ? $changes[$modeKey] ?? config('vanishop.storefront.mode')
            : StorefrontOrigin::mode();
        $url = array_key_exists($urlKey, $changes)
            ? $changes[$urlKey] ?? config('vanishop.storefront.url')
            : StorefrontOrigin::configuredUrl();

        $error = match (true) {
            $url === null && $mode === StorefrontOrigin::HEADLESS => 'storefront_url_required',
            $url !== null && ! StorefrontOrigin::validUrl($url) => 'storefront_url_invalid',
            $url !== null && app()->isProduction() && strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== 'https' => 'storefront_url_https',
            $url !== null && ! StorefrontOrigin::approvedUrl($url) => 'storefront_url_unapproved',
            default => null,
        };
        if ($error !== null) {
            throw ValidationException::withMessages(["values.{$urlKey}" => __("extension::texts.settings_admin.{$error}")]);
        }
    }

    private function cast(SettingDefinition $definition, mixed $value): mixed
    {
        $error = fn (string $message) => ValidationException::withMessages(["values.{$definition->key}" => $message]);

        return match ($definition->type) {
            'int' => filter_var($value, FILTER_VALIDATE_INT) !== false ? (int) $value : throw $error(__('extension::texts.settings_admin.must_integer')),
            'money' => filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) !== false ? (int) $value : throw $error(__('extension::texts.settings_admin.must_amount')),
            'media' => filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false ? (int) $value : throw $error(__('extension::texts.settings_admin.choose_image_from_media_library')),
            'bool' => filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? throw $error(__('extension::texts.settings_admin.must_true_false')),
            'select' => is_scalar($value) && array_key_exists((string) $value, $this->options($definition)) ? (string) $value : throw $error(__('extension::texts.settings_admin.value_not_list')),
            default => is_scalar($value) && mb_strlen((string) $value) <= 2000 ? (string) $value : throw $error(__('extension::texts.settings_admin.most_2000_characters')),
        };
    }

    /**
     * @return array<string, string>
     */
    private function options(SettingDefinition $definition): array
    {
        if ($definition->optionsFromTag === null) {
            return array_map(fn (mixed $label): string => __((string) $label), $definition->options);
        }

        $options = array_map(fn (mixed $label): string => __((string) $label), $definition->options);
        foreach ($this->extensions->tagged($definition->optionsFromTag) as $implementation) {
            if (method_exists($implementation, 'code')) {
                $code = (string) $implementation->code();
                $options[$code] = method_exists($implementation, 'label') ? (string) $implementation->label() : $code;
            }
        }

        return $options;
    }

    /** Nội dung theo ngôn ngữ đang tắt: không hiện ô nhập, giá trị đã lưu vẫn giữ. Ô bật ngôn ngữ thì luôn hiện. */
    private static function belongsToDisabledLocale(SettingDefinition $definition): bool
    {
        $locale = self::localeOf($definition->key);

        return $locale !== null && ! StoreLocale::isSupported($locale) && ! str_starts_with($definition->key, StoreLanguages::SETTING);
    }

    private static function localeOf(string $key): ?string
    {
        $suffix = str_contains($key, '.') ? substr($key, (int) strrpos($key, '.') + 1) : '';

        return in_array($suffix, InstalledLocales::codes(), true) ? $suffix : null;
    }

    /**
     * Nhãn/help của cấu hình là khoá dịch (ADR-049) — dịch theo ngôn ngữ Admin lúc hiển thị; cấu hình theo ngôn ngữ
     * (khoá kết thúc `.<locale>`) được tham số `:locale` (mã) và `:language` (tên).
     */
    private static function text(string $text, string $key): string
    {
        $locale = self::localeOf($key);

        return (string) __($text, $locale === null ? [] : ['locale' => strtoupper($locale), 'language' => (string) config("vanishop.locale.labels.{$locale}", $locale)]);
    }
}
