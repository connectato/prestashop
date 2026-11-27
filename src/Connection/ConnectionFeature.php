<?php

namespace Connectato\PrestaShop\Connection;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Api\ConnectatoApi;
use Connectato\PrestaShop\Api\CurlTransport;
use Connectato\PrestaShop\Api\Transport;
use Connectato\PrestaShop\Connection\Admin\ConnectionPanel;
use Connectato\PrestaShop\Support\BaseFeature;
use Connectato\PrestaShop\Support\Container;
use Connectato\PrestaShop\Support\Endpoints;
use Connectato\PrestaShop\Support\Events;

/**
 * The shop's link to Connectato: connecting, the Webservice key, the
 * signing secret, the calls to Connectato's plugin API and the check of
 * Connectato's calls to the module. Every other feature reaches Connectato
 * through its services (ConnectatoApi, ShopSettings, InboundCall).
 */
final class ConnectionFeature extends BaseFeature
{
    public function services(\Module $module)
    {
        return [
            ShopSettings::class => static function () {
                return new ShopSettings();
            },
            ConnectState::class => static function (Container $container) {
                return new ConnectState($container->get(ShopSettings::class));
            },
            WebserviceAccess::class => static function (Container $container) {
                return new WebserviceAccess($container->get(ShopSettings::class));
            },
            Endpoints::class => static function () {
                return Endpoints::fromEnvironment();
            },
            Transport::class => static function () {
                return new CurlTransport();
            },
            ConnectatoApi::class => static function (Container $container) use ($module) {
                return new ConnectatoApi($container->get(Transport::class), $container->get(Endpoints::class), $module->version);
            },
            Connector::class => static function (Container $container) {
                return new Connector(
                    $container->get(ShopSettings::class),
                    $container->get(ConnectState::class),
                    $container->get(WebserviceAccess::class),
                    $container->get(ConnectatoApi::class),
                    $container->get(Endpoints::class),
                    $container->get(Events::class)
                );
            },
            InboundCall::class => static function (Container $container) {
                return new InboundCall($container->get(ShopSettings::class));
            },
            ConnectionPanel::class => static function (Container $container) use ($module) {
                return new ConnectionPanel(
                    $module,
                    $container->get(Connector::class),
                    $container->get(ShopSettings::class),
                    $container->get(ConnectatoApi::class)
                );
            },
        ];
    }

    public function adminPanels()
    {
        return [ConnectionPanel::class];
    }

    /**
     * The Webservice keys the module made and every value it kept go with it.
     */
    public function uninstall(Container $container)
    {
        foreach (\Shop::getShops(false, null, true) as $shopId) {
            if (is_numeric($shopId)) {
                $container->get(WebserviceAccess::class)->revoke((int) $shopId);
            }
        }

        $container->get(ShopSettings::class)->deleteAll();

        return true;
    }
}
