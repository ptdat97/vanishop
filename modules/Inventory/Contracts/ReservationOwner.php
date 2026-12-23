<?php

declare(strict_types=1);

namespace Modules\Inventory\Contracts;

use Modules\Inventory\Contracts\Data\HeldAction;
use Modules\Inventory\Contracts\Data\HeldOwnerView;

/**
 * Module sở hữu khoá giữ hàng (Ordering) trả lời thay Inventory: khoá thuộc đơn nào, hàng giữ của đơn đó nay được nhả hay
 * phải trừ kho. Inventory không biết đơn.
 */
interface ReservationOwner
{
    /**
     * @param  list<string>  $keys
     * @return array<string, HeldOwnerView> khoá giữ hàng => bên giữ; khoá không có chủ thì không có mặt
     */
    public function describe(array $keys): array;

    /**
     * Khoá bản ghi chủ trong transaction đang mở rồi trả việc được làm theo trạng thái lúc này; null = không được làm gì.
     */
    public function lockAction(string $key): ?HeldAction;
}
