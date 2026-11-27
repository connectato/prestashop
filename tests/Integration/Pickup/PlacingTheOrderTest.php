<?php

namespace Connectato\PrestaShop\Tests\Integration\Pickup;

use Connectato\PrestaShop\Pickup\PointMissing;
use Connectato\PrestaShop\Pickup\Texts;
use Connectato\PrestaShop\Tests\Support\Pickup\PickupTestCase;

/**
 * Placing an order to a pickup point without a point, in the buyer's own
 * request before any payment (an offline payment module's front
 * controller): PrestaShop 9 asks the module first (`actionValidateOrderBefore`)
 * and the order is refused; a gateway's return never is;
 * PrestaShop 8 has no such hook, the order is placed and its row names no
 * point (Connectato flags it).
 */
final class PlacingTheOrderTest extends PickupTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $context = \Context::getContext();
        self::assertNotNull($context);
        $context->controller = $this->frontController('module-ps_wirepayment-validation');
    }

    public function testAPickupOrderWithoutAPointIsRefusedWherePrestaShopAsks(): void
    {
        $this->deliverWith($this->cart, $this->sameday);

        if (!self::asksBeforeTheOrder()) {
            $row = self::deliveryRow((int) $this->placeOrder($this->cart)->id);
            self::assertNotNull($row);
            self::assertSame(['dlo_box', ''], [$row['option_id'], $row['point_ref']]);

            return;
        }

        try {
            $this->placeOrder($this->cart);
            self::fail('The order was placed.');
        } catch (PointMissing $refused) {
            self::assertSame((new Texts())->noPoint(), $refused->getMessage());
        }
        self::assertSame([], $this->adoptOrders($this->cart), 'no order');
    }

    public function testAPickupOrderWithItsPointIsPlaced(): void
    {
        $this->choose($this->cart, 'dlo_box');
        $this->deliverWith($this->cart, $this->sameday);

        $row = self::deliveryRow((int) $this->placeOrder($this->cart)->id);

        self::assertNotNull($row);
        self::assertSame('sameday:RO:7845', $row['point_ref']);
    }

    public function testADoorOrderIsPlaced(): void
    {
        $this->deliverWith($this->cart, $this->door);

        self::assertNotNull(self::deliveryRow((int) $this->placeOrder($this->cart)->id));
    }

    public function testAPaymentGatewaysReturnIsNeverRefusedItsPaymentIsTaken(): void
    {
        $context = \Context::getContext();
        self::assertNotNull($context);
        // A gateway's own controller calls validateOrder after the payment was captured.
        $context->controller = $this->frontController('module-stripe_official-validation');
        $this->deliverWith($this->cart, $this->sameday);

        $row = self::deliveryRow((int) $this->placeOrder($this->cart)->id);

        self::assertNotNull($row);
        self::assertSame(['dlo_box', ''], [$row['option_id'], $row['point_ref']]);
    }

    public function testNoBuyersRequestNoRefusal(): void
    {
        $context = \Context::getContext();
        self::assertNotNull($context);
        // The back office, the Webservice, the command line.
        $context->controller = null;
        $this->deliverWith($this->cart, $this->sameday);

        $row = self::deliveryRow((int) $this->placeOrder($this->cart)->id);

        self::assertNotNull($row);
        self::assertSame(['dlo_box', ''], [$row['option_id'], $row['point_ref']]);
    }

    /**
     * @return bool
     */
    private static function asksBeforeTheOrder()
    {
        $source = (string) file_get_contents(_PS_ROOT_DIR_ . '/classes/PaymentModule.php');

        return strpos($source, "'actionValidateOrderBefore'") !== false;
    }
}
