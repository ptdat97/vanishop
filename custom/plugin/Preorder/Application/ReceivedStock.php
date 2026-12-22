<?php

declare(strict_types=1);

namespace Plugin\Preorder\Application;

use Illuminate\Support\Facades\DB;
use Modules\Inventory\Contracts\IncomingStock;
use Modules\Inventory\Contracts\StockJournal;

/**
 * Hàng về kho thì trừ số đang về, mỗi biến động đúng một lần. Sự kiện nhập kho phát sau commit nên có thể mất: `replay` đọc sổ
 * tồn từ biến động cũ nhất còn nhớ và trừ nốt phần chưa xét.
 */
final class ReceivedStock
{
    private const string TABLE = 'plg_preorder_movements';

    /** Phiếu nhập: Core đã trừ hàng đang về trong cùng transaction. */
    private const string REDUCED_BY_CORE = 'receive';

    private const int KEEP_DAYS = 14;

    public function __construct(
        private readonly StockJournal $journal,
        private readonly IncomingStock $incoming,
    ) {}

    /**
     * @return bool biến động này chưa được xét
     */
    public function received(int $movementId, int $variantId, int $quantity, string $type): bool
    {
        if ($quantity <= 0) {
            return false;
        }

        return DB::transaction(function () use ($movementId, $variantId, $quantity, $type): bool {
            if (! $this->remember([$movementId])) {
                return false;
            }
            if ($type !== self::REDUCED_BY_CORE) {
                $this->incoming->reduce($variantId, $quantity);
            }

            return true;
        });
    }

    /**
     * Bù các biến động mà listener bỏ lỡ. Chưa từng xét biến động nào (plugin vừa bật) thì không có mốc, không làm gì.
     *
     * @return int số biến động vừa bù
     */
    public function replay(): int
    {
        $missed = 0;
        foreach ($this->unseen() as $entry) {
            $missed += (int) $this->received($entry['id'], $entry['variant_id'], $entry['on_hand_delta'], $entry['type']);
        }
        // Luôn giữ dòng mới nhất làm mốc, kể cả khi cửa hàng lâu không nhập hàng.
        DB::table(self::TABLE)->where('created_at', '<', now()->subDays(self::KEEP_DAYS))
            ->where('movement_id', '<', (int) DB::table(self::TABLE)->max('movement_id'))->delete();

        return $missed;
    }

    /**
     * Nhân viên vừa nhập lại số đang về của các SKU này: số mới đã tính hàng về trước đó, không trừ nữa.
     *
     * @param  list<int>  $variantIds
     */
    public function settled(array $variantIds): void
    {
        $this->remember(array_values(array_map(
            fn (array $entry): int => $entry['id'],
            array_filter($this->unseen(), fn (array $entry): bool => in_array($entry['variant_id'], $variantIds, true)),
        )));
    }

    /**
     * @return list<array{id: int, variant_id: int, type: string, on_hand_delta: int}>
     */
    private function unseen(): array
    {
        $first = DB::table(self::TABLE)->min('movement_id');
        if ($first === null) {
            return [];
        }
        $unseen = [];
        $after = (int) $first - 1;
        while (($entries = $this->journal->increases($after)) !== []) {
            $after = $entries[array_key_last($entries)]['id'];
            $seen = DB::table(self::TABLE)->whereIn('movement_id', array_column($entries, 'id'))->pluck('movement_id')->flip();
            $unseen = [...$unseen, ...array_values(array_filter($entries, fn (array $entry): bool => ! $seen->has($entry['id'])))];
        }

        return $unseen;
    }

    /**
     * @param  list<int>  $movementIds
     */
    private function remember(array $movementIds): bool
    {
        $inserted = 0;
        foreach (array_chunk($movementIds, 500) as $chunk) {
            $inserted += DB::table(self::TABLE)->insertOrIgnore(array_map(fn (int $id): array => ['movement_id' => $id, 'created_at' => now()], $chunk));
        }

        return $inserted > 0;
    }
}
