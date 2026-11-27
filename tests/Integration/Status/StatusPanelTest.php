<?php

namespace Connectato\PrestaShop\Tests\Integration\Status;

use Connectato\PrestaShop\Admin\PageContext;
use Connectato\PrestaShop\Api\ConnectatoApi;
use Connectato\PrestaShop\Api\Response;
use Connectato\PrestaShop\Connection\Connection;
use Connectato\PrestaShop\Connection\ShopSettings;
use Connectato\PrestaShop\Connection\WebserviceAccess;
use Connectato\PrestaShop\Status\Admin\StatusPanel;
use Connectato\PrestaShop\Status\ApiProbe;
use Connectato\PrestaShop\Status\Check\AuthorizationHeaderCheck;
use Connectato\PrestaShop\Status\Check\ConnectatoCheck;
use Connectato\PrestaShop\Status\Check\VersionCheck;
use Connectato\PrestaShop\Status\Check\WebserviceCheck;
use Connectato\PrestaShop\Status\Check\WebserviceKeyCheck;
use Connectato\PrestaShop\Status\ConnectatoPing;
use Connectato\PrestaShop\Status\ModuleWebserviceKey;
use Connectato\PrestaShop\Support\Endpoints;
use Connectato\PrestaShop\Tests\Support\FakeTransport;
use Connectato\PrestaShop\Tests\Support\IntegrationTestCase;

final class StatusPanelTest extends IntegrationTestCase
{
    /** @var ShopSettings */
    private $settings;

    protected function setUp(): void
    {
        parent::setUp();
        $this->settings = new ShopSettings();
    }

    public function testAShopNotConnectedHasNoStatus(): void
    {
        $connectato = new FakeTransport();
        $shop = new LoopbackTransport();

        self::assertSame('', $this->panel($connectato, $shop)->render($this->page()));
        self::assertSame([], $connectato->requests);
        self::assertSame([], $shop->requests);
    }

    public function testAConnectedShopShowsEveryCheckInOrder(): void
    {
        self::assertNotNull((new WebserviceAccess($this->settings))->grant($this->shopId()));
        $this->settings->saveConnection($this->shopId(), new Connection('store-uuid', 'https://api.test/webhooks/store-uuid', 'whsec_c2VjcmV0'));
        $connectato = new FakeTransport(new Response(200, '{"store_id":"store-uuid"}', ['connectato-plugin-latest' => '99.0.0']));

        $html = $this->panel($connectato, new LoopbackTransport())->render($this->page());

        self::assertCount(1, $connectato->requests, 'One ping for both Connectato lines.');
        preg_match_all('#<li class="connectato-status-([a-z]+)">.*?</i>\s*(.*?)\s*</li>#s', $html, $lines, PREG_SET_ORDER);
        self::assertSame([
            ['ok', 'The Webservice key for Connectato is active and holds every permission Connectato uses.'],
            ['ok', 'The Webservice is on and answers at ' . $this->page()->shopUrl() . 'api/.'],
            ['ok', 'The Authorization header reaches PrestaShop.'],
            ['ok', 'Connectato is reachable and knows this shop.'],
            ['warning', 'Release 99.0.0 is out; this shop runs ' . $this->module->version . '.'],
        ], array_map(static function (array $line) {
            return [$line[1], html_entity_decode($line[2], ENT_QUOTES)];
        }, $lines));
    }

    public function testFailuresAreLinesTooNeverAnError(): void
    {
        $this->settings->saveConnection($this->shopId(), new Connection('store-uuid', 'https://api.test/webhooks/store-uuid', 'whsec_c2VjcmV0'));

        $html = $this->panel(new FakeTransport(new Response(0, '')), new LoopbackTransport(true))->render($this->page());

        self::assertStringContainsString('The Webservice key for Connectato no longer exists.', $html);
        self::assertStringContainsString('The web server does not pass the Authorization header on to PrestaShop.', $html);
        self::assertStringContainsString('Connectato could not be reached.', $html);
        self::assertStringContainsString('The latest release is not known: the check with Connectato failed.', $html);
    }

    /**
     * @return StatusPanel
     */
    private function panel(FakeTransport $connectato, LoopbackTransport $shop)
    {
        $keys = new ModuleWebserviceKey($this->settings);
        $probe = new ApiProbe($shop, $keys);
        $ping = new ConnectatoPing(new ConnectatoApi($connectato, new Endpoints('https://app.test', 'https://api.test'), (string) $this->module->version));

        return new StatusPanel($this->settings, [
            new WebserviceKeyCheck($keys),
            new WebserviceCheck($probe),
            new AuthorizationHeaderCheck($probe),
            new ConnectatoCheck($ping),
            new VersionCheck($ping, (string) $this->module->version),
        ]);
    }

    /**
     * @return PageContext
     */
    private function page()
    {
        $context = \Context::getContext();
        self::assertNotNull($context);
        self::assertNotNull($context->shop);
        self::assertNotNull($context->link);

        return new PageContext($context, $context->shop, $context->link, 'http://shop.example/admin-dev/index.php', 'token', $this->module->getLocalPath());
    }
}
