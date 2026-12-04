<?php

namespace Connectato\PrestaShop\Tests\Support\Pickup;

use Connectato\PrestaShop\Carriers\Rows;
use Connectato\PrestaShop\Pickup\CartChoices;
use Connectato\PrestaShop\Pickup\LastPoints;
use Connectato\PrestaShop\Pickup\PointChoices;
use Connectato\PrestaShop\Tests\Support\Events\TestOrders;
use Connectato\PrestaShop\Tests\Support\FakeTransport;
use Connectato\PrestaShop\Tests\Support\PricesTestCase;

/**
 * A buyer at the checkout of a connected shop with three of the module's
 * options (to the door; to a Sameday point; to a FAN Courier point) and
 * the store's map, made from a fake Connectato: a customer with an address
 * in Romania, a cart of one product in the context. Orders are placed
 * through PrestaShop's own PaymentModule::validateOrder and taken away
 * after with everything they wrote; the module's own rows about the test's
 * carts and customers go too, nothing else.
 */
abstract class PickupTestCase extends PricesTestCase
{
    public const MAP_KEY = 'pk_test';

    /** @var \Cart */
    protected $cart;

    /** @var \Customer */
    protected $customer;

    /** @var \Address */
    protected $address;

    /** @var \CarrierCore */
    protected $door;

    /** @var \CarrierCore */
    protected $sameday;

    /** @var \CarrierCore */
    protected $fan;

    /** @var TestOrders|null */
    protected $orders;

    /** @var list<int> */
    private $carts = [];

    /** @var list<int> */
    private $customers = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->connect();
        $fan = $this->option('dlo_fan', 'FANbox', 'pickup_point', '9.00');
        $fan['couriers'] = [['code' => 'fancourier', 'name' => 'FAN Courier', 'logo' => null]];
        $fan['point_carriers'] = $fan['couriers'];
        $this->sync(new FakeTransport($this->optionsAnswer([
            $this->option('dlo_door', 'To the door', 'address', '15.00'),
            $this->option('dlo_box', 'Sameday easybox', 'pickup_point', '12.00'),
            $fan,
        ], ['key' => self::MAP_KEY, 'script' => 'https://connectato.test/widget/v1/pickup-map.js'])))->sync($this->shopId());
        $this->door = $this->carrierOf('dlo_door');
        $this->sameday = $this->carrierOf('dlo_box');
        $this->fan = $this->carrierOf('dlo_fan');

        $this->orders = new TestOrders();
        list($this->customer, $this->address) = $this->customer();
        $this->cart = $this->buyerCart($this->customer, $this->address);
        $this->forgetWhatThisProcessKeeps();
    }

    protected function tearDown(): void
    {
        if ($this->orders !== null) {
            $this->orders->cleanUp();
        }

        foreach ($this->carts as $cartId) {
            \Db::getInstance()->delete(CartChoices::TABLE, '`id_cart` = ' . $cartId);
        }
        foreach ($this->customers as $customerId) {
            \Db::getInstance()->delete(LastPoints::TABLE, '`id_customer` = ' . $customerId);
        }

        parent::tearDown();
    }

    /**
     * A cart of the customer, in the context, of one product, its secure key the customer's.
     *
     * @return \Cart
     */
    protected function buyerCart(\Customer $customer, \Address $address)
    {
        $cart = $this->cart([(int) $this->product()->id => 1], $customer, $address);
        $cart->secure_key = (string) $customer->secure_key;
        self::assertTrue($cart->update());
        $this->carts[] = (int) $cart->id;
        $this->customers[] = (int) $customer->id;

        return $cart;
    }

    /**
     * The point the map hands the shop, its fields as the contract has them.
     *
     * @param array<string, mixed> $changes
     *
     * @return array<string, mixed>
     */
    protected function point(array $changes = [])
    {
        return $changes + [
            'ref' => 'sameday:RO:7845',
            'carrier' => 'sameday',
            'carrier_point_id' => '7845',
            'type' => 'locker',
            'name' => 'easybox Iulius Mall',
            'address' => 'Strada Alexandru Vaida Voevod 53B',
            'city' => 'Cluj-Napoca',
            'postal_code' => '400436',
            'country_code' => 'RO',
            'latitude' => 46.7713,
            'longitude' => 23.6256,
            'hours' => ['1' => [['07:00', '22:00']]],
            'payments' => ['card', 'online'],
        ];
    }

    /**
     * The point chosen for the cart, as the module's front controller saves it.
     *
     * @param string $optionId
     * @param array<string, mixed>|null $point
     *
     * @return void
     */
    protected function choose(\Cart $cart, $optionId, $point = null)
    {
        $choices = $this->module->service(PointChoices::class);
        self::assertSame(PointChoices::SAVED, $choices->choose($cart, $optionId, $point ?: $this->point()));
    }

    /**
     * The cart delivered with the carrier, as the checkout's radio sets it.
     *
     * @return void
     */
    protected function deliverWith(\Cart $cart, \CarrierCore $carrier)
    {
        $cart->setDeliveryOption([(int) $cart->id_address_delivery => (int) $carrier->id . ',']);
        self::assertTrue($cart->update());
        $this->forgetWhatThisProcessKeeps();
    }

    /**
     * The order of the cart, placed as a payment module places it.
     *
     * @return \Order
     */
    protected function placeOrder(\Cart $cart)
    {
        $context = \Context::getContext();
        self::assertNotNull($context);
        $context->cart = $cart;
        $context->customer = new \Customer((int) $cart->id_customer);

        /** @var \PaymentModuleCore|false $module */
        $module = \Module::getInstanceByName(TestOrders::PAYMENT_MODULE);
        self::assertNotFalse($module);

        try {
            $module->validateOrder((int) $cart->id, (int) \Configuration::get('PS_OS_BANKWIRE'), (float) $cart->getOrderTotal(true, \Cart::BOTH), 'Bank wire', null, [], null, false, (string) $cart->secure_key);
        } finally {
            $this->adoptOrders($cart);
        }

        $order = new \Order((int) $module->currentOrder);
        self::assertTrue(\Validate::isLoadedObject($order));

        return $order;
    }

    /**
     * Every order of the cart, however placed, taken away after.
     *
     * @return list<int>
     */
    protected function adoptOrders(\Cart $cart)
    {
        self::assertNotNull($this->orders);

        return $this->orders->adoptOrdersOf((int) $cart->id);
    }

    /**
     * @param int $orderId
     *
     * @return array<string, mixed>|null the order's `connectato_delivery` row
     */
    protected static function deliveryRow($orderId)
    {
        $rows = Rows::of([\Db::getInstance()->getRow('SELECT * FROM `' . _DB_PREFIX_ . 'connectato_delivery` WHERE `id_order` = ' . (int) $orderId, false)]);

        return $rows === [] ? null : $rows[0];
    }

    /**
     * A front controller as the hooks get it, without what a real one sets up.
     *
     * @param string $page
     *
     * @return \FrontController
     */
    protected function frontController($page = 'order')
    {
        $controller = new class extends \FrontController {
            public function __construct()
            {
            }
        };
        $controller->php_self = $page;

        return $controller;
    }
}
