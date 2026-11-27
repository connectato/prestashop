<?php

namespace Connectato\PrestaShop\Events\Hook;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Events\OrderEvent;
use Connectato\PrestaShop\Events\OrderEvents;
use Connectato\PrestaShop\Events\ShippingSnapshots;
use Connectato\PrestaShop\Hook\HookHandler;

/**
 * `actionObjectOrderCarrierUpdateAfter`: a tracking number added or changed,
 * or the carrier, from the back office (`UpdateOrderShippingDetailsHandler`)
 * or the Webservice (`order_carriers`, `Order::setWsShippingNumber`). Any
 * other change of the row (its invoice, weight, costs) is no event.
 */
final class RecordShippingChange implements HookHandler
{
    /** @var OrderEvents */
    private $events;

    /** @var ShippingSnapshots */
    private $snapshots;

    public function __construct(OrderEvents $events, ShippingSnapshots $snapshots)
    {
        $this->events = $events;
        $this->snapshots = $snapshots;
    }

    public function handle(array $params)
    {
        $orderCarrier = isset($params['object']) ? $params['object'] : null;

        if ($orderCarrier instanceof \OrderCarrier && $this->snapshots->changed($orderCarrier)) {
            $this->events->record(OrderEvent::SHIPPING_CHANGED, (int) $orderCarrier->id_order, null, time());
        }

        return null;
    }
}
