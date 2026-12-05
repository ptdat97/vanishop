<?php

declare(strict_types=1);

namespace Modules\Storefront\Application;

use Modules\Shared\Domain\BusinessRuleViolation;

/**
 * Lỗi Storefront API khi trang catalog không mở được bằng slug yêu cầu ({@see CatalogPageResolver}). Mã ổn định:
 * `storefront.slug_moved` (404, `details.slug` = slug hiện tại; client chuyển hướng 301) và
 * `storefront.product_discontinued` (410, `details.name`, `details.category_slug` để gợi ý qua `/products?category=`).
 */
final class CatalogPageUnavailable extends BusinessRuleViolation
{
    /**
     * @param  array<string, mixed>  $details_
     */
    private function __construct(private readonly string $code_, private readonly int $status_, string $message, private readonly array $details_)
    {
        parent::__construct($message);
    }

    public static function moved(string $slug): self
    {
        return new self('storefront.slug_moved', 404, __('storefront::messages.slug_moved'), ['slug' => $slug]);
    }

    /**
     * @param  array{name: string, category_slug: string|null}  $product
     */
    public static function discontinued(array $product): self
    {
        return new self('storefront.product_discontinued', 410, __('storefront::messages.product_discontinued'), [
            'name' => $product['name'],
            'category_slug' => $product['category_slug'],
        ]);
    }

    public function errorCode(): string
    {
        return $this->code_;
    }

    public function status(): int
    {
        return $this->status_;
    }

    public function details(): array
    {
        return $this->details_;
    }
}
