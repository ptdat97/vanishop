<?php

declare(strict_types=1);

namespace Modules\Payment\Application;

use Modules\Customer\Contracts\Data\PersonalDataEntry;
use Modules\Customer\Contracts\PersonalDataProvider;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Payment\Persistence\Models\RefundAccount;

/**
 * Tài khoản khách nhận tiền hoàn trong bản sao dữ liệu cá nhân; số tài khoản chỉ hiện bốn số cuối.
 */
final class RefundAccountsPersonalData implements PersonalDataProvider
{
    private const int ORDER_CHUNK = 500;

    public function __construct(private readonly OrderReader $orders) {}

    public function code(): string
    {
        return 'refund_accounts';
    }

    public function label(): string
    {
        return __('payment::texts.refund_account.title');
    }

    public function entries(int $customerId): array
    {
        $entries = [];
        foreach (array_chunk($this->orders->customerOrderIds($customerId), self::ORDER_CHUNK) as $orderIds) {
            $numbers = $this->orders->numbers($orderIds);
            foreach (RefundAccount::query()->whereIn('order_id', $orderIds)->orderBy('id')->get() as $record) {
                $account = $record->toData();
                $entries[] = PersonalDataEntry::of($numbers[$record->order_id] ?? '#'.$record->order_id, [$account->bankName, $account->maskedNumber(), $account->accountHolder], $record->updated_at);
            }
        }

        return $entries;
    }
}
