<?php

namespace Connectato\PrestaShop\Support;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Admin\ActionToken;
use Connectato\PrestaShop\Admin\ConfigurationPage;
use Connectato\PrestaShop\Api\ConnectatoApi;
use Connectato\PrestaShop\Api\CurlTransport;
use Connectato\PrestaShop\Api\Transport;
use Connectato\PrestaShop\Connection\Connector;
use Connectato\PrestaShop\Connection\ConnectState;
use Connectato\PrestaShop\Connection\InboundCall;
use Connectato\PrestaShop\Connection\ShopSettings;
use Connectato\PrestaShop\Connection\WebserviceAccess;
use Connectato\PrestaShop\Hook\HookRegistry;
use Connectato\PrestaShop\Hook\Webservice\AddWebserviceResources;
use Connectato\PrestaShop\Install\Installer;
use Connectato\PrestaShop\Install\Schema;

/**
 * Every service of the module and how it is built: the one place a new
 * service is registered.
 */
final class Services
{
    /**
     * @return array<string, callable(Container): object>
     */
    public static function factories(\Module $module)
    {
        return [
            HookRegistry::class => static function (Container $container) {
                return new HookRegistry($container, HookRegistry::HANDLERS);
            },
            Installer::class => static function (Container $container) use ($module) {
                return new Installer(
                    $module,
                    $container->get(HookRegistry::class),
                    $container->get(Schema::class),
                    $container->get(ShopSettings::class),
                    $container->get(WebserviceAccess::class)
                );
            },
            Schema::class => static function () {
                return new Schema();
            },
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
                    $container->get(Endpoints::class)
                );
            },
            InboundCall::class => static function (Container $container) {
                return new InboundCall($container->get(ShopSettings::class));
            },
            ActionToken::class => static function () {
                return new ActionToken();
            },
            ConfigurationPage::class => static function (Container $container) use ($module) {
                return new ConfigurationPage(
                    $module,
                    $container->get(Connector::class),
                    $container->get(ShopSettings::class),
                    $container->get(ConnectatoApi::class),
                    $container->get(ActionToken::class)
                );
            },
            AddWebserviceResources::class => static function () {
                return new AddWebserviceResources();
            },
        ];
    }
}
