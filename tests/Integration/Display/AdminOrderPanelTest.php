<?php

namespace Connectato\PrestaShop\Tests\Integration\Display;

use Connectato\PrestaShop\Admin\ActionToken;
use Connectato\PrestaShop\Carriers\DeliveryOptions;
use Connectato\PrestaShop\Carriers\PickupMaps;
use Connectato\PrestaShop\Connection\ShopSettings;
use Connectato\PrestaShop\Tests\Support\Display\DisplayTestCase;
use Connectato\PrestaShop\Tests\Support\Display\TestEmployees;
use Connectato\PrestaShop\Tests\Support\FakeTransport;

/**
 * The delivery panel on the order's back office page, as the order page
 * asks it (`displayAdminOrderMain` with `id_order`), for the employee in
 * the context.
 */
final class AdminOrderPanelTest extends DisplayTestCase
{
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

    public function testShowsTheOptionThePointAndTheMapToChangeIt(): void
    {
        $order = $this->orderOn(self::PICKUP, self::POINT);

        $html = $this->panel($order);

        self::assertStringContainsString('Delivery through Connectato', $html);
        self::assertStringContainsString('Easybox &amp; FANbox', $html);
        self::assertStringContainsString('Couriers: Sameday, FAN Courier', $html);
        self::assertStringContainsString('FANbox Pitar Mos 2-4<br>', $html);
        self::assertStringContainsString('Str. Pitar Mos 2-4, 010451 București<br>', $html);
        self::assertStringContainsString('FAN Courier, F1234', $html);

        $map = $this->element('pickup-point-map', $html);
        self::assertSame('pk_test', $map->getAttribute('key'));
        self::assertSame(self::PICKUP, $map->getAttribute('option'));
        self::assertSame('fancourier:RO:F1234', $map->getAttribute('point'));
        self::assertSame('București', $map->getAttribute('near'));
        self::assertSame('en', $map->getAttribute('locale'));
        self::assertStringContainsString('<script src="https://connectato.test/widget/v1/pickup-map.js" defer></script>', $html);
        self::assertSame(1, preg_match('#<script src="[^"]*/modules/connectato/views/js/order-delivery\.js\?v=[0-9.]+" defer></script>#', $html));

        $panel = $this->element('div', $html);
        self::assertSame((string) $order->id, $panel->getAttribute('data-order'));
        self::assertSame('fancourier:RO:F1234', $panel->getAttribute('data-point'));
        self::assertSame((new ActionToken())->forEmployee(1), $panel->getAttribute('data-token'));
    }

    public function testThePointsCarrierShowsByItsNameWhenTheOptionShipsThroughAnAggregator(): void
    {
        // Through Woot: the option's courier is the account, the point is Sameday's.
        $woot = $this->option('dlo_woot', 'Easybox prin Woot', 'pickup_point', '11.00');
        $woot['couriers'] = [['code' => 'woot', 'name' => 'Woot', 'logo' => null]];
        $woot['point_carriers'] = [['code' => 'sameday', 'name' => 'Sameday', 'logo' => null]];
        $this->sync(new FakeTransport($this->optionsAnswer([$woot], ['key' => 'pk_test', 'script' => 'https://connectato.test/widget/v1/pickup-map.js'])))->sync($this->shopId());
        $this->module->service(DeliveryOptions::class)->forget();

        $html = $this->panel($this->orderOn('dlo_woot', [
            'ref' => 'sameday:RO:7845',
            'carrier' => 'sameday',
            'carrier_point_id' => '7845',
            'type' => 'locker',
            'name' => 'easybox Piata Unirii',
            'address' => 'Piata Unirii 1',
            'city' => 'Cluj-Napoca',
            'postal_code' => '400001',
            'country_code' => 'RO',
        ]));

        self::assertStringContainsString('Couriers: Woot', $html);
        self::assertStringContainsString('Sameday, 7845', $html);
    }

