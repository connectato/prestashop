<?php

namespace Connectato\PrestaShop\Carriers;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * PrestaShop's carrier objects, made from the class name the shop resolves
 * at runtime (`Carrier`: the core class, or a shop's override of it), and
 * typed by `CarrierCore`. Static analysis of a PrestaShop 9 shop takes the
 * global name `Carrier` for the class of the same short name in the
 * `ps_apiresources` module; the name is never written as a class here.
 */
final class CarrierObjects
{
    /** @var string */
    private $className;

    /**
     * @param string $className
     */
    public function __construct($className = 'Carrier')
    {
        $this->className = $className;
    }

    /**
     * @return \CarrierCore a carrier not saved yet
     */
    public function blank()
    {
        return $this->made(new $this->className());
    }

    /**
     * @param int $carrierId
     *
     * @return \CarrierCore|null null when no such carrier exists
     */
    public function find($carrierId)
    {
        if ($carrierId <= 0) {
            return null;
        }

        $carrier = $this->made(new $this->className($carrierId));

        return \Validate::isLoadedObject($carrier) ? $carrier : null;
    }

    /**
     * The live carrier of a reference, as Carrier::getCarrierByReference finds it.
     *
     * @param int $carrierReference
     *
     * @return \CarrierCore|null null when every carrier of the reference is deleted
     */
    public function ofReference($carrierReference)
    {
        if ($carrierReference <= 0) {
            return null;
        }

        $carrierId = (int) \Db::getInstance()->getValue(
            'SELECT `id_carrier` FROM `' . bqSQL(_DB_PREFIX_ . 'carrier') . '` WHERE `id_reference` = ' . (int) $carrierReference
            . ' AND `deleted` = 0 ORDER BY `id_carrier` DESC',
            false
        );

        return $this->find($carrierId);
    }

    /**
     * @param object $carrier
     *
     * @return \CarrierCore
     */
    private function made($carrier)
    {
        if (!$carrier instanceof \CarrierCore) {
            throw new \LogicException(sprintf('%s is not a PrestaShop carrier.', get_class($carrier)));
        }

        return $carrier;
    }
}
