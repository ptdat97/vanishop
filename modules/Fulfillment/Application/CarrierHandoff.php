<?php

declare(strict_types=1);

namespace Modules\Fulfillment\Application;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Contracts\CatalogReader;
use Modules\Catalog\Contracts\Data\DefaultWeight;
use Modules\Catalog\Contracts\Data\VariantOptionsText;
use Modules\Fulfillment\Domain\ShipmentStatus;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Ordering\Contracts\Data\OrderData;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Domain\BusinessRuleViolation;
use Modules\Shared\Support\AddressLines;
use Modules\Shared\Support\DurableCache;
use Modules\Shared\Support\Phones;
use Modules\Shared\Support\StoreLocale;

/**
 * Trao đổi file với hãng vận chuyển (0.3.97) — shop đẩy đơn lên nhiều hãng bằng tay (SME, vision §2.1):
 *   - `rows()`: bảng các vận đơn chưa rời kho của đơn đã chọn — người nhận, địa chỉ, sản phẩm, khối lượng, giá trị hàng, COD;
 *     nhân viên dán vào mẫu nhập của hãng (cột "Hãng", "Mã vận đơn" để trống cho lần nhập lại).
 *   - `preview()` → `apply()`: nhận lại mã vận đơn từ file (file hãng xuất hoặc chính file trên đã điền): tìm cột số đơn của
 *     shop theo dữ liệu, cột mã vận đơn và hãng theo tiêu đề; xem trước (lưu tạm 30 phút theo token) rồi ghi mã cho vận đơn
 *     đang chờ mã của đơn đó.
 */
final class CarrierHandoff
{
    public const array HEADERS = ['Mã đơn', 'Người nhận', 'Số điện thoại', 'Địa chỉ', 'Phường/Xã', 'Tỉnh/Thành phố', 'Sản phẩm', 'Số lượng', 'Khối lượng (gram)', 'Giá trị hàng', 'Tiền thu hộ (COD)', 'Hãng', 'Mã vận đơn']; // i18n-ignore: tiêu đề cột file cho hãng

    private const string ORDER_NUMBER = '/^[A-Z0-9]{1,16}\d{4}-\d{6,}$/';

    private const string TRACKING_HEADER = '/(vận đơn|van don|tracking|waybill|mã vđ|ma vd|mã đơn hàng|ma don hang)/iu'; // i18n-ignore: nhận diện tiêu đề cột

    private const string CARRIER_HEADER = '/(hãng|hang vc|đơn vị vận chuyển|nhà vận chuyển|carrier|đvvc|dvvc)/iu'; // i18n-ignore: nhận diện tiêu đề cột

    private const int CHUNK = 500;

    /** Số dòng trả về trang xem trước; tổng theo trạng thái vẫn tính trên mọi dòng. */
    private const int PREVIEW_LINES = 1000;

    private const string CACHE_PREFIX = 'fulfillment:tracking-import:';

    public function __construct(
        private readonly OrderReader $orders,
        private readonly CatalogReader $catalog,
        private readonly FulfillmentService $fulfillment,
        private readonly Settings $settings,
    ) {}

    /**
     * @param  list<int>  $orderIds
     * @return list<list<string|int|null>> dòng tiêu đề + mỗi vận đơn chưa rời kho một dòng
     */
    public function rows(array $orderIds): array
    {
        $shipments = Shipment::query()->with('lines')->whereIn('order_id', $orderIds)
            ->whereIn('status', [ShipmentStatus::PendingBooking, ShipmentStatus::BookingFailed, ShipmentStatus::Created])
            ->get()->sortBy(fn (Shipment $shipment): int => ((int) array_search($shipment->order_id, $orderIds, true)) * 1000 + $shipment->id);
        $weights = [];
        $variantIds = $shipments->flatMap(fn (Shipment $shipment) => $shipment->lines->pluck('variant_id'))->unique()->values()->all();
        foreach ($this->catalog->sellableVariants($variantIds, StoreLocale::default(), time()) as $id => $variant) {
            $weights[$id] = $variant->weightGram;
        }
        // SKU không còn bán (không có trong sellableVariants) → khối lượng mặc định.
        $defaultWeight = DefaultWeight::grams($this->settings);

        $rows = [self::HEADERS];
        foreach ($shipments as $shipment) {
            $order = $this->orders->find($shipment->order_id);
            if ($order === null) {
                continue;
            }
            $lines = collect($this->orders->lines($order->id))->keyBy('id');
            $items = [];
            $quantity = 0;
            $weight = 0;
            $value = 0;
            foreach ($shipment->lines as $shipmentLine) {
                $line = $lines->get($shipmentLine->order_line_id);
                $variant = $line === null ? '' : VariantOptionsText::label($line->variantOptions);
                $items[] = ($line === null ? "#{$shipmentLine->variant_id}" : $line->productName).($variant !== '' ? " ({$variant})" : '').' x'.$shipmentLine->quantity;
                $quantity += $shipmentLine->quantity;
                $weight += ($weights[$shipmentLine->variant_id] ?? $defaultWeight) * $shipmentLine->quantity;
                // Giá trị hàng: phần thành tiền (sau giảm) của số lượng trong vận đơn.
                $value += $line === null || $line->quantity === 0 ? 0 : intdiv($line->totalAmount * $shipmentLine->quantity, $line->quantity);
            }
            $address = $order->shippingAddress;
            [$local, $area] = AddressLines::levels($address);
            $phone = $order->recipient['phone'];

            $rows[] = [
                $order->number,
                $order->recipient['full_name'],
                Phones::recognize($phone)?->national() ?? $phone,
                (string) ($address['street_line'] ?? ''),
                $local,
                $area,
                implode('; ', $items),
                $quantity,
                $weight,
                $value,
                $shipment->cod_amount,
                $shipment->service_code,
                $shipment->tracking_number,
            ];
        }

        return $rows;
    }

