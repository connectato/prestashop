<?php

namespace Connectato\PrestaShop\Tests\Integration\Events;

use Connectato\PrestaShop\Connection\Connection;
use Connectato\PrestaShop\Connection\ShopSettings;
use Connectato\PrestaShop\Events\FlushAtShutdown;
use Connectato\PrestaShop\Events\OrderEvent;
use Connectato\PrestaShop\Events\Outbox;
use Connectato\PrestaShop\Tests\Support\Events\TestOrders;
use Connectato\PrestaShop\Tests\Support\IntegrationTestCase;

/**
 * The module's hooks as PrestaShop calls them: real orders placed and
 * changed through PrestaShop's own classes, the events read from the
 * outbox (sent only after the request, never here).
 */
final class OrderHooksTest extends IntegrationTestCase
{
    /** @var TestOrders */
    private $orders;

    /** @var Outbox */
    private $outbox;

    protected function setUp(): void
    {
        parent::setUp();
        (new ShopSettings())->saveConnection($this->shopId(), new Connection('store-uuid', 'https://api.test/webhooks/store-uuid', 'whsec_c2VjcmV0'));
        $this->orders = new TestOrders();
        $this->outbox = new Outbox();
    }

    protected function tearDown(): void
    {
        $this->orders->cleanUp();
        parent::tearDown();
    }

    public function testANewOrderIsOneEventWhateverItsFirstMomentsChange(): void
    {
        // Paid at once: its first status, its invoice and the carrier row's invoice are written in the same request.
        $order = $this->orders->place($this->shopId(), (int) \Configuration::get('PS_OS_PAYMENT'));

        self::assertSame([[OrderEvent::CREATED, OrderEvent::WAITING, 0]], $this->events((int) $order->id));
        self::assertGreaterThanOrEqual(FlushAtShutdown::AFTER_EVENT, $this->module->service(FlushAtShutdown::class)->scheduled());
    }

    public function testAStatusChangeIsOneOrderUpdated(): void
    {
        $order = $this->orders->place($this->shopId(), (int) \Configuration::get('PS_OS_BANKWIRE'));
        $this->markSent((int) $order->id);

        // Paid: the invoice made on the way updates the carrier row too, which is no shipping change.
        $order->setCurrentState((int) \Configuration::get('PS_OS_PAYMENT'), 1);
        $order->setCurrentState((int) \Configuration::get('PS_OS_PREPARATION'), 1);

        self::assertSame([[OrderEvent::UPDATED, OrderEvent::WAITING, 0]], $this->waiting((int) $order->id));
    }

    public function testAnyOtherChangeOfTheOrderIsOrderUpdated(): void
    {
        $order = $this->orders->place($this->shopId(), (int) \Configuration::get('PS_OS_BANKWIRE'));
        $this->markSent((int) $order->id);

        $order->gift_message = 'A change made in the back office';
        self::assertTrue($order->update());

        self::assertSame([[OrderEvent::UPDATED, OrderEvent::WAITING, 0]], $this->waiting((int) $order->id));
    }

    public function testATrackingNumberAddedOrChangedIsAShippingChange(): void
    {
        $order = $this->orders->place($this->shopId(), (int) \Configuration::get('PS_OS_BANKWIRE'));
        $this->markSent((int) $order->id);
        $orderCarrierId = $order->getIdOrderCarrier();
        self::assertIsNumeric($orderCarrierId);
        $orderCarrier = new \OrderCarrier((int) $orderCarrierId);

        $orderCarrier->tracking_number = 'AWB100';
        self::assertTrue($orderCarrier->update());
        self::assertSame([[OrderEvent::SHIPPING_CHANGED, OrderEvent::WAITING, 0]], $this->waiting((int) $order->id));
        $this->markSent((int) $order->id);

        $orderCarrier->weight = 2.5;
        self::assertTrue($orderCarrier->update());
        self::assertSame([], $this->waiting((int) $order->id), 'A weight is no shipping change.');

        $orderCarrier->tracking_number = 'AWB200';
        self::assertTrue($orderCarrier->update());
        self::assertSame([[OrderEvent::SHIPPING_CHANGED, OrderEvent::WAITING, 0]], $this->waiting((int) $order->id));
    }

    public function testATrackingNumberThroughTheWebserviceWayIsAShippingChange(): void
    {
        $order = $this->orders->place($this->shopId(), (int) \Configuration::get('PS_OS_BANKWIRE'));
        $this->markSent((int) $order->id);

        self::assertTrue($order->setWsShippingNumber('AWB300'));

        self::assertSame([[OrderEvent::SHIPPING_CHANGED, OrderEvent::WAITING, 0]], $this->waiting((int) $order->id));
    }

    public function testNothingIsRecordedForAShopNotConnected(): void
    {
        (new ShopSettings())->forgetConnection($this->shopId());

        $order = $this->orders->place($this->shopId(), (int) \Configuration::get('PS_OS_PAYMENT'));
        $order->setCurrentState((int) \Configuration::get('PS_OS_PREPARATION'), 1);

        self::assertSame([], $this->events((int) $order->id));
    }

    /**
     * @param int $orderId
     *
     * @return list<array{0: string, 1: string, 2: int}>
     */
    private function events($orderId)
    {
        $events = [];
        foreach ($this->outbox->ofOrder($this->shopId(), $orderId) as $event) {
            $events[] = [$event->type(), $event->state(), $event->attempts()];
        }

        return $events;
    }

    /**
     * @param int $orderId
     *
     * @return list<array{0: string, 1: string, 2: int}>
     */
    private function waiting($orderId)
    {
        return array_values(array_filter($this->events($orderId), static function (array $event) {
            return $event[1] === OrderEvent::WAITING;
        }));
    }

    /**
     * As a round would leave them: the order's events sent.
     *
     * @param int $orderId
     *
     * @return void
     */
    private function markSent($orderId)
    {
        \Db::getInstance()->execute('UPDATE `' . _DB_PREFIX_ . Outbox::TABLE . '` SET `state` = \'' . OrderEvent::SENT . '\', `waiting_key` = NULL'
            . ' WHERE `id_order` = ' . (int) $orderId);
    }
}
