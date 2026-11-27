<?php

namespace Connectato\PrestaShop\Support;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Admin\ActionToken;
use Connectato\PrestaShop\Admin\ConfigurationPage;
use Connectato\PrestaShop\Hook\HookRegistry;
use Connectato\PrestaShop\Install\Installer;
use Connectato\PrestaShop\Install\Schema;

/**
 * The module's own services (hooks, install, the configuration page) and
 * every feature's: the container's one list of factories.
 */
final class Services
{
    /**
     * @param list<Feature> $features
     *
     * @return array<string, callable(Container): object>
     */
    public static function factories(\Module $module, array $features)
    {
        $factories = [
            HookRegistry::class => static function (Container $container) use ($features) {
                $declared = [];
                foreach ($features as $feature) {
                    $declared[] = $feature->hooks();
                }

                return new HookRegistry($container, $declared);
            },
            Schema::class => static function () use ($features) {
                $tables = [];
                foreach ($features as $feature) {
                    $tables = array_merge($tables, $feature->tables());
                }

                return new Schema($tables);
            },
            Installer::class => static function (Container $container) use ($module, $features) {
                return new Installer($module, $container, $features, $container->get(HookRegistry::class), $container->get(Schema::class));
            },
            Events::class => static function (Container $container) use ($features) {
                $declared = [];
                foreach ($features as $feature) {
                    $declared[] = $feature->listeners();
                }

                return new Events($container, $declared);
            },
            ActionToken::class => static function () {
                return new ActionToken();
            },
            ConfigurationPage::class => static function (Container $container) use ($module, $features) {
                $panels = [];
                foreach ($features as $feature) {
                    foreach ($feature->adminPanels() as $panel) {
                        $panels[] = $container->get($panel);
                    }
                }

                return new ConfigurationPage($module, $panels, $container->get(ActionToken::class));
            },
        ];

        foreach ($features as $feature) {
            foreach ($feature->services($module) as $id => $factory) {
                if (isset($factories[$id])) {
                    throw new \LogicException(sprintf('The service "%s" is registered twice.', $id));
                }

                $factories[$id] = $factory;
            }
        }

        return $factories;
    }
}
