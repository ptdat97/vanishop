<?php

declare(strict_types=1);

namespace Modules\Identity\Application;

use Modules\Shared\Support\ContactMask;
use Modules\Shared\Support\Phones;

/**
 * Nội dung `changes` của một dòng nhật ký thành các cặp tên – giá trị để đọc. Quyền xem nhật ký không kèm quyền xem thông tin
 * khách, nên luôn che số điện thoại, email, địa chỉ, tên người nhận và số tài khoản, kể cả khi nằm trong ghi chú tự do.
 */
final class AuditChanges
{
    private const string PHONE_KEY = '/phone/i';

    private const string EMAIL_KEY = '/email/i';

    /** Khoá có giá trị bị che hẳn; `q` là chữ nhân viên gõ để tìm khách khi xuất đơn. */
    private const string HIDDEN_KEY = '/address|street|full_name|recipient|account_number|account_holder|password|secret|token|^q$/i';

    public function __construct(private readonly AuditTexts $texts) {}

    /**
     * @param  array<array-key, mixed>|null  $changes
     * @return list<array{label: string, value: string}>
     */
    public function rows(?array $changes): array
    {
        return $this->flatten($changes ?? [], '');
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return list<array{label: string, value: string}>
     */
    private function flatten(array $values, string $parent): array
    {
        $rows = [];
        foreach ($values as $key => $value) {
            $name = is_int($key) ? (string) ($key + (array_is_list($values) ? 1 : 0)) : $this->texts->field($key);
            $label = $parent === '' ? $name : "{$parent} › {$name}";
            $rows = is_array($value) && $value !== [] && ! $this->isScalarList($value) && ! $this->isHidden((string) $key)
                ? [...$rows, ...$this->flatten($value, $label)]
                : [...$rows, ['label' => $label, 'value' => $this->value((string) $key, $value)]];
        }

        return $rows;
    }

    private function value(string $key, mixed $value): string
    {
        if ($value === null || $value === '' || $value === []) {
            return '—';
        }
        if ($this->isHidden($key)) {
            return ContactMask::HIDDEN;
        }
        if (is_array($value)) {
            return implode(', ', array_map(fn (mixed $item): string => $this->value($key, $item), $value));
        }
        if (is_bool($value)) {
            return $value ? __('identity::audit.values.yes') : __('identity::audit.values.no');
        }

        return match (1) {
            preg_match(self::PHONE_KEY, $key) => ContactMask::phone((string) $value),
            preg_match(self::EMAIL_KEY, $key) => (string) ContactMask::email((string) $value),
            default => is_string($value) ? $this->maskText($value) : (string) json_encode($value),
        };
    }

    /** Số điện thoại, email lẫn trong chữ tự do (lý do, ghi chú, giá trị nhập ở thao tác của plugin). */
    private function maskText(string $text): string
    {
        $text = (string) preg_replace_callback('/[^\s@<>,;:"\']+@[^\s@<>,;:"\']+\.[^\s@<>,;:"\']+/u', fn (array $match): string => (string) ContactMask::email($match[0]), $text);

        return (string) preg_replace_callback('/(?<![\w+])\+?\d(?:[ .-]?\d){7,14}(?!\w)/u', fn (array $match): string => Phones::recognize($match[0])?->masked() ?? $match[0], $text);
    }

    private function isHidden(string $key): bool
    {
        return preg_match(self::HIDDEN_KEY, $key) === 1;
    }

    /**
     * @param  array<array-key, mixed>  $value
     */
    private function isScalarList(array $value): bool
    {
        return array_is_list($value) && ! array_any($value, fn (mixed $item): bool => is_array($item));
    }
}
