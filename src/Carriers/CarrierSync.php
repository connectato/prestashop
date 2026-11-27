<?php

namespace Connectato\PrestaShop\Carriers;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Api\ConnectatoApi;
use Connectato\PrestaShop\Connection\ShopSettings;

/**
 * Keeps a shop's carriers in step with its store's delivery options in
 * Connectato (design 2.2): one carrier per active option, in the options'
 * order; a carrier made again when the merchant deleted it (the options
 * are Connectato's); the carrier of an option gone deleted.
 */
final class CarrierSync
{
    /** @var ShopSettings */
    private $settings;

    /** @var ConnectatoApi */
    private $api;

    /** @var CarrierMap */
    private $map;

    /** @var PickupMaps */
    private $pickupMaps;

    /** @var ShopCarriers */
    private $carriers;

    /** @var DeliveryOptions */
    private $options;

    public function __construct(ShopSettings $settings, ConnectatoApi $api, CarrierMap $map, PickupMaps $pickupMaps, ShopCarriers $carriers, DeliveryOptions $options)
    {
        $this->settings = $settings;
        $this->api = $api;
        $this->map = $map;
        $this->pickupMaps = $pickupMaps;
        $this->carriers = $carriers;
        $this->options = $options;
    }

    /**
     * Reads the store's options and brings the shop's carriers in line.
     * A shop not connected has nothing to read.
     *
     * @param int $shopId
     *
     * @return void
     *
     * @throws \UnexpectedValueException when Connectato does not answer with the options
     * @throws \RuntimeException when PrestaShop refuses a carrier write
     */
    public function sync($shopId)
    {
        $connection = $this->settings->connection($shopId);

        if ($connection === null) {
            return;
        }

        $answer = OptionsAnswer::read($this->api->deliveryOptions($connection), $shopId);

        $known = [];
        foreach ($this->map->ofShop($shopId) as $option) {
            $known[$option->id()] = $option;
        }

        $carriers = [];
        foreach ($answer->options() as $position => $option) {
            $carrier = isset($known[$option->id()]) ? $this->carriers->find($known[$option->id()]->carrierReference()) : null;

            if ($carrier !== null) {
                $this->carriers->update($carrier, $option);
            } else {
                $carrier = $this->carriers->create($option);
            }

            $this->map->save($option->withCarrierReference((int) $carrier->id_reference), $position);
            $carriers[] = $carrier;
            unset($known[$option->id()]);
        }

        foreach ($known as $gone) {
            $this->removeCarrierOf($gone);
        }

        $this->carriers->arrange($carriers);
        $this->pickupMaps->save($shopId, $answer->pickupMap());
        $this->options->forget();
    }

    /**
     * The shop left Connectato: its carriers leave the checkout, kept with
     * their options so a connection back to the same store finds them (with
     * whatever the merchant set on them).
     *
     * @param int $shopId
     *
     * @return void
     */
    public function deactivate($shopId)
    {
        foreach ($this->map->ofShop($shopId) as $option) {
            $carrier = $this->carriers->find($option->carrierReference());

            if ($carrier !== null) {
                $this->carriers->deactivate($carrier);
            }
        }

        $this->options->forget();
    }

    /**
     * Every shop's carriers deleted: the module is leaving.
     *
     * @return void
     */
    public function removeAll()
    {
        if (!$this->map->exists()) {
            return;
        }

        foreach ($this->map->shops() as $shopId) {
            foreach ($this->map->ofShop($shopId) as $option) {
                $this->removeCarrierOf($option);
            }

            $this->pickupMaps->forget($shopId);
        }

        $this->options->forget();
    }

    /**
     * @return void
     */
    private function removeCarrierOf(DeliveryOption $option)
    {
        $carrier = $this->carriers->find($option->carrierReference());

        if ($carrier !== null) {
            $this->carriers->remove($carrier);
        }

        $this->map->delete($option->shopId(), $option->id());
    }
}
