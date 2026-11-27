<?php

namespace Connectato\PrestaShop\Tests\Integration\Pickup;

use Connectato\PrestaShop\Pickup\Texts;
use Connectato\PrestaShop\Tests\Support\Pickup\PickupTestCase;
use PrestaShop\PrestaShop\Adapter\Presenter\Object\ObjectPresenter;
use PrestaShop\PrestaShop\Adapter\Product\PriceFormatter;

/**
 * The checkout's delivery step as PrestaShop's own CheckoutDeliveryStep
 * runs the buyer's "Continue": a pickup option goes on only with a point
 * kept for the cart, the one the form's hidden input shows when it sends
 * one; the reason in the page's errors.
 */
final class DeliveryStepTest extends PickupTestCase
{
    /** @var \FrontController */
    private $controller;

    protected function setUp(): void
    {
        parent::setUp();
        $context = \Context::getContext();
        self::assertNotNull($context);
        $this->controller = $this->frontController();
        $context->controller = $this->controller;
    }

    public function testAPickupOptionWithoutAPointDoesNotGoOn(): void
    {
        self::assertFalse($this->continueWith($this->sameday));
        self::assertSame([(new Texts())->noPoint()], $this->controller->errors);
    }

    public function testAPickupOptionWithItsPointGoesOn(): void
    {
        $this->choose($this->cart, 'dlo_box');

        self::assertTrue($this->continueWith($this->sameday, ['dlo_box' => 'sameday:RO:7845']));
        self::assertTrue($this->continueWith($this->sameday), 'a form without the map\'s input (a checkout module drawing its own)');
        self::assertSame([], $this->controller->errors);
    }

    public function testThePointShownMustBeTheOneKept(): void
    {
        $this->choose($this->cart, 'dlo_box');

        self::assertFalse($this->continueWith($this->sameday, ['dlo_box' => 'sameday:RO:9000']), 'a save still on its way');
        self::assertFalse($this->continueWith($this->sameday, ['dlo_box' => '']), 'the map shows none');
    }

    public function testThePointOfAnotherOptionDoesNotCount(): void
    {
        $this->choose($this->cart, 'dlo_box');

        self::assertFalse($this->continueWith($this->fan));
    }

    public function testADoorOptionNeedsNoPoint(): void
    {
        self::assertTrue($this->continueWith($this->door));
        self::assertSame([], $this->controller->errors);
    }

    /**
     * The buyer's "Continue" on the delivery step with the carrier chosen.
     *
     * @param array<string, string>|null $shown the map's hidden inputs, by option; null when the form has none
     *
     * @return bool whether the step is complete
     */
    private function continueWith(\CarrierCore $carrier, $shown = null)
    {
        $context = \Context::getContext();
        self::assertNotNull($context);
        $translator = $context->getTranslator();
        $session = new \CheckoutSession($context, new \DeliveryOptionsFinder($context, $translator, new ObjectPresenter(), new PriceFormatter()));
        $process = new \CheckoutProcess($context, $session);
        $step = new \CheckoutDeliveryStep($context, $translator);
        $process->addStep($step);
        $step->setReachable(true);

        $request = [
            'delivery_option' => [(int) $this->cart->id_address_delivery => (int) $carrier->id . ','],
            'confirmDeliveryOption' => '1',
        ];
        if ($shown !== null) {
            $request['connectato_pickup_point'] = $shown;
        }

        $this->forgetWhatThisProcessKeeps();
        $step->handleRequest($request);

        return (bool) $step->isComplete();
    }
}
