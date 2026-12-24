<?php

declare(strict_types=1);

namespace Modules\Returns\Application;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Returns\Contracts\Returns;
use Modules\Returns\Contracts\ReturnStatistics;
use Modules\Returns\Domain\ReturnStatus;
use Modules\Returns\Persistence\Models\ReturnRequest;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Support\StoreCurrency;

final class EloquentReturnStatistics implements ReturnStatistics
{
    private const array REFUND_COLUMNS = [
        'return_lines.id', 'return_lines.return_request_id', 'return_lines.refund_amount', 'return_requests.status', 'return_requests.resolution',
        'return_requests.refunded_amount', 'return_requests.return_shipping_fee', 'return_requests.return_shipping_payer', 'return_requests.currency_code',
    ];

    public function __construct(
        private readonly Returns $returns,
        private readonly ReturnRecords $records,
    ) {}

    public function byVariant(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $lines = $this->lines($from, $to)->orderBy('return_lines.id')->get(['return_lines.variant_id', 'return_lines.quantity', ...self::REFUND_COLUMNS])->all();
        $refunds = $this->actualRefunds($lines);
        $variants = [];
        foreach ($lines as $line) {
            $id = (int) $line->variant_id;
            $variants[$id] ??= ['variant_id' => $id, 'quantity' => 0, 'refund_amount' => 0];
            $variants[$id]['quantity'] += (int) $line->quantity;
            $variants[$id]['refund_amount'] += $refunds[(int) $line->id];
        }
        usort($variants, fn (array $a, array $b): int => [$b['quantity'], $a['variant_id']] <=> [$a['quantity'], $b['variant_id']]);

        return $variants;
    }

    public function byReason(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $locale = app()->getLocale();
        $storeFault = DB::table('return_reasons')->where('store_fault', true)->pluck('code')->all();
        // Phí ship cửa hàng chịu: theo yêu cầu (không nhân theo số dòng của yêu cầu).
        $storeShipping = DB::table('return_requests')
            ->where('status', ReturnStatus::Resolved->value)->where('return_shipping_payer', 'store')
            ->where('created_at', '>=', $this->utc($from))->where('created_at', '<', $this->utc($to))
            ->groupBy('reason_code')->selectRaw('reason_code, sum('.StoreCurrency::amountSql('return_shipping_fee').') as fee')->pluck('fee', 'reason_code');

        return $this->lines($from, $to)
            ->selectRaw('return_requests.reason_code, count(distinct return_requests.id) as requests, sum(return_lines.quantity) as quantity')
            ->groupBy('return_requests.reason_code')->orderByDesc('requests')->orderBy('return_requests.reason_code')->get()
            ->map(fn (object $row): array => [
                'reason_code' => (string) $row->reason_code, 'label' => $this->returns->reasonLabel((string) $row->reason_code, $locale),
                'store_fault' => in_array((string) $row->reason_code, $storeFault, true),
                'requests' => (int) $row->requests, 'quantity' => (int) $row->quantity,
                'store_shipping_fee' => (int) ($storeShipping[(string) $row->reason_code] ?? 0),
            ])->all();
    }

