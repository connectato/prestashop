<?php

namespace Connectato\PrestaShop\Tests\Integration\Connection;

use Connectato\PrestaShop\Api\ConnectatoApi;
use Connectato\PrestaShop\Api\Response;
use Connectato\PrestaShop\Connection\Connector;
use Connectato\PrestaShop\Connection\ConnectResult;
use Connectato\PrestaShop\Connection\ConnectState;
use Connectato\PrestaShop\Connection\ShopSettings;
use Connectato\PrestaShop\Connection\WebserviceAccess;
use Connectato\PrestaShop\Support\Container;
use Connectato\PrestaShop\Support\Endpoints;
use Connectato\PrestaShop\Support\Events;
use Connectato\PrestaShop\Tests\Support\FakeTransport;
use Connectato\PrestaShop\Tests\Support\IntegrationTestCase;
use Connectato\PrestaShop\Tests\Support\RecordingListener;

final class ConnectorTest extends IntegrationTestCase
{
    public const NOW = 1800000000;

    public const SHOP_URL = 'https://shop.example/';

    public const RETURN_URL = 'https://shop.example/admin-dev/index.php?controller=AdminModules&configure=connectato';

    public const PLUGIN_URL = 'https://shop.example/module/connectato/notify';

    /** @var ShopSettings */
    private $settings;

    /** @var Events */
    private $events;

    /** @var RecordingListener */
    private $listener;

    protected function setUp(): void
    {
        parent::setUp();
        $this->settings = new ShopSettings();
        $this->listener = new RecordingListener();
        $listener = $this->listener;
        $this->events = new Events(new Container([
            RecordingListener::class => static function () use ($listener) {
                return $listener;
            },
        ]), [[Events::CONNECTED => RecordingListener::class, Events::DISCONNECTED => RecordingListener::class]]);
    }

