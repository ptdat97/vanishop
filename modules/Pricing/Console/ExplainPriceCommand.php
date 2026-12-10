<?php

declare(strict_types=1);

namespace Modules\Pricing\Console;

use Illuminate\Console\Command;
use Modules\Catalog\Contracts\VariantDirectory;
use Modules\Pricing\Contracts\Data\PriceDecision;
use Modules\Pricing\Contracts\Data\PricingContext;
use Modules\Pricing\Contracts\PriceResolver;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Support\MoneyFormatter;

/**
 * Decision trace tại chỗ (0.5.198): vì sao SKU có giá này ngay bây giờ, cho khách vãng lai hoặc một khách cụ thể — cùng
 * PriceResolver với giỏ/checkout (strategy, hook plugin, kẹp trần). Chỉ đọc. Giá đã chụp của đơn xem ở Admin → Đơn hàng.
 */
final class ExplainPriceCommand extends Command
{
    protected $signature = 'vani:pricing:explain {sku : SKU cần giải thích} {--customer= : id khách (giá thành viên theo nhóm khách)}';

    protected $description = 'Giải thích vì sao SKU có giá hiện tại: bảng giá đã xét, lý do thắng, bảng bị loại, plugin đổi giá';

    public function handle(VariantDirectory $variants, PriceResolver $prices, CurrentContext $context, MoneyFormatter $formatter): int
    {
        $sku = (string) $this->argument('sku');
        $variant = $variants->findBySkus([$sku])[$sku] ?? null;
        if ($variant === null) {
            $this->error(__('pricing::texts.explain.sku_not_found', ['sku' => $sku]));

            return self::FAILURE;
        }

        $customerId = $this->option('customer') === null ? null : (int) $this->option('customer');
        $price = $context->runAs(ContextScope::system('vani:pricing:explain'),
            fn () => $prices->forVariants([$variant->id], new PricingContext(time(), customerId: $customerId))[$variant->id] ?? null);
        if ($price === null) {
            $this->warn(__('pricing::texts.explain.no_price', ['sku' => $sku]));

            return self::SUCCESS;
        }

        $money = fn (?int $amount): string => $amount === null ? '—' : $formatter->formatAmount($amount, $price->amount->currency->code);
        $decision = $price->decision ?? new PriceDecision('', PriceDecision::REASON_STRATEGY);
        $this->line(__('pricing::texts.explain.price', ['sku' => $sku, 'amount' => $formatter->format($price->amount), 'compare_at' => $money($price->compareAt?->amount)]));
        $this->line(__("pricing::texts.explain.reason.{$decision->reason}", ['list' => $price->priceListCode, 'strategy' => $decision->strategy]));

        if ($decision->candidates !== []) {
            $this->table(
                [__('pricing::texts.explain.price_list'), __('pricing::texts.explain.type'), __('pricing::texts.explain.priority'), __('pricing::texts.explain.amount'), __('pricing::texts.explain.result')],
                array_map(fn (array $candidate): array => [$candidate['price_list_code'], $candidate['type'], $candidate['priority'], $money($candidate['amount']),
                    __("pricing::texts.explain.outcome.{$candidate['outcome']}")], $decision->candidates),
            );
        }
        foreach ($decision->excluded as $excluded) {
            $this->line(__("pricing::texts.explain.excluded.{$excluded['reason']}", ['list' => $excluded['price_list_code']]));
        }
        if ($decision->adjustment !== null) {
            $this->line(__("pricing::texts.explain.adjusted.{$decision->adjustment['by']}", ['amount' => $money($decision->adjustment['original_amount'])]));
        }

        return self::SUCCESS;
    }
}
