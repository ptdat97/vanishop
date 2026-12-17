<?php

declare(strict_types=1);

namespace Modules\Extension\Contracts\Data;

use InvalidArgumentException;
use Modules\Shared\Contracts\PluginApi;

/**
 * Tỷ trọng các phần của một tổng (doanh thu theo kênh, theo phương thức thanh toán…), Admin vẽ biểu đồ vòng.
 * Giá trị không âm; nên gộp phần nhỏ thành "Khác" để không quá 8 phần.
 */
#[PluginApi]
final readonly class Breakdown
{
    /**
     * @param  list<string>  $labels
     * @param  list<int|float>  $values
     */
    public function __construct(
        public array $labels,
        public array $values,
        public string $format = 'number',
        public string $label = '',
    ) {
        Formats::guard($format);
        if (count($labels) !== count($values)) {
            throw new InvalidArgumentException('Breakdown: số nhãn và số giá trị phải bằng nhau.');
        }
        foreach ($values as $value) {
            if ($value < 0) {
                throw new InvalidArgumentException('Breakdown: giá trị không được âm.');
            }
        }
    }

    /**
     * @return array{kind: 'breakdown', label: string, labels: list<string>, values: list<int|float>, format: string}
     */
    public function toArray(): array
    {
        return ['kind' => 'breakdown', 'label' => $this->label, 'labels' => $this->labels, 'values' => $this->values, 'format' => $this->format];
    }
}
