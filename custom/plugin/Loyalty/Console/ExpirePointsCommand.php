<?php

declare(strict_types=1);

namespace Plugin\Loyalty\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Plugin\Loyalty\Application\Ledger;
use Plugin\Loyalty\Application\LoyaltyAlerts;
use Plugin\Loyalty\Application\LoyaltySettings;
use Plugin\Loyalty\Persistence\LoyaltyLot;

/**
 * Hằng đêm (spec §6): hết hạn lô quá hạn (FIFO, mỗi lô một dòng sổ); nhắc lô sắp hết hạn trước N ngày (tin tiếp thị, mỗi lô
 * một lần).
 */
final class ExpirePointsCommand extends Command
{
    protected $signature = 'vani:loyalty:expire';

    protected $description = 'Hết hạn điểm quá hạn và nhắc điểm sắp hết hạn';

    public function handle(Ledger $ledger, LoyaltyAlerts $alerts, LoyaltySettings $settings): int
    {
        $expired = $ledger->expireDue();
        $reminded = 0;
        $days = $settings->reminderDays();
        if ($days > 0) {
            LoyaltyLot::query()->where('remaining', '>', 0)->whereNull('reminded_at')->where('expires_at', '<=', now()->addDays($days))->where('expires_at', '>', now())
                ->orderBy('id')->chunkById(500, function (Collection $lots) use ($alerts, &$reminded): void {
                    foreach ($lots as $lot) {
                        $alerts->pointsExpiring($lot->customer_id, $lot->remaining, $lot->expires_at, $lot->id);
                        $lot->forceFill(['reminded_at' => now()])->save();
                        $reminded++;
                    }
                });
        }
        $this->info("Hết hạn {$expired} điểm, nhắc {$reminded} lô.");

        return self::SUCCESS;
    }
}
