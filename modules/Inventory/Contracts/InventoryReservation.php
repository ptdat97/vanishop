<?php

declare(strict_types=1);

namespace Modules\Inventory\Contracts;

use Modules\Inventory\Contracts\Data\ReservationLine;
use Modules\Inventory\Contracts\Data\ReservationRequest;
use Modules\Inventory\Contracts\Data\ReservedLine;

/**
 * Service contract: giữ hàng (invariant của Core). Gọi TRONG transaction đặt hàng của bên gọi.
 * Không đủ hàng → Modules\Inventory\Contracts\StockUnavailable.
 */
interface InventoryReservation
{
    /**
     * Idempotent theo key: key đã có reservation active → trả lại các dòng đã giữ. Dòng set (có `components`): mỗi bộ được giữ
     * trọn ở một kho; thiếu hàng → `StockUnavailable` mang id SKU set.
     *
     * @return list<ReservedLine>
     */
    public function reserve(ReservationRequest $request): array;

    /**
     * Bỏ giữ hàng (huỷ đơn, hết hạn thanh toán). Idempotent.
     */
    public function release(string $key, string $reason): void;

    /**
     * Bỏ thời hạn tự động nhả hàng sau khi khoản thanh toán được uỷ quyền hoặc thu thành công.
     */
    public function retain(string $key): void;

    /**
     * Nhả các dòng còn active mà thời hạn đã hết; kiểm tra lại hạn trong transaction.
     */
    public function releaseExpired(string $key): void;

    /**
     * Xuất kho: chuyển reservation sang committed. Idempotent.
     */
    public function commit(string $key): void;

    /**
     * Xuất kho MỘT PHẦN: hàng giữ còn active của `$key` ở `$locationId` ứng với một kiện vừa rời kho; phần còn lại vẫn giữ.
     * Dòng set (có `components`) xuất từng món giữ cho đúng set đó. Số xuất vượt số đang giữ → xuất hết phần đang giữ.
     * Idempotent theo gọi lại: không.
     *
     * @param  list<ReservationLine>  $lines
     */
    public function commitQuantities(string $key, int $locationId, array $lines): void;

    /**
     * Nhả MỘT PHẦN hàng giữ còn active của `$key` (huỷ một phần đơn, 0.3.18): theo SKU, nhả từ dòng giữ mới nhất;
     * dòng set nhả trọn bộ theo kho. Số nhả vượt số đang giữ → nhả hết phần đang giữ của SKU đó. Idempotent theo gọi lại: không.
     *
     * @param  list<ReservationLine>  $lines
     */
    public function releaseQuantities(string $key, array $lines, string $reason): void;

    /**
     * Đổi hàng giữ trong cùng key (đổi size/màu trên đơn chưa rời kho, L41): nhả `$release` như {@see self::releaseQuantities()}
     * rồi giữ thêm `$reserve` (cùng hạn tự nhả với dòng đang giữ của key) — một transaction, khoá dòng tồn của cả hai phía
     * cùng lúc theo thứ tự cố định; hai set dùng chung một món đổi cho nhau được cả khi món đó vừa hết. Không đủ hàng cho `$reserve` → StockUnavailable, không nhả gì.
     *
     * @param  list<ReservationLine>  $release
     * @param  list<ReservationLine>  $reserve
     *
     * @throws StockUnavailable
     */
    public function swapQuantities(string $key, array $release, array $reserve, string $reason): void;

    /**
     * Các dòng đang giữ (active) của key: location nào giữ bao nhiêu — Fulfillment dùng để tạo shipment theo kho.
     *
     * @return list<ReservedLine>
     */
    public function reservedLines(string $key): array;
}
