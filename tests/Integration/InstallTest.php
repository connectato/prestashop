<?php

namespace Connectato\PrestaShop\Tests\Integration;

use Connectato\PrestaShop\Connection\ShopSettings;
use Connectato\PrestaShop\Delivery\Entity\ConnectatoDelivery;
use Connectato\PrestaShop\Hook\HookRegistry;
use PHPUnit\Framework\TestCase;

/**
 * In a process of its own: an uninstall and install inside the shared run
 * would leave the other tests PrestaShop's cached hook list of before.
 *
 * @runTestsInSeparateProcesses
 *
 * @preserveGlobalState disabled
 */
final class InstallTest extends TestCase
{
    public function testUninstallsCleanlyAndInstallsWithItsTableAndEveryHook(): void
    {
        $context = \Context::getContext();
        self::assertNotNull($context);
        $context->employee = new \Employee(1);

        // An uninstall deletes the Webservice key and the secret: never on a shop connected for real (CI's shops never are).
        foreach (\Shop::getShops(false, null, true) as $shopId) {
            if (is_numeric($shopId) && (new ShopSettings())->connection((int) $shopId) !== null) {
                self::markTestSkipped('Shop ' . $shopId . ' is connected to Connectato; the uninstall would disconnect it.');
            }
        }

        $module = \Module::getInstanceByName('connectato');
        self::assertInstanceOf(\Connectato::class, $module);
        self::assertNotSame(0, $this->installedId(), 'make test installs the module first');

        self::assertTrue($module->uninstall());
        self::assertSame(0, $this->installedId());
        self::assertFalse($this->tableExists());

        self::assertTrue($module->install());
        self::assertNotSame(0, $this->installedId());
        self::assertTrue($this->tableExists());
        foreach ($module->service(HookRegistry::class)->names() as $hook) {
            self::assertNotFalse($module->isRegisteredInHook($hook), $hook);
        }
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

    /**
     * @return bool
     */
    private function tableExists()
    {
        return (bool) \Db::getInstance()->getValue(
            "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = '" . pSQL(_DB_PREFIX_ . ConnectatoDelivery::TABLE) . "'"
        );
    }
}