    public function testStartsAtConnectatoNamingTheShopAndWhereToComeBack(): void
    {
        $url = $this->connector(new FakeTransport())->start($this->shopId(), self::SHOP_URL, self::RETURN_URL, self::NOW);

        self::assertStringStartsWith('https://app.test/integrations/store/prestashop/install?', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        self::assertSame(self::SHOP_URL, $query['shop_url']);
        self::assertSame(self::RETURN_URL, $query['return_url']);
        self::assertIsString($query['state']);
        self::assertSame(64, strlen($query['state']));
    }

    public function testConnectsWithANewKeyHoldingExactlyOurPermissions(): void
    {
        $transport = new FakeTransport($this->connected());
        $connector = $this->connector($transport);
        $state = $this->state();

        $result = $connector->complete($this->shopId(), $state, 'cpc_code', self::PLUGIN_URL, 'Europe/Bucharest', self::NOW);

        self::assertTrue($result->isConnected());
        self::assertSame([[$this->shopId(), []]], $this->listener->calls);
        $connection = $this->settings->connection($this->shopId());
        self::assertNotNull($connection);
        self::assertSame('store-uuid', $connection->storeId());
        self::assertSame('https://api.test/webhooks/store-uuid', $connection->webhookUrl());
        self::assertSame('whsec_c2VjcmV0', $connection->signingSecret());

        self::assertCount(1, $transport->requests);
        $request = $transport->requests[0];
        self::assertSame('POST', $request['method']);
        self::assertSame('https://api.test/plugin/v1/connect', $request['url']);
        $sent = json_decode($request['body'], true);
        self::assertIsArray($sent);
        self::assertSame('cpc_code', $sent['code']);
        self::assertSame(self::PLUGIN_URL, $sent['plugin_url']);
        self::assertSame($this->module->version, $sent['plugin_version']);
        self::assertSame('Europe/Bucharest', $sent['timezone']);

        self::assertIsArray($sent['credentials']);
        $key = $sent['credentials']['webservice_key'];
        self::assertIsString($key);
        self::assertSame(32, strlen($key));
        $permissions = \WebserviceKey::getPermissionForAccount($key);
        self::assertIsArray($permissions);
        ksort($permissions);
        $expected = WebserviceAccess::PERMISSIONS;
        ksort($expected);
        self::assertSame(array_keys($expected), array_keys($permissions));
        foreach ($expected as $resource => $methods) {
            $granted = $permissions[$resource];
            self::assertIsArray($granted);
            sort($granted);
            sort($methods);
            self::assertSame($methods, $granted, $resource);
        }
        self::assertTrue((bool) \WebserviceKey::isKeyActive($key));
        self::assertSame('1', (string) \Configuration::get('PS_WEBSERVICE', null, null, $this->shopId()));
    }

    public function testRefusesAStateThatIsNotThePendingOne(): void
    {
        $transport = new FakeTransport($this->connected());
        $this->state();

        $result = $this->connector($transport)->complete($this->shopId(), str_repeat('a', 64), 'cpc_code', self::PLUGIN_URL, 'UTC', self::NOW);

        self::assertSame(ConnectResult::EXPIRED, $result->failure());
        self::assertSame([], $transport->requests);
        self::assertSame('', $this->settings->get(ShopSettings::WEBSERVICE_ACCOUNT, $this->shopId()));
    }

    public function testRefusesAStateUsedOnceOrExpired(): void
    {
        $state = $this->state();
        $this->connector(new FakeTransport($this->connected()))->complete($this->shopId(), $state, 'cpc_code', self::PLUGIN_URL, 'UTC', self::NOW);

        $again = $this->connector(new FakeTransport($this->connected()))->complete($this->shopId(), $state, 'cpc_code', self::PLUGIN_URL, 'UTC', self::NOW);
        self::assertSame(ConnectResult::EXPIRED, $again->failure());

        $late = $this->state();
        $expired = $this->connector(new FakeTransport($this->connected()))->complete($this->shopId(), $late, 'cpc_code', self::PLUGIN_URL, 'UTC', self::NOW + ConnectState::TTL_SECONDS + 1);
        self::assertSame(ConnectResult::EXPIRED, $expired->failure());
    }

    public function testDeletesTheKeyOfARefusedAttemptAndSaysWhy(): void
    {
        $refusal = new Response(422, (string) json_encode([
            'title' => 'The request is not valid.',
            'detail' => 'The shop could not be read with this key.',
            'errors' => ['plugin_url' => ['The plugin address is not on the shop.']],
        ]));

        $keys = $this->keysNamedConnectato();
        $result = $this->connector(new FakeTransport($refusal))->complete($this->shopId(), $this->state(), 'cpc_code', self::PLUGIN_URL, 'UTC', self::NOW);

        self::assertSame(ConnectResult::REFUSED, $result->failure());
        self::assertSame([], $this->listener->calls);
        self::assertSame('The shop could not be read with this key. The plugin address is not on the shop.', $result->detail());
        self::assertNull($this->settings->connection($this->shopId()));
        self::assertSame('', $this->settings->get(ShopSettings::WEBSERVICE_ACCOUNT, $this->shopId()));
        self::assertSame($keys, $this->keysNamedConnectato());
    }

    public function testSaysWhenConnectatoDoesNotAnswer(): void
    {
        $keys = $this->keysNamedConnectato();
        $result = $this->connector(new FakeTransport(new Response(0, '')))->complete($this->shopId(), $this->state(), 'cpc_code', self::PLUGIN_URL, 'UTC', self::NOW);

        self::assertSame(ConnectResult::UNREACHABLE, $result->failure());
        self::assertSame($keys, $this->keysNamedConnectato());
    }

    public function testKeepsTheKeyItHadWhenAReconnectIsRefused(): void
    {
        $this->connector(new FakeTransport($this->connected()))->complete($this->shopId(), $this->state(), 'cpc_code', self::PLUGIN_URL, 'UTC', self::NOW);
        $account = $this->settings->get(ShopSettings::WEBSERVICE_ACCOUNT, $this->shopId());

        $result = $this->connector(new FakeTransport(new Response(422, '{}')))->complete($this->shopId(), $this->state(), 'cpc_code', self::PLUGIN_URL, 'UTC', self::NOW);

        self::assertSame(ConnectResult::REFUSED, $result->failure());
        self::assertSame($account, $this->settings->get(ShopSettings::WEBSERVICE_ACCOUNT, $this->shopId()));
        self::assertNotNull($this->settings->connection($this->shopId()));
    }

    public function testDisconnectDeletesTheKeyAndTheSecret(): void
    {
        $keys = $this->keysNamedConnectato();
        $this->connector(new FakeTransport($this->connected()))->complete($this->shopId(), $this->state(), 'cpc_code', self::PLUGIN_URL, 'UTC', self::NOW);
        self::assertSame($keys + 1, $this->keysNamedConnectato());

        $this->connector(new FakeTransport())->disconnect($this->shopId());

        self::assertNull($this->settings->connection($this->shopId()));
        self::assertSame($keys, $this->keysNamedConnectato());
        self::assertCount(2, $this->listener->calls);
    }

    /**
     * @return string
     */
    private function state()
    {
        return (new ConnectState($this->settings))->issue($this->shopId(), self::NOW);
    }

    /**
     * @return Response
     */
    private function connected()
    {
        return new Response(201, (string) json_encode([
            'store_id' => 'store-uuid',
            'webhook_url' => 'https://api.test/webhooks/store-uuid',
            'signing_secret' => 'whsec_c2VjcmV0',
        ]));
    }

    /**
     * @return Connector
     */
    private function connector(FakeTransport $transport)
    {
        $endpoints = new Endpoints('https://app.test', 'https://api.test');

        return new Connector(
            $this->settings,
            new ConnectState($this->settings),
            new WebserviceAccess($this->settings),
            new ConnectatoApi($transport, $endpoints, $this->module->version),
            $endpoints,
            $this->events
        );
    }

    /**
     * @return int
     */
    private function keysNamedConnectato()
    {
        return (int) \Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . "webservice_account` WHERE `description` = '" . pSQL(WebserviceAccess::DESCRIPTION) . "'"
        );
    }
}
