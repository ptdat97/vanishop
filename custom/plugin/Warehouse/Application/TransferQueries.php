<?php

declare(strict_types=1);

namespace Plugin\Warehouse\Application;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Inventory\Contracts\LocationRegistry;
use Modules\Shared\Support\StoreClock;
use Plugin\Warehouse\Persistence\Transfer;

/**
 * Truy vấn đọc cho màn hình chuyển kho trong Admin.
 */
final class TransferQueries
{
    public function __construct(private readonly LocationRegistry $locations) {}

    /**
     * Phiếu chuyển mới nhất trước; tìm theo mã phiếu hoặc số tham chiếu.
     *
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function page(string $search, int $perPage): LengthAwarePaginator
    {
        $codes = [];
        foreach ($this->locations->all() as $location) {
            $codes[$location->id] = $location->code;
        }

        $like = '%'.addcslashes($search, '%_\\').'%';

        return Transfer::query()->with('lines')
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner->where('public_id', 'like', $like)->orWhere('reference', 'like', $like)))
            ->orderByDesc('id')->paginate($perPage)->withQueryString()
            ->through(fn (Transfer $transfer): array => $this->row($transfer, $codes));
    }

    /**
     * @param  array<int, string>  $codes  mã kho theo id
     * @return array<string, mixed>
     */
    private function row(Transfer $transfer, array $codes): array
    {
        return [
            'id' => $transfer->id,
            'public_id' => $transfer->public_id,
            'from' => $codes[$transfer->from_location_id] ?? (string) $transfer->from_location_id,
            'to' => $codes[$transfer->to_location_id] ?? (string) $transfer->to_location_id,
            'status' => $transfer->status->value,
            'note' => $transfer->note,
            'reference' => $transfer->reference,
            'cancel_reason' => $transfer->cancel_reason,
            'items' => (int) $transfer->lines->sum('quantity'),
            'at' => StoreClock::format($transfer->received_at ?? $transfer->shipped_at ?? $transfer->created_at),
            'lines' => $transfer->lines->map(fn (mixed $line): array => [
                'variant_id' => (int) $line->variant_id,
                'quantity' => (int) $line->quantity,
                'received_quantity' => $line->received_quantity === null ? null : (int) $line->received_quantity,
            ])->all(),
        ];
    }
}
