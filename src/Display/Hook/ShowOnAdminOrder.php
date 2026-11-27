<?php

namespace Connectato\PrestaShop\Display\Hook;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Display\Admin\OrderPanel;
use Connectato\PrestaShop\Hook\HookHandler;

/**
 * `displayAdminOrderMain`: the delivery panel on the order's back office
 * page, in its main column under the order's details (the Symfony order
 * page of 8.0 to 9.x passes `id_order`).
 */
final class ShowOnAdminOrder implements HookHandler
{
    /** @var OrderPanel */
    private $panel;

    public function __construct(OrderPanel $panel)
    {
        $this->panel = $panel;
    }

    public function handle(array $params)
    {
        $orderId = isset($params['id_order']) && is_numeric($params['id_order']) ? (int) $params['id_order'] : 0;

        return $orderId > 0 ? $this->panel->render($orderId) : '';
    }
}
