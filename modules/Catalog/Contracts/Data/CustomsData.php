<?php

declare(strict_types=1);

namespace Modules\Catalog\Contracts\Data;

/**
 * Dữ liệu hải quan đủ của một SKU (ADR-061 §8). `weightGram` là khối lượng đã nhập, không dùng khối lượng mặc định của cửa hàng.
 */
final readonly class CustomsData
{
    public function __construct(
        public string $hsCode,
        public string $originCountry,
        public string $description,
        public int $weightGram,
    ) {}

    /**
     * Dạng chụp vào dòng đơn.
     *
     * @return array{hs_code: string, origin_country: string, description: string, weight_gram: int}
     */
    public function toArray(): array
    {
        return ['hs_code' => $this->hsCode, 'origin_country' => $this->originCountry, 'description' => $this->description, 'weight_gram' => $this->weightGram];
    }
}
