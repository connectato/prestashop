<?php

namespace Connectato\PrestaShop\Tests\Integration\Http;

use Connectato\PrestaShop\Tests\Support\Events\TestOrders;
use Connectato\PrestaShop\Tests\Support\Pickup\PickupTestCase;
use Connectato\PrestaShop\Tests\Support\ShopHttp;

/**
 * An order placed through the shop's Webservice, over its own web server,
 * for a cart whose buyer chose a point: its delivery row holds the point,
 * as for an order of the checkout.
 */
final class WebservicePickupOrderTest extends PickupTestCase
{
    /** @var \WebserviceKey|null */
    private $key;

    /** @var string|false|null */
    private $webservice;

    protected function tearDown(): void
    {
        if ($this->key !== null) {
            $this->key->delete();
            \Configuration::updateValue('PS_WEBSERVICE', $this->webservice === false || $this->webservice === null ? 0 : $this->webservice);
        }

        parent::tearDown();
    }

    public function testAnOrderPlacedThroughTheWebserviceKeepsThePoint(): void
    {
        $this->choose($this->cart, 'dlo_box');
        $this->deliverWith($this->cart, $this->sameday);
        $key = $this->webserviceKey();

        $created = ShopHttp::send('POST', '/api/orders', ['Content-Type: application/xml'], $this->orderXml($this->cart), (string) $key->key);

        $ids = $this->adoptOrders($this->cart);
        self::assertSame(201, $created->status());
        self::assertCount(1, $ids);
        $row = self::deliveryRow($ids[0]);
        self::assertNotNull($row);
        self::assertSame(['dlo_box', 'pickup_point', 'sameday:RO:7845'], [$row['option_id'], $row['kind'], $row['point_ref']]);
    }

    /**
     * @return \WebserviceKey
     */
    private function webserviceKey()
    {
        $webservice = \Configuration::get('PS_WEBSERVICE');
        $this->webservice = is_string($webservice) ? $webservice : false;
        \Configuration::updateValue('PS_WEBSERVICE', 1);

        $key = new \WebserviceKey();
        $key->key = strtoupper(bin2hex(random_bytes(16)));
        $key->description = 'Connectato tests';
        $key->active = true;
        $key->id_shop_list = [$this->shopId()];
        self::assertTrue((bool) $key->add());
        $this->key = $key;
        \WebserviceKey::setPermissionForAccount((int) $key->id, ['orders' => ['GET' => 1, 'POST' => 1]]);

        return $key;
    }

    /**
     * The order as a system placing it through the Webservice sends it.
     *
     * @return string
     */
    private function orderXml(\Cart $cart)
    {
        $total = $cart->getOrderTotal(true, \Cart::BOTH);

        return '<prestashop><order>'
            . '<id_address_delivery>' . (int) $cart->id_address_delivery . '</id_address_delivery>'
            . '<id_address_invoice>' . (int) $cart->id_address_invoice . '</id_address_invoice>'
            . '<id_cart>' . (int) $cart->id . '</id_cart>'
            . '<id_currency>' . (int) $cart->id_currency . '</id_currency>'
            . '<id_lang>' . (int) $cart->id_lang . '</id_lang>'
            . '<id_customer>' . (int) $cart->id_customer . '</id_customer>'
            . '<id_carrier>' . (int) $this->sameday->id . '</id_carrier>'
            . '<module>' . TestOrders::PAYMENT_MODULE . '</module>'
            . '<payment>Bank wire</payment>'
            . '<total_paid>' . $total . '</total_paid>'
            . '<total_paid_real>' . $total . '</total_paid_real>'
            . '<total_products>' . $cart->getOrderTotal(false, \Cart::ONLY_PRODUCTS) . '</total_products>'
            . '<total_products_wt>' . $cart->getOrderTotal(true, \Cart::ONLY_PRODUCTS) . '</total_products_wt>'
            . '<conversion_rate>1</conversion_rate>'
            . '</order></prestashop>';
    }
}
