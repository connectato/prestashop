<?php

namespace Connectato\PrestaShop\Tests\Support\Display;

/**
 * Back office employees of a profile made for the test, with only the
 * permissions it is given, taken away after (the employee, the profile and
 * its permissions). Each profile may view the module, as the merchant gives
 * it (Team > Permissions): PrestaShop shows a module's display hooks only to
 * a profile that may (Hook::exec).
 */
final class TestEmployees
{
    /** @var list<\Employee> */
    private $employees = [];

    /** @var list<\Profile> */
    private $profiles = [];

    /**
     * @param int $shopId
     * @param bool $editsOrders whether the profile may see and edit orders
     *
     * @return \Employee
     */
    public function make($shopId, $editsOrders)
    {
        $profile = new \Profile();
        $profile->name = [(int) \Configuration::get('PS_LANG_DEFAULT') => 'Connectato test ' . uniqid()];
        if (!$profile->add()) {
            throw new \RuntimeException('The profile could not be made.');
        }
        $this->profiles[] = $profile;

        (new \Access())->updateLgcModuleAccess((int) $profile->id, (int) \Module::getModuleIdByName('connectato'), 'view', true);

        if ($editsOrders) {
            $orders = (int) \Tab::getIdFromClassName('AdminOrders');
            foreach (['view', 'edit'] as $permission) {
                (new \Access())->updateLgcAccess((int) $profile->id, $orders, $permission, true, false);
            }
        }
        \Profile::resetCacheAccesses();

        $employee = new \Employee();
        $employee->firstname = 'Connectato';
        $employee->lastname = 'Test';
        $employee->email = 'connectato-test-' . uniqid() . '@connectato.test';
        $employee->passwd = (new \PrestaShop\PrestaShop\Core\Crypto\Hashing())->hash(bin2hex(random_bytes(16)));
        $employee->id_profile = (int) $profile->id;
        $employee->id_lang = (int) \Configuration::get('PS_LANG_DEFAULT');
        $employee->active = true;
        $employee->default_tab = (int) \Tab::getIdFromClassName('AdminDashboard');
        if (!$employee->add()) {
            throw new \RuntimeException('The employee could not be made.');
        }
        $employee->associateTo([(int) $shopId]);
        $this->employees[] = $employee;

        return new \Employee((int) $employee->id);
    }

    /**
     * @return void
     */
    public function cleanUp()
    {
        foreach ($this->employees as $employee) {
            $employee->delete();
        }

        foreach ($this->profiles as $profile) {
            \Db::getInstance()->delete('access', '`id_profile` = ' . (int) $profile->id);
            \Db::getInstance()->delete('module_access', '`id_profile` = ' . (int) $profile->id);
            $profile->delete();
        }

        \Profile::resetCacheAccesses();
        $this->employees = [];
        $this->profiles = [];
    }
}
