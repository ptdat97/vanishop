<?php

declare(strict_types=1);

namespace Modules\Customer\Application;

use Illuminate\Contracts\Database\Query\Builder;

/**
 * Lọc khách theo hành vi mua: số đơn, tổng chi tiêu (tiền tệ của cửa hàng, minor unit) và lần mua gần nhất. Đọc số liệu đã lưu
 * ở hồ sơ khách ({@see CustomerStats}: không tính đơn huỷ, đơn thay thế khi đổi hàng không phải một lần mua). Lần mua gần nhất
 * tính lùi từ hôm nay nên bộ lọc đã lưu luôn cho danh sách mới.
 */
final readonly class PurchaseFilter
{
    /** Khoá query trên URL danh sách khách. */
    public const array KEYS = ['orders_min', 'orders_max', 'spent_min', 'spent_max', 'last_order'];

    /** Lựa chọn "Lần mua gần nhất" => số ngày; `over_*` chỉ gồm khách đã từng mua. */
    private const array LAST_ORDER = ['within_30' => 30, 'within_90' => 90, 'over_60' => 60, 'over_90' => 90, 'over_180' => 180, 'over_365' => 365];

    private function __construct(
        private ?int $ordersMin,
        private ?int $ordersMax,
        private ?int $spentMin,
        private ?int $spentMax,
        private ?string $lastOrder,
    ) {}

    /**
     * Giá trị lạ (không phải số nguyên không âm, mã không có trong danh sách) bị bỏ qua như các bộ lọc khác của danh sách.
     *
     * @param  array<array-key, mixed>  $query
     */
    public static function fromQuery(array $query): self
    {
        $number = fn (string $key): ?int => is_scalar($query[$key] ?? null) && preg_match('/^\d{1,15}$/', (string) $query[$key]) === 1 ? (int) $query[$key] : null;
        $lastOrder = $query['last_order'] ?? null;

        return new self(
            $number('orders_min'), $number('orders_max'), $number('spent_min'), $number('spent_max'),
            is_string($lastOrder) && array_key_exists($lastOrder, self::LAST_ORDER) ? $lastOrder : null,
        );
    }

    /**
     * @return list<string>
     */
    public static function lastOrderOptions(): array
    {
        return array_keys(self::LAST_ORDER);
    }

    /**
     * @template TBuilder of Builder
     *
     * @param  TBuilder  $query  truy vấn trên bảng `customers`
     * @return TBuilder
     */
    public function apply(Builder $query): Builder
    {
        foreach ([['orders_count', '>=', $this->ordersMin], ['orders_count', '<=', $this->ordersMax], ['total_spent', '>=', $this->spentMin], ['total_spent', '<=', $this->spentMax]] as [$column, $operator, $value]) {
            if ($value !== null) {
                $query->where($column, $operator, $value);
            }
        }
        if ($this->lastOrder !== null) {
            $query->where('last_order_at', str_starts_with($this->lastOrder, 'within_') ? '>=' : '<', now()->subDays(self::LAST_ORDER[$this->lastOrder]));
        }

        return $query;
    }

    /**
     * Giá trị đang áp cho prop `filters` của trang.
     *
     * @return array{orders_min: int|null, orders_max: int|null, spent_min: int|null, spent_max: int|null, last_order: string|null}
     */
    public function toArray(): array
    {
        return [
            'orders_min' => $this->ordersMin, 'orders_max' => $this->ordersMax,
            'spent_min' => $this->spentMin, 'spent_max' => $this->spentMax, 'last_order' => $this->lastOrder,
        ];
    }
}
