<?php

declare(strict_types=1);

namespace Modules\Storefront\Application\Blocks;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\Support\Htmlable;
use JsonSerializable;

/**
 * Dữ liệu view của khối (`StorefrontBlock::resolve()`) → dữ liệu `GET /pages/home`: HTML (Htmlable) thành chuỗi, object
 * thành mảng. Dùng chung cho API và `StorefrontBlockContract` (kiểm khớp schema của loại khối — G15).
 */
final class BlockJson
{
    public static function of(mixed $value): mixed
    {
        return match (true) {
            $value instanceof Htmlable => $value->toHtml(),
            $value instanceof JsonSerializable => self::of($value->jsonSerialize()),
            $value instanceof Arrayable => self::of($value->toArray()),
            is_array($value) => array_map(self::of(...), $value),
            is_object($value) => self::of(get_object_vars($value)),
            default => $value,
        };
    }
}
