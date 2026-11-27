<?php

namespace Connectato\PrestaShop\Tests\Support;

use Connectato\PrestaShop\Connection\ShopSettings;
use Connectato\PrestaShop\Connection\WebserviceAccess;
use Connectato\PrestaShop\Install\Schema;
use PHPUnit\Framework\TestCase;

/**
 * A test against the shop it runs in, the module installed beforehand (make
 * test), acting as the shop's first employee, as a back office action does.
 *
 * The shop may be a developer's, connected for real: each test starts with
 * the module's settings empty, never deleting what they pointed to, and
 * puts them back after, deleting only the Webservice key it made itself.
 */
abstract class IntegrationTestCase extends TestCase
{
    /** @var \Connectato */
    protected $module;

    /** @var array<string, string> */
    private $savedSettings = [];

    /** @var int the context's language before the test, 0 for none */
    private $savedLanguage = 0;

    protected function setUp(): void
    {
        self::assertTrue((bool) \Module::isInstalled('connectato'), 'Install the module before the tests: make test does.');

        $module = \Module::getInstanceByName('connectato');
        self::assertInstanceOf(\Connectato::class, $module);
        $this->module = $module;

        $context = \Context::getContext();
        self::assertNotNull($context);
        $context->employee = new \Employee(1);

        // The module's strings are asserted in English, whatever the dev shop's language is (make romanian).
        $this->savedLanguage = $context->language !== null && is_numeric($context->language->id) ? (int) $context->language->id : 0;
        $english = (int) \Language::getIdByIso('en');
        self::assertNotSame(0, $english, 'The shop has English.');
        $context->language = new \Language($english);

        // A shop installed before the code gained a table: never run (a test's clean up would act on what is not there).
        foreach ($module->service(Schema::class)->tables() as $table) {
            self::assertNotFalse(
                \Db::getInstance()->getValue("SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = '" . pSQL($table->name()) . "'", false),
                'The table ' . $table->name() . ' is missing: the module in this shop is older than its code. Install it again.'
            );
        }

        $settings = new ShopSettings();
        foreach (ShopSettings::KEYS as $key) {
            $this->savedSettings[$key] = $settings->get($key, $this->shopId());
            $settings->set($key, '', $this->shopId());
        }
    }

    protected function tearDown(): void
    {
        $context = \Context::getContext();
        if ($context !== null && $this->savedLanguage > 0) {
            $context->language = new \Language($this->savedLanguage);
        }

        // set up stopped before the settings were set aside: nothing of this test to undo.
        if ($this->savedSettings === []) {
            return;
        }

        $settings = new ShopSettings();
        $made = $settings->get(ShopSettings::WEBSERVICE_ACCOUNT, $this->shopId());

        if ($made !== '' && $made !== $this->savedSettings[ShopSettings::WEBSERVICE_ACCOUNT]) {
            (new WebserviceAccess($settings))->revoke($this->shopId());
        }

        foreach ($this->savedSettings as $key => $value) {
            $settings->set($key, $value, $this->shopId());
        }
    }

    /**
     * @return int
     */
    protected function shopId()
    {
        $context = \Context::getContext();
        self::assertNotNull($context);
        $shop = $context->shop;
        self::assertNotNull($shop);

        return (int) $shop->id;
    }
}
