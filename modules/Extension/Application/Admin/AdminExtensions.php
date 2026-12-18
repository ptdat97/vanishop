<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Admin;

use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Modules\Extension\Application\Plugins\PluginActivation;
use Modules\Extension\Application\Plugins\PluginBreaker;
use Modules\Extension\Contracts\AdminScreen;
use Modules\Extension\Contracts\Data\FieldDefinition;
use Throwable;

/**
 * Registry phần mở rộng màn hình Admin của Core do plugin khai báo (ADR-030 §4.A). Plugin đăng ký qua
 * PluginServiceProvider::adminFormSection/adminColumn/adminAction/adminTab/adminFilter; chỉ plugin đang bật được dùng.
 * Đọc (giá trị form, cột, tab, lựa chọn lọc) lỗi → bỏ phần của plugin đó + log; lưu form lỗi → rollback.
 *
 * Module Core góp cột/thao tác/công cụ cho danh sách của module khác qua `moduleColumn/moduleActions/moduleTools`
 * (0.5.149): luôn bật, đứng trước phần của plugin, lỗi không bị nuốt (lỗi của Core, không phải plugin).
 */
final class AdminExtensions implements AdminScreen
{
    /** @var array<string, array<string, array<string, mixed>>> loại => "resource|plugin|key" => định nghĩa */
    private array $items = ['section' => [], 'column' => [], 'action' => [], 'tab' => [], 'filter' => [], 'tool' => []];

    /** @var array<string, true> */
    private array $resources = [];

    /** @var array<string, list<array{resource: string, module: string, resolve: Closure, order: int}>> loại => phần của module Core */
    private array $moduleItems = ['column' => [], 'action' => [], 'tool' => [], 'insight' => []];

    /**
     * @param  Closure(): PluginActivation  $activation
     */
    public function __construct(private readonly Closure $activation, private readonly ?PluginBreaker $breaker = null) {}

    public function declareResource(string $resource): void
    {
        if (preg_match('/^[a-z][a-z0-9_]{0,63}$/', $resource) !== 1) {
            throw new \InvalidArgumentException("Tài nguyên Admin [{$resource}] không hợp lệ.");
        }

        $this->resources[$resource] = true;
    }

    public function resources(): array
    {
        return array_keys($this->resources);
    }

    /**
     * @param  list<FieldDefinition>|Closure(): list<FieldDefinition>  $fields  closure: tính khi mở/lưu form (lựa chọn đọc từ DB, 0.3.44)
     * @param  Closure(int): array<string, mixed>  $load
     * @param  Closure(int, array<string, mixed>): void  $save
     */
    public function section(string $resource, string $plugin, string $key, string $label, array|Closure $fields, Closure $load, Closure $save, int $order = 500, ?string $permission = null): void
    {
        $this->put('section', $resource, $plugin, $key, compact('label', 'fields', 'load', 'save', 'order', 'permission'));
    }

    /**
     * @param  Closure(list<int>): array<int, scalar|null>  $resolve
     */
    public function column(string $resource, string $plugin, string $key, string $label, Closure $resolve, int $order = 500, ?string $permission = null): void
    {
        $this->put('column', $resource, $plugin, $key, compact('label', 'resolve', 'order', 'permission'));
    }

    /**
     * @param  Closure(int): (string|null)  $handle  trả thông báo (tuỳ chọn)
     * @param  'detail'|'bulk'|'both'  $scope
     */
    /**
     * @param  list<array{key: string, label: string, required?: bool, placeholder?: string, max?: int, options?: array<string, string>}>  $fields
     */
    public function action(string $resource, string $plugin, string $key, string $label, string $permission, Closure $handle, string $scope = 'detail', bool $confirm = false, int $order = 500, array $fields = []): void
    {
        $this->put('action', $resource, $plugin, $key, compact('label', 'permission', 'handle', 'scope', 'confirm', 'order', 'fields'));
    }

    /**
     * @param  Closure(int): list<array{label: string, value: string}>  $rows
     */
    public function tab(string $resource, string $plugin, string $key, string $label, Closure $rows, int $order = 500, ?string $permission = null): void
    {
        $this->put('tab', $resource, $plugin, $key, compact('label', 'rows', 'order', 'permission'));
    }

    /**
     * @param  array<string, string>|Closure(): array<string, string>  $options
     * @param  Closure(string): list<int>  $apply  giá trị chọn → id thoả
     */
    public function filter(string $resource, string $plugin, string $key, string $label, array|Closure $options, Closure $apply, int $order = 500, ?string $permission = null): void
    {
        $this->put('filter', $resource, $plugin, $key, compact('label', 'options', 'apply', 'order', 'permission'));
    }

