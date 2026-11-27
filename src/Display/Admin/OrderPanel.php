<?php

namespace Connectato\PrestaShop\Display\Admin;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Admin\ActionToken;
use Connectato\PrestaShop\Carriers\Courier;
use Connectato\PrestaShop\Carriers\DeliveryOptions;
use Connectato\PrestaShop\Connection\ShopSettings;
use Connectato\PrestaShop\Display\OrderDeliveries;
use Connectato\PrestaShop\Display\OrderDelivery;

/**
 * The order's delivery on its back office page (`displayAdminOrderMain`):
 * the option and the pickup point as the shop keeps them, and, for an
 * employee who may edit orders, the map to change the point (a buyer who
 * calls to change it). Read from what the shop keeps, never from Connectato.
 */
final class OrderPanel
{
    public const DOMAIN = 'Modules.Connectato.Display';

    public const TEMPLATE = 'views/templates/admin/order-delivery.tpl';

    public const SCRIPT = 'views/js/order-delivery.js';

    /** The controller the map's choice is posted to (controllers/admin), and its action. */
    public const CONTROLLER = 'AdminConnectatoDelivery';

    public const ACTION = 'updatePoint';

    /** @var \Module */
    private $module;

    /** @var OrderDeliveries */
    private $deliveries;

    /** @var DeliveryOptions */
    private $options;

    /** @var ShopSettings */
    private $settings;

    /** @var ActionToken */
    private $tokens;

    public function __construct(\Module $module, OrderDeliveries $deliveries, DeliveryOptions $options, ShopSettings $settings, ActionToken $tokens)
    {
        $this->module = $module;
        $this->deliveries = $deliveries;
        $this->options = $options;
        $this->settings = $settings;
        $this->tokens = $tokens;
    }

    /**
     * @param int $orderId
     * @param array{type: string, text: string}|null $message shown at the top of the panel
     *
     * @return string empty when the order is not delivered through Connectato
     */
    public function render($orderId, $message = null)
    {
        $delivery = $this->deliveries->ofOrderId($orderId);
        $context = \Context::getContext();

        if ($delivery === null || $context === null || $context->smarty === null || $context->link === null) {
            return '';
        }

        $option = $delivery->option();
        $template = $context->smarty->createTemplate($this->module->getLocalPath() . self::TEMPLATE);
        $template->assign('connectato_delivery', $delivery->toArray() + [
            'order_id' => (int) $delivery->order()->id,
            'couriers' => $option === null ? '' : implode(', ', array_map(static function (Courier $courier) {
                return $courier->name();
            }, $option->couriers())),
            'point_carrier' => $delivery->point() === null ? '' : $this->courierName($delivery, $delivery->point()->carrier()),
            'message' => $message,
            'change' => $this->change($context, $context->link, $delivery),
        ]);

        return (string) $template->fetch();
    }

    /**
     * What the panel needs to change the point, or why it cannot.
     *
     * @return array<string, mixed>|null null when the employee may not change it, or there is nothing to change
     */
    private function change(\Context $context, \Link $link, OrderDelivery $delivery)
    {
        $employee = $context->employee;

        if (!$delivery->isPickupPoint() || !$employee instanceof \Employee || !PointChange::mayEdit($employee)) {
            return null;
        }

        $order = $delivery->order();
        $shopId = (int) $order->id_shop;
        $option = $delivery->option();
        $map = $this->options->pickupMap($shopId);

        if ($this->settings->connection($shopId) === null) {
            return ['unavailable' => $this->trans('The shop is not connected to Connectato: the point cannot be changed here.')];
        }

        if ($option === null || !$option->isPickupPoint()) {
            return ['unavailable' => $this->trans('The delivery option is no longer in Connectato: the point cannot be changed here.')];
        }

        if ($map === null) {
            return ['unavailable' => $this->trans('The pickup point map is not available: the point cannot be changed here.')];
        }

        $point = $delivery->point();
        $language = $context->language;

        return [
            'unavailable' => '',
            'key' => $map->key(),
            'script' => $map->script(),
            'option' => $option->id(),
            'point' => $point === null ? '' : $point->ref(),
            'near' => $this->near($delivery),
            'locale' => $language instanceof \Language ? (string) $language->iso_code : '',
            'url' => $link->getAdminLink(self::CONTROLLER, true, [], ['ajax' => 1, 'action' => self::ACTION]),
            'token' => $this->tokens->forEmployee((int) $employee->id),
            'js' => $this->module->getPathUri() . self::SCRIPT . '?v=' . rawurlencode((string) $this->module->version),
            'failed' => $this->trans('The point could not be saved.'),
        ];
    }

    /**
     * Where the map opens: the point's town, else the delivery address's.
     *
     * @return string
     */
    private function near(OrderDelivery $delivery)
    {
        $point = $delivery->point();
        if ($point !== null && $point->city() !== '') {
            return $point->city();
        }

        $address = new \Address((int) $delivery->order()->id_address_delivery);

        return \Validate::isLoadedObject($address) ? (string) $address->city : '';
    }

    /**
     * @param string $code
     *
     * @return string the courier's name as the option lists it, else its code
     */
    private function courierName(OrderDelivery $delivery, $code)
    {
        $option = $delivery->option();

        foreach ($option === null ? [] : $option->couriers() as $courier) {
            if ($courier->code() === $code) {
                return $courier->name();
            }
        }

        return $code;
    }

    /**
     * @param string $text
     *
     * @return string
     */
    private function trans($text)
    {
        $context = \Context::getContext();

        return $context === null ? $text : (string) $context->getTranslator()->trans($text, [], self::DOMAIN);
    }
}
