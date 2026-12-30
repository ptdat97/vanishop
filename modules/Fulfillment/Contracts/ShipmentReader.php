<?php

declare(strict_types=1);

namespace Modules\Fulfillment\Contracts;

use DateTimeInterface;
use Modules\Fulfillment\Contracts\Data\ShipmentView;
use Modules\Shared\Contracts\PluginApi;

/**
 * Đọc vận đơn của một đơn (lines theo SKU, trạng thái) — mở cho plugin từ 0.5.36 (`vani.preorder` chặn đẩy hãng theo từng kiện, L37).
 */
#[PluginApi(PluginApi::EXPERIMENTAL)]
interface ShipmentReader
{
    public const int MAX_BATCH = 1000;

    /**
     * @return list<ShipmentView>
     */
    public function forOrder(int $orderId): array;

    /**
     * Vận đơn theo mã của hãng, không phân biệt hoa thường — đối chiếu file của hãng. Một mã có thể ra nhiều vận đơn (kiện đã
     * huỷ rồi đặt lại, hai hãng trùng mã). `carrier_fee` null = chưa ghi phí.
     *
     * @param  list<string>  $trackingNumbers
     * @return array<string, list<array{id: int, order_id: int, status: string, cod_amount: int, carrier_fee: int|null}>> mã viết hoa => vận đơn theo id tăng dần (mã không có thì không có mặt)
     */
    public function byTrackingNumbers(array $trackingNumbers): array;

    /**
     * Lần đổi trạng thái vận đơn Core ghi nhận trong [from, to), theo thứ tự ghi nhận, theo lô (keyset: gọi lại với `afterId` =
     * `event_id` cuối của lô trước; lô rỗng = hết) — cho plugin đối chiếu khi mất event `ShipmentStatusChanged`. Không gồm
     * tin của hãng đến trễ hoặc sai thứ tự mà Core đã bỏ qua. `at`: ISO-8601, giờ Core ghi nhận (không phải giờ hãng báo).
     *
     * @return list<array{event_id: int, shipment_id: int, order_id: int, from: string, to: string, at: string}> tối đa `min($limit, MAX_BATCH)` lần
     */
    public function statusChangesBetween(DateTimeInterface $from, DateTimeInterface $to, int $afterId = 0, int $limit = 500): array;
}
