<?php

namespace Connectato\PrestaShop\Connection;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Api\ConnectatoApi;
use Connectato\PrestaShop\Api\Response;
use Connectato\PrestaShop\Support\Endpoints;
use Connectato\PrestaShop\Support\Events;

/**
 * Connecting a shop to Connectato, as the design has it
 * (checkout-plugins.md, 2.1): the merchant starts here, picks the
 * organization in Connectato and comes back with a one-time code; only then
 * is the Webservice key created, and handed over server to server, never in
 * a URL.
 */
final class Connector
{
    /** @var ShopSettings */
    private $settings;

    /** @var ConnectState */
    private $states;

    /** @var WebserviceAccess */
    private $webservice;

    /** @var ConnectatoApi */
    private $api;

    /** @var Endpoints */
    private $endpoints;

    /** @var Events */
    private $events;

    public function __construct(ShopSettings $settings, ConnectState $states, WebserviceAccess $webservice, ConnectatoApi $api, Endpoints $endpoints, Events $events)
    {
        $this->settings = $settings;
        $this->states = $states;
        $this->webservice = $webservice;
        $this->api = $api;
        $this->endpoints = $endpoints;
        $this->events = $events;
    }

    /**
     * Where to send the merchant: Connectato's install entry, naming the
     * shop, where to come back (on the shop itself) and a new state.
     *
     * @param int $shopId
     * @param string $shopUrl
     * @param string $returnUrl
     * @param int $now
     *
     * @return string
     */
    public function start($shopId, $shopUrl, $returnUrl, $now)
    {
        return $this->endpoints->install() . '?' . http_build_query([
            'shop_url' => $shopUrl,
            'return_url' => $returnUrl,
            'state' => $this->states->issue($shopId, $now),
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Back from Connectato with the code: the key is set up and traded with
     * the code for the store's id and signing secret. A key created for this
     * attempt is deleted when the attempt fails.
     *
     * @param int $shopId
     * @param string $state
     * @param string $code
     * @param string $pluginUrl where Connectato calls the module
     * @param string $timezone
     * @param int $now
     *
     * @return ConnectResult
     */
    public function complete($shopId, $state, $code, $pluginUrl, $timezone, $now)
    {
        if (!$this->states->consume($shopId, $state, $now) || $code === '') {
            return ConnectResult::failed(ConnectResult::EXPIRED);
        }

        $access = $this->webservice->grant($shopId);

        if ($access === null) {
            return ConnectResult::failed(ConnectResult::WEBSERVICE);
        }

        $response = $this->api->connect($code, $pluginUrl, $access['key'], $timezone);
        $storeId = $response->string('store_id');
        $secret = $response->string('signing_secret');

        if (!$response->successful() || $storeId === '' || $secret === '') {
            if ($access['created']) {
                $this->webservice->revoke($shopId);
            }

            return $response->status() === 0
                ? ConnectResult::failed(ConnectResult::UNREACHABLE)
                : ConnectResult::failed(ConnectResult::REFUSED, $this->refusal($response));
        }

        $this->settings->saveConnection($shopId, new Connection($storeId, $response->string('webhook_url'), $secret));
        $this->events->dispatch(Events::CONNECTED, $shopId);

        return ConnectResult::connected();
    }

    /**
     * The key and the secret go; the shop is connected again from the start.
     *
     * @param int $shopId
     *
     * @return void
     */
    public function disconnect($shopId)
    {
        $this->webservice->revoke($shopId);
        $this->settings->forgetConnection($shopId);
        $this->events->dispatch(Events::DISCONNECTED, $shopId);
    }

    /**
     * Connectato's problem answer (RFC 9457) in its own words: the detail,
     * then each field's first message, else the title.
     *
     * @return string
     */
    private function refusal(Response $response)
    {
        $json = $response->json();
        $parts = [];

        if (isset($json['detail']) && is_string($json['detail'])) {
            $parts[] = $json['detail'];
        }

        if (isset($json['errors']) && is_array($json['errors'])) {
            foreach ($json['errors'] as $messages) {
                if (is_array($messages) && isset($messages[0]) && is_string($messages[0])) {
                    $parts[] = $messages[0];
                }
            }
        }

        if ($parts === [] && isset($json['title']) && is_string($json['title'])) {
            $parts[] = $json['title'];
        }

        return implode(' ', array_unique($parts));
    }
}
