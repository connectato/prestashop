<?php

namespace Connectato\PrestaShop\Tests\Integration\Display;

use Connectato\PrestaShop\Admin\ActionToken;
use Connectato\PrestaShop\Connection\ShopSettings;
use Connectato\PrestaShop\Display\Admin\PointChange;
use Connectato\PrestaShop\Display\Admin\PointChangeResult;
use Connectato\PrestaShop\Events\OrderEvent;
use Connectato\PrestaShop\Events\Outbox;
use Connectato\PrestaShop\Tests\Support\Display\DisplayTestCase;
use Connectato\PrestaShop\Tests\Support\Display\TestEmployees;

/**
 * An employee changes an order's pickup point (the back office map's
 * choice), against real orders and real employees of profiles made for the
 * test: kept on the order's row and an `order.updated` in the outbox, or
 * refused with nothing written and nothing sent.
 */
final class PointChangeTest extends DisplayTestCase
{
    public const NEW_POINT = [
        'ref' => 'sameday:RO:SD-77',
        'carrier' => 'sameday',
        'carrier_point_id' => 'SD-77',
        'type' => 'locker',
        'name' => 'easybox Piața Romană',
        'address' => 'Bd. Magheru 32',
        'city' => 'București',
        'postal_code' => '010336',
        'country_code' => 'RO',
    ];

    /** @var TestEmployees */
    private $employees;

    protected function setUp(): void
    {
        parent::setUp();
        $this->employees = new TestEmployees();
    }

    protected function tearDown(): void
    {
        if ($this->employees !== null) {
            $this->employees->cleanUp();
        }

        parent::tearDown();
    }

    public function testKeepsTheNewPointAndTellsConnectato(): void
    {
        $order = $this->orderOn(self::PICKUP, self::POINT);
        $employee = $this->employees->make($this->shopId(), true);

        $result = $this->change($employee, (int) $order->id, self::NEW_POINT);

        self::assertSame(PointChangeResult::CHANGED, $result->outcome(), $result->message());
        self::assertSame('The pickup point was changed.', $result->message());
        $row = $this->rowOf((int) $order->id);
        self::assertNotNull($row);
        foreach (self::NEW_POINT as $field => $value) {
            self::assertSame($value, $row['point_' . $field], $field);
        }
        self::assertSame(self::PICKUP, $row['option_id']);
        self::assertSame('sameday,fancourier', $row['carriers']);
        self::assertSame(1, $this->updates((int) $order->id));
    }

    public function testGivesAnOrderWithoutARowOneFromItsOption(): void
    {
        $order = $this->orderOn(self::PICKUP, null, false);

        $result = $this->change(new \Employee(1), (int) $order->id, self::NEW_POINT);

        self::assertSame(PointChangeResult::CHANGED, $result->outcome(), $result->message());
        $row = $this->rowOf((int) $order->id);
        self::assertNotNull($row);
        self::assertEquals((int) $order->id_cart, $row['id_cart']);
        self::assertSame(self::PICKUP, $row['option_id']);
        self::assertSame('pickup_point', $row['kind']);
        self::assertSame('sameday,fancourier', $row['carriers']);
        self::assertSame('sameday:RO:SD-77', $row['point_ref']);
        self::assertSame(1, $this->updates((int) $order->id));
    }

    public function testTheSamePointChangesNothing(): void
    {
        $order = $this->orderOn(self::PICKUP, self::POINT);

        $result = $this->change(new \Employee(1), (int) $order->id, self::POINT);

        self::assertSame(PointChangeResult::UNCHANGED, $result->outcome());
        self::assertSame(0, $this->updates((int) $order->id));
    }

    public function testRefusesAnEmployeeWhoMayNotEditOrders(): void
    {
        $order = $this->orderOn(self::PICKUP, self::POINT);
        $employee = $this->employees->make($this->shopId(), false);

        $this->assertRefused('The account may not edit orders.', $this->change($employee, (int) $order->id, self::NEW_POINT), $order);
    }

