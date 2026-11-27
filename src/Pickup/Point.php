<?php

namespace Connectato\PrestaShop\Pickup;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * A pickup point as the map hands it to the shop (the widget's
 * `point-selected` event, contract v1), kept with what the order needs: its
 * `ref` (`carrier:country:carrier's id`), its place, and what it takes at
 * pickup. Read from the buyer's browser, so its shape is checked here and
 * every text fits the order's row (`connectato_delivery`) and passes its
 * validation; whether the map really holds it is Connectato's to judge.
 */
final class Point
{
    /** Our carrier codes and the map's point types: lowercase words. */
    public const TOKEN = '/^[a-z][a-z0-9_]{0,31}$/';

    /** What a point may take at pickup; only `cash` decides anything here. */
    public const CASH = 'cash';

    /** @var string */
    private $ref;

    /** @var string */
    private $carrier;

    /** @var string */
    private $carrierPointId;

    /** @var string */
    private $type;

    /** @var string */
    private $name;

    /** @var string */
    private $address;

    /** @var string */
    private $city;

    /** @var string */
    private $postalCode;

    /** @var string */
    private $countryCode;

    /** @var list<string> */
    private $payments;

    /**
     * @param string $carrier
     * @param string $carrierPointId
     * @param string $type
     * @param string $name
     * @param string $address
     * @param string $city
     * @param string $postalCode
     * @param string $countryCode
     * @param list<string> $payments
     */
    private function __construct($carrier, $carrierPointId, $type, $name, $address, $city, $postalCode, $countryCode, array $payments)
    {
        $this->ref = $carrier . ':' . $countryCode . ':' . $carrierPointId;
        $this->carrier = $carrier;
        $this->carrierPointId = $carrierPointId;
        $this->type = $type;
        $this->name = $name;
        $this->address = $address;
        $this->city = $city;
        $this->postalCode = $postalCode;
        $this->countryCode = $countryCode;
        $this->payments = $payments;
    }

    /**
     * The point the browser sent, or null when it is not one: a field
     * missing or of another type, a `ref` that is not its carrier, country
     * and id, a text too long for the order's row or refused by its
     * validation.
     *
     * @param mixed $data the decoded JSON
     *
     * @return self|null
     */
    public static function fromPayload($data)
    {
        if (!is_array($data)) {
            return null;
        }

        $carrier = self::text($data, 'carrier', 64, false);
        $id = self::text($data, 'carrier_point_id', 255, false);
        $type = self::text($data, 'type', 32, false);
        $name = self::text($data, 'name', 255, false);
        $address = self::text($data, 'address', 255, true);
        $city = self::text($data, 'city', 128, true);
        $postalCode = self::text($data, 'postal_code', 32, true);
        $country = self::text($data, 'country_code', 2, false);
        $ref = self::text($data, 'ref', 330, false);
        $payments = self::paymentsOf($data);

        if ($carrier === null || $id === null || $type === null || $name === null || $address === null || $city === null
            || $postalCode === null || $country === null || $ref === null || $payments === null) {
            return null;
        }

        if (!preg_match(self::TOKEN, $carrier) || !preg_match(self::TOKEN, $type) || !preg_match('/^[A-Z]{2}$/', $country)
            || $ref !== $carrier . ':' . $country . ':' . $id
            || !\Validate::isGenericName($id) || !\Validate::isGenericName($name)
            || ($address !== '' && !\Validate::isAddress($address))
            || ($city !== '' && !\Validate::isCityName($city))
            || ($postalCode !== '' && !\Validate::isPostCode($postalCode))) {
            return null;
        }

        return new self($carrier, $id, $type, $name, $address, $city, $postalCode, $country, $payments);
    }

