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
     * @param 'GET'|'POST' $method
     * @param string $path
     * @param string $body
     *
     * @return Response
     */
    private function signed(Connection $connection, $method, $path, $body)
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

        return $this->transport->send($method, $this->endpoints->plugin($path), $headers, $body, self::CALL_TIMEOUT_SECONDS);
    }
}
