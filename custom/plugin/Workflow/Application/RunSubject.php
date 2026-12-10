<?php

declare(strict_types=1);

namespace Plugin\Workflow\Application;

/**
 * Đối tượng của một lượt chạy: chỉ id + vài giá trị nhỏ của event mà điều kiện cần (lý do huỷ, trạng thái vận đơn mới).
 * Mọi dữ liệu khác đọc lại qua contract lúc chạy.
 *
 * @phpstan-type SubjectData array{reason?: string, shipment_to?: string, return_id?: int}
 */
final readonly class RunSubject
{
    /**
     * @param  array<string, scalar|null>  $data
     */
    public function __construct(
        public ?int $orderId = null,
        public ?int $customerId = null,
        public ?int $shipmentId = null,
        public array $data = [],
    ) {}
}
