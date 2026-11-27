<?php

namespace Connectato\PrestaShop\Display\Hook;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Display\Front\DeliveryBlock;
use Connectato\PrestaShop\Hook\HookHandler;

/**
 * `displayOrderDetail`: the delivery on the order in the buyer's account,
 * and on a guest's order tracking page (both pass the order).
 */
final class ShowOnOrderDetail implements HookHandler
{
    /** @var DeliveryBlock */
    private $block;

    public function __construct(DeliveryBlock $block)
    {
        $this->block = $block;
    }

    public function handle(array $params)
    {
        return $this->block->render(isset($params['order']) ? $params['order'] : null, DeliveryBlock::DETAIL);
    }
}