    /**
     * Đọc file và ghép với vận đơn đang chờ mã; chưa ghi gì. Trả token (null khi không có mã nào để ghi) và các dòng để xem
     * trước, dòng lỗi lên đầu khi file dài. Dòng chưa có mã (file xuất chưa điền) bị bỏ qua.
     *
     * @param  list<list<string>>  $rows  dòng đầu là tiêu đề
     * @return array{token: string|null, file: string, lines: list<array{line: int, number: string, order_id: int|null, recipient: string|null, tracking: string, carrier: string|null, status: string}>, hidden_lines: int, summary: array<string, int>}
     */
    public function preview(array $rows, string $fileName, ?string $defaultCarrier = null): array
    {
        $parsed = $this->parse($rows, $defaultCarrier);
        $orders = [];
        foreach (array_unique(array_filter(array_column($parsed, 'number'))) as $number) {
            $orders[$number] = $this->orders->findByNumber($number);
        }
        $shipments = $this->shipmentsOf(array_values(array_map(fn (OrderData $order): int => $order->id, array_filter($orders))));
        $taken = $this->takenCodes(array_values(array_unique(array_column($parsed, 'tracking'))));

        $lines = [];
        $bookings = [];
        $used = [];
        foreach ($parsed as $row) {
            $order = $orders[$row['number']] ?? null;
            $own = $order === null ? new Collection : ($shipments[$order->id] ?? new Collection);
            // Đơn nhiều kiện: mỗi dòng của đơn nhận một vận đơn chờ mã, theo thứ tự tạo.
            $waiting = $own->first(fn (Shipment $shipment): bool => $shipment->status->awaitsBooking() && ! isset($bookings[$shipment->id]));
            $status = match (true) {
                preg_match('/^[A-Za-z0-9._-]{1,64}$/', $row['tracking']) !== 1 => 'invalid',
                $order === null => 'unknown_order',
                $own->contains(fn (Shipment $shipment): bool => $shipment->status !== ShipmentStatus::Cancelled && $shipment->tracking_number === $row['tracking']) => 'same',
                isset($used[$order->id.'|'.$row['tracking']]) => 'duplicate',
                $waiting === null => 'no_shipment',
                isset($taken[$waiting->carrier_code.'|'.$row['tracking']]) => 'taken',
                default => 'change',
            };
            if ($status === 'change') {
                $bookings[$waiting->id] = ['shipment_id' => $waiting->id, 'order_id' => $order->id, 'number' => $order->number, 'tracking' => $row['tracking'], 'carrier' => $row['carrier']];
                $used[$order->id.'|'.$row['tracking']] = true;
                $taken[$waiting->carrier_code.'|'.$row['tracking']] = true;
            }
            $lines[] = [...$row, 'order_id' => $order?->id, 'recipient' => $order?->recipient['full_name'], 'status' => $status];
        }

        $token = null;
        if ($bookings !== []) {
            $token = Str::random(40);
            DurableCache::store()->put(self::CACHE_PREFIX.$token, array_values($bookings), now()->addMinutes(30));
        }
        $shown = $lines;
        if (count($shown) > self::PREVIEW_LINES) {
            $rank = fn (string $status): int => match ($status) {
                'same' => 2, 'change' => 1, default => 0
            };
            usort($shown, fn (array $a, array $b): int => [$rank($a['status']), $a['line']] <=> [$rank($b['status']), $b['line']]);
        }

        return [
            'token' => $token, 'file' => $fileName, 'lines' => array_slice($shown, 0, self::PREVIEW_LINES),
            'hidden_lines' => max(0, count($lines) - self::PREVIEW_LINES), 'summary' => array_count_values(array_column($lines, 'status')),
        ];
    }

