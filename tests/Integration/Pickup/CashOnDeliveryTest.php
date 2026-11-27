<?php

namespace Connectato\PrestaShop\Tests\Integration\Pickup;

use Connectato\PrestaShop\Pickup\Hook\HideCashOnDelivery;
use Connectato\PrestaShop\Tests\Support\Pickup\PickupTestCase;

/**
 * The payment options as PrestaShop's checkout presents them
 * (PaymentOptionsFinder::present): cash on delivery is not offered when the
 * cart's point does not take cash, as the map says.
 */
final class CashOnDeliveryTest extends PickupTestCase
{
    /** @var bool */
    private $localeSet = false;

    protected function setUp(): void
    {
        parent::setUp();

        if (!\Module::isEnabled(HideCashOnDelivery::CASH_ON_DELIVERY[0])) {
            self::markTestSkipped('The shop has no cash on delivery.');
        }

        // The payment modules print their amounts in the page's locale, which a request has and this process has not.
        $context = \Context::getContext();
        self::assertNotNull($context);
        if ($context->currentLocale === null) {
            $context->currentLocale = \Tools::getContextLocale($context);
            $this->localeSet = true;
        }
    }

    protected function tearDown(): void
    {
        $context = \Context::getContext();
        if ($context !== null && $this->localeSet) {
            $context->currentLocale = null;
        }

        parent::tearDown();
    }

    public function testAPointWithoutCashTakesCashOnDeliveryAway(): void
    {
        $this->choose($this->cart, 'dlo_box', $this->point(['payments' => ['card', 'online']]));
        $this->deliverWith($this->cart, $this->sameday);

        $offered = $this->paymentModules();

        self::assertNotContains('ps_cashondelivery', $offered);
        self::assertContains('ps_wirepayment', $offered);
    }

    public function testAPointTakingCashOrSayingNothingKeepsIt(): void
    {
        $this->deliverWith($this->cart, $this->sameday);

        $this->choose($this->cart, 'dlo_box', $this->point(['payments' => ['cash', 'card']]));
        self::assertContains('ps_cashondelivery', $this->paymentModules(), 'takes cash');

        $this->choose($this->cart, 'dlo_box', $this->point(['payments' => []]));
        self::assertContains('ps_cashondelivery', $this->paymentModules(), 'the map says nothing');
    }

    public function testAnotherOptionsPointDoesNotCount(): void
    {
        $this->choose($this->cart, 'dlo_box', $this->point(['payments' => ['card']]));

        $this->deliverWith($this->cart, $this->door);
        self::assertContains('ps_cashondelivery', $this->paymentModules(), 'to the door');

        $this->deliverWith($this->cart, $this->fan);
        self::assertContains('ps_cashondelivery', $this->paymentModules(), 'a pickup option without a point yet');
    }

    /**
     * @return list<string> the payment modules offered
     */
    private function paymentModules()
    {
        $this->forgetWhatThisProcessKeeps();

        return array_map('strval', array_keys((new \PaymentOptionsFinder())->present()));
    }
}
