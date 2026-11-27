<?php

namespace Connectato\PrestaShop\Support;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Admin\AdminPanel;
use Connectato\PrestaShop\Hook\HookHandler;
use Connectato\PrestaShop\Install\Table;

/**
 * One area of the module (the connection, the carriers, the order events...)
 * declaring everything it adds: its services, the hooks it answers, its
 * tables, its panel on the configuration page, and what it sets up on
 * install and takes away on uninstall. A new area is one Feature class,
 * listed in Features; it never edits another area's files.
 */
interface Feature
{
    /**
     * @return array<string, callable(Container): object> service id => factory
     */
    public function services(\Module $module);

    /**
     * @return array<string, class-string<HookHandler>> hook name => the handler (a service of this feature)
     */
    public function hooks();

    /**
     * @return array<string, class-string<Listener>|list<class-string<Listener>>> event (Events) => listener(s), services of this feature
     */
    public function listeners();

    /**
     * @return list<Table>
     */
    public function tables();

    /**
     * @return list<class-string<AdminPanel>> panels on the configuration page (services of this feature), in order
     */
    public function adminPanels();

    /**
     * After the tables and hooks: what else the area sets up.
     *
     * @return bool
     */
    public function install(Container $container);

    /**
     * Before the tables are dropped: what else the area takes away.
     *
     * @return bool
     */
    public function uninstall(Container $container);
}
