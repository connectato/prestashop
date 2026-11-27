<?php

namespace Connectato\PrestaShop\Events\Hook;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Events\OrderEvent;
use Connectato\PrestaShop\Events\OrderEvents;
use Connectato\PrestaShop\Hook\HookHandler;

/**
 * `actionValidateOrder`: a new order, whoever placed it (the checkout, the
 * back office, the Webservice all go through `PaymentModule::validateOrder`,
 * A9). Its `order` is whole but for its first status, written right after.
 */
final class RecordNewOrder implements HookHandler
{
    /** @var OrderEvents */
    private $events;

    public function __construct(OrderEvents $events)
    {
        $this->events = $events;
    }

    public function handle(array $params)
    {
        $order = isset($params['order']) ? $params['order'] : null;

        if ($order instanceof \Order) {
            $this->events->record(OrderEvent::CREATED, (int) $order->id, (int) $order->id_shop, time());
        }

        return null;
    }
}
