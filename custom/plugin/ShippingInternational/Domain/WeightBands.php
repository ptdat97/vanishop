<?php

declare(strict_types=1);

namespace Plugin\ShippingInternational\Domain;

/**
 * Các mức cân của một nước: đơn nặng tới `max_grams` (tính cả mức đó) trả `fee`. Luôn xếp tăng dần.
 */
final readonly class WeightBands
{
    /** @var list<array{max_grams: int, fee: int}> */
    public array $bands;

    /**
     * @param  list<array{max_grams: int, fee: int}>  $bands
     */
    public function __construct(array $bands)
    {
        usort($bands, fn (array $a, array $b): int => $a['max_grams'] <=> $b['max_grams']);
        $this->bands = $bands;
    }

    /** Phí cho khối lượng này; vượt mức cao nhất → null (không báo phí thấp hơn thực tế). */
    public function feeFor(int $grams): ?int
    {
        return array_find($this->bands, fn (array $band): bool => $grams <= $band['max_grams'])['fee'] ?? null;
    }
}