    /**
     * Công cụ tải file ở đầu danh sách (EP v3 X1): nhập sao kê, nhập tồn của hãng… `handle` nhận file đã kiểm (loại, dung
     * lượng) + giá trị ô phụ, trả thông báo; lỗi nghiệp vụ → ném ValidationException/BusinessRuleViolation.
     *
     * @param  Closure(UploadedFile, array<string, string>): (string|null)  $handle
     * @param  list<array{key: string, label: string, placeholder?: string}>  $fields
     */
    public function tool(string $resource, string $plugin, string $key, string $label, string $permission, Closure $handle, string $accept = '.xlsx,.csv', int $maxKb = 5120, ?string $help = null, array $fields = [], int $order = 500): void
    {
        $this->put('tool', $resource, $plugin, $key, compact('label', 'permission', 'handle', 'accept', 'maxKb', 'help', 'fields', 'order'));
    }

    public function moduleColumn(string $resource, string $module, Closure $resolve, int $order = 100): void
    {
        $this->putModule('column', $resource, $module, $resolve, $order);
    }

    public function moduleActions(string $resource, string $module, Closure $actions, int $order = 100): void
    {
        $this->putModule('action', $resource, $module, $actions, $order);
    }

    public function moduleTools(string $resource, string $module, Closure $tools, int $order = 100): void
    {
        $this->putModule('tool', $resource, $module, $tools, $order);
    }

    public function moduleInsights(string $resource, string $module, Closure $resolve, int $order = 100): void
    {
        $this->putModule('insight', $resource, $module, $resolve, $order);
    }

    public function insights(string $resource, int $id): array
    {
        $insights = [];
        foreach ($this->moduleParts('insight', $resource) as $item) {
            foreach (($item['resolve'])($id) as $insight) {
                $insights[] = $insight->toArray();
            }
        }

        return $insights;
    }

    public function tools(string $resource): array
    {
        $tools = [];
        foreach ($this->moduleParts('tool', $resource) as $item) {
            array_push($tools, ...array_values(array_filter((array) ($item['resolve'])(), 'is_array')));
        }
        foreach ($this->active('tool', $resource) as $item) {
            $tools[] = [
                'key' => "{$item['plugin']}:{$item['key']}", 'label' => __($item['label']), 'accept' => $item['accept'], 'max_kb' => $item['maxKb'],
                'help' => $item['help'] === null ? null : __($item['help']), 'fields' => $item['fields'],
                'url' => route('admin.extensions.tool', ['resource' => $resource, 'plugin' => $item['plugin'], 'key' => $item['key']]),
            ];
        }

        return $tools;
    }

    /**
     * Phần mở rộng cho trang danh sách, gom một lần (cột của trang, bộ lọc, giá trị lọc đang chọn, thao tác hàng loạt,
     * công cụ tải file) — cùng hình dạng prop `extensions` mọi danh sách Admin dùng.
     *
     * @param  list<int>  $ids
     * @param  array<string, mixed>  $filterValues
     * @return array<string, mixed>
     */
    public function listProps(string $resource, array $ids, array $filterValues): array
    {
        return [...$this->columns($resource, $ids), 'filters' => $this->filters($resource), 'filterValues' => $filterValues, 'actions' => $this->actions($resource, 'bulk'), 'tools' => $this->tools($resource)];
    }

    public function formSections(string $resource, ?int $id): array
    {
        $sections = [];
        foreach ($this->active('section', $resource) as $item) {
            $values = $id === null ? [] : $this->guard($item, 'load', fn (): array => (array) ($item['load'])($id), []);
            $sections[] = [
                'plugin' => $item['plugin'], 'input' => self::inputKey($item['plugin']), 'key' => $item['key'], 'label' => __($item['label']),
                'fields' => array_map(fn (FieldDefinition $field): array => $field->toArray(), $this->fields($item)),
                'values' => $values,
            ];
        }

        return $sections;
    }

    public function validationRules(string $resource): array
    {
        $rules = [];
        foreach ($this->active('section', $resource) as $item) {
            foreach ($this->fields($item) as $field) {
                $rules['extensions.'.self::inputKey($item['plugin']).".{$item['key']}.{$field->key}"] = $field->rules();
            }
        }

        return $rules;
    }

    public function saving(string $resource, array $input, Closure $save, Closure $idOf): mixed
    {
        return DB::transaction(function () use ($resource, $input, $save, $idOf): mixed {
            $result = $save();
            $id = $idOf($result);
            foreach ($this->active('section', $resource) as $item) {
                $values = (array) ($input[self::inputKey($item['plugin'])][$item['key']] ?? []);
                $known = array_map(fn (FieldDefinition $field): string => $field->key, $this->fields($item));
                ($item['save'])($id, array_intersect_key($values, array_flip($known)));
            }

            return $result;
        });
    }

