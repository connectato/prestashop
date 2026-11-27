<?php

namespace Connectato\PrestaShop\Display;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Carriers\DeliveryOption;
use Connectato\PrestaShop\Delivery\Entity\ConnectatoDelivery;

/**
 * An order's Connectato delivery as the buyer and the merchant see it: the
 * option's name and kind, and the pickup point kept on the order.
 */
final class OrderDelivery
{
    /** @var \Order */
    private $order;

    /** @var string */
    private $optionName;

    /** @var string */
    private $kind;

    /** @var DeliveryOption|null the option as the shop holds it now; null once Connectato no longer lists it */
    private $option;

    /** @var ConnectatoDelivery|null */
    private $row;

    /** @var PickupPoint|null */
    private $point;

    /**
     * @param string $optionName
     * @param string $kind
     */
    public function __construct(\Order $order, $optionName, $kind, ?DeliveryOption $option = null, ?ConnectatoDelivery $row = null)
    {
        $this->order = $order;
        $this->optionName = $optionName;
        $this->kind = $kind;
        $this->option = $option;
        $this->row = $row;
        $this->point = $row === null ? null : PickupPoint::fromRow($row);
    }

    /**
     * @return \Order
     */
    public function order()
    {
        return $this->order;
    }

    /**
     * @return string
     */
    public function optionName()
    {
        return $this->optionName;
    }

    /**
     * @return bool
     */
    public function isPickupPoint()
    {
        return $this->kind === DeliveryOption::KIND_PICKUP_POINT;
    }

    /**
     * @return DeliveryOption|null
     */
    public function option()
    {
        return $this->option;
    }

    /**
     * @return ConnectatoDelivery|null the order's row, null when none was written
     */
    public function row()
    {
        return $this->row;
    }

    /**
     * @return PickupPoint|null null for a door delivery, or a pickup option without a point
     */
    public function point()
    {
        return $this->isPickupPoint() ? $this->point : null;
    }

    /**
     * @return array{option_name: string, pickup_point: bool, point: array<string, string>|null}
     */
    public function toArray()
    {
        $point = $this->point();

        return [
            'option_name' => $this->optionName,
            'pickup_point' => $this->isPickupPoint(),
            'point' => $point === null ? null : $point->toArray(),
        ];
    }
}
