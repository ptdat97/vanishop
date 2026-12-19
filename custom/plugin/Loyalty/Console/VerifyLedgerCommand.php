<?php

declare(strict_types=1);

namespace Plugin\Loyalty\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Plugin\Loyalty\Persistence\LoyaltyAccount;
use Plugin\Loyalty\Persistence\LoyaltyLedgerEntry as Entry;

/**
 * Đối soát (spec §6): số dư tóm tắt = tính lại từ sổ = Σ lô còn lại. Chỉ báo chênh lệch, không tự sửa.
 */
final class VerifyLedgerCommand extends Command
{
    protected $signature = 'vani:loyalty:verify';

    protected $description = 'Đối soát số dư điểm với sổ điểm và lô';

    public function handle(): int
    {
        $available = Entry::query()->where('bucket', Entry::AVAILABLE)->groupBy('customer_id')->selectRaw('customer_id, sum(points) as total')->pluck('total', 'customer_id');
        $pendingRows = Entry::query()->where(fn (Builder $query) => $query->where('bucket', Entry::PENDING)->orWhere('type', Entry::RELEASE))
            ->groupBy('customer_id')->selectRaw("customer_id, sum(case when type = 'release' then -points else points end) as total")->pluck('total', 'customer_id');
        $lots = DB::table('plg_loyalty_lots')->groupBy('customer_id')->selectRaw('customer_id, sum(remaining) as total')->pluck('total', 'customer_id');

        $problems = [];
        foreach (LoyaltyAccount::query()->orderBy('customer_id')->cursor() as $account) {
            $id = $account->customer_id;
            $expected = [(int) ($available[$id] ?? 0), (int) ($pendingRows[$id] ?? 0), (int) ($lots[$id] ?? 0)];
            if ($expected !== [$account->available, $account->pending, $account->available]) {
                $problems[] = [$id, $account->available, $expected[0], $expected[2], $account->pending, $expected[1]];
            }
        }
        if ($problems === []) {
            $this->info('Khớp.');

            return self::SUCCESS;
        }
        $this->table(['Khách', 'Khả dụng (tóm tắt)', 'Khả dụng (sổ)', 'Σ lô', 'Chờ (tóm tắt)', 'Chờ (sổ)'], $problems);

        return self::FAILURE;
    }
}