    /**
     * A point as the module's table keeps it.
     *
     * @param array<string, mixed> $row the `point_*` columns
     *
     * @return self|null
     */
    public static function fromRow(array $row)
    {
        $payments = isset($row['point_payments']) && is_string($row['point_payments']) && $row['point_payments'] !== ''
            ? explode(',', $row['point_payments'])
            : [];

        return self::fromPayload([
            'ref' => isset($row['point_ref']) ? $row['point_ref'] : null,
            'carrier' => isset($row['point_carrier']) ? $row['point_carrier'] : null,
            'carrier_point_id' => isset($row['point_carrier_point_id']) ? $row['point_carrier_point_id'] : null,
            'type' => isset($row['point_type']) ? $row['point_type'] : null,
            'name' => isset($row['point_name']) ? $row['point_name'] : null,
            'address' => isset($row['point_address']) ? $row['point_address'] : null,
            'city' => isset($row['point_city']) ? $row['point_city'] : null,
            'postal_code' => isset($row['point_postal_code']) ? $row['point_postal_code'] : null,
            'country_code' => isset($row['point_country_code']) ? $row['point_country_code'] : null,
            'payments' => $payments,
        ]);
    }

    /**
     * @return array<string, string> the `point_*` columns
     */
    public function toRow()
    {
        return [
            'point_ref' => $this->ref,
            'point_carrier' => $this->carrier,
            'point_carrier_point_id' => $this->carrierPointId,
            'point_type' => $this->type,
            'point_name' => $this->name,
            'point_address' => $this->address,
            'point_city' => $this->city,
            'point_postal_code' => $this->postalCode,
            'point_country_code' => $this->countryCode,
            'point_payments' => implode(',', $this->payments),
        ];
    }

    /**
     * @return string `carrier:country:carrier's id`
     */
    public function ref()
    {
        return $this->ref;
    }

    /**
     * @return string our carrier code
     */
    public function carrier()
    {
        return $this->carrier;
    }

    /**
     * @return string
     */
    public function carrierPointId()
    {
        return $this->carrierPointId;
    }

    /**
     * @return string
     */
    public function type()
    {
        return $this->type;
    }

    /**
     * @return string
     */
    public function name()
    {
        return $this->name;
    }

    /**
     * @return string
     */
    public function address()
    {
        return $this->address;
    }

    /**
     * @return string
     */
    public function city()
    {
        return $this->city;
    }

    /**
     * @return string
     */
    public function postalCode()
    {
        return $this->postalCode;
    }

    /**
     * @return string ISO 3166-1 alpha-2
     */
    public function countryCode()
    {
        return $this->countryCode;
    }

    /**
     * @return list<string> what the point takes at pickup (`cash`, `card`, `online`)
     */
    public function payments()
    {
        return $this->payments;
    }

    /**
     * @return bool false only when the map says what the point takes and cash is not among it
     */
    public function takesCash()
    {
        return $this->payments === [] || in_array(self::CASH, $this->payments, true);
    }

    /**
     * @param array<mixed> $data
     * @param string $field
     * @param int $size
     * @param bool $nullable the map leaves it null when it does not know it
     *
     * @return string|null null when missing, of another type, empty when required, or too long
     */
    private static function text(array $data, $field, $size, $nullable)
    {
        $value = array_key_exists($field, $data) ? $data[$field] : null;

        if ($value === null) {
            return $nullable ? '' : null;
        }

        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);

        if (($value === '' && !$nullable) || \Tools::strlen($value) > $size) {
            return null;
        }

        return $value;
    }

    /**
     * @param array<mixed> $data
     *
     * @return list<string>|null null when not a list of words
     */
    private static function paymentsOf(array $data)
    {
        $payments = isset($data['payments']) ? $data['payments'] : [];

        if (!is_array($payments) || count($payments) > 16) {
            return null;
        }

        $words = [];
        foreach ($payments as $payment) {
            if (!is_string($payment) || !preg_match(self::TOKEN, $payment)) {
                return null;
            }
            $words[] = $payment;
        }

        return array_values(array_unique($words));
    }
}
