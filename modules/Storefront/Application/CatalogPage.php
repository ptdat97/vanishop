<?php

declare(strict_types=1);

namespace Modules\Storefront\Application;

/**
 * Kết quả {@see CatalogPageResolver}: đúng một trong `data` (có trang), `movedTo` (slug hiện tại), `discontinued`
 * (`{name, category_slug}`), hoặc không có gì (không tồn tại).
 */
final readonly class CatalogPage
{
    /**
     * @param  array<string, mixed>|null  $data
     * @param  array{name: string, category_slug: string|null}|null  $discontinued
     */
    private function __construct(
        public ?array $data,
        public ?string $movedTo,
        public ?array $discontinued,
    ) {}

    /** @param  array<string, mixed>  $data */
    public static function found(array $data): self
    {
        return new self($data, null, null);
    }

    public static function moved(string $slug): self
    {
        return new self(null, $slug, null);
    }

    /** @param  array{name: string, category_slug: string|null}  $product */
    public static function discontinued(array $product): self
    {
        return new self(null, null, $product);
    }

    public static function notFound(): self
    {
        return new self(null, null, null);
    }

    /**
     * Storefront API: dữ liệu trang, hoặc lỗi ổn định — slug cũ → `storefront.slug_moved` (404), ngừng bán →
     * `storefront.product_discontinued` (410), không có → 404 với `$notFound`.
     *
     * @return array<string, mixed>
     */
    public function orFail(string $notFound): array
    {
        if ($this->data !== null) {
            return $this->data;
        }
        if ($this->movedTo !== null) {
            throw CatalogPageUnavailable::moved($this->movedTo);
        }
        if ($this->discontinued !== null) {
            throw CatalogPageUnavailable::discontinued($this->discontinued);
        }
        abort(404, $notFound);
    }
}
