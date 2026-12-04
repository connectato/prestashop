<?php

namespace Connectato\PrestaShop\Tests\Integration\Pickup;

use Connectato\PrestaShop\Pickup\LastPoints;
use Connectato\PrestaShop\Tests\Support\Events\TestOrders;
use Connectato\PrestaShop\Tests\Support\FakeTransport;
use Connectato\PrestaShop\Tests\Support\Pickup\PickupTestCase;
use PrestaShop\PrestaShop\Core\Domain\Order\Command\AddOrderFromBackOfficeCommand;

/**
 * Every order whose carrier is one of the module's gets its delivery row
 * (what Connectato reads), however it is placed: the checkout's payment
 * module, the back office (the Webservice: Http\WebservicePickupOrderTest).
 * A pickup option's row holds the point kept for the cart, which becomes
 * the customer's last point.
 */
final class OrderDeliveryTest extends PickupTestCase
{
    public function testAPickupOrderKeepsThePointChosenForItsCart(): void
    {
        $this->choose($this->cart, 'dlo_box');
        $this->deliverWith($this->cart, $this->sameday);

        $order = $this->placeOrder($this->cart);

        $row = self::deliveryRow((int) $order->id);
        self::assertNotNull($row);
        self::assertSame([
            'option_id' => 'dlo_box',
            'kind' => 'pickup_point',
            'carriers' => 'sameday',
            'point_ref' => 'sameday:RO:7845',
            'point_carrier' => 'sameday',
            'point_carrier_point_id' => '7845',
            'point_type' => 'locker',
            'point_name' => 'easybox Iulius Mall',
            'point_address' => 'Strada Alexandru Vaida Voevod 53B',
            'point_city' => 'Cluj-Napoca',
            'point_postal_code' => '400436',
            'point_country_code' => 'RO',
        ], array_map(static function ($value) {
            return is_scalar($value) ? (string) $value : '';
        }, array_intersect_key($row, array_flip(['option_id', 'kind', 'carriers', 'point_ref', 'point_carrier', 'point_carrier_point_id', 'point_type', 'point_name', 'point_address', 'point_city', 'point_postal_code', 'point_country_code']))));
        self::assertSame((string) $this->cart->id, is_scalar($row['id_cart']) ? (string) $row['id_cart'] : '');
        self::assertSame('sameday:RO:7845', (new LastPoints())->of((int) $this->customer->id), 'the customer\'s last point');
    }

    public function testAnAggregatorsPickupOrderNamesTheCarriersWhosePointsItReaches(): void
    {
        $woot = $this->option('dlo_woot', 'Easybox prin Woot', 'pickup_point', '11.00');
        $woot['couriers'] = [['code' => 'woot', 'name' => 'Woot', 'logo' => null]];
        $woot['point_carriers'] = [['code' => 'sameday', 'name' => 'Sameday', 'logo' => null]];
        $this->sync(new FakeTransport($this->optionsAnswer([
            $this->option('dlo_box', 'Sameday easybox', 'pickup_point', '12.00'),
            $woot,
        ], ['key' => self::MAP_KEY, 'script' => 'https://connectato.test/widget/v1/pickup-map.js'])))->sync($this->shopId());
        $this->forgetWhatThisProcessKeeps();

        $this->choose($this->cart, 'dlo_woot');
        $this->deliverWith($this->cart, $this->carrierOf('dlo_woot'));
        $row = self::deliveryRow((int) $this->placeOrder($this->cart)->id);

        self::assertNotNull($row);
        self::assertSame('dlo_woot', $row['option_id']);
        self::assertSame('sameday', $row['carriers'], 'who transports, never the account (woot)');
        self::assertSame('sameday:RO:7845', $row['point_ref']);
    }

    public function testADoorOrderNamesItsOptionAndNoPoint(): void
    {
        $this->choose($this->cart, 'dlo_box');
        $this->deliverWith($this->cart, $this->door);

        $row = self::deliveryRow((int) $this->placeOrder($this->cart)->id);

        self::assertNotNull($row);
        self::assertSame(['dlo_door', 'address', 'sameday', ''], [$row['option_id'], $row['kind'], $row['carriers'], $row['point_ref']]);
        self::assertNull((new LastPoints())->of((int) $this->customer->id));
    }

    public function testAPickupOrderWithoutAPointNamesItsOptionAndNoPoint(): void
    {
        $this->deliverWith($this->cart, $this->fan);

        // The buyer's request is no front controller here: PrestaShop 9 does not refuse it.
        $row = self::deliveryRow((int) $this->placeOrder($this->cart)->id);

        self::assertNotNull($row);
        self::assertSame(['dlo_fan', 'pickup_point', 'fancourier', ''], [$row['option_id'], $row['kind'], $row['carriers'], $row['point_ref']]);
    }

    public function testAnOrderOfAnotherCarrierHasNoRow(): void
    {
        $carrierId = (int) \Db::getInstance()->getValue(
            'SELECT `id_carrier` FROM `' . _DB_PREFIX_ . "carrier` WHERE `deleted` = 0 AND `active` = 1 AND `is_module` = 0 AND `external_module_name` = '' ORDER BY `id_carrier`",
            false
        );
        if ($carrierId <= 0) {
            self::markTestSkipped('The shop has no carrier of its own.');
        }
        $this->deliverWith($this->cart, new \Carrier($carrierId));

        $order = $this->placeOrder($this->cart);

        self::assertSame($carrierId, (int) $order->id_carrier);
        self::assertNull(self::deliveryRow((int) $order->id));
    }

    public function testAnOrderPlacedInTheBackOfficeKeepsThePoint(): void
    {
        $this->choose($this->cart, 'dlo_box');
        $this->deliverWith($this->cart, $this->sameday);
        $kernel = $GLOBALS['kernel'];
        self::assertInstanceOf(\Symfony\Component\HttpKernel\KernelInterface::class, $kernel);
        $bus = $kernel->getContainer()->get('prestashop.core.command_bus');
        self::assertInstanceOf(\PrestaShop\PrestaShop\Core\CommandBus\CommandBusInterface::class, $bus);

        try {
            $bus->handle(new AddOrderFromBackOfficeCommand((int) $this->cart->id, 1, '', TestOrders::PAYMENT_MODULE, (int) \Configuration::get('PS_OS_BANKWIRE')));
        } finally {
            $ids = $this->adoptOrders($this->cart);
        }

        self::assertCount(1, $ids);
        $row = self::deliveryRow($ids[0]);
        self::assertNotNull($row);
        self::assertSame(['dlo_box', 'sameday:RO:7845'], [$row['option_id'], $row['point_ref']]);
    }
}
