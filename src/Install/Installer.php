<?php

namespace Connectato\PrestaShop\Install;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Hook\HookRegistry;

/**
 * What the module adds to the shop on install and takes away on uninstall.
 */
final class Installer
{
    /** @var \Module */
    private $module;

    /** @var HookRegistry */
    private $hooks;

    public function __construct(\Module $module, HookRegistry $hooks)
    {
        $this->module = $module;
        $this->hooks = $hooks;
    }

    /**
     * @return bool
     */
    public function install()
    {
        return $this->registerHooks();
    }

    /**
     * @return bool
     */
    public function uninstall()
    {
        return true;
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