    /**
     * Ghi các mã đã xem trước (token dùng một lần). Vận đơn không còn chờ mã, hoặc bị từ chối khi ghi, được báo lại kèm lý do.
     *
     * @return array{booked: int, skipped: list<array{order_id: int, number: string, tracking: string, reason: string}>}|null null khi bản xem trước đã hết hạn
     */
    public function apply(string $token): ?array
    {
        $bookings = DurableCache::store()->pull(self::CACHE_PREFIX.$token);
        if (! is_array($bookings)) {
            return null;
        }
        $result = ['booked' => 0, 'skipped' => []];
        foreach (array_chunk($bookings, self::CHUNK) as $chunk) {
            $shipments = Shipment::query()->whereKey(array_column($chunk, 'shipment_id'))->get()->keyBy('id');
            foreach ($chunk as $booking) {
                $reason = __('fulfillment::messages.tracking_import_not_waiting');
                if ($shipments->get($booking['shipment_id'])?->status->awaitsBooking() === true) {
                    try {
                        $this->fulfillment->book($booking['shipment_id'], $booking['tracking'], $booking['carrier']);
                        $result['booked']++;

                        continue;
                    } catch (BusinessRuleViolation $exception) {
                        $reason = $exception->getMessage();
                    }
                }
                $result['skipped'][] = ['order_id' => $booking['order_id'], 'number' => $booking['number'], 'tracking' => $booking['tracking'], 'reason' => $reason];
            }
        }

        return $result;
    }

    /**
     * Các dòng có mã vận đơn. File không nhận ra cột số đơn hoặc cột mã thì từ chối cả file.
     *
     * @param  list<list<string>>  $rows
     * @return list<array{line: int, number: string, tracking: string, carrier: string|null}>
     */
    private function parse(array $rows, ?string $defaultCarrier): array
    {
        $header = array_map(fn (string $cell): string => mb_strtolower(trim($cell)), $rows[0] ?? []);
        $data = array_slice($rows, 1, null, true);
        $orderColumn = $this->orderColumn($data);
        if ($orderColumn === null) {
            throw ValidationException::withMessages(['file' => __('fulfillment::messages.tracking_import_no_order_column')]);
        }
        $trackingColumn = $this->headerColumn($header, self::TRACKING_HEADER, [$orderColumn])
            ?? (count($header) === 2 || count($header) === 3 ? ($orderColumn === 0 ? 1 : 0) : null);
        if ($trackingColumn === null) {
            throw ValidationException::withMessages(['file' => __('fulfillment::messages.tracking_import_no_tracking_column')]);
        }
        $carrierColumn = $this->headerColumn($header, self::CARRIER_HEADER, [$orderColumn, $trackingColumn]);

        $parsed = [];
        foreach ($data as $index => $row) {
            $tracking = trim((string) ($row[$trackingColumn] ?? ''));
            if ($tracking === '') {
                continue;
            }
            $carrier = trim((string) ($carrierColumn === null ? '' : ($row[$carrierColumn] ?? ''))) ?: trim((string) $defaultCarrier);
            $parsed[] = [
                'line' => $index + 1, 'number' => strtoupper(trim((string) ($row[$orderColumn] ?? ''))),
                'tracking' => $tracking, 'carrier' => $carrier === '' ? null : mb_substr($carrier, 0, 64),
            ];
        }

        return $parsed;
    }

    /**
     * @param  list<int>  $orderIds
     * @return Collection<int, Collection<int, Shipment>> order id => vận đơn theo thứ tự tạo
     */
    private function shipmentsOf(array $orderIds): Collection
    {
        $found = new Collection;
        foreach (array_chunk($orderIds, self::CHUNK) as $ids) {
            $found = $found->concat(Shipment::query()->whereIn('order_id', $ids)->orderBy('id')->get());
        }

        return $found->groupBy('order_id');
    }

    /**
     * Mã đã nằm trong sổ, kể cả ở vận đơn đã huỷ (mã là duy nhất theo hãng).
     *
     * @param  list<string>  $codes
     * @return array<string, true> "hãng|mã"
     */
    private function takenCodes(array $codes): array
    {
        $taken = [];
        foreach (array_chunk($codes, self::CHUNK) as $chunk) {
            foreach (Shipment::query()->whereIn('tracking_number', $chunk)->get(['id', 'carrier_code', 'tracking_number']) as $shipment) {
                $taken[$shipment->carrier_code.'|'.$shipment->tracking_number] = true;
            }
        }

        return $taken;
    }

    /**
     * Cột có nhiều giá trị đúng dạng số đơn của shop nhất (≥ nửa số dòng có dữ liệu).
     *
     * @param  array<int, list<string>>  $data
     */
    private function orderColumn(array $data): ?int
    {
        $hits = [];
        $filled = 0;
        foreach ($data as $row) {
            if (array_filter($row, fn (string $cell): bool => trim($cell) !== '') === []) {
                continue;
            }
            $filled++;
            foreach ($row as $column => $cell) {
                if (preg_match(self::ORDER_NUMBER, strtoupper(trim($cell))) === 1) {
                    $hits[$column] = ($hits[$column] ?? 0) + 1;
                }
            }
        }
        if ($hits === []) {
            return null;
        }
        arsort($hits);
        $column = (int) array_key_first($hits);

        return $filled <= $hits[$column] * 2 ? $column : null;
    }

    /**
     * @param  list<string>  $header
     * @param  list<int>  $exclude
     */
    private function headerColumn(array $header, string $pattern, array $exclude): ?int
    {
        foreach ($header as $column => $title) {
            if (! in_array($column, $exclude, true) && preg_match($pattern, $title) === 1) {
                return $column;
            }
        }

        return null;
    }
}
