<?php

namespace Connectato\PrestaShop\Pickup;

if (!defined('_PS_VERSION_')) {
    exit;
}

use PrestaShop\PrestaShop\Core\Module\Exception\ModuleErrorInterface;

/**
 * An order to a pickup point refused for want of a point. PrestaShop 9's
 * `Hook::exec` lets an exception implementing ModuleErrorInterface through
 * (every other one it swallows outside debug mode); a PrestaShopException,
 * so the front dispatcher shows the shop's error page and logs it instead
 * of a bare fatal error.
 */
final class PointMissing extends \PrestaShopException implements ModuleErrorInterface
{
}
