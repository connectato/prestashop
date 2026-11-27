<?php

namespace Connectato\PrestaShop\Pickup;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Carriers\DeliveryOption;
use Connectato\PrestaShop\Delivery\Entity\ConnectatoDelivery;

/**
 * Writes an order's delivery as the buyer chose it into the Delivery
 * area's row (`connectato_delivery`, read by Connectato through the
 * Webservice): the option, its kind and couriers, and the point for a
 * pickup option (none when the cart has none: Connectato flags it).
 */
final class OrderDeliveries
{
    /**
     * @return ConnectatoDelivery the row, saved
     */
    public function record(\Order $order, DeliveryOption $option, ?Point $point = null)
    {
        $id = \Db::getInstance()->getValue(
            'SELECT `id_connectato_delivery` FROM `' . bqSQL(_DB_PREFIX_ . ConnectatoDelivery::TABLE) . '` WHERE `id_order` = ' . (int) $order->id,
            false
        );
        $delivery = new ConnectatoDelivery(is_numeric($id) ? (int) $id : null);

        $delivery->id_shop = (int) $order->id_shop;
        $delivery->id_order = (int) $order->id;
        $delivery->id_cart = (int) $order->id_cart;
        $delivery->option_id = $option->id();
        $delivery->kind = $option->kind();
        $delivery->carriers = implode(',', $option->deliveryCarriers());
        $delivery->point_ref = $point !== null ? $point->ref() : '';
        $delivery->point_carrier = $point !== null ? $point->carrier() : '';
        $delivery->point_carrier_point_id = $point !== null ? $point->carrierPointId() : '';
        $delivery->point_type = $point !== null ? $point->type() : '';
        $delivery->point_name = $point !== null ? $point->name() : '';
        $delivery->point_address = $point !== null ? $point->address() : '';
        $delivery->point_city = $point !== null ? $point->city() : '';
        $delivery->point_postal_code = $point !== null ? $point->postalCode() : '';
        $delivery->point_country_code = $point !== null ? $point->countryCode() : '';

        if (!$delivery->save()) {
            throw new \RuntimeException(sprintf('The delivery of the order %d could not be saved.', (int) $order->id));
        }

        return $delivery;
    }
}
