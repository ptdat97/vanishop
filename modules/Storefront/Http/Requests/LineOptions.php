<?php

declare(strict_types=1);

namespace Modules\Storefront\Http\Requests;

use Illuminate\Validation\ValidationException;
use Modules\Extension\Contracts\PluginDirectory;

/**
 * Tuỳ chọn dòng giỏ `options.<tính năng>.<field>`: kiểm tra hình thức (plugin chưa khai tên tính năng thì dùng id, có dấu chấm, nên
 * không dùng rule wildcard của Laravel), rồi đổi về id plugin (ADR-065). Kiểm tra nghiệp vụ do CartLineOption của plugin làm.
 */
final class LineOptions
{
    /**
     * @return array<string, array<string, scalar|null>> id plugin → giá trị
     */
    public static function from(mixed $input): array
    {
        if ($input === null || $input === '') {
            return [];
        }

        $valid = is_array($input) && count($input) <= 10;
        foreach ($valid ? $input : [] as $feature => $values) {
            $valid = $valid && is_string($feature) && preg_match('/^[a-z0-9._-]{1,64}$/', $feature) === 1 && is_array($values) && count($values) <= 20;
            foreach ($valid ? $values : [] as $field => $value) {
                $valid = $valid && is_string($field) && (is_scalar($value) || $value === null) && mb_strlen((string) $value) <= 500;
            }
        }

        if (! $valid) {
            throw ValidationException::withMessages(['options' => __('validation.array', ['attribute' => 'options'])]);
        }

        return app(PluginDirectory::class)->byPlugin($input);
    }
}
