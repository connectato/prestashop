<?php

namespace Connectato\PrestaShop\Tests\Support\Display;

use Connectato\PrestaShop\Carriers\DeliveryOptions;
use Connectato\PrestaShop\Carriers\Rows;
use Connectato\PrestaShop\Delivery\Entity\ConnectatoDelivery;
use Connectato\PrestaShop\Events\OrderEvent;
use Connectato\PrestaShop\Events\Outbox;
use Connectato\PrestaShop\Tests\Support\CarriersTestCase;
use Connectato\PrestaShop\Tests\Support\Events\TestOrders;
use Connectato\PrestaShop\Tests\Support\FakeTransport;

/**
 * A test of where an order's delivery shows: the shop connected (to a fake
 * Connectato) with a door option and a pickup option of two couriers, and
 * real orders placed on their carriers, each with the `connectato_delivery`
 * row the checkout would have written. Everything made is taken away after.
 */
abstract class DisplayTestCase extends CarriersTestCase
{
    public const DOOR = 'dlo_door';

    public const PICKUP = 'dlo_box';

    public const POINT = [
        'ref' => 'fancourier:RO:F1234',
        'carrier' => 'fancourier',
        'carrier_point_id' => 'F1234',
        'type' => 'locker',
        'name' => 'FANbox Pitar Mos 2-4',
        'address' => 'Str. Pitar Mos 2-4',
        'city' => 'București',
        'postal_code' => '010451',
        'country_code' => 'RO',
    ];

    /** @var TestOrders */
    protected $orders;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connect();

        $this->sync(new FakeTransport($this->optionsAnswer([
            $this->option(self::DOOR, 'Curier la ușă'),
            [
                'id' => self::PICKUP,
                'name' => 'Easybox & FANbox',
                'kind' => 'pickup_point',
                'couriers' => [
                    ['code' => 'sameday', 'name' => 'Sameday', 'logo' => null],
                    ['code' => 'fancourier', 'name' => 'FAN Courier', 'logo' => null],
                ],
                'point_carriers' => [
                    ['code' => 'fancourier', 'name' => 'FAN Courier', 'logo' => null],
                    ['code' => 'sameday', 'name' => 'Sameday', 'logo' => null],
                ],
                'fallback_amount' => '12.00',
                'currency' => 'EUR',
            ],
        ], ['key' => 'pk_test', 'script' => 'https://connectato.test/widget/v1/pickup-map.js'])))->sync($this->shopId());

        // The module's own reads of the options, asked before this test's sync.
        $this->module->service(DeliveryOptions::class)->forget();
        $this->orders = new TestOrders();
    }

    protected function tearDown(): void
    {
        if ($this->orders !== null) {
            $this->orders->cleanUp();
        }

        parent::tearDown();
    }

    /**
     * A real order on the option's carrier, with its row as the checkout writes it.
     *
     * @param string $optionId
     * @param array<string, string>|null $point the point on the row, none for null
     * @param bool $withRow false: an order on the carrier without a row (placed in the back office)
     *
     * @return \Order
     */
    protected function orderOn($optionId, $point = null, $withRow = true)
    {
        $order = $this->orders->place($this->shopId(), (int) \Configuration::get('PS_OS_BANKWIRE'));
        $carrierId = (int) $this->carrierOf($optionId)->id;

        // The order placed on the shop's first carrier: put on the option's, as a checkout on it would.
        \Db::getInstance()->update('orders', ['id_carrier' => $carrierId], '`id_order` = ' . (int) $order->id);
        \Db::getInstance()->update('order_carrier', ['id_carrier' => $carrierId], '`id_order` = ' . (int) $order->id);
        \Cache::clean('objectmodel_Order_' . (int) $order->id . '_*');

        // Its `order.created` sent, as a round would: a change after it is an event of its own.
        \Db::getInstance()->execute('UPDATE `' . _DB_PREFIX_ . Outbox::TABLE . '` SET `state` = \'' . OrderEvent::SENT . '\', `waiting_key` = NULL'
            . ' WHERE `id_order` = ' . (int) $order->id);

        if ($withRow) {
            $row = new ConnectatoDelivery();
            $row->id_shop = (int) $order->id_shop;
            $row->id_order = (int) $order->id;
            $row->id_cart = (int) $order->id_cart;
            $row->option_id = $optionId;
            $row->kind = $optionId === self::PICKUP || $point !== null ? 'pickup_point' : 'address';
            $row->carriers = $optionId === self::PICKUP ? 'sameday,fancourier' : 'sameday';
            foreach ($point === null ? [] : $point as $field => $value) {
                $row->{'point_' . $field} = $value;
            }
            self::assertTrue($row->add());
        }

        return new \Order((int) $order->id);
    }

    /**
     * @param int $orderId
     *
     * @return array<string, mixed>|null the order's row as stored
     */
    protected function rowOf($orderId)
    {
        $rows = Rows::of([\Db::getInstance()->getRow('SELECT * FROM `' . _DB_PREFIX_ . ConnectatoDelivery::TABLE . '` WHERE `id_order` = ' . (int) $orderId, false)]);

        return $rows === [] ? null : $rows[0];
    }
}