    public function testRefusesWithoutTheModulesToken(): void
    {
        $order = $this->orderOn(self::PICKUP, self::POINT);
        $employee = new \Employee(1);

        foreach (['', 'forged', (new ActionToken())->forEmployee(2), null, ['array']] as $token) {
            $result = $this->module->service(PointChange::class)->change($employee, (int) $order->id, $token, self::NEW_POINT, time());
            $this->assertRefused('The form expired.', $result, $order);
        }
    }

    public function testRefusesAPointOfACourierTheOptionDoesNotShipThrough(): void
    {
        $order = $this->orderOn(self::PICKUP, self::POINT);
        $point = ['ref' => 'cargus:RO:C9', 'carrier' => 'cargus', 'carrier_point_id' => 'C9'] + self::NEW_POINT;

        $this->assertRefused('The point\'s courier is not one of the option\'s couriers.', $this->change(new \Employee(1), (int) $order->id, $point), $order);
    }

    /**
     * @dataProvider malformedPoints
     *
     * @param mixed $point
     */
    public function testRefusesAPointThatIsNotWhole($point): void
    {
        $order = $this->orderOn(self::PICKUP, self::POINT);

        $this->assertRefused('The point is not valid.', $this->change(new \Employee(1), (int) $order->id, $point), $order);
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public function malformedPoints()
    {
        return [
            'not a point' => ['sameday:RO:SD-77'],
            'no name' => [['name' => ''] + self::NEW_POINT],
            'no type' => [['type' => ' '] + self::NEW_POINT],
            'a field not text' => [['name' => ['easybox']] + self::NEW_POINT],
            'a reference naming another point' => [['ref' => 'sameday:RO:SD-78'] + self::NEW_POINT],
            'a country of three letters' => [['country_code' => 'ROU', 'ref' => 'sameday:ROU:SD-77'] + self::NEW_POINT],
            'markup in the name' => [['name' => '<script>alert(1)</script>'] + self::NEW_POINT],
            'a name longer than its column' => [['name' => str_repeat('a', 256)] + self::NEW_POINT],
        ];
    }

    public function testRefusesADoorDelivery(): void
    {
        $order = $this->orderOn(self::DOOR);

        $this->assertRefused('The order\'s delivery option is not to a pickup point.', $this->change(new \Employee(1), (int) $order->id, self::NEW_POINT), $order);
    }

    public function testRefusesAnOrderNotDeliveredThroughConnectato(): void
    {
        $order = $this->orders->place($this->shopId(), (int) \Configuration::get('PS_OS_BANKWIRE'));

        $this->assertRefused('The order is not delivered through Connectato.', $this->change(new \Employee(1), (int) $order->id, self::NEW_POINT), $order);
    }

    public function testRefusesWhileTheShopIsNotConnected(): void
    {
        $order = $this->orderOn(self::PICKUP, self::POINT);
        (new ShopSettings())->forgetConnection($this->shopId());

        $this->assertRefused('The shop is not connected to Connectato: the point cannot be changed here.', $this->change(new \Employee(1), (int) $order->id, self::NEW_POINT), $order);
    }

    /**
     * @param array<string, mixed>|mixed $point
     * @param int $orderId
     *
     * @return PointChangeResult
     */
    private function change(\Employee $employee, $orderId, $point)
    {
        $token = (new ActionToken())->forEmployee((int) $employee->id);

        return $this->module->service(PointChange::class)->change($employee, $orderId, $token, $point, time());
    }

    /**
     * @param string $message
     *
     * @return void
     */
    private function assertRefused($message, PointChangeResult $result, \Order $order)
    {
        self::assertSame(PointChangeResult::REFUSED, $result->outcome());
        self::assertSame($message, $result->message());
        self::assertSame(0, $this->updates((int) $order->id), 'Nothing is sent.');

        $row = $this->rowOf((int) $order->id);
        if ($row !== null && $row['point_ref'] !== '') {
            self::assertSame(self::POINT['ref'], $row['point_ref'], 'The point is kept.');
        }
    }

    /**
     * @param int $orderId
     *
     * @return int the order's `order.updated` events waiting
     */
    private function updates($orderId)
    {
        return count(array_filter((new Outbox())->ofOrder($this->shopId(), $orderId), static function (OrderEvent $event) {
            return $event->type() === OrderEvent::UPDATED && $event->state() === OrderEvent::WAITING;
        }));
    }
}