    public function testAPickupOptionWithoutAPointOpensTheMapOnTheDeliveryAddressTown(): void
    {
        $order = $this->orderOn(self::PICKUP);
        $address = new \Address((int) $order->id_address_delivery);

        $html = $this->panel($order);

        self::assertStringContainsString('No pickup point is chosen.', $html);
        $map = $this->element('pickup-point-map', $html);
        self::assertSame('', $map->getAttribute('point'));
        self::assertSame((string) $address->city, $map->getAttribute('near'));
    }

    public function testAnEmployeeWhoMayNotEditOrdersSeesThePointWithoutTheMap(): void
    {
        $order = $this->orderOn(self::PICKUP, self::POINT);
        $this->context()->employee = $this->employees->make($this->shopId(), false);

        $html = $this->panel($order);

        self::assertStringContainsString('FANbox Pitar Mos 2-4', $html);
        self::assertStringNotContainsString('<pickup-point-map', $html);
        self::assertStringNotContainsString('data-url', $html);
        self::assertStringNotContainsString('data-token', $html);
    }

    public function testAnEmployeeWhoMayEditOrdersGetsTheMap(): void
    {
        $order = $this->orderOn(self::PICKUP, self::POINT);
        $employee = $this->employees->make($this->shopId(), true);
        $this->context()->employee = $employee;

        $html = $this->panel($order);

        self::assertStringContainsString('<pickup-point-map', $html);
        self::assertSame((new ActionToken())->forEmployee((int) $employee->id), $this->element('div', $html)->getAttribute('data-token'));
    }

    public function testSaysWhyThePointCannotBeChanged(): void
    {
        $order = $this->orderOn(self::PICKUP, self::POINT);

        (new PickupMaps())->forget($this->shopId());
        $this->assertCannotChange('The pickup point map is not available: the point cannot be changed here.', $this->panel($order));

        (new ShopSettings())->forgetConnection($this->shopId());
        $this->assertCannotChange('The shop is not connected to Connectato: the point cannot be changed here.', $this->panel($order));

        $this->connect();
        $this->sync(new FakeTransport($this->optionsAnswer([$this->option(self::DOOR, 'Curier la ușă')])))->sync($this->shopId());
        $this->module->service(DeliveryOptions::class)->forget();
        $this->assertCannotChange('The delivery option is no longer in Connectato: the point cannot be changed here.', $this->panel($order));
    }

    public function testADoorDeliveryShowsTheOptionOnly(): void
    {
        $order = $this->orderOn(self::DOOR);

        $html = $this->panel($order);

        self::assertStringContainsString('Curier la ușă', $html);
        self::assertStringNotContainsString('Pickup point', $html);
        self::assertStringNotContainsString('<pickup-point-map', $html);
    }

    public function testNothingForAnOrderNotDeliveredThroughConnectato(): void
    {
        $order = $this->orders->place($this->shopId(), (int) \Configuration::get('PS_OS_BANKWIRE'));

        self::assertSame('', trim($this->panel($order)));
    }

    /**
     * @return string
     */
    private function panel(\Order $order)
    {
        $html = \Hook::exec('displayAdminOrderMain', ['id_order' => (int) $order->id]);
        self::assertIsString($html);

        return $html;
    }

    /**
     * @param string $text
     * @param string $html
     *
     * @return void
     */
    private function assertCannotChange($text, $html)
    {
        self::assertStringContainsString('FANbox Pitar Mos 2-4', $html);
        self::assertStringContainsString($text, $html);
        self::assertStringNotContainsString('<pickup-point-map', $html);
    }

    /**
     * @param string $tag
     * @param string $html
     *
     * @return \DOMElement the first such element
     */
    private function element($tag, $html)
    {
        $document = new \DOMDocument();
        $errors = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();
        libxml_use_internal_errors($errors);

        $element = $document->getElementsByTagName($tag)->item(0);
        self::assertInstanceOf(\DOMElement::class, $element, 'No ' . $tag);

        return $element;
    }

    /**
     * @return \Context
     */
    private function context()
    {
        $context = \Context::getContext();
        self::assertNotNull($context);

        return $context;
    }
}
