<?php

namespace Connectato\PrestaShop\Support;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Hook\HookRegistry;
use Connectato\PrestaShop\Install\Installer;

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
                return new Installer($module, $container->get(HookRegistry::class));
            },
        ];
    }
}
