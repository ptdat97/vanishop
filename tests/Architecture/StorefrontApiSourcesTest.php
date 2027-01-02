<?php

/*
| ADR-065 §5 — client chỉ dùng HTTP phải lấy được mọi thứ nó cần từ Storefront API:
|
| 1. Mỗi đầu vào định danh (`{tham số}` trên đường dẫn, `*_id`, `token`, `code`…) khai `x-vani-source`: response nào có giá trị đó.
| 2. Mỗi slot `vani.storefront.*` của plugin khai trong `Tests/architecture.php` nguồn API của dữ liệu nó hiện (`storefront_slots`).
| 3. Mỗi cài đặt của plugin có mặt trên storefront được công bố (`storefrontSettings()`) hoặc ghi lý do client không cần
|    (`private_settings`): trường API cho thấy kết quả của nó, hoặc một câu.
|
| 4. Tài liệu endpoint sinh từ OpenAPI còn khớp.
|
| 5. Tài liệu đưa cho client không nhắc tới plugin hay đường dẫn nội bộ: client chỉ biết tính năng.
|
| Nguồn viết theo `Modules\Extension\Testing\StorefrontApiSource` và được đối chiếu với tài liệu đã ghép, nên xoá một trường mà nơi
| khác cần thì test đỏ.
*/

use Modules\Extension\Application\Hooks\HookManager;
use Modules\Extension\Application\Hooks\HookRegistry;
use Modules\Extension\Application\Plugins\ManifestRepository;
use Modules\Extension\Application\Storefront\StorefrontApiDocument;
use Modules\Extension\Application\Storefront\StorefrontFeatureNames;
use Modules\Extension\Application\Storefront\StorefrontFeatureRegistry;
use Modules\Extension\Domain\Hooks\HookType;
use Modules\Extension\Testing\StorefrontApiSource;
use Modules\Shared\Contracts\Data\SettingDefinition;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Support\StoreLocale;

require_once __DIR__.'/../plugins.php';

/** @return array<string, string> thư mục plugin từ gốc dự án => id */
function pluginIdsByPath(): array
{
    $ids = [];
    foreach (pluginRelativePaths() as $path) {
        $ids[$path] = json_decode((string) file_get_contents(base_path("{$path}/vanishop.json")), true, flags: JSON_THROW_ON_ERROR)['id'];
    }

    return $ids;
}

/** Nạp provider để slot và cài đặt được đăng ký; không cần cài plugin vào DB. */
function bootPluginProviders(): void
{
    foreach (app(ManifestRepository::class)->all() as $manifest) {
        if (in_array($manifest->id, pluginIdsByPath(), true)) {
            app()->register($manifest->provider);
        }
    }
}

it('mọi đầu vào định danh của Storefront API khai nguồn có thật', function () {
    $sources = new StorefrontApiSource(StorefrontApiDocument::compose(base_path(), array_values(pluginPaths())));
    $problems = [];
    foreach ($sources->identifiers() as $input => $declared) {
        if ($declared === []) {
            $problems[] = "{$input}: thiếu `x-vani-source`";
        }
        foreach ($declared as $source) {
            if (($problem = $sources->problem($source)) !== null) {
                $problems[] = "{$input}: {$problem}";
            }
        }
    }

    expect($problems)->toBe([]);
});

