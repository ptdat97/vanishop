<?php

declare(strict_types=1);

namespace Modules\Fulfillment\Tests\Feature\Fixtures;

use Modules\Fulfillment\Contracts\CarrierAssignment;
use Modules\Fulfillment\Contracts\Data\CarrierAssignmentContext;
use Modules\Fulfillment\Contracts\Data\CarrierChoice;

/**
 * Quy tắc chọn hãng giả: đơn có thu hộ → `$carrierCode` (null = không quyết).
 */
final class FakeCarrierAssignment implements CarrierAssignment
{
    public static ?string $carrierCode = 'fake_api';

    public function assign(CarrierAssignmentContext $context): ?CarrierChoice
    {
        return self::$carrierCode === null || $context->codAmount === 0
            ? null
            : new CarrierChoice(self::$carrierCode, 'express', "Thu hộ {$context->codAmount}");
    }
}
