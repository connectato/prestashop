<?php

namespace Connectato\PrestaShop\Tests\Support;

use Connectato\PrestaShop\Connection\ShopSettings;
use Connectato\PrestaShop\Connection\WebserviceAccess;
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

    protected function setUp(): void
    {
        self::assertTrue((bool) \Module::isInstalled('connectato'), 'Install the module before the tests: make test does.');

        $module = \Module::getInstanceByName('connectato');
        self::assertInstanceOf(\Connectato::class, $module);
        $this->module = $module;

        $context = \Context::getContext();
        self::assertNotNull($context);
        $context->employee = new \Employee(1);

        $settings = new ShopSettings();
        foreach (ShopSettings::KEYS as $key) {
            $this->savedSettings[$key] = $settings->get($key, $this->shopId());
            $settings->set($key, '', $this->shopId());
        }
    }

    protected function tearDown(): void
    {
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
