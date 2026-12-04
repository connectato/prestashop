<?php

namespace Connectato\PrestaShop\Carriers;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Api\Response;

/**
 * Connectato's answer to `GET delivery-options` (plugin API v1), read
 * strictly: an answer that is not the documented shape is no answer, so a
 * malformed option never deletes the carrier of a good one.
 */
final class OptionsAnswer
{
    /** @var list<DeliveryOption> */
    private $options;

    /** @var PickupMap|null */
    private $pickupMap;

    /**
     * @param list<DeliveryOption> $options
     */
    private function __construct(array $options, ?PickupMap $pickupMap = null)
    {
        $this->options = $options;
        $this->pickupMap = $pickupMap;
    }

    /**
     * @param int $shopId the shop the options are for
     *
     * @return self
     *
     * @throws \UnexpectedValueException when the answer is not a successful one of the documented shape
     */
    public static function read(Response $response, $shopId)
    {
        if ($response->status() !== 200) {
            throw new \UnexpectedValueException(sprintf('Connectato answered the delivery options with HTTP %d.', $response->status()));
        }

        $json = $response->json();

        if (!isset($json['options']) || !is_array($json['options']) || array_values($json['options']) !== $json['options']) {
            throw new \UnexpectedValueException('Connectato\'s delivery options hold no list of options.');
        }

        $options = [];
        $seen = [];
        foreach ($json['options'] as $option) {
            $read = self::readOption($option, $shopId);

            if (isset($seen[$read->id()])) {
                throw new \UnexpectedValueException(sprintf('Connectato named the option %s twice.', $read->id()));
            }

            $seen[$read->id()] = true;
            $options[] = $read;
        }

        return new self($options, isset($json['pickup_map']) ? self::readPickupMap($json['pickup_map']) : null);
    }

    /**
     * @return list<DeliveryOption> in Connectato's order, none with a carrier yet (reference 0)
     */
    public function options()
    {
        return $this->options;
    }

    /**
     * @return PickupMap|null
     */
    public function pickupMap()
    {
        return $this->pickupMap;
    }

    /**
     * @param mixed $option
     * @param int $shopId
     *
     * @return DeliveryOption
     */
    private static function readOption($option, $shopId)
    {
        if (!is_array($option)
            || !isset($option['id'], $option['name'], $option['kind'], $option['currency'])
            || !is_string($option['id']) || preg_match('/^dlo_[A-Za-z0-9]{1,60}$/', $option['id']) !== 1
            || !is_string($option['name']) || trim($option['name']) === ''
            || !is_string($option['kind']) || preg_match('/^[a-z_]{1,32}$/', $option['kind']) !== 1
            || !is_string($option['currency']) || preg_match('/^[A-Z]{3}$/', $option['currency']) !== 1) {
            throw new \UnexpectedValueException('Connectato sent a delivery option without its id, name, kind or currency.');
        }

        $fallback = isset($option['fallback_amount']) ? $option['fallback_amount'] : null;
        if ($fallback !== null && (!is_string($fallback) || preg_match('/^\d{1,13}\.\d{2}$/', $fallback) !== 1)) {
            throw new \UnexpectedValueException(sprintf('The fallback amount of %s is not a 2-decimal amount.', $option['id']));
        }

        $couriers = self::couriers($option, 'couriers');
        $pointCarriers = self::couriers($option, 'point_carriers');

        return new DeliveryOption($shopId, $option['id'], 0, trim($option['name']), $option['kind'], $couriers, $pointCarriers, $fallback, $option['currency']);
    }

    /**
     * A list of couriers in an option, each its code, name and logo; a logo
     * that is no web address is left out.
     *
     * @param array<mixed> $option
     * @param string $field `couriers` or `point_carriers`
     *
     * @return list<Courier>
     */
    private static function couriers(array $option, $field)
    {
        $couriers = [];
        foreach (isset($option[$field]) && is_array($option[$field]) ? $option[$field] : [] as $courier) {
            if (!is_array($courier) || !isset($courier['code'], $courier['name']) || !is_string($courier['code']) || !is_string($courier['name'])
                || preg_match('/^[a-z0-9_-]{1,64}$/', $courier['code']) !== 1) {
                throw new \UnexpectedValueException(sprintf('A courier in %s of %s has no code or name.', $field, is_string($option['id']) ? $option['id'] : ''));
            }

            $logo = isset($courier['logo']) && is_string($courier['logo']) && preg_match('#^https?://#i', $courier['logo']) === 1 ? $courier['logo'] : null;
            $couriers[$courier['code']] = new Courier($courier['code'], $courier['name'], $logo);
        }

        return array_values($couriers);
    }

    /**
     * @param mixed $map
     *
     * @return PickupMap|null
     */
    private static function readPickupMap($map)
    {
        if (!is_array($map) || !isset($map['key'], $map['script']) || !is_string($map['key']) || !is_string($map['script'])
            || $map['key'] === '' || preg_match('#^https?://#i', $map['script']) !== 1) {
            return null;
        }

        return new PickupMap($map['key'], $map['script']);
    }
}
