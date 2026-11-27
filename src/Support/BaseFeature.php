<?php

namespace Connectato\PrestaShop\Support;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * A feature adds nothing it does not declare: every part defaults to none.
 */
abstract class BaseFeature implements Feature
{
    public function services(\Module $module)
    {
        return [];
    }

    public function hooks()
    {
        return [];
    }

    public function listeners()
    {
        return [];
    }

    public function tables()
    {
        return [];
    }

    public function adminPanels()
    {
        return [];
    }

    public function install(Container $container)
    {
        return true;
    }

    public function uninstall(Container $container)
    {
        return true;
    }
}
