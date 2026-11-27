<?php

namespace Connectato\PrestaShop\Events\Hook;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Events\OrderEvent;
use Connectato\PrestaShop\Events\OrderEvents;
use Connectato\PrestaShop\Hook\HookHandler;

/**
 * `actionObjectOrderUpdateAfter`: the order's row changed, whatever changed
 * it: its addresses, products, totals or payments edited in the back
 * office (each ends in `Order::update()`), a Webservice write, its status.
 * Several changes in one request are one waiting event (the outbox).
 */
final class RecordOrderChange implements HookHandler
{
    /** @var OrderEvents */
    private $events;

    public function __construct(OrderEvents $events)
    {
        $this->events = $events;
    }

    public function handle(array $params)
    {
        $order = isset($params['object']) ? $params['object'] : null;

        if ($order instanceof \Order) {
            $this->events->record(OrderEvent::UPDATED, (int) $order->id, (int) $order->id_shop, time());
        }

        return null;
    }
}
