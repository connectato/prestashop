<?php

namespace Connectato\PrestaShop\Display;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Carriers\CarrierObjects;
use Connectato\PrestaShop\Carriers\DeliveryOptions;
use Connectato\PrestaShop\Delivery\Entity\ConnectatoDelivery;

/**
 * Which orders are delivered through Connectato and how, read from what the
 * shop keeps (never from Connectato): the order's row in
 * `connectato_delivery` and the option its carrier is. The option's name is
 * the one the shop holds now; once Connectato no longer lists the option,
 * the name its carrier had.
 */
final class OrderDeliveries
{
    /** @var DeliveryOptions */
    private $options;

    /** @var CarrierObjects */
    private $carriers;

    public function __construct(DeliveryOptions $options, CarrierObjects $carriers)
    {
        $this->options = $options;
        $this->carriers = $carriers;
    }

    /**
     * @param int $orderId
     *
     * @return OrderDelivery|null null when there is no such order, or it is not delivered through Connectato
     */
    public function ofOrderId($orderId)
    {
        $order = new \Order((int) $orderId);

        return \Validate::isLoadedObject($order) ? $this->of($order) : null;
    }

    /**
     * @return OrderDelivery|null null when the order is not delivered through Connectato
     */
    public function of(\Order $order)
    {
        $option = $this->options->ofCarrier((int) $order->id_carrier);
        $row = $this->row((int) $order->id);

        if ($option === null && $row === null) {
            return null;
        }

        if ($option !== null) {
            $name = $option->name();
        } else {
            $carrier = $this->carriers->find((int) $order->id_carrier);
            $name = $carrier === null ? '' : (string) $carrier->name;
        }

        $kind = $row !== null && (string) $row->kind !== '' ? (string) $row->kind : ($option === null ? '' : $option->kind());

        return new OrderDelivery($order, $name, $kind, $option, $row);
    }

    /**
     * @param int $orderId
     *
     * @return ConnectatoDelivery|null
     */
    private function row($orderId)
    {
        $id = (int) \Db::getInstance()->getValue(
            'SELECT `id_connectato_delivery` FROM `' . bqSQL(_DB_PREFIX_ . ConnectatoDelivery::TABLE) . '` WHERE `id_order` = ' . (int) $orderId,
            false
        );

        if ($id <= 0) {
            return null;
        }

        $row = new ConnectatoDelivery($id);

        return \Validate::isLoadedObject($row) ? $row : null;
    }
}
