<?php

namespace Connectato\PrestaShop\Events\Hook;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Events\OrderEvent;
use Connectato\PrestaShop\Events\OrderEvents;
use Connectato\PrestaShop\Hook\HookHandler;

/**
 * `actionOrderStatusPostUpdate`: the order's status changed (from the back
 * office, the Webservice, a payment module), the order named by its id
 * only, in the order's own shop (`OrderHistory::changeIdOrderState`). A new
 * order's first status is part of its `order.created` (the outbox).
 */
final class RecordStatusChange implements HookHandler
{
    /** @var OrderEvents */
    private $events;

    public function __construct(OrderEvents $events)
    {
        $this->events = $events;
    }

    public function handle(array $params)
    {
        $orderId = isset($params['id_order']) && is_numeric($params['id_order']) ? (int) $params['id_order'] : 0;

        if ($orderId > 0) {
            $this->events->record(OrderEvent::UPDATED, $orderId, null, time());
        }

        return null;
    }
}
