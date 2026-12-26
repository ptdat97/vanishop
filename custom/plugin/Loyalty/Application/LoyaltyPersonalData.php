<?php

declare(strict_types=1);

namespace Plugin\Loyalty\Application;

use Modules\Customer\Contracts\Data\PersonalDataEntry;
use Modules\Customer\Contracts\PersonalDataProvider;
use Modules\Shared\Support\MoneyFormatter;
use Plugin\Loyalty\LoyaltyServiceProvider;
use Plugin\Loyalty\Persistence\LoyaltyAccount;
use Plugin\Loyalty\Persistence\LoyaltyLedgerEntry as Entry;

/**
 * Hạng, số dư và lịch sử điểm trong bản sao dữ liệu cá nhân của khách.
 */
final class LoyaltyPersonalData implements PersonalDataProvider
{
    public function __construct(private readonly Tiers $tiers, private readonly MoneyFormatter $money) {}

    public function code(): string
    {
        return LoyaltyServiceProvider::ID;
    }

    public function label(): string
    {
        return __('vani-loyalty::storefront.menu');
    }

    public function entries(int $customerId): array
    {
        $account = LoyaltyAccount::query()->find($customerId);
        if ($account === null) {
            return [];
        }
        $entries = [
            new PersonalDataEntry(__('vani-loyalty::storefront.available'), $this->money->number($account->available)),
            new PersonalDataEntry(__('vani-loyalty::storefront.pending'), $this->money->number($account->pending)),
        ];
        $tier = $this->tiers->of($customerId);
        if ($tier !== null) {
            $entries[] = new PersonalDataEntry(__('vani-loyalty::storefront.tier'), $tier->name);
        }
        foreach (Entry::query()->where('customer_id', $customerId)->where('points', '!=', 0)->orderBy('id')->get() as $entry) {
            $entries[] = new PersonalDataEntry(__("vani-loyalty::storefront.types.{$entry->type}"), ($entry->points > 0 ? '+' : '').$this->money->number($entry->points), $entry->created_at);
        }

        return $entries;
    }
}
