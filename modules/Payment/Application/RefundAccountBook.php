<?php

declare(strict_types=1);

namespace Modules\Payment\Application;

use Illuminate\Support\Facades\DB;
use Modules\Identity\Contracts\AuditLogger;
use Modules\Payment\Contracts\Data\RefundAccountData;
use Modules\Payment\Contracts\RefundAccounts;
use Modules\Payment\Contracts\RefundsPayments;
use Modules\Payment\Domain\PaymentStatus;
use Modules\Payment\Persistence\Models\Payment;
use Modules\Payment\Persistence\Models\RefundAccount;

/**
 * Sổ tài khoản nhận tiền hoàn theo đơn (L152).
 */
final class RefundAccountBook implements RefundAccounts
{
    public function __construct(
        private readonly GatewayRegistry $gateways,
        private readonly AuditLogger $audit,
    ) {}

    public function neededFor(int $orderId): bool
    {
        return Payment::query()->where('order_id', $orderId)
            ->whereNotIn('status', [PaymentStatus::Failed, PaymentStatus::Expired, PaymentStatus::Cancelled])
            ->distinct()->pluck('gateway_code')
            ->contains(fn (string $code): bool => ! $this->gateways->get($code) instanceof RefundsPayments);
    }

    public function forOrder(int $orderId): ?RefundAccountData
    {
        return $this->forOrders([$orderId])[$orderId] ?? null;
    }

    /**
     * @param  list<int>  $orderIds
     * @return array<int, RefundAccountData> theo id đơn; đơn chưa có tài khoản thì vắng mặt
     */
    public function forOrders(array $orderIds): array
    {
        return $orderIds === [] ? [] : RefundAccount::query()->whereIn('order_id', $orderIds)->get()
            ->mapWithKeys(fn (RefundAccount $account): array => [$account->order_id => $account->toData()])->all();
    }

    public function save(int $orderId, RefundAccountData $account, string $source): void
    {
        DB::transaction(function () use ($orderId, $account, $source): void {
            $current = RefundAccount::query()->where('order_id', $orderId)->lockForUpdate()->first();
            if ($current !== null && $current->toData() == $account) {
                return;
            }
            RefundAccount::query()->updateOrCreate(['order_id' => $orderId], [
                'bank_name' => $account->bankName, 'account_number' => $account->accountNumber, 'account_holder' => $account->accountHolder, 'source' => $source,
            ]);
            $this->audit->record('payment.refund_account_saved', 'order', $orderId, [
                'bank' => $account->bankName, 'from' => $current?->toData()->maskedNumber(), 'to' => $account->maskedNumber(), 'source' => $source,
            ]);
        }, attempts: 3);
    }

    /**
     * @param  list<int>  $orderIds
     */
    public function forget(array $orderIds): void
    {
        foreach (array_chunk($orderIds, 500) as $chunk) {
            RefundAccount::query()->whereIn('order_id', $chunk)->delete();
        }
    }
}
