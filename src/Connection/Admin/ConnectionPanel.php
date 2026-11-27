<?php

namespace Connectato\PrestaShop\Connection\Admin;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Admin\AdminPanel;
use Connectato\PrestaShop\Admin\PageContext;
use Connectato\PrestaShop\Api\ConnectatoApi;
use Connectato\PrestaShop\Connection\Connector;
use Connectato\PrestaShop\Connection\ConnectResult;
use Connectato\PrestaShop\Connection\ShopSettings;

/**
 * Whether this shop is connected to Connectato, and connecting, testing
 * and disconnecting it; also where Connectato sends the merchant back.
 */
final class ConnectionPanel implements AdminPanel
{
    public const DOMAIN = 'Modules.Connectato.Admin';

    public const TEMPLATE = 'views/templates/admin/connection.tpl';

    /** @var \Module */
    private $module;

    /** @var Connector */
    private $connector;

    /** @var ShopSettings */
    private $settings;

    /** @var ConnectatoApi */
    private $api;

    public function __construct(\Module $module, Connector $connector, ShopSettings $settings, ConnectatoApi $api)
    {
        $this->module = $module;
        $this->connector = $connector;
        $this->settings = $settings;
        $this->api = $api;
    }

    public function key()
    {
        return 'connection';
    }

    public function handle(PageContext $page, $action)
    {
        switch ($action) {
            case 'connect':
                \Tools::redirect($this->connector->start($page->shopId(), $page->shopUrl(), $page->url(), time()));

                return [];
            case 'disconnect':
                $this->connector->disconnect($page->shopId());

                return [['success', $page->trans('The shop was disconnected from Connectato and its Webservice key deleted.', [], self::DOMAIN)]];
            case 'test':
                return [$this->tested($page)];
            default:
                return [];
        }
    }

    public function arrive(PageContext $page)
    {
        if (!\Tools::getIsset('code') || !\Tools::getIsset('state')) {
            return [];
        }

        $timezone = \Configuration::get('PS_TIMEZONE');

        return [$this->completed($page, $this->connector->complete(
            $page->shopId(),
            $page->input('state'),
            $page->input('code'),
            $page->link()->getModuleLink((string) $this->module->name, 'notify', [], null, null, $page->shopId()),
            is_string($timezone) ? $timezone : '',
            time()
        ))];
    }

    public function render(PageContext $page)
    {
        $connection = $this->settings->connection($page->shopId());

        return $page->render(self::TEMPLATE, $this->key(), [
            'connected' => $connection !== null,
            'store_id' => $connection !== null ? $connection->storeId() : '',
            'shop_url' => $page->shopUrl(),
        ]);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function completed(PageContext $page, ConnectResult $result)
    {
        switch ($result->failure()) {
            case null:
                return ['success', $page->trans('The shop is connected to Connectato.', [], self::DOMAIN)];
            case ConnectResult::EXPIRED:
                return ['danger', $page->trans('The connection request expired or was already used.', [], self::DOMAIN)];
            case ConnectResult::WEBSERVICE:
                return ['danger', $page->trans('The Webservice key for Connectato could not be created.', [], self::DOMAIN)];
            case ConnectResult::UNREACHABLE:
                return ['danger', $page->trans('Connectato could not be reached.', [], self::DOMAIN)];
            default:
                return ['danger', $page->trans('Connectato refused the connection: %reason%', ['%reason%' => $result->detail()], self::DOMAIN)];
        }
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function tested(PageContext $page)
    {
        $connection = $this->settings->connection($page->shopId());

        if ($connection === null) {
            return ['warning', $page->trans('The shop is not connected.', [], self::DOMAIN)];
        }

        $response = $this->api->ping($connection);

        if ($response->successful()) {
            return ['success', $page->trans('The connection works.', [], self::DOMAIN)];
        }

        if ($response->status() === 0) {
            return ['danger', $page->trans('Connectato could not be reached.', [], self::DOMAIN)];
        }

        return ['danger', $page->trans('Connectato refused this shop (HTTP %status%).', ['%status%' => (string) $response->status()], self::DOMAIN)];
    }
}
