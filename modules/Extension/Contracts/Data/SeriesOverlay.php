<?php

declare(strict_types=1);

namespace Modules\Extension\Contracts\Data;

use Modules\Shared\Contracts\PluginApi;

/**
 * Chuỗi phụ của `Series` (cùng nhãn, cùng định dạng), vd. doanh thu kỳ trước.
 */
#[PluginApi]
final readonly class SeriesOverlay
{
    /**
     * @param  list<int|float>  $values
     */
    public function __construct(
        public string $label,
        public array $values,
    ) {}

    /**
     * @return array{label: string, values: list<int|float>}
     */
    public function toArray(): array
    {
        return ['label' => $this->label, 'values' => $this->values];
    }
}
