<?php

declare(strict_types=1);

namespace Modules\Fulfillment\Application;

use Illuminate\Support\Collection;
use Modules\Fulfillment\Domain\ShipmentStatus;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Shared\Domain\BusinessRuleViolation;

/**
 * Cập nhật trạng thái hàng loạt cho vận đơn của hãng không có kết nối (G1, roadmap go-live SME): nhân viên chọn vận
 * đơn trên danh sách hoặc dán mã vận đơn copy từ trang của hãng. Mỗi vận đơn đi qua đúng lệnh của nhân viên
 * (`FulfillmentService::updateStatus`, strict) nên giữ máy trạng thái, `shipment_events`, thu COD khi giao và nhập
 * lại kho khi hoàn về; vận đơn không chuyển được sang trạng thái đích bị bỏ qua, không làm hỏng cả lô.
 */
final class BulkShipmentStatus
{
    /** Trạng thái được cập nhật hàng loạt. Bàn giao (`picked_up`) đi qua "Bàn giao" vì cần mã vận đơn. */
    public const array STATUSES = [ShipmentStatus::Delivered, ShipmentStatus::FailedAttempt, ShipmentStatus::Returning, ShipmentStatus::Returned];

    /** Số vận đơn tối đa mỗi lần — như các thao tác hàng loạt khác. */
    public const int MAX_SHIPMENTS = 200;

    public function __construct(private readonly FulfillmentService $fulfillment) {}

    /**
     * @param  list<int>  $shipmentIds
     * @return array{updated: int, skipped: int, rejected: list<Shipment>}
     */
    public function applyToShipments(array $shipmentIds, ShipmentStatus $to, ?string $note = null): array
    {
        $shipments = Shipment::query()->whereKey(array_values(array_unique($shipmentIds)))->get();

        return $this->apply($shipments, $to, $note, count(array_unique($shipmentIds)));
    }

    /**
     * Mã vận đơn tách bằng xuống dòng, dấu phẩy, chấm phẩy hoặc khoảng trắng. Mã không có vận đơn, hoặc trùng ở nhiều
     * hãng (mã chỉ duy nhất trong một hãng), được trả về `missing` để nhân viên xử lý từng vận đơn.
     *
     * @return array{updated: int, skipped: int, rejected: list<Shipment>, missing: list<string>}
     */
    public function applyToTrackingNumbers(string $trackingNumbers, ShipmentStatus $to, ?string $note = null): array
    {
        $codes = self::parseTrackingNumbers($trackingNumbers);
        $found = Shipment::query()->whereIn('tracking_number', $codes)->get()->groupBy('tracking_number');
        $missing = array_values(array_filter($codes, fn (string $code): bool => ($found[$code] ?? collect())->count() !== 1));
        $shipments = $found->filter(fn (Collection $matches): bool => $matches->count() === 1)->map(fn (Collection $matches): Shipment => $matches->first())->values();

        return [...$this->apply($shipments, $to, $note, $shipments->count()), 'missing' => $missing];
    }

    /**
     * @return list<string>
     */
    public static function parseTrackingNumbers(string $input): array
    {
        $codes = preg_split('/[\s,;]+/', trim($input), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique(array_filter($codes, fn (string $code): bool => preg_match('/^[A-Za-z0-9._-]{1,64}$/', $code) === 1)));
    }

    /**
     * @param  Collection<int, Shipment>  $shipments
     * @return array{updated: int, skipped: int, rejected: list<Shipment>} `rejected`: vận đơn không chuyển được, ở trạng thái hiện tại
     */
    private function apply(Collection $shipments, ShipmentStatus $to, ?string $note, int $requested): array
    {
        $batch = now()->format('Uu');
        $updated = 0;
        $rejected = [];
        foreach ($shipments as $shipment) {
            if (! $shipment->status->canMoveTo($to)) {
                $rejected[] = $shipment;

                continue;
            }
            try {
                $moved = $this->fulfillment->updateStatus($shipment->id, $to, "staff:{$batch}:bulk:{$to->value}:{$shipment->id}", 'staff', $note, strict: true);
            } catch (BusinessRuleViolation) {
                $moved = false; // Vận đơn vừa đổi trạng thái (webhook, nhân viên khác).
            }
            if ($moved) {
                $updated++;
            } else {
                $rejected[] = $shipment->refresh();
            }
        }

        return ['updated' => $updated, 'skipped' => $requested - $updated, 'rejected' => $rejected];
    }
}
