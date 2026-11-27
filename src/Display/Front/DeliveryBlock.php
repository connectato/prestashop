<?php

namespace Connectato\PrestaShop\Display\Front;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Display\OrderDeliveries;

/**
 * The order's delivery for the buyer, on the order confirmation and on the
 * order in their account: the option's name and, for a pickup point, the
 * point. Read from what the shop keeps; a theme may override the template
 * (`themes/<theme>/modules/connectato/views/templates/hook/order-delivery.tpl`).
 */
final class DeliveryBlock
{
    public const TEMPLATE = 'views/templates/hook/order-delivery.tpl';

    public const CONFIRMATION = 'confirmation';

    public const DETAIL = 'detail';

    /** @var \Module */
    private $module;

    /** @var OrderDeliveries */
    private $deliveries;

    public function __construct(\Module $module, OrderDeliveries $deliveries)
    {
        $this->module = $module;
        $this->deliveries = $deliveries;
    }

    /**
     * @param mixed $order the hook's `order`
     * @param string $place CONFIRMATION or DETAIL
     *
     * @return string empty when the order is not delivered through Connectato
     */
    public function render($order, $place)
    {
        if (!$order instanceof \Order || !\Validate::isLoadedObject($order)) {
            return '';
        }

        $delivery = $this->deliveries->of($order);
        $context = \Context::getContext();

        if ($delivery === null || $delivery->optionName() === '' || $context === null || $context->smarty === null) {
            return '';
        }

        $context->smarty->assign('connectato_delivery', $delivery->toArray() + ['place' => $place]);

        return (string) $this->module->fetch('module:' . $this->module->name . '/' . self::TEMPLATE);
    }
}
