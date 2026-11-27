<?php

namespace Connectato\PrestaShop\Tests\Integration\Status;

use Connectato\PrestaShop\Api\Response;
use Connectato\PrestaShop\Api\Transport;
use Connectato\PrestaShop\Connection\Connection;
use Connectato\PrestaShop\Connection\ShopSettings;
use Connectato\PrestaShop\Connection\WebserviceAccess;
use Connectato\PrestaShop\Status\ApiProbe;
use Connectato\PrestaShop\Status\Check\AuthorizationHeaderCheck;
use Connectato\PrestaShop\Status\Check\WebserviceCheck;
use Connectato\PrestaShop\Status\CheckedShop;
use Connectato\PrestaShop\Status\CheckResult;
use Connectato\PrestaShop\Status\ModuleWebserviceKey;
use Connectato\PrestaShop\Tests\Support\FakeTransport;
use Connectato\PrestaShop\Tests\Support\IntegrationTestCase;

/**
 * The Webservice and its `Authorization` header, checked against the shop's
 * own API over real HTTP.
 */
final class WebserviceProbeTest extends IntegrationTestCase
{
    /** @var ShopSettings */
    private $settings;

    /** @var ConfigurationSnapshot */
    private $webservice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->webservice = new ConfigurationSnapshot('PS_WEBSERVICE');
        $this->settings = new ShopSettings();
        self::assertNotNull((new WebserviceAccess($this->settings))->grant($this->shopId()));
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->webservice->restore();
    }

    public function testTheApiAnswersAndTheHeaderReachesPrestaShop(): void
    {
        $transport = new LoopbackTransport();
        $probe = $this->probe($transport);

        $webservice = (new WebserviceCheck($probe))->run($this->shop());
        $header = (new AuthorizationHeaderCheck($probe))->run($this->shop());

        self::assertSame([CheckResult::OK, WebserviceCheck::ANSWERS], [$webservice->state(), $webservice->reason()]);
        self::assertSame(['%url%' => $this->shopUrl() . 'api/'], $webservice->parameters());
        self::assertSame([CheckResult::OK, AuthorizationHeaderCheck::REACHES], [$header->state(), $header->reason()]);
        self::assertCount(1, $transport->requests, 'Both checks read one call.');
        self::assertSame($this->shopUrl() . 'api/', $transport->requests[0]['url']);
        self::assertSame('Basic ' . base64_encode($this->key() . ':'), $transport->requests[0]['headers']['Authorization']);
        self::assertStringNotContainsString('ws_key', $transport->requests[0]['url']);
    }

    public function testAServerDroppingTheHeader(): void
    {
        $probe = $this->probe(new LoopbackTransport(true));

        $webservice = (new WebserviceCheck($probe))->run($this->shop());
        $header = (new AuthorizationHeaderCheck($probe))->run($this->shop());

        self::assertSame([CheckResult::OK, WebserviceCheck::ANSWERS], [$webservice->state(), $webservice->reason()]);
        self::assertSame([CheckResult::FAILED, AuthorizationHeaderCheck::DROPPED], [$header->state(), $header->reason()]);
    }

    public function testTheHeaderIsJudgedWithoutTheModulesKey(): void
    {
        (new WebserviceAccess($this->settings))->revoke($this->shopId());
        $transport = new LoopbackTransport();

        $header = (new AuthorizationHeaderCheck($this->probe($transport)))->run($this->shop());

        self::assertSame([CheckResult::OK, AuthorizationHeaderCheck::REACHES], [$header->state(), $header->reason()]);
        self::assertSame('Basic ' . base64_encode(ApiProbe::ABSENT_KEY . ':'), $transport->requests[0]['headers']['Authorization']);
    }

    public function testTheWebserviceSwitchedOffForTheShop(): void
    {
        \Configuration::updateValue('PS_WEBSERVICE', 0, false, null, $this->shopId());
        $probe = $this->probe(new LoopbackTransport());

        $webservice = (new WebserviceCheck($probe))->run($this->shop());
        // The Webservice still takes the key before it says it is off.
        $header = (new AuthorizationHeaderCheck($probe))->run($this->shop());

        self::assertSame([CheckResult::FAILED, WebserviceCheck::OFF], [$webservice->state(), $webservice->reason()]);
        self::assertSame([CheckResult::OK, AuthorizationHeaderCheck::REACHES], [$header->state(), $header->reason()]);
    }

    public function testTheWebserviceAnsweringItIsOff(): void
    {
        $result = (new WebserviceCheck($this->probe(new FakeTransport(new Response(503, '', ['x-powered-by' => 'PrestaShop Webservice'])))))->run($this->shop());

        self::assertSame([CheckResult::FAILED, WebserviceCheck::OFF], [$result->state(), $result->reason()]);
    }

    public function testAnApiThatDoesNotAnswer(): void
    {
        $probe = $this->probe(new FakeTransport(new Response(0, '')));

        $webservice = (new WebserviceCheck($probe))->run($this->shop());
        $header = (new AuthorizationHeaderCheck($probe))->run($this->shop());

        self::assertSame([CheckResult::FAILED, WebserviceCheck::UNREACHABLE], [$webservice->state(), $webservice->reason()]);
        self::assertSame([CheckResult::UNKNOWN, AuthorizationHeaderCheck::UNCHECKED], [$header->state(), $header->reason()]);
    }

    public function testAnAddressWhereTheWebserviceIsNot(): void
    {
        // Under the shop's address but past any rewrite to the dispatcher: the shop's own 404 page.
        $shop = new CheckedShop($this->shopId(), $this->shopUrl() . 'no-such-folder/', new Connection('store-uuid', '', 'whsec_c2VjcmV0'));
        $probe = $this->probe(new LoopbackTransport());

        $webservice = (new WebserviceCheck($probe))->run($shop);
        $header = (new AuthorizationHeaderCheck($probe))->run($shop);

        self::assertSame([CheckResult::FAILED, WebserviceCheck::FOREIGN], [$webservice->state(), $webservice->reason()]);
        self::assertSame(['%url%' => $this->shopUrl() . 'no-such-folder/api/', '%status%' => '404'], $webservice->parameters());
        self::assertSame([CheckResult::UNKNOWN, AuthorizationHeaderCheck::UNCHECKED], [$header->state(), $header->reason()]);
    }

    /**
     * @return ApiProbe
     */
    private function probe(Transport $transport)
    {
        return new ApiProbe($transport, new ModuleWebserviceKey($this->settings));
    }

    /**
     * @return CheckedShop
     */
    private function shop()
    {
        return new CheckedShop($this->shopId(), $this->shopUrl(), new Connection('store-uuid', '', 'whsec_c2VjcmV0'));
    }

    /**
     * @return string
     */
    private function shopUrl()
    {
        $context = \Context::getContext();
        self::assertNotNull($context);
        self::assertNotNull($context->shop);
        $url = $context->shop->getBaseURL(true);
        self::assertIsString($url);

        return $url;
    }

    /**
     * @return string
     */
    private function key()
    {
        $account = (new ModuleWebserviceKey($this->settings))->find($this->shopId());
        self::assertNotNull($account);

        return (string) $account->key;
    }
}
