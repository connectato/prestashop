<?php

namespace Connectato\PrestaShop\Display\Admin;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Admin\ActionToken;
use Connectato\PrestaShop\Connection\ShopSettings;
use Connectato\PrestaShop\Delivery\Entity\ConnectatoDelivery;
use Connectato\PrestaShop\Display\OrderDeliveries;
use Connectato\PrestaShop\Display\PickupPoint;
use Connectato\PrestaShop\Events\OrderEvent;
use Connectato\PrestaShop\Events\OrderEvents;

/**
 * An employee changes an order's pickup point on its back office page (a
 * buyer who calls to change it): the point the map gave, checked here
 * (whole, and one of the option's couriers'), kept on the order's
 * `connectato_delivery` row, then an `order.updated` so Connectato reads
 * the order again. Only for an employee who may edit orders, with the
 * module's own token beside PrestaShop's.
 */
final class PointChange
{
    public const DOMAIN = 'Modules.Connectato.Display';

    /** @var OrderDeliveries */
    private $deliveries;

    /** @var ActionToken */
    private $tokens;

    /** @var OrderEvents */
    private $events;

    /** @var ShopSettings */
    private $settings;

    public function __construct(OrderDeliveries $deliveries, ActionToken $tokens, OrderEvents $events, ShopSettings $settings)
    {
        $this->deliveries = $deliveries;
        $this->tokens = $tokens;
        $this->events = $events;
        $this->settings = $settings;
    }

    /**
     * @return bool whether the employee may edit orders, as PrestaShop's permissions say
     */
    public static function mayEdit(\Employee $employee)
    {
        return \Validate::isLoadedObject($employee) && $employee->can('edit', 'AdminOrders');
    }

    /**
     * @param int $orderId
     * @param mixed $token the module's token, as posted
     * @param mixed $input the point, as posted
     * @param int $now
     *
     * @return PointChangeResult
     */
    public function change(?\Employee $employee, $orderId, $token, $input, $now)
    {
        if ($employee === null || !$this->tokens->isValid($token, (int) $employee->id)) {
            return PointChangeResult::refused($this->trans('The form expired.'));
        }

        if (!self::mayEdit($employee)) {
            return PointChangeResult::refused($this->trans('The account may not edit orders.'));
        }

        $delivery = $this->deliveries->ofOrderId((int) $orderId);
        if ($delivery === null) {
            return PointChangeResult::refused($this->trans('The order is not delivered through Connectato.'));
        }

        if (!$employee->hasAuthOnShop((int) $delivery->order()->id_shop)) {
            return PointChangeResult::refused($this->trans('The account may not edit orders of this shop.'));
        }

        // Connectato would never hear of it.
        if ($this->settings->connection((int) $delivery->order()->id_shop) === null) {
            return PointChangeResult::refused($this->trans('The shop is not connected to Connectato: the point cannot be changed here.'));
        }

        $option = $delivery->option();
        if (!$delivery->isPickupPoint() || $option === null || !$option->isPickupPoint()) {
            return PointChangeResult::refused($this->trans('The order\'s delivery option is not to a pickup point.'));
        }

        $point = PickupPoint::fromInput($input);
        if ($point === null) {
            return PointChangeResult::refused($this->trans('The point is not valid.'));
        }

        if (!in_array($point->carrier(), $option->pointCarrierCodes(), true)) {
            return PointChangeResult::refused($this->trans('The option does not deliver to this point\'s courier.'));
        }

        $current = $delivery->point();
        if ($current !== null && $current->sameAs($point)) {
            return PointChangeResult::unchanged($this->trans('The order already has this pickup point.'));
        }

        $order = $delivery->order();
        $row = $delivery->row();
        if ($row === null) {
            // An order placed without one (in the back office, say): its row from the option it is.
            $row = new ConnectatoDelivery();
            $row->id_shop = (int) $order->id_shop;
            $row->id_order = (int) $order->id;
            $row->id_cart = (int) $order->id_cart;
            $row->option_id = $option->id();
            $row->kind = $option->kind();
            $row->carriers = implode(',', $option->deliveryCarriers());
        }

        $point->writeTo($row);

        if ($row->validateFields(false, true) !== true || !$row->save()) {
            return PointChangeResult::refused($this->trans('The point is not valid.'));
        }

        $this->events->record(OrderEvent::UPDATED, (int) $order->id, (int) $order->id_shop, $now);

        return PointChangeResult::changed($this->trans('The pickup point was changed.'));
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
