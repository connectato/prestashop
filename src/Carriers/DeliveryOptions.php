<?php

namespace Connectato\PrestaShop\Carriers;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * What the other areas ask of the shop's delivery options, read from what
 * the last sync stored, never from Connectato: which option a carrier is
 * (by its `id_reference`, or any of its `id_carrier`s), the options of a
 * shop, and the shop's pickup point map. Read once per request.
 */
final class DeliveryOptions
{
    /** @var CarrierMap */
    private $map;

    /** @var PickupMaps */
    private $pickupMaps;

    /** @var array<int, DeliveryOption|null> by carrier reference */
    private $byReference = [];

    /** @var array<int, int> carrier id => its reference */
    private $references = [];

    /** @var array<int, list<DeliveryOption>> by shop */
    private $byShop = [];

    public function __construct(CarrierMap $map, PickupMaps $pickupMaps)
    {
        $this->map = $map;
        $this->pickupMaps = $pickupMaps;
    }

    /**
     * @param int $carrierReference a carrier's `id_reference`
     *
     * @return DeliveryOption|null null when the carrier is not one of the module's
     */
    public function ofCarrierReference($carrierReference)
    {
        $carrierReference = (int) $carrierReference;

        if (!array_key_exists($carrierReference, $this->byReference)) {
            $this->byReference[$carrierReference] = $carrierReference > 0 ? $this->map->ofReference($carrierReference) : null;
        }

        return $this->byReference[$carrierReference];
    }

    /**
     * @param int $carrierId any `id_carrier` of the carrier, its current one or an earlier one an order names
     *
     * @return DeliveryOption|null
     */
    public function ofCarrier($carrierId)
    {
        $carrierId = (int) $carrierId;

        if (!isset($this->references[$carrierId])) {
            $this->references[$carrierId] = $carrierId > 0 ? (int) \Db::getInstance()->getValue(
                'SELECT `id_reference` FROM `' . bqSQL(_DB_PREFIX_ . 'carrier') . '` WHERE `id_carrier` = ' . $carrierId
            ) : 0;
        }

        return $this->ofCarrierReference($this->references[$carrierId]);
    }

    /**
     * @param int $shopId
     *
     * @return list<DeliveryOption> in the order the buyer sees them
     */
    public function ofShop($shopId)
    {
        $shopId = (int) $shopId;

        if (!isset($this->byShop[$shopId])) {
            $this->byShop[$shopId] = $this->map->ofShop($shopId);
        }

        return $this->byShop[$shopId];
    }

    /**
     * @param int $shopId
     *
     * @return PickupMap|null null before the store's options were read, or when Connectato gave none
     */
    public function pickupMap($shopId)
    {
        return $this->pickupMaps->of((int) $shopId);
    }

    /**
     * The options changed: the next question reads them again.
     *
     * @return void
     */
    public function forget()
    {
        $this->byReference = [];
        $this->references = [];
        $this->byShop = [];
    }
}
