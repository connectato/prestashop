<?php

namespace Connectato\PrestaShop\Tests\Integration\Events;

use Connectato\PrestaShop\Api\ConnectatoApi;
use Connectato\PrestaShop\Api\Signature;
use Connectato\PrestaShop\Connection\Connection;
use Connectato\PrestaShop\Connection\ShopSettings;
use Connectato\PrestaShop\Events\OrderEvent;
use Connectato\PrestaShop\Events\Outbox;
use Connectato\PrestaShop\Tests\Support\Events\TestOrders;
use Connectato\PrestaShop\Tests\Support\Events\WebhookListener;
use Connectato\PrestaShop\Tests\Support\IntegrationTestCase;
use Connectato\PrestaShop\Tests\Support\ShopHttp;

/**
 * The whole way, over the shop's own web server: an order placed and moved
 * through the Webservice, its events recorded by the module in that
 * request and sent at its end, signed, to a listener standing in for
 * Connectato.
 */
final class WebserviceOrderEventsTest extends IntegrationTestCase
{
    public const SECRET = 'whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw';

    /** @var TestOrders */
    private $orders;

    /** @var WebhookListener|null */
    private $listener;

    /** @var \WebserviceKey|null */
    private $key;

    /** @var string|false */
    private $webservice;

    protected function setUp(): void
    {
        parent::setUp();

        // The requests of this test send whatever waits in the shop's outbox: a developer's events must not go to the listener.
        if ((int) \Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . Outbox::TABLE . '` WHERE `state` = \'' . OrderEvent::WAITING . '\'', false) > 0) {
            self::markTestSkipped('The shop has order events waiting to be sent.');
        }

        $this->orders = new TestOrders();
        $this->listener = WebhookListener::start();
        (new ShopSettings())->saveConnection($this->shopId(), new Connection('store-uuid', $this->listener->url('/webhooks/store-uuid'), self::SECRET));

        $webservice = \Configuration::get('PS_WEBSERVICE');
        $this->webservice = is_string($webservice) ? $webservice : false;
        \Configuration::updateValue('PS_WEBSERVICE', 1);
        $key = new \WebserviceKey();
        $key->key = strtoupper(bin2hex(random_bytes(16)));
        $key->description = 'Connectato tests';
        $key->active = true;
        $key->id_shop_list = [$this->shopId()];
        self::assertTrue((bool) $key->add());
        \WebserviceKey::setPermissionForAccount((int) $key->id, ['orders' => ['GET' => 1, 'POST' => 1], 'order_histories' => ['GET' => 1, 'POST' => 1]]);
        $this->key = $key;
    }

    protected function tearDown(): void
    {
        if ($this->listener !== null) {
            $this->listener->stop();
            $this->orders->cleanUp();
        }
        if ($this->key !== null) {
            $this->key->delete();
        }
        if ($this->listener !== null) {
            \Configuration::updateValue('PS_WEBSERVICE', $this->webservice === false ? 0 : $this->webservice);
        }

        parent::tearDown();
    }

    public function testAnOrderPlacedAndMovedThroughTheWebserviceReachesConnectatoSigned(): void
    {
        $listener = $this->listener;
        $key = $this->key;
        self::assertNotNull($listener);
        self::assertNotNull($key);
        $cart = $this->orders->cart($this->shopId());

        $created = ShopHttp::send('POST', '/api/orders', ['Content-Type: application/xml'], $this->orderXml($cart), (string) $key->key);

        self::assertSame(201, $created->status());
        $ids = $this->orders->adoptOrdersOf((int) $cart->id);
        self::assertCount(1, $ids);
        $orderId = $ids[0];
        $requests = $listener->received(1);
        self::assertCount(1, $requests, 'One event for the new order, its first status included.');
        $this->assertDelivered($requests[0], OrderEvent::CREATED, $orderId);

        $moved = ShopHttp::send('POST', '/api/order_histories', ['Content-Type: application/xml'],
            '<prestashop><order_history><id_order>' . $orderId . '</id_order><id_order_state>' . (int) \Configuration::get('PS_OS_SHIPPING') . '</id_order_state></order_history></prestashop>',
            (string) $key->key);

        self::assertSame(201, $moved->status());
        $requests = $listener->received(2);
        self::assertCount(2, $requests);
        $this->assertDelivered($requests[1], OrderEvent::UPDATED, $orderId);

        $events = (new Outbox())->ofOrder($this->shopId(), $orderId);
        self::assertCount(2, $events);
        foreach ($events as $event) {
            self::assertSame(OrderEvent::SENT, $event->state());
            self::assertSame(200, $event->answerStatus());
        }
    }

    /**
     * @param array{method: string, path: string, headers: array<string, string>, body: string} $request
     * @param string $type
     * @param int $orderId
     *
     * @return void
     */
    private function assertDelivered(array $request, $type, $orderId)
    {
        self::assertSame('POST', $request['method']);
        self::assertSame('/webhooks/store-uuid', $request['path']);
        $headers = $request['headers'];
        self::assertSame($this->module->version, $headers[strtolower(ConnectatoApi::VERSION_HEADER)] ?? null);
        self::assertTrue(Signature::verify(self::SECRET, $headers['webhook-id'] ?? '', $headers['webhook-timestamp'] ?? '', $request['body'], $headers['webhook-signature'] ?? '', time()));
        $body = json_decode($request['body'], true);
        self::assertIsArray($body);
        self::assertSame($type, $body['type']);
        self::assertSame(['order_id' => $orderId], $body['data']);
    }

    /**
     * The order as a system placing it through the Webservice sends it.
     *
     * @return string
     */
    private function orderXml(\Cart $cart)
    {
        $option = $cart->getDeliveryOption();
        $first = is_array($option) ? reset($option) : false;
        $carrierId = is_string($first) ? (int) explode(',', $first)[0] : 0;
        $total = $cart->getOrderTotal(true, \Cart::BOTH);
        $products = $cart->getOrderTotal(false, \Cart::ONLY_PRODUCTS);
        $productsWithTax = $cart->getOrderTotal(true, \Cart::ONLY_PRODUCTS);

        return '<prestashop><order>'
            . '<id_address_delivery>' . (int) $cart->id_address_delivery . '</id_address_delivery>'
            . '<id_address_invoice>' . (int) $cart->id_address_invoice . '</id_address_invoice>'
            . '<id_cart>' . (int) $cart->id . '</id_cart>'
            . '<id_currency>' . (int) $cart->id_currency . '</id_currency>'
            . '<id_lang>' . (int) $cart->id_lang . '</id_lang>'
            . '<id_customer>' . (int) $cart->id_customer . '</id_customer>'
            . '<id_carrier>' . $carrierId . '</id_carrier>'
            . '<module>' . TestOrders::PAYMENT_MODULE . '</module>'
            . '<payment>Bank wire</payment>'
            . '<total_paid>' . $total . '</total_paid>'
            . '<total_paid_real>' . $total . '</total_paid_real>'
            . '<total_products>' . $products . '</total_products>'
            . '<total_products_wt>' . $productsWithTax . '</total_products_wt>'
            . '<conversion_rate>1</conversion_rate>'
            . '</order></prestashop>';
    }
}
