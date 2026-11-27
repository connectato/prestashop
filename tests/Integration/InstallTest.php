<?php

namespace Connectato\PrestaShop\Tests\Integration;

use Connectato\PrestaShop\Hook\HookRegistry;
use PHPUnit\Framework\TestCase;

final class InstallTest extends TestCase
{
    public function testInstallsWithEveryHookAndUninstallsCleanly(): void
    {
        $module = \Module::getInstanceByName('connectato');
        self::assertInstanceOf(\Connectato::class, $module);

        if ($this->installedId() !== 0) {
            self::assertTrue($module->uninstall());
        }

        self::assertTrue($module->install());
        self::assertNotSame(0, $this->installedId());
        foreach ($module->service(HookRegistry::class)->names() as $hook) {
            self::assertNotFalse($module->isRegisteredInHook($hook), $hook);
        }

        self::assertTrue($module->uninstall());
        self::assertSame(0, $this->installedId());
    }

    /**
     * Read from the database, not through Module's per-request caches.
     *
     * @return int
     */
    private function installedId()
    {
        return (int) \Db::getInstance()->getValue(
            'SELECT `id_module` FROM `' . _DB_PREFIX_ . "module` WHERE `name` = 'connectato'"
        );
    }
}
