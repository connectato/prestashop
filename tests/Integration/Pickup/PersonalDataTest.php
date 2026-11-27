<?php

namespace Connectato\PrestaShop\Tests\Integration\Pickup;

use Connectato\PrestaShop\Pickup\CartChoices;
use Connectato\PrestaShop\Pickup\LastPoints;
use Connectato\PrestaShop\Pickup\Texts;
use Connectato\PrestaShop\Tests\Support\Pickup\PickupTestCase;

/**
 * A customer's personal data as PrestaShop's GDPR module (psgdpr) gathers
 * and deletes it, through its own methods: what the module keeps about
 * them (their last point, their carts' choices, their orders' points) is
 * exported; their last point and carts' choices are deleted, nothing of
 * another customer, nothing of PrestaShop's.
 */
final class PersonalDataTest extends PickupTestCase
{
    /** @var \Module */
    private $gdpr;

    protected function setUp(): void
    {
        parent::setUp();

        $gdpr = \Module::getInstanceByName('psgdpr');
        if (!$gdpr instanceof \Module || !\Module::isEnabled('psgdpr')) {
            self::markTestSkipped('The shop has no psgdpr.');
        }
        $this->gdpr = $gdpr;

        // psgdpr asks every module; some read their services from the page's controller (productcomments on 8).
        $context = \Context::getContext();
        self::assertNotNull($context);
        $context->controller = new class extends \FrontController {
            public function __construct()
            {
                $this->container = $this->buildContainer();
            }
        };
    }

    public function testExportsWhatTheModuleKeepsAboutTheCustomer(): void
    {
        $this->choose($this->cart, 'dlo_box');
        $this->deliverWith($this->cart, $this->sameday);
        $order = $this->placeOrder($this->cart);
        $this->choose($this->buyerCart($this->customer, $this->address), 'dlo_fan', $this->point(['ref' => 'fancourier:RO:F1', 'carrier' => 'fancourier', 'carrier_point_id' => 'F1']));

        $exported = $this->exported($this->customer);

        self::assertIsArray($exported);
        $kept = [];
        foreach ($exported as $row) {
            self::assertIsObject($row);
            $row = (array) $row;
            foreach ($row as $value) {
                self::assertTrue(is_scalar($value), 'flat rows, as psgdpr lists them');
            }
            $kept[] = [$row['kept'], $row['point_ref']];
        }
        self::assertSame([
            ['last_point', 'sameday:RO:7845'],
            ['cart_choice', 'sameday:RO:7845'],
            ['cart_choice', 'fancourier:RO:F1'],
            ['order_point', 'sameday:RO:7845'],
        ], $kept);
        self::assertNotNull(self::deliveryRow((int) $order->id));
    }

    public function testSaysSoWhenItKeepsNothing(): void
    {
        self::assertSame((new Texts())->nothingKept(), $this->exported($this->customer));
    }

    public function testDeletesTheCustomersLastPointAndChoicesOnly(): void
    {
        $this->choose($this->cart, 'dlo_box');
        (new LastPoints())->remember((int) $this->customer->id, 'sameday:RO:7845');
        list($other, $address) = $this->customer();
        $otherCart = $this->buyerCart($other, $address);
        $this->choose($otherCart, 'dlo_box');
        (new LastPoints())->remember((int) $other->id, 'sameday:RO:1');

        $deleteFromModules = new \ReflectionMethod($this->gdpr, 'deleteDataFromModules');
        $deleteFromModules->invoke($this->gdpr, $this->customer);

        self::assertNull((new CartChoices())->of((int) $this->cart->id, 'dlo_box'));
        self::assertNull((new LastPoints())->of((int) $this->customer->id));
        self::assertNotNull((new CartChoices())->of((int) $otherCart->id, 'dlo_box'), 'another customer\'s');
        self::assertSame('sameday:RO:1', (new LastPoints())->of((int) $other->id));
        self::assertTrue(\Validate::isLoadedObject(new \Customer((int) $this->customer->id)), 'PrestaShop\'s own data stays to psgdpr');
    }

    public function testAnEmailNamesEveryAccountOfIt(): void
    {
        $this->choose($this->cart, 'dlo_box');

        $deleteFromModules = new \ReflectionMethod($this->gdpr, 'deleteDataFromModules');
        $deleteFromModules->invoke($this->gdpr, ['email' => $this->customer->email]);

        self::assertNull((new CartChoices())->of((int) $this->cart->id, 'dlo_box'));
    }

    /**
     * psgdpr's gathering of the modules' data, under each module's name.
     *
     * @return mixed what the module answered, decoded as psgdpr decodes it
     */
    private function exported(\Customer $customer)
    {
        $fromModules = new \ReflectionMethod($this->gdpr, 'getCustomerDataFromModules');
        $data = $fromModules->invoke($this->gdpr, $customer);
        self::assertIsArray($data);
        self::assertArrayHasKey($this->module->displayName, $data);

        return $data[$this->module->displayName];
    }
}
