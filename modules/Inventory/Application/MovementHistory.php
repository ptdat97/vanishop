<?php

declare(strict_types=1);

namespace Modules\Inventory\Application;

use Illuminate\Pagination\LengthAwarePaginator;
use Modules\Identity\Contracts\StaffNames;
use Modules\Inventory\Contracts\ReservationOwner;
use Modules\Inventory\Domain\MovementType;
use Modules\Inventory\Domain\ReductionCause;
use Modules\Shared\Support\ActorLabel;

/**
 * Sổ biến động của một SKU cho người đọc: loại, lý do, đơn liên quan và người làm thay cho mã trong sổ (`StockJournal`).
 */
final readonly class MovementHistory
{
    public function __construct(
        private StockQueries $queries,
        private ReservationOwner $owners,
        private StaffNames $staff,
    ) {}

    /**
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function page(int $variantId, ?int $locationId, ?MovementType $type, int $perPage): LengthAwarePaginator
    {
        $page = $this->queries->movementPage($variantId, $locationId, $type, $perPage);

        return $page->setCollection(collect($this->describe($page->getCollection()->all())));
    }

    /**
     * @param  list<array<string, mixed>>  $movements
     * @return list<array<string, mixed>>
     */
    private function describe(array $movements): array
    {
        $owners = $this->owners->describe(array_values(array_unique(array_filter(array_column($movements, 'reference')))));
        $names = $this->staff->names(ActorLabel::staffIds(array_column($movements, 'actor')));
        $types = (array) __('inventory::labels.movement_type');

        return array_map(function (array $movement) use ($owners, $names, $types): array {
            $reference = $movement['reference'];
            $owner = $owners[$reference ?? ''] ?? null;
            $reason = $this->withCause($movement['cause'], $this->reason($movement['reason']));

            return [...$movement,
                'type' => $types[$movement['type']] ?? $movement['type'],
                'reason' => $reason,
                'reference' => $owner->label ?? $this->readable($reference, (string) $reason),
                'reference_url' => $owner?->url,
                'actor' => ActorLabel::of($movement['actor'], $names),
            ];
        }, $movements);
    }

    /** `order_cancelled:Khách đổi ý` → "Huỷ đơn: Khách đổi ý"; mã nội bộ phía sau (id lần huỷ, id chuyển kho) thì bỏ. */
    private function reason(?string $reason): ?string
    {
        if ($reason === null || $reason === '') {
            return null;
        }
        $labels = (array) __('inventory::labels.movement_reason');
        $parts = preg_split('/[:= ]/', $reason, 2) ?: [$reason];
        $detail = trim($parts[1] ?? '');

        return match (true) {
            ! isset($labels[$parts[0]]) => $reason,
            $detail !== '' && in_array($parts[0], ['order_cancelled', 'safety_stock'], true) => $labels[$parts[0]].': '.($labels[$detail] ?? $detail),
            default => $labels[$parts[0]],
        };
    }

    /** Loại lý do nhân viên chọn khi trừ tồn đứng trước chữ tự do: "Hỏng: rách vai áo". */
    private function withCause(?string $cause, ?string $reason): ?string
    {
        if ($cause === null || ! in_array($cause, ReductionCause::selectable(), true)) {
            return $reason;
        }

        return __("inventory::labels.reduction_cause.{$cause}").($reason === null ? '' : ': '.$reason);
    }

    /** Tham chiếu có mã nội bộ (ULID) hoặc đã nằm trong lý do ("Kiểm kê KK2612-0001") thì không hiện. */
    private function readable(?string $reference, string $reason): ?string
    {
        return $reference === null || preg_match('/[0-9A-HJKMNP-TV-Z]{26}/', $reference) === 1 || str_contains($reason, $reference) ? null : $reference;
    }
}
