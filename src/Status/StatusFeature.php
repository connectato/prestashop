<?php

namespace Connectato\PrestaShop\Status;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Api\ConnectatoApi;
use Connectato\PrestaShop\Api\Transport;
use Connectato\PrestaShop\Connection\ShopSettings;
use Connectato\PrestaShop\Status\Admin\StatusPanel;
use Connectato\PrestaShop\Status\Check\AuthorizationHeaderCheck;
use Connectato\PrestaShop\Status\Check\ConnectatoCheck;
use Connectato\PrestaShop\Status\Check\VersionCheck;
use Connectato\PrestaShop\Status\Check\WebserviceCheck;
use Connectato\PrestaShop\Status\Check\WebserviceKeyCheck;
use Connectato\PrestaShop\Support\BaseFeature;
use Connectato\PrestaShop\Support\Container;

/**
 * The status panel of a connected shop: the module's Webservice key, the
 * Webservice and its `Authorization` header, Connectato, the module's
 * version. Checked when the configuration page opens.
 */
final class StatusFeature extends BaseFeature
{
    public function services(\Module $module)
    {
        return [
            ModuleWebserviceKey::class => static function (Container $container) {
                return new ModuleWebserviceKey($container->get(ShopSettings::class));
            },
            ApiProbe::class => static function (Container $container) {
                return new ApiProbe($container->get(Transport::class), $container->get(ModuleWebserviceKey::class));
            },
            ConnectatoPing::class => static function (Container $container) {
                return new ConnectatoPing($container->get(ConnectatoApi::class));
            },
            StatusPanel::class => static function (Container $container) use ($module) {
                $probe = $container->get(ApiProbe::class);
                $ping = $container->get(ConnectatoPing::class);

                return new StatusPanel($container->get(ShopSettings::class), [
                    new WebserviceKeyCheck($container->get(ModuleWebserviceKey::class)),
                    new WebserviceCheck($probe),
                    new AuthorizationHeaderCheck($probe),
                    new ConnectatoCheck($ping),
                    new VersionCheck($ping, (string) $module->version),
                ]);
            },
        ];
    }

    public function adminPanels()
    {
        return [StatusPanel::class];
    }
}
