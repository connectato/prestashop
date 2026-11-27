<?php

namespace Connectato\PrestaShop\Api;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Connection\Connection;
use Connectato\PrestaShop\Support\Endpoints;

/**
 * The calls the module makes to Connectato's plugin API: the code exchange
 * (unsigned: the code proves the request) and the signed calls of a
 * connected shop.
 */
final class ConnectatoApi
{
    public const STORE_HEADER = 'Connectato-Store';

    public const VERSION_HEADER = 'Connectato-Plugin-Version';

    public const CONNECT_TIMEOUT_SECONDS = 20;

    public const CALL_TIMEOUT_SECONDS = 10;

    /**
     * The buyer waits for a quote at the checkout: Connectato bounds every
     * courier it asks to 4 seconds in all (`shipment.cart_quotes.timeout_seconds`),
     * and this leaves the network one more.
     */
    public const QUOTE_TIMEOUT_SECONDS = 5;

    /** @var Transport */
    private $transport;

    /** @var Endpoints */
    private $endpoints;

    /** @var string */
    private $version;

    /**
     * @param string $version the module's own version, named on every call
     */
    public function __construct(Transport $transport, Endpoints $endpoints, $version)
    {
        $this->transport = $transport;
        $this->endpoints = $endpoints;
        $this->version = $version;
    }

    /**
     * Trades the one-time code for the store's id, its webhook address and
     * the signing secret (201), handing over the Webservice key Connectato
     * reads the shop with.
     *
     * @param string $code
     * @param string $pluginUrl where Connectato calls the module
     * @param string $webserviceKey
     * @param string $timezone the shop's own zone (IANA)
     *
     * @return Response
     */
    public function connect($code, $pluginUrl, $webserviceKey, $timezone)
    {
        $body = (string) json_encode([
            'code' => $code,
            'plugin_url' => $pluginUrl,
            'plugin_version' => $this->version,
            'credentials' => ['webservice_key' => $webserviceKey],
            'timezone' => $timezone,
        ]);

        return $this->transport->send('POST', $this->endpoints->plugin('connect'), [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            self::VERSION_HEADER => $this->version,
        ], $body, self::CONNECT_TIMEOUT_SECONDS);
    }

    /**
     * Whether Connectato knows this shop and takes its signature.
     *
     * @return Response
     */
    public function ping(Connection $connection)
    {
        return $this->signed($connection, 'GET', 'ping', '');
    }

    /**
     * The store's active delivery options, in the order the buyer sees them,
     * and its pickup point map: `{options: [...], pickup_map: {key, script}}`.
     *
     * @return Response
     */
    public function deliveryOptions(Connection $connection)
    {
        return $this->signed($connection, 'GET', 'delivery-options', '');
    }

    /**
     * Every option's price for one cart, in one call: `{options: [{id,
     * amount, currency, kind}]}`, only the options offered.
     *
     * @param array<string, mixed> $cart Connectato's quote request (plugin API v1)
     *
     * @return Response
     */
    public function quoteDeliveryOptions(Connection $connection, array $cart)
    {
        return $this->signed($connection, 'POST', 'delivery-options/quote', (string) json_encode($cart), self::QUOTE_TIMEOUT_SECONDS);
    }

    /**
     * @param 'GET'|'POST' $method
     * @param string $path
     * @param string $body
     * @param int $timeout
     *
     * @return Response
     */
    private function signed(Connection $connection, $method, $path, $body, $timeout = self::CALL_TIMEOUT_SECONDS)
    {
        $id = 'msg_' . bin2hex(random_bytes(16));
        $timestamp = time();

        $headers = [
            'Accept' => 'application/json',
            self::STORE_HEADER => $connection->storeId(),
            self::VERSION_HEADER => $this->version,
            'webhook-id' => $id,
            'webhook-timestamp' => (string) $timestamp,
            'webhook-signature' => Signature::sign($connection->signingSecret(), $id, $timestamp, $body),
        ];

        if ($body !== '') {
            $headers['Content-Type'] = 'application/json';
        }

        return $this->transport->send($method, $this->endpoints->plugin($path), $headers, $body, $timeout);
    }
}
