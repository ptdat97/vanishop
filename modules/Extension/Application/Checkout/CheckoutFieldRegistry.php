<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Checkout;

use InvalidArgumentException;
use Modules\Extension\Contracts\Data\FieldDefinition;

/**
 * Trường khách nhập ở checkout do plugin khai báo (G25, 0.5.159): giá trị gửi trong `extra[<plugin id>][<khoá>]`.
 *
 * Chỉ đăng ký và lọc theo trạng thái plugin (xem `PluginDirectoryService::checkoutFields()`). Kiểu được nhập ở checkout và
 * giới hạn do Checkout sở hữu — `Modules\Checkout\Contracts\CheckoutFieldPolicy`.
 */
final class CheckoutFieldRegistry
{
    /** @var array<string, list<FieldDefinition>> */
    private array $fields = [];

    /**
     * @param  list<FieldDefinition>  $fields
     */
    public function register(string $pluginId, array $fields): void
    {
        foreach ($fields as $field) {
            if (! $field instanceof FieldDefinition) {
                throw new InvalidArgumentException("Trường checkout của [{$pluginId}] phải là FieldDefinition.");
            }
        }
        $merged = [...($this->fields[$pluginId] ?? []), ...$fields];
        $keys = array_map(fn (FieldDefinition $field): string => $field->key, $merged);
        if (count(array_unique($keys)) !== count($keys)) {
            throw new InvalidArgumentException("Trường checkout của [{$pluginId}]: khoá không trùng.");
        }
        $this->fields[$pluginId] = $merged;
    }

    /**
     * @return array<string, list<FieldDefinition>>
     */
    public function all(): array
    {
        return $this->fields;
    }
}
