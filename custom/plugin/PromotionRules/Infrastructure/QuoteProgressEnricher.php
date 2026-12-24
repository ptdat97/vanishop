<?php

declare(strict_types=1);

namespace Plugin\PromotionRules\Infrastructure;

/** Báo giá thanh toán: tiến độ miễn phí giao, khi Admin bật ở trang thanh toán. Phần trăm tính trên tiền hàng sau giảm giá, không gồm phí giao. */
final class QuoteProgressEnricher extends ProgressEnricher
{
    public function resource(): string
    {
        return 'quote';
    }

    protected function progress(array $item): ?array
    {
        if (! $this->progress->shownOn('checkout') || ($item['lines'] ?? []) === []) {
            return null;
        }
        $merchandise = array_sum(array_map(fn (array $line): int => (int) $line['total']['amount'], $item['lines']));

        return $this->progress->forPresented($item, $merchandise, (string) $item['currency']);
    }
}
