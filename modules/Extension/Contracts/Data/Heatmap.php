<?php

declare(strict_types=1);

namespace Modules\Extension\Contracts\Data;

use InvalidArgumentException;
use Modules\Shared\Contracts\PluginApi;

/**
 * Lưới giá trị hai chiều (doanh thu theo thứ × tuần, đơn theo giờ × thứ…), Admin tô màu theo độ lớn.
 * `values[hàng][cột]`, hàng theo `rows`, cột theo `columns`; null = ô không có dữ liệu (để trống).
 */
#[PluginApi]
final readonly class Heatmap
{
    /**
     * @param  list<string>  $columns
     * @param  list<string>  $rows
     * @param  list<list<int|float|null>>  $values
     */
    public function __construct(
        public array $columns,
        public array $rows,
        public array $values,
        public string $format = 'number',
        public string $label = '',
    ) {
        Formats::guard($format);
        if (count($values) !== count($rows)) {
            throw new InvalidArgumentException('Heatmap: số hàng giá trị phải bằng số nhãn hàng.');
        }
        foreach ($values as $row) {
            if (count($row) !== count($columns)) {
                throw new InvalidArgumentException('Heatmap: mỗi hàng phải có số giá trị bằng số nhãn cột.');
            }
        }
    }

    /**
     * @return array{kind: 'heatmap', label: string, columns: list<string>, rows: list<string>, values: list<list<int|float|null>>, format: string}
     */
    public function toArray(): array
    {
        return ['kind' => 'heatmap', 'label' => $this->label, 'columns' => $this->columns, 'rows' => $this->rows, 'values' => $this->values, 'format' => $this->format];
    }
}