it('mọi slot storefront của plugin khai nguồn API có thật cho dữ liệu nó hiện', function () {
    bootPluginProviders();
    $sources = new StorefrontApiSource(StorefrontApiDocument::compose(base_path(), array_values(pluginPaths())));
    $published = [];
    foreach (app(StorefrontFeatureRegistry::class)->all() as $id => $keys) {
        $published[app(StorefrontFeatureNames::class)->of($id)] = $keys;
    }
    $declared = pluginDeclarations('storefront_slots');
    $problems = [];
    foreach (pluginIdsByPath() as $path => $id) {
        $slots = array_keys(array_filter(
            app(HookManager::class)->listenerOwners(),
            fn (array $owners, string $hook): bool => str_starts_with($hook, StorefrontFeatureRegistry::SLOT_PREFIX) && in_array($id, $owners, true),
            ARRAY_FILTER_USE_BOTH,
        ));
        // Filter và validate cùng tiền tố không phải slot: chỉ xét hook được khai kiểu slot.
        $slots = array_values(array_filter($slots, fn (string $hook): bool => app(HookRegistry::class)->get($hook)?->type === HookType::Slot));
        foreach (array_diff($slots, array_keys($declared[$path] ?? [])) as $slot) {
            $problems[] = "{$id} {$slot}: chưa khai trong `storefront_slots`";
        }
        foreach (array_diff(array_keys($declared[$path] ?? []), $slots) as $slot) {
            $problems[] = "{$id} {$slot}: khai thừa, plugin không dùng slot này";
        }
        foreach ($declared[$path] ?? [] as $slot => $origin) {
            // `presentation:` không có dữ liệu client cần; `gap:` Blade có mà API chưa có, là việc phải làm.
            if (is_string($origin) && preg_match('/^(presentation|gap): \S/', $origin) === 1) {
                continue;
            }
            foreach ((array) $origin as $source) {
                // Cài đặt công bố là map mở trong schema: đối chiếu với `storefrontSettings()` của plugin.
                $setting = preg_match('~^GET /store#/data/features/([^/]+)/([^/]+)$~', $source, $match) === 1;
                $problem = $setting
                    ? (in_array($match[2], array_map(unlocalized(...), $published[$match[1]] ?? []), true) ? null : "`{$match[2]}` không có trong storefrontSettings()")
                    : $sources->problem($source);
                if ($problem !== null) {
                    $problems[] = "{$id} {$slot}: {$problem}";
                }
            }
        }
    }

    expect($problems)->toBe([]);
});

/** Khoá cài đặt bỏ đuôi ngôn ngữ: `consent_text.vi` → `consent_text`. */
function unlocalized(string $key): string
{
    return preg_replace('/\.('.implode('|', array_map(preg_quote(...), StoreLocale::supported())).')$/', '', $key) ?? $key;
}

it('cài đặt của plugin có mặt trên storefront được công bố cho client hoặc ghi lý do không cần', function () {
    bootPluginProviders();
    $sources = new StorefrontApiSource(StorefrontApiDocument::compose(base_path(), array_values(pluginPaths())));
    $features = app(StorefrontFeatureRegistry::class)->all();
    $private = pluginDeclarations('private_settings');
    $problems = [];
    foreach (pluginIdsByPath() as $path => $id) {
        if (! isset($features[$id])) {
            continue;
        }
        $keys = array_values(array_unique(array_map(fn (SettingDefinition $definition): string => unlocalized($definition->key), app(Settings::class)->definitions($id))));
        $published = array_map(unlocalized(...), $features[$id]);
        $reasons = array_filter($private[$path] ?? [], fn (mixed $reason): bool => is_string($reason) && trim($reason) !== '');
        foreach ($reasons as $key => $reason) {
            if (preg_match('/^(GET|POST|PUT|PATCH|DELETE) /', $reason) === 1 && ($problem = $sources->problem($reason)) !== null) {
                $problems[] = "{$id} {$key}: {$problem}";
            }
        }
        foreach (array_diff($keys, $published, array_keys($reasons)) as $key) {
            $problems[] = "{$id} {$key}: công bố bằng storefrontSettings() hoặc ghi lý do trong `private_settings`";
        }
        foreach (array_unique([...array_diff(array_keys($reasons), $keys), ...array_intersect(array_keys($reasons), $published)]) as $key) {
            $problems[] = "{$id} {$key}: khai thừa trong `private_settings`";
        }
    }

    expect($problems)->toBe([]);
});

it('tài liệu endpoint của Storefront API khớp OpenAPI', function () {
    $this->artisan('vani:docs:api', ['--check' => true])->assertSuccessful();
});

it('tài liệu Storefront API cho client không nhắc tới plugin, plugin id hay đường dẫn nội bộ', function () {
    $document = json_decode((string) json_encode(StorefrontApiDocument::compose(base_path(), array_values(pluginPaths()))), true);
    $found = [];
    array_walk_recursive($document, function (mixed $value, string|int $key) use (&$found): void {
        foreach ([(string) $key, $value] as $text) {
            if (is_string($text) && preg_match('~plugin|\bvani\.[a-z]|/x/|/_vani/~i', $text) === 1) {
                $found[] = mb_substr($text, 0, 160);
            }
        }
    });

    expect(array_values(array_unique($found)))->toBe([]);
});
