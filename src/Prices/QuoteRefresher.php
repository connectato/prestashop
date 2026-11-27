<?php

namespace Connectato\PrestaShop\Prices;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Api\ConnectatoApi;
use Connectato\PrestaShop\Api\Response;
use Connectato\PrestaShop\Carriers\DeliveryOptions;
use Connectato\PrestaShop\Connection\ShopSettings;

/**
 * Asks Connectato the price of every option for a cart, in one call, and
 * stores the answer (or the failure) for the cost method to read. Asked
 * only when the cart's hash changed or its quote is due; never longer than
 * the quote's timeout.
 */
final class QuoteRefresher
{
    /** @var ShopSettings */
    private $settings;

    /** @var ConnectatoApi */
    private $api;

    /** @var DeliveryOptions */
    private $options;

    /** @var QuoteRequests */
    private $requests;

    /** @var CartQuotes */
    private $quotes;

    public function __construct(ShopSettings $settings, ConnectatoApi $api, DeliveryOptions $options, QuoteRequests $requests, CartQuotes $quotes)
    {
        $this->settings = $settings;
        $this->api = $api;
        $this->options = $options;
        $this->requests = $requests;
        $this->quotes = $quotes;
    }

    /**
     * @param int $now
     *
     * @return bool whether Connectato was asked
     */
    public function refresh(\Cart $cart, $now)
    {
        $shopId = (int) $cart->id_shop;
        $connection = $this->settings->connection($shopId);

        if (!$cart->id || $connection === null || $this->options->ofShop($shopId) === []) {
            return false;
        }

        $request = $this->requests->of($cart);
        $stored = $this->quotes->of((int) $cart->id);

        if (!$request->hasLines() || ($stored !== null && $stored->holdsFor($request->hash(), $now))) {
            return false;
        }

        $amounts = $this->amounts($this->api->quoteDeliveryOptions($connection, $request->body()), $request->currency());

        $this->quotes->save(
            (int) $cart->id,
            $shopId,
            $amounts === null ? CartQuote::failed($request->hash(), $now) : CartQuote::answered($request->hash(), $amounts, $now),
            $now
        );

        // PrestaShop may have priced the cart already in this request, and keeps what it found until the request ends.
        \Cache::clean('getPackageShippingCost_' . (int) $cart->id . '_*');
        \Cart::resetStaticCache();

        return true;
    }

    /**
     * The amount of each option offered, from a successful answer.
     *
     * @param string $currency the cart's
     *
     * @return array<string, string>|null null when Connectato gave no answer of the documented shape
     */
    private function amounts(Response $response, $currency)
    {
        $json = $response->json();

        if ($response->status() !== 200 || !isset($json['options']) || !is_array($json['options'])) {
            return null;
        }

        $amounts = [];
        foreach ($json['options'] as $option) {
            if (!is_array($option) || !isset($option['id'], $option['amount'], $option['currency'])
                || !is_string($option['id']) || !is_string($option['amount']) || preg_match('/^\d{1,13}\.\d{2}$/', $option['amount']) !== 1) {
                return null;
            }

            // An amount in another currency than the cart's cannot be its price.
            if ($option['currency'] === $currency) {
                $amounts[$option['id']] = $option['amount'];
            }
        }

        return $amounts;
    }
}