    private function utc(DateTimeImmutable $at): string
    {
        return $at->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    public function byOrders(array $orderIds): array
    {
        $result = [];
        foreach (array_chunk(array_values(array_unique(array_map('intval', $orderIds))), 1000) as $chunk) {
            $lines = DB::table('return_lines')
                ->join('return_requests', 'return_requests.id', '=', 'return_lines.return_request_id')
                ->whereNotIn('return_requests.status', [ReturnStatus::Rejected->value, ReturnStatus::Cancelled->value])
                ->whereIn('return_requests.order_id', $chunk)
                ->orderBy('return_lines.id')
                ->get(['return_requests.order_id', 'return_lines.order_line_id', 'return_lines.quantity', 'return_lines.restock_location_id', 'return_lines.restocked_bp', ...self::REFUND_COLUMNS]);
            $refunds = $this->actualRefunds($lines->all());
            foreach ($lines as $line) {
                $result[(int) $line->order_id] ??= ['store_shipping_fee' => 0, 'lines' => []];
                $result[(int) $line->order_id]['lines'][] = [
                    'order_line_id' => (int) $line->order_line_id, 'quantity' => (int) $line->quantity,
                    'refund_amount' => $refunds[(int) $line->id], 'restocked' => $line->restock_location_id !== null,
                    'restocked_bp' => $line->restock_location_id === null ? 0 : (int) ($line->restocked_bp ?? 10_000),
                ];
            }
            $fees = DB::table('return_requests')->whereIn('order_id', $chunk)
                ->where('status', ReturnStatus::Resolved->value)->where('return_shipping_payer', 'store')
                ->groupBy('order_id')->selectRaw('order_id, sum('.StoreCurrency::amountSql('return_shipping_fee').') as fee')->pluck('fee', 'order_id');
            foreach ($fees as $orderId => $fee) {
                $result[(int) $orderId] ??= ['store_shipping_fee' => 0, 'lines' => []];
                $result[(int) $orderId]['store_shipping_fee'] = (int) $fee;
            }
        }

        return $result;
    }

    public function resolvedByOrders(array $orderIds): array
    {
        $result = [];
        foreach (array_chunk(array_values(array_unique($orderIds)), 1000) as $chunk) {
            $returns = ReturnRequest::query()->with('lines')->where('status', ReturnStatus::Resolved)->whereIn('order_id', $chunk)->orderBy('id')->get();
            foreach ($returns as $return) {
                $result[$return->order_id][] = [
                    'return_id' => $return->id, 'refunded_amount' => (int) $return->refunded_amount,
                    'replacement_order_id' => $return->replacement_order_id === null ? null : (int) $return->replacement_order_id,
                    'resolved_at' => $return->resolved_at?->toIso8601String(), 'lines' => $this->records->resolvedLines($return),
                ];
            }
        }

        return $result;
    }

    public function requestedBetween(DateTimeInterface $from, DateTimeInterface $to, int $afterId = 0, int $limit = 500): array
    {
        return ReturnRequest::query()
            ->where('created_at', '>=', $from)->where('created_at', '<', $to)
            ->where('id', '>', $afterId)
            ->orderBy('id')->limit(max(1, min(ReturnStatistics::MAX_BATCH, $limit)))
            ->get(['id', 'order_id', 'created_at'])
            ->map(fn (ReturnRequest $return): array => ['return_id' => $return->id, 'order_id' => $return->order_id, 'requested_at' => (string) $return->created_at?->toIso8601String()])->all();
    }

    /**
     * Tiền hoàn theo dòng để báo cáo: `return_lines.refund_amount` chỉ là giá trị khách đã trả cho món trả, còn khi hoàn tất
     * có thể hoàn ít hơn (hư hỏng) hoặc không hoàn (đổi hàng: giá trị bù sang đơn thay thế). Đã hoàn tất → chia số thực hoàn
     * theo giá trị dòng; phí ship khách chịu cộng lại vì bù khoản cửa hàng ứng cho hãng. Chưa hoàn tất → số dự kiến, đổi hàng 0.
     *
     * @param  array<int, object>  $lines  mọi dòng của mỗi yêu cầu, có đủ REFUND_COLUMNS
     * @return array<int, int> return line id => tiền hoàn
     */
    private function actualRefunds(array $lines): array
    {
        $refunds = [];
        foreach (collect($lines)->groupBy('return_request_id') as $requestLines) {
            $request = $requestLines->first();
            $weights = $requestLines->map(fn (object $line): int => (int) $line->refund_amount)->values()->all();
            $expected = array_sum($weights);
            $refund = match (true) {
                // Báo cáo cộng nhiều yêu cầu: tiền hoàn ở tiền tệ khác không cộng lẫn (ADR-061).
                $request->currency_code !== StoreCurrency::code() => 0,
                $request->status === ReturnStatus::Resolved->value && $request->refunded_amount !== null => min($expected, (int) $request->refunded_amount
                    + ($request->return_shipping_payer === ReturnService::SHIPPING_PAYER_CUSTOMER ? (int) $request->return_shipping_fee : 0)),
                $request->resolution === 'exchange' => 0,
                default => $expected,
            };
            $shares = $expected === 0 ? [] : Money::of($refund, (string) $request->currency_code)->allocate($weights);
            foreach ($requestLines->values() as $index => $line) {
                $refunds[(int) $line->id] = isset($shares[$index]) ? $shares[$index]->amount : 0;
            }
        }

        return $refunds;
    }

    private function lines(DateTimeImmutable $from, DateTimeImmutable $to): Builder
    {
        $utc = fn (DateTimeImmutable $at): string => $this->utc($at);

        return DB::table('return_lines')
            ->join('return_requests', 'return_requests.id', '=', 'return_lines.return_request_id')
            ->whereNotIn('return_requests.status', [ReturnStatus::Rejected->value, ReturnStatus::Cancelled->value])
            ->where('return_requests.created_at', '>=', $utc($from))
            ->where('return_requests.created_at', '<', $utc($to));
    }
}
