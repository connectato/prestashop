<?php

namespace Connectato\PrestaShop\Status;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Connection\ShopSettings;

/**
 * The Webservice key the module made for the shop, as PrestaShop holds it now.
 */
final class ModuleWebserviceKey
{
    /** @var ShopSettings */
    private $settings;

    public function __construct(ShopSettings $settings)
    {
        $this->settings = $settings;
    }

    /**
     * @param int $shopId
     *
     * @return \WebserviceKey|null null when the module made none or it was deleted
     */
    public function find($shopId)
    {
        $id = (int) $this->settings->get(ShopSettings::WEBSERVICE_ACCOUNT, $shopId);

        if ($id <= 0) {
            return null;
        }

        $account = new \WebserviceKey($id);

        return \Validate::isLoadedObject($account) ? $account : null;
    }
}
