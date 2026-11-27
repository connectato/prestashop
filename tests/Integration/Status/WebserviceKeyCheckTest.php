<?php

namespace Connectato\PrestaShop\Tests\Integration\Status;

use Connectato\PrestaShop\Connection\Connection;
use Connectato\PrestaShop\Connection\ShopSettings;
use Connectato\PrestaShop\Connection\WebserviceAccess;
use Connectato\PrestaShop\Status\Check\WebserviceKeyCheck;
use Connectato\PrestaShop\Status\CheckedShop;
use Connectato\PrestaShop\Status\CheckResult;
use Connectato\PrestaShop\Status\ModuleWebserviceKey;
use Connectato\PrestaShop\Tests\Support\IntegrationTestCase;

final class WebserviceKeyCheckTest extends IntegrationTestCase
{
    /** @var ShopSettings */
    private $settings;

    /** @var \WebserviceKey */
    private $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->settings = new ShopSettings();
        self::assertNotNull((new WebserviceAccess($this->settings))->grant($this->shopId()));
        $account = (new ModuleWebserviceKey($this->settings))->find($this->shopId());
        self::assertNotNull($account);
        $this->account = $account;
    }

    public function testTheKeyTheModuleMadeWorks(): void
    {
        $result = $this->check();

        self::assertSame([CheckResult::OK, WebserviceKeyCheck::WORKS], [$result->state(), $result->reason()]);
    }

    public function testADisabledKey(): void
    {
        $this->account->active = false;
        self::assertTrue((bool) $this->account->update());

        $result = $this->check();

        self::assertSame([CheckResult::FAILED, WebserviceKeyCheck::INACTIVE], [$result->state(), $result->reason()]);
    }

    public function testAKeyThatLostPermissionsNamesThem(): void
    {
        $permissions = [];
        foreach (WebserviceAccess::PERMISSIONS as $resource => $methods) {
            $permissions[$resource] = array_fill_keys($methods, 1);
        }
        unset($permissions['connectato_deliveries'], $permissions['order_histories']['POST']);
        self::assertTrue(\WebserviceKey::setPermissionForAccount((int) $this->account->id, $permissions));

        $result = $this->check();

        self::assertSame([CheckResult::FAILED, WebserviceKeyCheck::PERMISSIONS], [$result->state(), $result->reason()]);
        self::assertSame(['%missing%' => 'order_histories (POST), connectato_deliveries (GET)'], $result->parameters());
    }

    public function testAKeyDeletedInTheBackOffice(): void
    {
        self::assertTrue((bool) $this->account->delete());

        $result = $this->check();

        self::assertSame([CheckResult::FAILED, WebserviceKeyCheck::MISSING], [$result->state(), $result->reason()]);
    }

    public function testNoKeyRecorded(): void
    {
        (new WebserviceAccess($this->settings))->revoke($this->shopId());

        $result = $this->check();

        self::assertSame([CheckResult::FAILED, WebserviceKeyCheck::MISSING], [$result->state(), $result->reason()]);
    }

    public function testAKeyNoLongerOnThisShop(): void
    {
        \Db::getInstance()->delete('webservice_account_shop', '`id_webservice_account` = ' . (int) $this->account->id);

        $result = $this->check();

        self::assertSame([CheckResult::FAILED, WebserviceKeyCheck::OTHER_SHOP], [$result->state(), $result->reason()]);
    }

    /**
     * @return CheckResult
     */
    private function check()
    {
        return (new WebserviceKeyCheck(new ModuleWebserviceKey($this->settings)))->run(
            new CheckedShop($this->shopId(), 'http://shop.example/', new Connection('store-uuid', '', 'whsec_c2VjcmV0'))
        );
    }
}
