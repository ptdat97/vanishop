<?php

declare(strict_types=1);

namespace Modules\Inventory\Contracts;

/**
 * Service contract: rà hàng đang giữ. Inventory không biết đơn, nên module sở hữu khoá giữ hàng (Ordering) quyết định khoá
 * nào đã mồ côi rồi báo lại. Chỉ đọc và ghi phiên đối soát; nhả hay trừ kho do nhân viên bấm, qua {@see ReservationOwner}.
 */
interface HeldReservations
{
    /**
     * Khoá còn hàng giữ, theo thứ tự khoá. Trang sau: truyền khoá cuối của trang trước.
     *
     * @return array<string, bool> khoá giữ hàng => có dòng không hạn tự nhả
     */
    public function active(string $afterKey, int $limit): array;

    /**
     * Ghi một phiên đối soát: mỗi (kho, SKU) còn bị giữ bởi khoá mồ côi là một chênh lệch. Khoá vừa nhả xong thì bỏ qua.
     *
     * @param  int  $checked  số khoá đã rà
     * @param  array<string, string>  $orphans  khoá giữ hàng => nhãn cho nhân viên (số đơn)
     * @return int số chênh lệch
     */
    public function reportOrphans(int $checked, array $orphans): int;
}
