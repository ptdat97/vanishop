<?php

declare(strict_types=1);

namespace Modules\Extension\Contracts\Data;

use InvalidArgumentException;
use Modules\Shared\Contracts\PluginApi;

/**
 * Chuỗi giá trị theo nhãn (doanh thu theo ngày…). `style`: bar (cột) | line (đường) | area (vùng).
 * `overlays`: chuỗi phụ cùng nhãn vẽ chồng bằng đường nét đứt — vd. kỳ trước để so sánh.
 */
#[PluginApi]
final readonly class Series
{
    public const array STYLES = ['bar', 'line', 'area'];

    /**
     * @param  list<string>  $labels
     * @param  list<int|float>  $values
     * @param  list<SeriesOverlay>  $overlays
     */
    public function __construct(
        public array $labels,
        public array $values,
        public string $format = 'number',
        public string $label = '',
        public string $style = 'bar',
        public array $overlays = [],
    ) {
        Formats::guard($format);
        if (count($labels) !== count($values)) {
            throw new InvalidArgumentException('Series: số nhãn và số giá trị phải bằng nhau.');
        }
        if (! in_array($style, self::STYLES, true)) {
            throw new InvalidArgumentException("Series: kiểu [{$style}] không hợp lệ.");
        }
        foreach ($overlays as $overlay) {
            if (count($overlay->values) !== count($labels)) {
                throw new InvalidArgumentException('Series: chuỗi phụ phải có số giá trị bằng số nhãn.');
            }
        }
    }

    /**
     * @return array{kind: 'series', label: string, labels: list<string>, values: list<int|float>, format: string, style: string, overlays: list<array{label: string, values: list<int|float>}>}
     */
    public function toArray(): array
    {
        return [
            'kind' => 'series', 'label' => $this->label, 'labels' => $this->labels, 'values' => $this->values, 'format' => $this->format,
            'style' => $this->style, 'overlays' => array_map(fn (SeriesOverlay $overlay): array => $overlay->toArray(), $this->overlays),
        ];
    }
}
