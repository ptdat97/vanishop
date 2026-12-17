<?php

declare(strict_types=1);

namespace Modules\Extension\Contracts\Data;

use Modules\Shared\Contracts\PluginApi;

/**
 * Một con số (doanh thu hôm nay, số đơn chờ xử lý…). `format`: number | money (đơn vị nhỏ nhất, VND) | percent.
 *
 * `previous`: giá trị kỳ trước để Admin hiện % thay đổi; `trend`: các giá trị theo thời gian để vẽ đường nhỏ
 * (sparkline) dưới con số. Cả hai tuỳ chọn.
 */
#[PluginApi]
final readonly class Metric
{
    /**
     * @param  list<int|float>  $trend
     */
    public function __construct(
        public string $label,
        public int|float $value,
        public string $format = 'number',
        public ?string $hint = null,
        public int|float|null $previous = null,
        public array $trend = [],
    ) {
        Formats::guard($format);
    }

    /**
     * @return array{kind: 'metric', label: string, value: int|float, format: string, hint: string|null, previous: int|float|null, trend: list<int|float>}
     */
    public function toArray(): array
    {
        return ['kind' => 'metric', 'label' => $this->label, 'value' => $this->value, 'format' => $this->format, 'hint' => $this->hint, 'previous' => $this->previous, 'trend' => $this->trend];
    }
}
