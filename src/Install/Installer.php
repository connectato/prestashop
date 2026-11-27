<?php

namespace Connectato\PrestaShop\Install;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Hook\HookRegistry;
use Connectato\PrestaShop\Support\Container;
use Connectato\PrestaShop\Support\Feature;

/**
 * What the module adds to the shop on install and takes away on uninstall:
 * every feature's tables and hooks, then each feature's own setup; on the
 * way out each feature's own teardown (in reverse), then the tables.
 */
final class Installer
{
    /** @var \Module */
    private $module;

    /** @var Container */
    private $container;

    /** @var list<Feature> */
    private $features;

    /** @var HookRegistry */
    private $hooks;

    /** @var Schema */
    private $schema;

    /**
     * @param list<Feature> $features
     */
    public function __construct(\Module $module, Container $container, array $features, HookRegistry $hooks, Schema $schema)
    {
        $this->module = $module;
        $this->container = $container;
        $this->features = $features;
        $this->hooks = $hooks;
        $this->schema = $schema;
    }

    /**
     * @return bool
     */
    public function install()
    {
        if (!$this->schema->create() || !$this->registerHooks()) {
            return false;
        }

        foreach ($this->features as $feature) {
            if (!$feature->install($this->container)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The tables go only once every feature took away what it made: a
     * feature that failed (a carrier it could not delete) keeps the rows it
     * needs to try again, and the module stays installed.
     *
     * @return bool
     */
    public function uninstall()
    {
        $uninstalled = true;

        foreach (array_reverse($this->features) as $feature) {
            $uninstalled = $feature->uninstall($this->container) && $uninstalled;
        }

        return $uninstalled && $this->schema->drop();
    }

    /**
     * Registers every hook the features answer that is not registered yet:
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
