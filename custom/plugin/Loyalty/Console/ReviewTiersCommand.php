<?php

declare(strict_types=1);

namespace Plugin\Loyalty\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Modules\Customer\Contracts\Customers;
use Plugin\Loyalty\Application\Ledger;
use Plugin\Loyalty\Application\Tiers;
use Plugin\Loyalty\Persistence\LoyaltyAccount;
use Plugin\Loyalty\Persistence\LoyaltyTier;

/**
 * Hằng đêm (spec §5): xét lại hạng đã giữ đủ 12 tháng (có thể xuống hạng); thưởng điểm tháng sinh nhật theo hạng, một lần
 * mỗi năm. Chỉ quét tài khoản điểm của plugin (khách có hạng được thưởng), không quét bảng khách của Core.
 */
final class ReviewTiersCommand extends Command
{
    protected $signature = 'vani:loyalty:tiers';

    protected $description = 'Xét lại hạng thành viên và thưởng điểm sinh nhật';

    public function handle(Tiers $tiers, Ledger $ledger, Customers $customers): int
    {
        $changed = 0;
        LoyaltyAccount::query()->whereNotNull('tier_id')->where('tier_since', '<=', now()->subMonths(12))->orderBy('customer_id')
            ->chunkById(500, function (Collection $accounts) use ($tiers, &$changed): void {
                foreach ($accounts as $account) {
                    $changed += $tiers->evaluate($account->customer_id, allowDowngrade: true) === null ? 0 : 1;
                }
            }, 'customer_id');

        $bonusTiers = LoyaltyTier::query()->where('birthday_points', '>', 0)->get()->keyBy('id');
        $month = now()->format('m');
        $rewarded = 0;
        LoyaltyAccount::query()->whereIn('tier_id', $bonusTiers->keys())->orderBy('customer_id')
            ->chunkById(500, function (Collection $accounts) use ($bonusTiers, $customers, $ledger, $month, &$rewarded): void {
                foreach ($accounts as $account) {
                    $birthDate = $customers->find($account->customer_id)?->birthDate;
                    $tier = $bonusTiers[$account->tier_id];
                    if ($birthDate !== null && substr($birthDate, 5, 2) === $month
                        && $ledger->bonus($account->customer_id, $tier->birthday_points, 'birthday:'.now()->year, $tier->code)) {
                        $rewarded++;
                    }
                }
            }, 'customer_id');
        $this->info("Đổi hạng {$changed} khách, thưởng sinh nhật {$rewarded} khách.");

        return self::SUCCESS;
    }
}
