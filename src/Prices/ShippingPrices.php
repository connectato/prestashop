<?php

namespace Connectato\PrestaShop\Prices;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Carriers\CarrierObjects;
use Connectato\PrestaShop\Carriers\DeliveryOption;
use Connectato\PrestaShop\Carriers\DeliveryOptions;
use Connectato\PrestaShop\Connection\ShopSettings;

/**
 * The price of one of the module's carriers for a cart, as the carrier
 * contract asks it (`getOrderShippingCost`): PrestaShop calls it for each
 * carrier, with and without tax, on every page that shows a cart, so it
 * only reads what is stored, never the network (design 2.3).
 *
 * - The cart's stored quote, while the cart is as it was quoted: the
 *   option's amount, or false (the carrier is hidden) when the quote does
 *   not offer it.
 * - No quote for the cart as it is (none asked yet, Connectato did not
 *   answer, the cart changed on a page that does not ask): the option's
 *   fallback price, else false.
 *
 * Connectato's amount is what the buyer pays, VAT included, in the cart's
 * currency. PrestaShop adds the carrier's tax to what the module returns
 * (Cart::getPackageShippingCostValue), so the module returns the amount
 * before that tax: the buyer pays Connectato's amount whatever tax rule the
 * merchant gives the carrier, and the order records its VAT. Except where
 * PrestaShop 8 adds no tax: once the cart reaches the shop's free shipping
 * threshold (price or weight), 8.0 to 8.2 return the module's price as it
 * is (Cart::getPackageShippingCost, 8.2.9 L3821, L3830), so the module
 * returns the amount with its VAT; 9.0 adds the tax there too.
 */
final class ShippingPrices
{
    /** @var DeliveryOptions */
    private $options;

    /** @var ShopSettings */
    private $settings;

    /** @var QuoteRequests */
    private $requests;

    /** @var CartQuotes */
    private $quotes;

    /** @var CarrierObjects */
    private $objects;

    /** @var array<int, \CarrierCore|null> */
    private $carriers = [];

    public function __construct(DeliveryOptions $options, ShopSettings $settings, QuoteRequests $requests, CartQuotes $quotes, CarrierObjects $objects)
    {
        $this->options = $options;
        $this->objects = $objects;
        $this->settings = $settings;
        $this->requests = $requests;
        $this->quotes = $quotes;
    }

    /**
     * @param int $carrierId the carrier PrestaShop asks for (the module's `id_carrier`)
     *
     * @return float|false false to hide the carrier
     */
    public function price(\Cart $cart, $carrierId)
    {
        $carrier = $this->carrier((int) $carrierId);
        $option = $carrier === null ? null : $this->options->ofCarrierReference((int) $carrier->id_reference);

        if ($carrier === null || $option === null || $option->shopId() !== (int) $cart->id_shop
            || $this->settings->connection((int) $cart->id_shop) === null) {
            return false;
        }

        $amount = $this->amount($cart, $option);

        return $amount === null ? false : $this->beforeTax((float) $amount, $carrier, $cart);
    }

    /**
     * @return string|null
     */
    private function amount(\Cart $cart, DeliveryOption $option)
    {
        $quote = $this->quotes->of((int) $cart->id);

        if ($quote !== null && hash_equals($quote->hash(), $this->requests->of($cart)->hash()) && $quote->isAnswered()) {
            return $quote->amount($option->id());
        }

        // No answer for the cart as it is: the fallback, in its own currency only.
        return strtoupper(\Currency::getIsoCodeById((int) $cart->id_currency)) === $option->currency() ? $option->fallbackAmount() : null;
    }

    /**
     * The amount PrestaShop turns into the buyer's price by adding the
     * carrier's tax, as Cart::getPackageShippingCostValue does: none when
     * taxes are off (`PS_TAX`), and none when the shipping tax follows the
     * products' (`PS_ATCP_SHIPWRAP`: PrestaShop takes the module's price as
     * tax included and works the tax out itself).
     *
     * @param float $amount
     *
     * @return float
     */
    private function beforeTax($amount, \CarrierCore $carrier, \Cart $cart)
    {
        if (!\Configuration::get('PS_TAX') || \Configuration::get('PS_ATCP_SHIPWRAP') || $this->freeShippingAddsNoTax($cart)) {
            return $amount;
        }

        // The address PrestaShop taxes the cart at.
        $addressId = \Configuration::get('PS_TAX_ADDRESS_TYPE') === 'id_address_invoice'
            ? (int) $cart->id_address_invoice
            : (int) $cart->id_address_delivery;

        if (!\Address::addressExists($addressId, true)) {
            $addressId = 0;
        }

        $rate = (float) $carrier->getTaxesRate(\Address::initialize($addressId));

        return $rate > 0 ? $amount / (1 + $rate / 100) : $amount;
    }

    /**
     * Whether PrestaShop takes the module's price as it is, tax included:
     * PrestaShop 8 once the cart reaches the shop's free shipping threshold,
     * judged as Cart::getPackageShippingCost judges it.
     *
     * @return bool
     */
    private function freeShippingAddsNoTax(\Cart $cart)
    {
        if (version_compare(_PS_VERSION_, '9.0.0', '>=')) {
            return false;
        }

        $freePrice = (float) \Configuration::get('PS_SHIPPING_FREE_PRICE');
        if ($freePrice > 0) {
            $threshold = (float) \Tools::convertPrice($freePrice, \Currency::getCurrencyInstance((int) $cart->id_currency));
            if ((float) $cart->getOrderTotal(true, \Cart::BOTH_WITHOUT_SHIPPING, null, null, false) >= $threshold) {
                return true;
            }
        }

        $freeWeight = (float) \Configuration::get('PS_SHIPPING_FREE_WEIGHT');

        return $freeWeight > 0 && (float) $cart->getTotalWeight() >= $freeWeight;
    }

    /**
     * @param int $carrierId
     *
     * @return \CarrierCore|null
     */
    private function carrier($carrierId)
    {
        if (!array_key_exists($carrierId, $this->carriers)) {
            $this->carriers[$carrierId] = $this->objects->find($carrierId);
        }

        return $this->carriers[$carrierId];
    }
}
