<?php

namespace Connectato\PrestaShop\Display\Hook;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Display\Front\DeliveryBlock;
use Connectato\PrestaShop\Hook\HookHandler;

/**
 * `displayOrderConfirmation`: the delivery on the page the buyer lands on
 * after ordering.
 */
final class ShowOnOrderConfirmation implements HookHandler
{
    /** @var DeliveryBlock */
    private $block;

    public function __construct(DeliveryBlock $block)
    {
        $this->block = $block;
    }

    public function handle(array $params)
    {
        return $this->block->render(isset($params['order']) ? $params['order'] : null, DeliveryBlock::CONFIRMATION);
    }
}
