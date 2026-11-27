<?php

namespace Connectato\PrestaShop\Update;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Whether an employee may update modules, as PrestaShop decides it for the
 * Module Manager's upgrade: its ModuleManager::upgrade() asks `add` on
 * AdminModulessf (AdminModuleDataProvider::isAllowedAccess), its upgrade
 * route `edit` (ModuleController::moduleAction, the update permission).
 */
final class UpdatePermission
{
    public const TAB = 'AdminModulessf';

    /**
     * @return bool
     */
    public function allows(\Employee $employee)
    {
        return (int) $employee->id > 0 && $employee->can('add', self::TAB) && $employee->can('edit', self::TAB);
    }
}
