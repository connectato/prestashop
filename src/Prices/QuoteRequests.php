<?php

namespace Connectato\PrestaShop\Prices;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Carriers\Rows;

/**
 * A cart as Connectato's quote takes it (`POST delivery-options/quote`,
 * `QuoteDeliveryOptionsRequest`): the currency, the products' value after
 * discounts with VAT and without shipping, each physical line with its
 * weight (kg) and sizes (cm), where it goes, and whether it is paid on
 * delivery. Built once per request for each state of the cart.
 */
final class QuoteRequests
{
    /** Kilograms in one of PrestaShop's weight units (`PS_WEIGHT_UNIT`, free text: only these are known). */
    public const KILOGRAMS = ['kg' => 1.0, 'g' => 0.001, 'lb' => 0.45359237, 'lbs' => 0.45359237, 'oz' => 0.028349523125];

    /** Centimetres in one of its size units (`PS_DIMENSION_UNIT`). */
    public const CENTIMETRES = ['cm' => 1.0, 'mm' => 0.1, 'm' => 100.0, 'in' => 2.54];

    /** @var array<string, QuoteRequest> by the cart's state */
    private $built = [];

    /**
     * @return QuoteRequest
     */
    public function of(\Cart $cart)
    {
        $products = Rows::of($cart->getProducts());
        $state = $this->state($cart, $products);

        if (!isset($this->built[$state])) {
            $body = [
                'currency' => $this->currency($cart),
                'value' => self::decimal(max(0.0, (float) $cart->getOrderTotal(true, \Cart::BOTH_WITHOUT_SHIPPING)), 2),
                // The buyer picks how to pay after the carrier: the quote is the price without the cash on delivery fee.
                'cash_on_delivery' => false,
                'lines' => $this->lines($products),
                'destination' => $this->destination($cart),
            ];

            $this->built[$state] = new QuoteRequest($body, hash('sha256', json_encode($body) . '|' . $this->group($cart)));
        }

        return $this->built[$state];
    }

    /**
     * Everything the request is made of that can change within a request
     * (a quantity, an address, a voucher), cheap to read: PrestaShop keeps
     * the cart's products and rules in memory.
     *
     * @param list<array<string, mixed>> $products
     *
     * @return string
     */
    private function state(\Cart $cart, array $products)
    {
        $lines = [];
        foreach ($products as $product) {
            $lines[] = [
                Rows::int($product, 'id_product'),
                Rows::int($product, 'id_product_attribute'),
                Rows::int($product, 'id_customization'),
                Rows::int($product, 'cart_quantity'),
                Rows::string($product, 'price_wt'),
            ];
        }

        $rules = Rows::ints(Rows::of($cart->getCartRules()), 'id_cart_rule');

        return (string) json_encode([
            (int) $cart->id,
            (int) $cart->id_currency,
            (int) $cart->id_customer,
            (int) $cart->id_address_delivery,
            (int) $cart->id_address_invoice,
            $lines,
            $rules,
        ]);
    }

    /**
     * @return string
     */
    private function currency(\Cart $cart)
    {
        return strtoupper(\Currency::getIsoCodeById((int) $cart->id_currency));
    }

    /**
     * @param list<array<string, mixed>> $products
     *
     * @return list<array<string, int|string|null>>
     */
    private function lines(array $products)
    {
        $kilograms = $this->factor((string) \Configuration::get('PS_WEIGHT_UNIT'), self::KILOGRAMS);
        $centimetres = $this->factor((string) \Configuration::get('PS_DIMENSION_UNIT'), self::CENTIMETRES);

        $lines = [];
        foreach ($products as $product) {
            if (!empty($product['is_virtual'])) {
                continue;
            }

            $reference = trim(Rows::string($product, 'reference'));

            $lines[] = [
                'product_id' => (string) Rows::int($product, 'id_product'),
                'sku' => $reference === '' ? null : $reference,
                'quantity' => Rows::int($product, 'cart_quantity'),
                'unit_price' => self::decimal(max(0.0, Rows::float($product, 'price_wt')), 2),
                'weight_kg' => self::measure($product, 'weight', $kilograms, 3),
                'length_cm' => self::measure($product, 'depth', $centimetres, 2),
                'width_cm' => self::measure($product, 'width', $centimetres, 2),
                'height_cm' => self::measure($product, 'height', $centimetres, 2),
            ];
        }

        return $lines;
    }

    /**
     * The delivery address, else the country the shop prices a cart
     * without one for (the visitor's, the shop's default).
     *
     * @return array<string, string|null>
     */
    private function destination(\Cart $cart)
    {
        $addressId = (int) $cart->id_address_delivery;

        if ($addressId > 0 && \Address::addressExists($addressId, true)) {
            $address = new \Address($addressId);
            $state = (int) $address->id_state > 0 ? \State::getNameById((int) $address->id_state) : '';

            return [
                'country_code' => $this->countryCode((int) $address->id_country),
                'region' => is_string($state) && $state !== '' ? $state : null,
                'city' => self::text($address->city),
                'postcode' => self::text($address->postcode),
            ];
        }

        $context = \Context::getContext();
        $country = $context !== null && $context->country instanceof \Country && $context->country->id
            ? (int) $context->country->id
            : (int) \Configuration::get('PS_COUNTRY_DEFAULT');

        return ['country_code' => $this->countryCode($country), 'region' => null, 'city' => null, 'postcode' => null];
    }

    /**
     * @param int $countryId
     *
     * @return string
     */
    private function countryCode($countryId)
    {
        $iso = \Country::getIsoById($countryId);

        return is_string($iso) ? strtoupper($iso) : '';
    }

    /**
     * The customer's group: what the shop's prices for the cart follow.
     *
     * @return int
     */
    private function group(\Cart $cart)
    {
        $group = (int) $cart->id_customer > 0
            ? \Customer::getDefaultGroupId((int) $cart->id_customer)
            : \Configuration::get('PS_UNIDENTIFIED_GROUP');

        return is_numeric($group) ? (int) $group : 0;
    }

    /**
     * @param string $unit
     * @param array<string, float> $factors
     *
     * @return float|null null for a unit not known
     */
    private function factor($unit, array $factors)
    {
        $unit = strtolower(trim($unit));

        return isset($factors[$unit]) ? $factors[$unit] : null;
    }

    /**
     * @param array<string, mixed> $product
     * @param string $field
     * @param float|null $factor
     * @param int $scale
     *
     * @return string|null null when the product has none (PrestaShop's 0) or its unit is not known
     */
    private static function measure(array $product, $field, $factor, $scale)
    {
        $value = Rows::float($product, $field);

        return $factor === null || $value <= 0 ? null : self::decimal($value * $factor, $scale);
    }

    /**
     * A plain decimal string, never in exponent form.
     *
     * @param float $value
     * @param int $scale
     *
     * @return string
     */
    private static function decimal($value, $scale)
    {
        return number_format(round($value, $scale), $scale, '.', '');
    }

    /**
     * @param mixed $value
     *
     * @return string|null
     */
    private static function text($value)
    {
        $text = is_scalar($value) ? trim((string) $value) : '';

        return $text === '' ? null : $text;
    }
}
