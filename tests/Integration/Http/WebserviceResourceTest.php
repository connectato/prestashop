<?php

namespace Connectato\PrestaShop\Tests\Integration\Http;

use Connectato\PrestaShop\Connection\ShopSettings;
use Connectato\PrestaShop\Connection\WebserviceAccess;
use Connectato\PrestaShop\Delivery\Entity\ConnectatoDelivery;
use Connectato\PrestaShop\Tests\Support\IntegrationTestCase;
use Connectato\PrestaShop\Tests\Support\ShopHttp;

final class WebserviceResourceTest extends IntegrationTestCase
{
    /** @var WebserviceAccess */
    private $access;

    /** @var string */
    private $key;

    /** @var int the order a test gave a delivery row, removed after */
    private $orderId = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->access = new WebserviceAccess(new ShopSettings());
        $granted = $this->access->grant($this->shopId());
        self::assertNotNull($granted);
        $this->key = $granted['key'];
    }

    protected function tearDown(): void
    {
        if ($this->orderId > 0) {
            \Db::getInstance()->execute('DELETE FROM `' . _DB_PREFIX_ . ConnectatoDelivery::TABLE . '` WHERE `id_order` = ' . (int) $this->orderId);
        }

        parent::tearDown();
    }

    public function testConnectatoReadsAnOrdersDeliveryWithItsKey(): void
    {
        // A real order without a delivery yet: PrestaShop 9 shows a row only when its order and cart belong to the key's shop.
        $order = \Db::getInstance()->getRow(
            'SELECT o.`id_order`, o.`id_cart` FROM `' . _DB_PREFIX_ . 'orders` o
            LEFT JOIN `' . _DB_PREFIX_ . ConnectatoDelivery::TABLE . '` d ON d.`id_order` = o.`id_order`
            WHERE d.`id_order` IS NULL AND o.`id_shop` = ' . (int) $this->shopId() . ' ORDER BY o.`id_order`'
        );
        self::assertIsArray($order, 'The demo data holds an order without a delivery.');
        self::assertIsNumeric($order['id_order']);
        self::assertIsNumeric($order['id_cart']);
        $orderId = (int) $order['id_order'];
        $this->orderId = $orderId;
        $delivery = new ConnectatoDelivery();
        $delivery->id_shop = $this->shopId();
        $delivery->id_order = $orderId;
        $delivery->id_cart = (int) $order['id_cart'];
        $delivery->option_id = 'dlo_01JZ0000000000000000000000';
        $delivery->kind = 'pickup_point';
        $delivery->carriers = 'sameday';
        $delivery->point_ref = 'sameday:RO:1234';
        $delivery->point_carrier = 'sameday';
        $delivery->point_carrier_point_id = '1234';
        $delivery->point_type = 'locker';
        $delivery->point_name = 'easybox Mega Image Dorobanti';
        $delivery->point_address = 'Calea Dorobanti 10';
        $delivery->point_city = 'Bucuresti';
        $delivery->point_postal_code = '010573';
        $delivery->point_country_code = 'RO';
        self::assertTrue($delivery->add());

        $response = ShopHttp::send('GET', '/api/connectato_deliveries?display=full&output_format=JSON&filter[id_order]=[' . $orderId . ']', [], '', $this->key);

        self::assertSame(200, $response->status(), $this->bodyOf($response));
        $json = $response->json();
        $rows = $json['connectato_deliveries'] ?? null;
        self::assertIsArray($rows);
        $row = $rows[0];
        self::assertIsArray($row);
        self::assertEquals($orderId, $row['id_order']);
        self::assertSame('pickup_point', $row['kind']);
        self::assertSame('sameday', $row['carriers']);
        self::assertSame('1234', $row['point_carrier_point_id']);
        self::assertSame('easybox Mega Image Dorobanti', $row['point_name']);
    }

    public function testAKeyReadsOnlyItsOwnShopsRows(): void
    {
        $order = \Db::getInstance()->getRow(
            'SELECT o.`id_order`, o.`id_cart` FROM `' . _DB_PREFIX_ . 'orders` o
            LEFT JOIN `' . _DB_PREFIX_ . ConnectatoDelivery::TABLE . '` d ON d.`id_order` = o.`id_order`
            WHERE d.`id_order` IS NULL AND o.`id_shop` = ' . (int) $this->shopId() . ' ORDER BY o.`id_order`'
        );
        self::assertIsArray($order);
        self::assertIsNumeric($order['id_order']);
        self::assertIsNumeric($order['id_cart']);
        $this->orderId = (int) $order['id_order'];

        // A row of another shop of the multistore: this shop's key never reads it.
        $delivery = new ConnectatoDelivery();
        $delivery->id_shop = 999;
        $delivery->id_order = $this->orderId;
        $delivery->id_cart = (int) $order['id_cart'];
        $delivery->option_id = 'dlo_01JZ0000000000000000000000';
        $delivery->kind = 'address';
        $delivery->carriers = 'fancourier';
        self::assertTrue($delivery->add());

        $response = ShopHttp::send('GET', '/api/connectato_deliveries?display=full&output_format=JSON&filter[id_order]=[' . $this->orderId . ']', [], '', $this->key);

        self::assertSame(200, $response->status());
        self::assertSame([], $response->json()['connectato_deliveries'] ?? []);
    }

    public function testTheResourceIsReadOnly(): void
    {
        $rows = $this->rows();
        $response = ShopHttp::send('POST', '/api/connectato_deliveries', ['Content-Type: application/xml'], '<prestashop><connectato_delivery><id_order>1</id_order><id_cart>1</id_cart></connectato_delivery></prestashop>', $this->key);

        self::assertSame(405, $response->status(), $this->bodyOf($response));
        self::assertSame($rows, $this->rows());
    }

    /**
     * @return int
     */
    private function rows()
    {
        $count = \Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . ConnectatoDelivery::TABLE . '`');
        self::assertIsNumeric($count);

        return (int) $count;
    }

    public function testTheKeyReachesOnlyWhatConnectatoUses(): void
    {
        self::assertSame(200, ShopHttp::send('GET', '/api/orders?output_format=JSON', [], '', $this->key)->status());
        self::assertSame(401, ShopHttp::send('GET', '/api/employees?output_format=JSON', [], '', $this->key)->status());
    }

    /**
     * @return string
     */
    private function bodyOf(\Connectato\PrestaShop\Api\Response $response)
    {
        return substr((string) json_encode($response->json()), 0, 500);
    }
}
