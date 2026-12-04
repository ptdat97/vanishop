<?php

declare(strict_types=1);

namespace Modules\Extension\Tests\Fixtures;

use Modules\Shared\Contracts\PluginApi;

/**
 * Class API cho plugin còn dùng, có một hằng đã ngừng khuyến nghị — dùng trong test quét deprecation.
 */
#[PluginApi]
final class CurrentApi
{
    #[\Deprecated(message: 'dùng CurrentApi::LIMIT', since: '0.3.39')]
    public const int OLD_LIMIT = 10;

    public const int LIMIT = 10;

    public static function limit(): int
    {
        return self::LIMIT;
    }
}
