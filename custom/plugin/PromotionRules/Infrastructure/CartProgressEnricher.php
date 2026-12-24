<?php

declare(strict_types=1);

namespace Plugin\PromotionRules\Infrastructure;

/** Giỏ (lệnh xem): tiến độ miễn phí giao, khi Admin bật ở trang giỏ. Phần trăm tính trên tạm tính giỏ. */
final class CartProgressEnricher extends ProgressEnricher
{
    public function resource(): string
    {
        return 'cart';
    }

    protected function progress(array $item): ?array
    {
        return $this->progress->shownOn('cart') && isset($item['subtotal'])
            ? $this->progress->forPresented($item, (int) $item['subtotal']['amount'], (string) $item['subtotal']['currency'])
            : null;
    }
}
