<?php

declare(strict_types=1);

namespace Modules\Checkout\Contracts;

use Modules\Extension\Contracts\Data\FieldDefinition;

/**
 * Chính sách trường checkout do plugin khai báo (G25): kiểu được nhập ở checkout và giới hạn. Checkout sở hữu chính sách
 * này — Extension chỉ đăng ký và lọc theo trạng thái plugin, không quyết định kiểu/giới hạn.
 */
final class CheckoutFieldPolicy
{
    /** Kiểu nhập được ở checkout (không có media/video/repeater/rich_text — đặc thù của màn hình Admin). */
    public const array TYPES = ['string', 'text', 'int', 'bool', 'select', 'date'];

    /** Số plugin tối đa được gửi `extra.<plugin id>` trong một request checkout. */
    public const int MAX_PLUGINS = 10;

    /** Số trường tối đa mỗi plugin khai báo ở checkout. */
    public const int MAX_FIELDS_PER_PLUGIN = 20;

    /**
     * Chỉ giữ trường có kiểu được checkout hỗ trợ.
     *
     * @param  list<FieldDefinition>  $fields
     * @return list<FieldDefinition>
     */
    public static function supported(array $fields): array
    {
        return array_values(array_filter($fields, fn (FieldDefinition $field): bool => in_array($field->type, self::TYPES, true)));
    }
}