    public function columns(string $resource, array $ids): array
    {
        $columns = [];
        $values = array_fill_keys($ids, []);
        $editValues = [];
        $urls = [];
        foreach ($ids === [] ? [] : $this->moduleParts('column', $resource) as $item) {
            $column = ($item['resolve'])($ids);
            if (! is_array($column)) {
                continue;
            }
            $key = (string) $column['key'];
            $columns[] = ['key' => $key, 'label' => (string) $column['label']];
            foreach ($ids as $id) {
                $value = $column['values'][$id] ?? null;
                $values[$id][$key] = is_scalar($value) ? $value : null;
            }
            foreach ($column['edit_values'] ?? [] as $id => $value) {
                $editValues[$id][$key] = $value;
            }
            foreach ($column['urls'] ?? [] as $id => $url) {
                $urls[$id][$key] = $url;
            }
        }
        foreach ($this->active('column', $resource) as $item) {
            $key = "{$item['plugin']}:{$item['key']}";
            $resolved = $ids === [] ? [] : $this->guard($item, 'resolve', fn (): array => (array) ($item['resolve'])($ids), null);
            if ($resolved === null) {
                continue;
            }
            $columns[] = ['key' => $key, 'label' => __($item['label'])];
            foreach ($ids as $id) {
                $value = $resolved[$id] ?? null;
                $values[$id][$key] = is_scalar($value) ? $value : null;
            }
        }

        return ['columns' => $columns, 'values' => $values, 'editValues' => $editValues, 'urls' => $urls];
    }

    public function filters(string $resource): array
    {
        $filters = [];
        foreach ($this->active('filter', $resource) as $item) {
            $options = $item['options'] instanceof Closure ? $this->guard($item, 'options', fn (): array => (array) ($item['options'])(), null) : $item['options'];
            if ($options !== null) {
                $filters[] = ['key' => "{$item['plugin']}:{$item['key']}", 'label' => __($item['label']), 'options' => array_map('strval', $options)];
            }
        }

        return $filters;
    }

    public function filterIds(string $resource, array $values): ?array
    {
        $ids = null;
        foreach ($this->active('filter', $resource) as $item) {
            $value = $values["{$item['plugin']}:{$item['key']}"] ?? null;
            if (! is_string($value) || $value === '') {
                continue;
            }
            $matched = array_map('intval', (array) ($item['apply'])($value));
            $ids = $ids === null ? $matched : array_values(array_intersect($ids, $matched));
        }

        return $ids;
    }

    public function actions(string $resource, string $scope): array
    {
        $actions = [];
        foreach ($scope === 'bulk' ? $this->moduleParts('action', $resource) : [] as $item) {
            array_push($actions, ...array_values(array_filter((array) ($item['resolve'])(), 'is_array')));
        }
        foreach ($this->active('action', $resource) as $item) {
            if (($item['scope'] === $scope || $item['scope'] === 'both') && Gate::allows($item['permission'])) {
                $actions[] = [
                    'key' => "{$item['plugin']}:{$item['key']}", 'label' => __($item['label']), 'confirm' => is_string($item['confirm']) ? __($item['confirm']) : $item['confirm'],
                    'url' => route('admin.extensions.action', ['resource' => $resource, 'plugin' => $item['plugin'], 'key' => $item['key']]),
                    ...($item['fields'] === [] ? [] : ['fields' => array_map(fn (array $field): array => array_filter([
                        'key' => $field['key'], 'label' => __($field['label']), 'required' => $field['required'] ?? false,
                        'placeholder' => isset($field['placeholder']) ? __($field['placeholder']) : null, 'maxlength' => $field['max'] ?? 255,
                        'options' => isset($field['options']) ? array_map(fn (int|string $value, string $label): array => ['value' => (string) $value, 'label' => __($label)], array_keys($field['options']), $field['options']) : null,
                    ], fn (mixed $value): bool => $value !== null), $item['fields'])]),
                ];
            }
        }

        return $actions;
    }

    public function tabs(string $resource, int $id): array
    {
        $tabs = [];
        foreach ($this->active('tab', $resource) as $item) {
            $rows = $this->guard($item, 'rows', fn (): array => (array) ($item['rows'])($id), null);
            if ($rows !== null) {
                $tabs[] = ['key' => "{$item['plugin']}:{$item['key']}", 'label' => __($item['label']), 'rows' => array_values(array_map(
                    fn (array $row): array => ['label' => (string) ($row['label'] ?? ''), 'value' => (string) ($row['value'] ?? '')], $rows,
                ))];
            }
        }

        return $tabs;
    }

    /**
     * Khoá input của plugin trong form (`extensions.<khoá>.<phần>.<trường>`): id plugin có dấu chấm, mà dấu chấm là
     * phân cấp trong validate/lỗi của Laravel → dùng dạng slug `vani-wishlist` (như đường dẫn Admin của plugin).
     */
    public static function inputKey(string $plugin): string
    {
        return str_replace('.', '-', $plugin);
    }

