<?php

declare(strict_types=1);

namespace Plugin\Reports\Infrastructure;

use Modules\Extension\Contracts\Data\ReportPeriod;
use Modules\Extension\Facades\Hook;
use Modules\Ordering\Contracts\OrderStatistics;
use Modules\Returns\Contracts\ReturnStatistics;

/**
 * Lợi nhuận gộp từ các dòng đã chụp giá vốn lúc đặt. Doanh thu thiếu ảnh chụp được báo riêng.
 */
final class GrossProfit
{
    public function __construct(private readonly OrderStatistics $statistics, private readonly ReturnStatistics $returns) {}

    /**
     * Có nguồn giá vốn nào đang bật không.
     */
    public function hasCostSource(): bool
    {
        return Hook::hasListeners('vani.pricing.unit_costs');
    }

    /**
     * Dòng bán theo ngày và SKU. Giá vốn món gửi thay khi đổi hàng chỉ tính phần chênh với món khách trả lại (L134): báo cáo
     * này không tính hàng trả, tính đủ cả hai món thì một lần bán bị trừ giá vốn hai lần.
     *
     * @return list<array{day: string, variant_id: int, sku: string, product_name: string, quantity: int, revenue: int, costed_quantity: int, costed_revenue: int, cost_at_sale: int}>
     */
    public function lines(ReportPeriod $period): array
    {
        $credits = $this->exchangeCredits($period);

        return array_map(function (array $line) use ($credits): array {
            $line['cost_at_sale'] -= $credits["{$line['day']}|{$line['variant_id']}"] ?? 0;

            return $line;
        }, $this->statistics->variantSales($period->from, $period->to, $period->timezone));
    }

    /**
     * Giá vốn món khách trả lại, chia vào các món gửi thay theo giá vốn của chúng. Món trả lại không có giá vốn → không biết
     * phần chênh, trừ hết giá vốn món gửi thay (doanh thu của món gốc cũng đứng ngoài lợi nhuận).
     *
     * @return array<string, int> "ngày|variant id" => số trừ khỏi giá vốn
     */
    private function exchangeCredits(ReportPeriod $period): array
    {
        $exchanges = $this->statistics->exchangeOrders($period->from, $period->to, $period->timezone);
        if ($exchanges === []) {
            return [];
        }
        $returned = [];
        foreach ($this->returns->resolvedByOrders(array_values(array_unique(array_column($exchanges, 'parent_order_id')))) as $requests) {
            foreach ($requests as $request) {
                if ($request['replacement_order_id'] !== null) {
                    $returned[$request['replacement_order_id']] = $request['lines'];
                }
            }
        }
        $unitCosts = $this->statistics->unitCostsAtSale(array_column(array_merge(...array_values($returned)), 'order_line_id'));

        $credits = [];
        foreach ($exchanges as $orderId => $exchange) {
            $lines = array_values(array_filter($exchange['lines'], fn (array $line): bool => $line['cost_at_sale'] !== null));
            $cost = array_sum(array_column($lines, 'cost_at_sale'));
            if (! isset($returned[$orderId]) || $cost === 0) {
                continue;
            }
            $credit = 0;
            foreach ($returned[$orderId] as $line) {
                $unitCost = $unitCosts[$line['order_line_id']] ?? null;
                if ($unitCost === null) {
                    $credit = $cost;
                    break;
                }
                $credit += $unitCost * $line['quantity'];
            }
            // Có món gửi thay thiếu giá vốn: phần đã biết không được thành số âm.
            $remaining = count($lines) < count($exchange['lines']) ? min($credit, $cost) : $credit;
            foreach ($lines as $line) {
                $share = $cost === 0 ? 0 : intdiv($remaining * $line['cost_at_sale'], $cost);
                $remaining -= $share;
                $cost -= $line['cost_at_sale'];
                $key = "{$exchange['day']}|{$line['variant_id']}";
                $credits[$key] = ($credits[$key] ?? 0) + $share;
            }
        }

        return $credits;
    }

    /**
     * Cộng dồn các dòng: doanh thu chỉ của SKU có giá vốn (`revenue`), doanh thu SKU thiếu giá vốn (`uncosted_revenue`).
     *
     * @param  list<array{revenue: int, costed_revenue: int, cost_at_sale: int}>  $lines
     * @return array{revenue: int, cost: int, profit: int, margin: float|null, uncosted_revenue: int}
     */
    public static function sum(array $lines): array
    {
        $revenue = $cost = $uncosted = 0;
        foreach ($lines as $line) {
            $uncosted += $line['revenue'] - $line['costed_revenue'];
            $revenue += $line['costed_revenue'];
            $cost += $line['cost_at_sale'];
        }

        return ['revenue' => $revenue, 'cost' => $cost, 'profit' => $revenue - $cost, 'margin' => $revenue === 0 ? null : round(($revenue - $cost) * 100 / $revenue, 1), 'uncosted_revenue' => $uncosted];
    }
}
