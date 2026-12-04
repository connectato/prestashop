<?php

namespace Connectato\PrestaShop\Carriers;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * One of a store's delivery options in Connectato and the PrestaShop
 * carrier made for it in that store's shop, known by the carrier's
 * `id_reference` (an edit in the back office gives the carrier a new
 * `id_carrier`, never a new reference).
 */
final class DeliveryOption
{
    public const KIND_ADDRESS = 'address';

    public const KIND_PICKUP_POINT = 'pickup_point';

    /** @var int */
    private $shopId;

    /** @var string */
    private $id;

    /** @var int */
    private $carrierReference;

    /** @var string */
    private $name;

    /** @var string */
    private $kind;

    /** @var list<Courier> */
    private $couriers;

    /** @var list<Courier> */
    private $pointCarriers;

    /** @var string|null */
    private $fallbackAmount;

    /** @var string */
    private $currency;

    /**
     * @param int $shopId
     * @param string $id the option's id in Connectato (`dlo_...`)
     * @param int $carrierReference the carrier's `id_reference`
     * @param string $name
     * @param string $kind `address` or `pickup_point`
     * @param list<Courier> $couriers
     * @param list<Courier> $pointCarriers the carriers whose points a pickup option's map holds
     * @param string|null $fallbackAmount a 2-decimal amount, null when the option has none
     * @param string $currency ISO 4217
     */
    public function __construct($shopId, $id, $carrierReference, $name, $kind, array $couriers, array $pointCarriers, $fallbackAmount, $currency)
    {
        $this->shopId = $shopId;
        $this->id = $id;
        $this->carrierReference = $carrierReference;
        $this->name = $name;
        $this->kind = $kind;
        $this->couriers = $couriers;
        $this->pointCarriers = $pointCarriers;
        $this->fallbackAmount = $fallbackAmount;
        $this->currency = $currency;
    }

    /**
     * @return int
     */
    public function shopId()
    {
        return $this->shopId;
    }

    /**
     * @return string the option's id in Connectato (`dlo_...`)
     */
    public function id()
    {
        return $this->id;
    }

    /**
     * @return int the carrier's `id_reference`
     */
    public function carrierReference()
    {
        return $this->carrierReference;
    }

    /**
     * @return string
     */
    public function name()
    {
        return $this->name;
    }

    /**
     * @return string `address` or `pickup_point`
     */
    public function kind()
    {
        return $this->kind;
    }

    /**
     * @return bool
     */
    public function isPickupPoint()
    {
        return $this->kind === self::KIND_PICKUP_POINT;
    }

    /**
     * @return list<Courier>
     */
    public function couriers()
    {
        return $this->couriers;
    }

    /**
     * The couriers' codes as Connectato names the accounts the option ships
     * through: an aggregator's own (`woot`), not the carrier that transports.
     *
     * @return list<string>
     */
    public function courierCodes()
    {
        return array_map(static function (Courier $courier) {
            return $courier->code();
        }, $this->couriers);
    }

    /**
     * The carriers whose points a pickup option's map holds: who transports,
     * as the points name them (a Woot account reaches Sameday's lockers).
     *
     * @return list<Courier>
     */
    public function pointCarriers()
    {
        return $this->pointCarriers;
    }

    /**
     * @return list<string>
     */
    public function pointCarrierCodes()
    {
        return array_map(static function (Courier $courier) {
            return $courier->code();
        }, $this->pointCarriers);
    }

    /**
     * The name a carrier's code shows as: among the point carriers, then the
     * couriers, else the code itself.
     *
     * @param string $code
     *
     * @return string
     */
    public function carrierName($code)
    {
        foreach (array_merge($this->pointCarriers, $this->couriers) as $courier) {
            if ($courier->code() === $code) {
                return $courier->name();
            }
        }

        return $code;
    }

    /**
     * The carriers the order's delivery names (`connectato_delivery.carriers`):
     * for a pickup option those whose points it reaches, for a door option
     * its couriers.
     *
     * @return list<string>
     */
    public function deliveryCarriers()
    {
        return $this->isPickupPoint() ? $this->pointCarrierCodes() : $this->courierCodes();
    }

    /**
     * @return string|null
     */
    public function fallbackAmount()
    {
        return $this->fallbackAmount;
    }

    /**
     * @return string ISO 4217
     */
    public function currency()
    {
        return $this->currency;
    }

    /**
     * The same option, its carrier another one (made again after it was deleted).
     *
     * @param int $carrierReference
     *
     * @return self
     */
    public function withCarrierReference($carrierReference)
    {
        $option = clone $this;
        $option->carrierReference = $carrierReference;

        return $option;
    }
}
