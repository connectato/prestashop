<?php

namespace Connectato\PrestaShop\Admin;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Api\ConnectatoApi;
use Connectato\PrestaShop\Connection\Connector;
use Connectato\PrestaShop\Connection\ConnectResult;
use Connectato\PrestaShop\Connection\ShopSettings;

/**
 * The module's page in the back office (its "Configure"): whether this shop
 * is connected to Connectato, and connecting, testing and disconnecting it.
 * Every other setting lives in Connectato.
 */
final class ConfigurationPage
{
    public const DOMAIN = 'Modules.Connectato.Admin';

    public const TEMPLATE = 'views/templates/admin/configure.tpl';

    /** @var \Module */
    private $module;

    /** @var Connector */
    private $connector;

    /** @var ShopSettings */
    private $settings;

    /** @var ConnectatoApi */
    private $api;

    /** @var ActionToken */
    private $tokens;

    public function __construct(\Module $module, Connector $connector, ShopSettings $settings, ConnectatoApi $api, ActionToken $tokens)
    {
        $this->module = $module;
        $this->connector = $connector;
        $this->settings = $settings;
        $this->api = $api;
        $this->tokens = $tokens;
    }

    /**
     * @return string
     */
    public function render()
    {
        $context = \Context::getContext();

        if ($context === null) {
            throw new \LogicException('PrestaShop has no context.');
        }

        $shop = $context->shop;
        $link = $context->link;

        if ($shop === null || $link === null) {
            throw new \LogicException('The back office has no shop or link in its context.');
        }

        // One Connectato store per shop: the page acts on one shop at a time.
        if (\Shop::isFeatureActive() && \Shop::getContext() !== \Shop::CONTEXT_SHOP) {
            return $this->fetch($context, ['messages' => [['warning', $this->trans($context, 'No shop is selected: the connection to Connectato is set per shop.')]], 'shop' => false]);
        }

        $shopId = (int) $shop->id;
        $employeeId = $context->employee instanceof \Employee ? (int) $context->employee->id : 0;
        $pageUrl = $this->pageUrl($link);
        $messages = $this->handle($context, $link, $shop, $pageUrl, $employeeId);
        $connection = $this->settings->connection($shopId);

        return $this->fetch($context, [
            'shop' => true,
            'messages' => $messages,
            'connected' => $connection !== null,
            'store_id' => $connection !== null ? $connection->storeId() : '',
            'shop_url' => $this->shopUrl($shop),
            'token' => $this->tokens->forEmployee($employeeId),
            'action' => $pageUrl,
        ]);
    }

    /**
     * A form posted from the page, or the way back from Connectato.
     *
     * @param string $pageUrl
     * @param int $employeeId
     *
     * @return list<array{0: string, 1: string}> type (success, danger, warning) and text
     */
    private function handle(\Context $context, \Link $link, \Shop $shop, $pageUrl, $employeeId)
    {
        $shopId = (int) $shop->id;

        if (\Tools::isSubmit('connectato_action')) {
            if (!$this->tokens->isValid(\Tools::getValue('connectato_token'), $employeeId)) {
                return [['danger', $this->trans($context, 'The form expired.')]];
            }

            switch ($this->input('connectato_action')) {
                case 'connect':
                    \Tools::redirect($this->connector->start($shopId, $this->shopUrl($shop), $pageUrl, time()));

                    return [];
                case 'disconnect':
                    $this->connector->disconnect($shopId);

                    return [['success', $this->trans($context, 'The shop was disconnected from Connectato and its Webservice key deleted.')]];
                case 'test':
                    return [$this->tested($context, $shopId)];
                default:
                    return [];
            }
        }

        if (\Tools::getIsset('code') && \Tools::getIsset('state')) {
            $timezone = \Configuration::get('PS_TIMEZONE');

            return [$this->completed($context, $this->connector->complete(
                $shopId,
                $this->input('state'),
                $this->input('code'),
                $link->getModuleLink((string) $this->module->name, 'notify', [], null, null, $shopId),
                is_string($timezone) ? $timezone : '',
                time()
            ))];
        }

        return [];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function completed(\Context $context, ConnectResult $result)
    {
        switch ($result->failure()) {
            case null:
                return ['success', $this->trans($context, 'The shop is connected to Connectato.')];
            case ConnectResult::EXPIRED:
                return ['danger', $this->trans($context, 'The connection request expired or was already used.')];
            case ConnectResult::WEBSERVICE:
                return ['danger', $this->trans($context, 'The Webservice key for Connectato could not be created.')];
            case ConnectResult::UNREACHABLE:
                return ['danger', $this->trans($context, 'Connectato could not be reached.')];
            default:
                return ['danger', $this->trans($context, 'Connectato refused the connection: %reason%', ['%reason%' => $result->detail()])];
        }
    }

    /**
     * @param int $shopId
     *
     * @return array{0: string, 1: string}
     */
    private function tested(\Context $context, $shopId)
    {
        $connection = $this->settings->connection($shopId);

        if ($connection === null) {
            return ['warning', $this->trans($context, 'The shop is not connected.')];
        }

        $response = $this->api->ping($connection);

        if ($response->successful()) {
            return ['success', $this->trans($context, 'The connection works.')];
        }

        if ($response->status() === 0) {
            return ['danger', $this->trans($context, 'Connectato could not be reached.')];
        }

        return ['danger', $this->trans($context, 'Connectato refused this shop (HTTP %status%).', ['%status%' => (string) $response->status()])];
    }

    /**
     * The shop's address as buyers reach it.
     *
     * @return string
     */
    private function shopUrl(\Shop $shop)
    {
        $url = $shop->getBaseURL(true);

        return is_string($url) ? $url : '';
    }

    /**
     * This page's absolute address on the shop's own host: where the forms
     * post and where Connectato sends the merchant back.
     *
     * @return string
     */
    private function pageUrl(\Link $links)
    {
        $link = $links->getAdminLink('AdminModules', true, [], ['configure' => (string) $this->module->name]);

        if (preg_match('#^https?://#i', $link) === 1) {
            return $link;
        }

        $origin = \Tools::getShopDomainSsl(true);

        return strpos($link, '/') === 0
            ? $origin . $link
            : $origin . __PS_BASE_URI__ . basename(_PS_ADMIN_DIR_) . '/' . $link;
    }

    /**
     * @param array<string, mixed> $variables
     *
     * @return string
     */
    private function fetch(\Context $context, array $variables)
    {
        $smarty = $context->smarty;

        if ($smarty === null) {
            throw new \LogicException('The back office has no Smarty in its context.');
        }

        $smarty->assign(['connectato' => $variables]);

        return (string) $smarty->fetch($this->module->getLocalPath() . self::TEMPLATE);
    }

    /**
     * A request value as text, empty when missing or not text.
     *
     * @param string $name
     *
     * @return string
     */
    private function input($name)
    {
        $value = \Tools::getValue($name);

        return is_string($value) ? $value : '';
    }

    /**
     * @param string $text
     * @param array<string, string> $parameters
     *
     * @return string
     */
    private function trans(\Context $context, $text, array $parameters = [])
    {
        return (string) $context->getTranslator()->trans($text, $parameters, self::DOMAIN);
    }
}
