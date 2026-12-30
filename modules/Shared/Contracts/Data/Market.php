<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts\Data;

use Modules\Shared\Contracts\PluginApi;

/**
 * Thị trường (ADR-061): các nước giao tới, tiền tệ và ngôn ngữ mặc định. Không tách catalog, khách hàng hay tồn kho.
 */
#[PluginApi(PluginApi::EXPERIMENTAL)]
final readonly class Market
{
    /**
     * @param  list<string>  $countries  mã ISO 3166-1 alpha-2
     */
    public function __construct(
        public string $code,
        public string $currencyCode,
        public string $defaultLocale,
        public array $countries,
        public bool $isDefault,
        public bool $isActive,
    ) {}
}
