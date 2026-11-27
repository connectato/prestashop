<?php

namespace Connectato\PrestaShop\Tests\Integration\Install;

use Connectato\PrestaShop\Hook\HookRegistry;
use Connectato\PrestaShop\Install\Installer;
use Connectato\PrestaShop\Install\Schema;
use Connectato\PrestaShop\Install\Table;
use Connectato\PrestaShop\Support\BaseFeature;
use Connectato\PrestaShop\Support\Container;
use Connectato\PrestaShop\Tests\Support\IntegrationTestCase;

final class InstallerTest extends IntegrationTestCase
{
    public const TABLE = 'connectato_installer_test';

    protected function tearDown(): void
    {
        \Db::getInstance()->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . self::TABLE . '`');
        parent::tearDown();
    }

    public function testKeepsTheTablesWhenAFeatureCouldNotTakeAwayWhatItMade(): void
    {
        $installer = $this->installer(false);

        self::assertFalse($installer->uninstall());
        self::assertTrue($this->tableExists(), 'kept for the feature to try again');
    }

    public function testDropsTheTablesOnceEveryFeatureTookAwayWhatItMade(): void
    {
        $installer = $this->installer(true);

        self::assertTrue($installer->uninstall());
        self::assertFalse($this->tableExists());
    }

    /**
     * @param bool $uninstalls
     *
     * @return Installer
     */
    private function installer($uninstalls)
    {
        $schema = new Schema([new Table(self::TABLE, '`id` INT UNSIGNED NOT NULL, PRIMARY KEY (`id`)')]);
        self::assertTrue($schema->create());

        $feature = new class($uninstalls) extends BaseFeature {
            /** @var bool */
            private $uninstalls;

            /**
             * @param bool $uninstalls
             */
            public function __construct($uninstalls)
            {
                $this->uninstalls = $uninstalls;
            }

            public function uninstall(Container $container)
            {
                return $this->uninstalls;
            }
        };
        $container = new Container([]);

        return new Installer($this->module, $container, [$feature], new HookRegistry($container, []), $schema);
    }

    /**
     * @return bool
     */
    private function tableExists()
    {
        return (bool) \Db::getInstance()->getValue(
            "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = '" . pSQL(_DB_PREFIX_ . self::TABLE) . "'",
            false
        );
    }
}
