<?php

declare(strict_types=1);

namespace Modules\Fulfillment\Application;

use Modules\Extension\Contracts\Data\FlowStep;
use Modules\Extension\Contracts\Extensions;
use Modules\Fulfillment\Contracts\ShippingCarrier;
use Modules\Fulfillment\Events\ShipmentStatusChanged;

/**
 * Chốt ② (ADR-046) cho `vani:flows`: đẩy vận đơn lên hãng ({@see FulfillmentService::pushToCarrier()} rồi job
 * {@see FulfillmentService::book()}). Gọi hãng nằm ngoài transaction. Thứ tự hook được test đối chiếu (FulfillmentFlowsTest).
 */
final class FulfillmentFlows
{
    public const string PUSH = 'fulfillment.push';

    private const string KEY = 'fulfillment::texts.flows.';

    public function __construct(
        private readonly CarrierRegistry $carriers,
        private readonly Extensions $extensions,
    ) {}

    /**
     * @return list<FlowStep>
     */
    public function push(): array
    {
        $carriers = array_map(
            fn (ShippingCarrier $carrier): FlowStep => FlowStep::implementation('ShippingCarrier '.$carrier->code().'::createShipment', $this->extensions->ownerOf($carrier), false),
            array_values(array_filter($this->carriers->carriers(), fn (ShippingCarrier $carrier): bool => $carrier->capabilities()->autoBooking)),
        );

        return [
            FlowStep::core(self::KEY.'select_shipments', false),
            FlowStep::hook('vani.service.fulfillment.shipment_data', false),
            FlowStep::hook('vani.fulfillment.before_push', false),
            FlowStep::core(self::KEY.'queue_booking', false),
            FlowStep::core(self::KEY.'claim_lease', true),
            FlowStep::hook('vani.service.fulfillment.shipment_data', false),
            ...$carriers,
            FlowStep::core(self::KEY.'record_booking', true),
            FlowStep::event(ShipmentStatusChanged::class),
        ];
    }
}
