<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Checkout;

use Closure;
use InvalidArgumentException;
use Modules\Extension\Contracts\Data\FieldDefinition;

/**
 * Trường khách nhập ở checkout do plugin khai báo (G25, 0.5.159): giá trị gửi trong `extra[<plugin id>][<khoá>]`.
 *
 * Chỉ đăng ký, tính theo ngữ cảnh và lọc theo trạng thái plugin (xem `PluginDirectoryService::checkoutFields()`). Kiểu được
 * nhập ở checkout, giới hạn và ngữ cảnh do Checkout sở hữu — `Modules\Checkout\Contracts\CheckoutFieldPolicy`,
 * `CheckoutFieldContext`. Từ 0.5.203 plugin khai báo được closure nhận ngữ cảnh (khách, tổng tiền) để ẩn trường hay đặt
 * gợi ý/giới hạn theo từng lần.
 */
final class CheckoutFieldRegistry
{
    /** @var array<string, list<list<FieldDefinition>|Closure(object|null): list<FieldDefinition>>> */
    private array $sources = [];

    /**
     * @param  list<FieldDefinition>|Closure(object|null): list<FieldDefinition>  $fields
     */
    public function register(string $pluginId, array|Closure $fields): void
    {
        if (is_array($fields)) {
            $this->check($pluginId, [...$this->staticFields($pluginId), ...$fields]);
        }
        $this->sources[$pluginId][] = $fields;
    }

    /**
     * Plugin id đã khai báo trường checkout.
     *
     * @return list<string>
     */
    public function plugins(): array
    {
        return array_keys($this->sources);
    }

    /**
     * Trường của một plugin trong ngữ cảnh đã cho (closure được gọi mỗi lần).
     *
     * @return list<FieldDefinition>
     */
    public function resolve(string $pluginId, ?object $context): array
    {
        $fields = [];
        foreach ($this->sources[$pluginId] ?? [] as $source) {
            array_push($fields, ...($source instanceof Closure ? (array) $source($context) : $source));
        }
        $this->check($pluginId, $fields);

        return $fields;
    }

    /**
     * @return list<FieldDefinition>
     */
    private function staticFields(string $pluginId): array
    {
        return array_merge([], ...array_filter($this->sources[$pluginId] ?? [], 'is_array'));
    }

    /**
     * @param  array<array-key, mixed>  $fields
     */
    private function check(string $pluginId, array $fields): void
    {
        foreach ($fields as $field) {
            if (! $field instanceof FieldDefinition) {
                throw new InvalidArgumentException("Trường checkout của [{$pluginId}] phải là FieldDefinition.");
            }
        }
        $keys = array_map(fn (FieldDefinition $field): string => $field->key, $fields);
        if (count(array_unique($keys)) !== count($keys)) {
            throw new InvalidArgumentException("Trường checkout của [{$pluginId}]: khoá không trùng.");
        }
        $switches = array_map(fn (FieldDefinition $field): string => $field->key, array_filter($fields, fn (FieldDefinition $field): bool => $field->type === 'bool' && $field->showWhen === null));
        foreach ($fields as $field) {
            if ($field->showWhen !== null && ! in_array($field->showWhen, $switches, true)) {
                throw new InvalidArgumentException("Trường checkout [{$field->key}] của [{$pluginId}] chỉ hiện theo ô bool luôn hiện của cùng plugin, không có [{$field->showWhen}].");
            }
        }
    }
}
