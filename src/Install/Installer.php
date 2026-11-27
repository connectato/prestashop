<?php

namespace Connectato\PrestaShop\Install;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Connection\ShopSettings;
use Connectato\PrestaShop\Connection\WebserviceAccess;
use Connectato\PrestaShop\Hook\HookRegistry;

/**
 * What the module adds to the shop on install and takes away on uninstall:
 * its tables, its hooks, and on the way out the Webservice keys it created
 * and every value it kept.
 */
final class Installer
{
    /** @var \Module */
    private $module;

    /** @var HookRegistry */
    private $hooks;

    /** @var Schema */
    private $schema;

    /** @var ShopSettings */
    private $settings;

    /** @var WebserviceAccess */
    private $webservice;

    public function __construct(\Module $module, HookRegistry $hooks, Schema $schema, ShopSettings $settings, WebserviceAccess $webservice)
    {
        $this->module = $module;
        $this->hooks = $hooks;
        $this->schema = $schema;
        $this->settings = $settings;
        $this->webservice = $webservice;
    }

    /**
     * @return bool
     */
    public function install()
    {
        return $this->schema->create() && $this->registerHooks();
    }

    /**
     * @return bool
     */
    public function uninstall()
    {
        foreach (\Shop::getShops(false, null, true) as $shopId) {
            if (is_numeric($shopId)) {
                $this->webservice->revoke((int) $shopId);
            }
        }

        $this->settings->deleteAll();

        return $this->schema->drop();
    }

    /**
     * Registers every hook the module answers that is not registered yet:
     * on install, and from an upgrade script that adds a hook.
     *
     * @return bool
     */
    public function registerHooks()
    {
        $registered = true;

        foreach ($this->hooks->names() as $hook) {
            if (!$this->module->isRegisteredInHook($hook)) {
                $registered = $this->module->registerHook($hook) && $registered;
            }
        }

        return $registered;
    }
}
