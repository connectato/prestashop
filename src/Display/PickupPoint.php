<?php

namespace Connectato\PrestaShop\Display;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Delivery\Entity\ConnectatoDelivery;

/**
 * A pickup point in the widget's shape (pickup-point-map.md, "What the shop
 * receives"): its reference `carrier:country:carrier's id`, the carrier,
 * the carrier's id for it, its type, name and place. As kept on an order's
 * `connectato_delivery` row (`point_*`), or as the back office's map sent it.
 */
final class PickupPoint
{
    /** The fields the map hands over that an order keeps, by the row's column. */
    public const FIELDS = [
        'ref' => 'point_ref',
        'carrier' => 'point_carrier',
        'carrier_point_id' => 'point_carrier_point_id',
        'type' => 'point_type',
        'name' => 'point_name',
        'address' => 'point_address',
        'city' => 'point_city',
        'postal_code' => 'point_postal_code',
        'country_code' => 'point_country_code',
    ];

    /** Without these a point names nothing. */
    public const REQUIRED = ['ref', 'carrier', 'carrier_point_id', 'type', 'name', 'country_code'];

    /** @var array<string, string> by field */
    private $values;

    /**
     * @param array<string, string> $values every field of FIELDS
     */
    private function __construct(array $values)
    {
        $this->values = $values;
    }

    /**
     * @return self|null null when the row keeps no point (a door delivery, or a point not chosen)
     */
    public static function fromRow(ConnectatoDelivery $row)
    {
        $values = [];
        foreach (self::FIELDS as $field => $column) {
            $values[$field] = trim((string) $row->{$column});
        }

        return $values['ref'] === '' ? null : new self($values);
    }

    /**
     * The point as posted, whole and consistent: every required field text,
     * the country two letters, and the reference made of the carrier, the
     * country and the carrier's id, as the map makes it.
     *
     * @param mixed $input
     *
     * @return self|null null when it is not a point
     */
    public static function fromInput($input)
    {
        if (!is_array($input)) {
            return null;
        }

        $values = [];
        foreach (array_keys(self::FIELDS) as $field) {
            $value = isset($input[$field]) ? $input[$field] : '';
            if (!is_string($value)) {
                return null;
            }

            $values[$field] = trim($value);
        }

        foreach (self::REQUIRED as $field) {
            if ($values[$field] === '') {
                return null;
            }
        }

        $values['country_code'] = strtoupper($values['country_code']);

        if (preg_match('/^[A-Z]{2}$/', $values['country_code']) !== 1
            || $values['ref'] !== $values['carrier'] . ':' . $values['country_code'] . ':' . $values['carrier_point_id']) {
            return null;
        }

        return new self($values);
    }

    /**
     * @return string `carrier:country:carrier's id`
     */
    public function ref()
    {
        return $this->values['ref'];
    }

    /**
     * @return string our carrier code
     */
    public function carrier()
    {
        return $this->values['carrier'];
    }

    /**
     * @return string
     */
    public function carrierPointId()
    {
        return $this->values['carrier_point_id'];
    }

    /**
     * @return string
     */
    public function name()
    {
        return $this->values['name'];
    }

    /**
     * @return string
     */
    public function address()
    {
        return $this->values['address'];
    }

    /**
     * @return string
     */
    public function city()
    {
        return $this->values['city'];
    }

    /**
     * The point's place on one line: the street, then the postal code and the town.
     *
     * @return string
     */
    public function place()
    {
        $town = trim($this->values['postal_code'] . ' ' . $this->values['city']);

        return implode(', ', array_values(array_filter([$this->values['address'], $town], static function ($part) {
            return $part !== '';
        })));
    }

    /**
     * Written onto an order's row, every `point_*` column.
     *
     * @return void
     */
    public function writeTo(ConnectatoDelivery $row)
    {
        foreach (self::FIELDS as $field => $column) {
            $row->{$column} = $this->values[$field];
        }
    }

    /**
     * @return bool the same point, every field alike
     */
    public function sameAs(self $other)
    {
        return $this->values === $other->values;
    }

    /**
     * @return array<string, string> by field, for a template
     */
    public function toArray()
    {
        return $this->values + ['place' => $this->place()];
    }
}
