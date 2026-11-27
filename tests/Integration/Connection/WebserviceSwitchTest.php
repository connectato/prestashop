<?php

namespace Connectato\PrestaShop\Tests\Integration\Connection;

use Connectato\PrestaShop\Connection\ShopSettings;
use Connectato\PrestaShop\Connection\WebserviceAccess;
use Connectato\PrestaShop\Tests\Support\IntegrationTestCase;

/**
 * The shop's Webservice switch: on for Connectato's key, and off again when
 * the key goes, only if the module switched it on and no other key needs it.
 */
final class WebserviceSwitchTest extends IntegrationTestCase
{
    /** @var list<array<mixed>> PS_WEBSERVICE's rows before the test */
    private $switchRows = [];

    /** @var \WebserviceKey|null */
    private $otherKey;

    /** @var list<int> the shop's other active keys, set inactive for a test and active again after */
    private $paused = [];

    protected function setUp(): void
    {
        parent::setUp();
        $rows = \Db::getInstance()->executeS('SELECT * FROM `' . _DB_PREFIX_ . "configuration` WHERE `name` = 'PS_WEBSERVICE'", true, false);
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (is_array($row)) {
                $this->switchRows[] = $row;
            }
        }
    }

    protected function tearDown(): void
    {
        if ($this->otherKey !== null) {
            $this->otherKey->delete();
        }

        if ($this->paused !== []) {
            \Db::getInstance()->update('webservice_account', ['active' => 1], '`id_webservice_account` IN (' . implode(', ', $this->paused) . ')');
        }

        \Db::getInstance()->delete('configuration', "`name` = 'PS_WEBSERVICE'");
        foreach ($this->switchRows as $row) {
            $values = [];
            foreach ($row as $column => $value) {
                $values[(string) $column] = $value === null ? null : pSQL(is_scalar($value) ? (string) $value : '');
            }
            \Db::getInstance()->insert('configuration', $values, true);
        }
        \Configuration::clearConfigurationCacheForTesting();

        parent::tearDown();
    }

    public function testSwitchedOnForTheKeyAndOffAgainWhenItGoes(): void
    {
        $this->pauseTheShopsOtherKeys();
        $this->switchTo('0');
        $access = new WebserviceAccess(new ShopSettings());

        self::assertNotNull($access->grant($this->shopId()));
        self::assertSame('1', $this->switch());

        $access->revoke($this->shopId());
        self::assertSame('0', $this->switch());
    }

    public function testLeftOnWhenItWasOnBefore(): void
    {
        $this->switchTo('1');
        $access = new WebserviceAccess(new ShopSettings());

        self::assertNotNull($access->grant($this->shopId()));
        $access->revoke($this->shopId());

        self::assertSame('1', $this->switch());
    }

    public function testLeftOnWhileAnotherKeyOfTheShopIsActive(): void
    {
        $this->switchTo('0');
        $access = new WebserviceAccess(new ShopSettings());
        self::assertNotNull($access->grant($this->shopId()));

        // The merchant's own integration, set up since.
        $other = new \WebserviceKey();
        $other->key = strtoupper(bin2hex(random_bytes(16)));
        $other->description = 'Another integration';
        $other->active = true;
        $other->id_shop_list = [$this->shopId()];
        self::assertTrue((bool) $other->add());
        $this->otherKey = $other;

        $access->revoke($this->shopId());

        self::assertSame('1', $this->switch());
    }

    /**
     * The shop's own keys (PrestaShop 9.2 ships Klaviyo's), inactive while
     * the test runs: none of them may hold the Webservice on.
     *
     * @return void
     */
    private function pauseTheShopsOtherKeys()
    {
        $rows = \Db::getInstance()->executeS(
            'SELECT wa.`id_webservice_account` FROM `' . _DB_PREFIX_ . 'webservice_account` wa
            INNER JOIN `' . _DB_PREFIX_ . 'webservice_account_shop` was ON was.`id_webservice_account` = wa.`id_webservice_account`
            WHERE wa.`active` = 1 AND was.`id_shop` = ' . (int) $this->shopId()
        );
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (is_array($row) && is_numeric($row['id_webservice_account'])) {
                $this->paused[] = (int) $row['id_webservice_account'];
            }
        }

        if ($this->paused !== []) {
            \Db::getInstance()->update('webservice_account', ['active' => 0], '`id_webservice_account` IN (' . implode(', ', $this->paused) . ')');
        }
    }

    /**
     * @param string $value
     *
     * @return void
     */
    private function switchTo($value)
    {
        \Configuration::updateValue('PS_WEBSERVICE', $value, false, null, $this->shopId());
    }

    /**
     * @return string
     */
    private function switch()
    {
        return (string) \Configuration::get('PS_WEBSERVICE', null, null, $this->shopId());
    }
}
