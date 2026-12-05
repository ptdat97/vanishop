<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Checkout;

use InvalidArgumentException;
use Modules\Extension\Contracts\Data\FieldDefinition;

/**
 * Trường khách nhập ở checkout do plugin khai báo (G25, 0.5.159): giá trị gửi trong `extra[<plugin id>][<khoá>]`.
 * Core kiểm theo khai báo khi đặt hàng, `quote` trả `extra_fields` để storefront (Blade và headless) dựng form.
 */
final class CheckoutFieldRegistry
{
    /** Kiểu nhập được ở checkout (không có media/video/repeater). */
    public const array TYPES = ['string', 'text', 'int', 'bool', 'select', 'date'];

    /** Giới hạn của Storefront API cho `extra.<plugin>` (CheckoutRequestForm). */
    public const int MAX_FIELDS = 20;

    /** @var array<string, list<FieldDefinition>> */
    private array $fields = [];

    /**
     * @param  list<FieldDefinition>  $fields
     */
    public function register(string $pluginId, array $fields): void
    {
        foreach ($fields as $field) {
            if (! $field instanceof FieldDefinition || ! in_array($field->type, self::TYPES, true)) {
                throw new InvalidArgumentException("Trường checkout của [{$pluginId}] phải là FieldDefinition kiểu ".implode('|', self::TYPES).'.');
            }
        }
        $merged = [...($this->fields[$pluginId] ?? []), ...$fields];
        $keys = array_map(fn (FieldDefinition $field): string => $field->key, $merged);
        if (count($merged) > self::MAX_FIELDS || count(array_unique($keys)) !== count($keys)) {
            throw new InvalidArgumentException("Trường checkout của [{$pluginId}]: tối đa ".self::MAX_FIELDS.' trường, khoá không trùng.');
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
