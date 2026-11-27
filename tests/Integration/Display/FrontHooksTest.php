<?php

namespace Connectato\PrestaShop\Tests\Integration\Display;

use Connectato\PrestaShop\Carriers\CarrierObjects;
use Connectato\PrestaShop\Carriers\DeliveryOptions;
use Connectato\PrestaShop\Tests\Support\Display\DisplayTestCase;
use Connectato\PrestaShop\Tests\Support\FakeTransport;

/**
 * What the buyer sees of the delivery, through PrestaShop's own hook calls
 * (the order confirmation's `displayOrderConfirmation`, the account's and
 * the guest tracking's `displayOrderDetail`, each passing the order) and
 * the module's template.
 */
final class FrontHooksTest extends DisplayTestCase
{
    public function testTheConfirmationShowsTheOptionAndThePickupPoint(): void
    {
        $order = $this->orderOn(self::PICKUP, self::POINT);

        $html = $this->hook('displayOrderConfirmation', $order);

        self::assertStringContainsString('id="connectato-delivery"', $html);
        self::assertStringContainsString('<p>Easybox &amp; FANbox</p>', $html);
        self::assertStringContainsString('Pickup point', $html);
        self::assertStringContainsString('FANbox Pitar Mos 2-4', $html);
        self::assertStringContainsString('Str. Pitar Mos 2-4, 010451 București', $html);
    }

    public function testTheAccountsOrderShowsTheSame(): void
    {
        $order = $this->orderOn(self::PICKUP, self::POINT);

        $html = $this->hook('displayOrderDetail', $order);

        self::assertStringContainsString('<p>Easybox &amp; FANbox</p>', $html);
        self::assertStringContainsString('Str. Pitar Mos 2-4, 010451 București', $html);
    }

    public function testADoorDeliveryShowsTheOptionOnly(): void
    {
        $order = $this->orderOn(self::DOOR);

        $html = $this->hook('displayOrderConfirmation', $order);

        self::assertStringContainsString('<p>Curier la ușă</p>', $html);
        self::assertStringNotContainsString('Pickup point', $html);
    }

    public function testAPickupOptionWithoutAPointShowsTheOptionOnly(): void
    {
        $order = $this->orderOn(self::PICKUP);

        $html = $this->hook('displayOrderDetail', $order);

        self::assertStringContainsString('<p>Easybox &amp; FANbox</p>', $html);
        self::assertStringNotContainsString('Pickup point', $html);
    }

    public function testAPointNameIsEscaped(): void
    {
        $order = $this->orderOn(self::PICKUP, ['name' => 'Box "Gara" & Co'] + self::POINT);

        $html = $this->hook('displayOrderConfirmation', $order);

        self::assertStringContainsString('Box &quot;Gara&quot; &amp; Co', $html);
    }

    public function testAnOptionNoLongerListedShowsTheNameItsCarrierHad(): void
    {
        $order = $this->orderOn(self::PICKUP, self::POINT);
        $this->sync(new FakeTransport($this->optionsAnswer([$this->option(self::DOOR, 'Curier la ușă')])))->sync($this->shopId());
        $this->module->service(DeliveryOptions::class)->forget();

        $html = $this->hook('displayOrderDetail', $order);

        $carrier = (new CarrierObjects())->find((int) $order->id_carrier);
        self::assertNotNull($carrier);
        self::assertTrue((bool) $carrier->deleted, 'The order keeps its carrier, marked deleted.');
        self::assertStringContainsString('<p>' . htmlspecialchars((string) $carrier->name, ENT_QUOTES, 'UTF-8') . '</p>', $html);
        self::assertStringContainsString('FANbox Pitar Mos 2-4', $html);
    }

    public function testNothingForAnOrderNotDeliveredThroughConnectato(): void
    {
        $order = $this->orders->place($this->shopId(), (int) \Configuration::get('PS_OS_BANKWIRE'));

        self::assertStringNotContainsString('connectato-delivery', $this->hook('displayOrderConfirmation', $order));
        self::assertStringNotContainsString('connectato-delivery', $this->hook('displayOrderDetail', $order));
    }

    /**
     * @param string $hook
     *
     * @return string
     */
    private function hook($hook, \Order $order)
    {
        $html = \Hook::exec($hook, ['order' => $order]);
        self::assertIsString($html);

        return $html;
    }
}
