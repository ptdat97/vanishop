<?php

declare(strict_types=1);

namespace Modules\Inventory\Contracts;

use Modules\Inventory\Contracts\Data\ReservationRequest;
use Modules\Inventory\Contracts\Data\ReservedLine;

/**
 * Service contract: giữ hàng (invariant của Core). Gọi TRONG transaction đặt hàng của bên gọi.
 * Không đủ hàng → Modules\Inventory\Contracts\StockUnavailable.
 */
interface InventoryReservation
{
    /**
     * Idempotent theo key: key đã có reservation active → trả lại các dòng đã giữ.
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
     * Nhả MỘT PHẦN hàng giữ còn active của `$key` (huỷ một phần đơn, 0.3.18): theo variant, nhả từ dòng giữ mới nhất.
     * Số nhả vượt số đang giữ → nhả hết phần đang giữ của variant đó. Idempotent theo gọi lại: không.
     *
     * @param  array<int, int>  $quantities  variant_id => số lượng
     */
    public function releaseQuantities(string $key, array $quantities, string $reason): void;

    /**
     * Đổi hàng giữ trong cùng key (đổi size/màu trên đơn chưa rời kho, L41): nhả `$release` như {@see self::releaseQuantities()}
     * rồi giữ thêm `$reserve` (cùng hạn tự nhả với dòng đang giữ của key) — một transaction, khoá dòng tồn của cả hai phía
     * cùng lúc theo thứ tự cố định. Không đủ hàng cho `$reserve` → StockUnavailable, không nhả gì.
     *
     * @param  array<int, int>  $release  variant_id => số lượng nhả
     * @param  array<int, int>  $reserve  variant_id => số lượng giữ thêm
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