    /**
     * Công cụ đang bật theo khoá (cho controller thực thi).
     *
     * @return array<string, mixed>|null
     */
    public function findTool(string $resource, string $plugin, string $key): ?array
    {
        $item = $this->items['tool']["{$resource}|{$plugin}|{$key}"] ?? null;

        return $item !== null && $this->isActive($item['plugin']) ? $item : null;
    }

    /**
     * Thao tác đang bật theo khoá (cho controller thực thi).
     *
     * @return array<string, mixed>|null
     */
    public function findAction(string $resource, string $plugin, string $key): ?array
    {
        $item = $this->items['action']["{$resource}|{$plugin}|{$key}"] ?? null;

        return $item !== null && $this->isActive($item['plugin']) ? $item : null;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return list<FieldDefinition>
     */
    private function fields(array $item): array
    {
        return $item['fields'] instanceof Closure ? ($item['fields'])() : $item['fields'];
    }

    private function putModule(string $type, string $resource, string $module, Closure $resolve, int $order): void
    {
        if (! isset($this->resources[$resource])) {
            throw new \InvalidArgumentException("Tài nguyên Admin [{$resource}] chưa hỗ trợ mở rộng.");
        }

        $this->moduleItems[$type][] = compact('resource', 'module', 'resolve', 'order');
    }

    /**
     * @return list<array{resource: string, module: string, resolve: Closure, order: int}>
     */
    private function moduleParts(string $type, string $resource): array
    {
        $items = array_values(array_filter($this->moduleItems[$type], fn (array $item): bool => $item['resource'] === $resource));
        usort($items, fn (array $a, array $b): int => [$a['order'], $a['module']] <=> [$b['order'], $b['module']]);

        return $items;
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function put(string $type, string $resource, string $plugin, string $key, array $definition): void
    {
        if (! isset($this->resources[$resource])) {
            throw new \InvalidArgumentException("Tài nguyên Admin [{$resource}] chưa hỗ trợ mở rộng.");
        }
        if (preg_match('/^[a-z][a-z0-9_.-]{0,63}$/', $key) !== 1) {
            throw new \InvalidArgumentException("Khoá [{$key}] không hợp lệ.");
        }

        $this->items[$type]["{$resource}|{$plugin}|{$key}"] = ['resource' => $resource, 'plugin' => $plugin, 'key' => $key, ...$definition];
    }

    /**
     * Phần mở rộng Admin plugin đã đăng ký (kể cả khi plugin đang tắt) — trang chi tiết plugin, `vani:plugin:hooks`.
     *
     * @return list<array{type: string, resource: string, key: string}>
     */
    public function contributionsOf(string $pluginId): array
    {
        $result = [];
        foreach ($this->items as $type => $items) {
            foreach ($items as $item) {
                if ($item['plugin'] === $pluginId) {
                    $result[] = ['type' => $type, 'resource' => $item['resource'], 'key' => $item['key']];
                }
            }
        }
        usort($result, fn (array $a, array $b): int => [$a['resource'], $a['type'], $a['key']] <=> [$b['resource'], $b['type'], $b['key']]);

        return $result;
    }

    /**
     * Phần của plugin đang bật mà nhân viên hiện tại được xem: phần có `permission` chỉ hiện (và form section chỉ được
     * validate/lưu) khi có quyền đó — học từ slot có permission của Lunar 2.x; plugin không tự kiểm Gate trong closure.
     *
     * @return list<array<string, mixed>>
     */
    private function active(string $type, string $resource): array
    {
        $items = array_values(array_filter($this->items[$type], fn (array $item): bool => $item['resource'] === $resource && $this->isActive($item['plugin'])
            && (($item['permission'] ?? null) === null || Gate::allows($item['permission']))));
        usort($items, fn (array $a, array $b): int => [$a['order'], $a['plugin'], $a['key']] <=> [$b['order'], $b['plugin'], $b['key']]);

        return $items;
    }

    private function isActive(string $plugin): bool
    {
        return ($this->activation)()->isActive($plugin);
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function guard(array $item, string $operation, Closure $call, mixed $fallback): mixed
    {
        if ($this->breaker?->isOpen($item['plugin'])) {
            return $fallback;
        }
        try {
            return $call();
        } catch (Throwable $exception) {
            report($exception);
            Log::warning('Phần mở rộng Admin của plugin lỗi, bỏ qua.', ['plugin' => $item['plugin'], 'resource' => $item['resource'], 'key' => $item['key'], 'operation' => $operation]);
            $this->breaker?->recordFailure($item['plugin'], "admin:{$item['resource']}:{$operation}");

            return $fallback;
        }
    }
}
