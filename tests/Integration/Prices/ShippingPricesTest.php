<?php

namespace Connectato\PrestaShop\Tests\Integration\Prices;

use Connectato\PrestaShop\Api\Response;
use Connectato\PrestaShop\Carriers\CarrierMap;
use Connectato\PrestaShop\Prices\CartQuote;
use Connectato\PrestaShop\Prices\CartQuotes;
use Connectato\PrestaShop\Prices\QuoteRequests;
use Connectato\PrestaShop\Tests\Support\FakeTransport;
use Connectato\PrestaShop\Tests\Support\PricesTestCase;

/**
 * The carrier contract as PrestaShop's own checkout asks it: the cost of
 * each carrier and the carriers offered, through Cart.
 */
final class ShippingPricesTest extends PricesTestCase
{
    /** @var \Cart */
    private $cart;

    /** @var \CarrierCore */
    private $door;

    /** @var \CarrierCore */
    private $box;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connect();
        $this->sync(new FakeTransport($this->optionsAnswer([
            $this->option('dlo_door', 'Door', 'address', '15.00'),
            $this->option('dlo_box', 'Box', 'pickup_point', null),
        ])))->sync($this->shopId());
        $this->door = $this->carrierOf('dlo_door');
        $this->box = $this->carrierOf('dlo_box');

        list($customer, $address) = $this->customer();
        $this->cart = $this->cart([(int) $this->product()->id => 2], $customer, $address);
    }

    public function testChargesTheQuotedAmountAndHidesTheOptionsTheQuoteDoesNotOffer(): void
    {
        $this->refresher(new FakeTransport($this->quoteAnswer(['dlo_door' => '12.49'])))->refresh($this->cart, time());

        self::assertSame(12.49, $this->shippingCost($this->cart, $this->door));
        self::assertSame(12.49, $this->shippingCost($this->cart, $this->door, false));
        self::assertFalse($this->shippingCost($this->cart, $this->box));

        $offered = $this->offered($this->cart);
        self::assertContains((int) $this->door->id, $offered);
        self::assertNotContains((int) $this->box->id, $offered);
    }

    public function testOffersEveryOptionTheQuoteOffersAtTheCheckout(): void
    {
        $this->refresher(new FakeTransport($this->quoteAnswer(['dlo_door' => '12.49', 'dlo_box' => '0.00'])))->refresh($this->cart, time());

        $offered = $this->offered($this->cart);
        self::assertContains((int) $this->door->id, $offered);
        self::assertContains((int) $this->box->id, $offered);
        self::assertSame(0.0, $this->shippingCost($this->cart, $this->box));
    }

    public function testTheBuyerPaysConnectatosAmountWhateverTaxTheCarrierHasAndTheOrderKeepsItsVat(): void
    {
        $group = $this->taxGroupForRomania(19.0);
        $this->door->setTaxRulesGroup((int) $group->id, true);

        $this->refresher(new FakeTransport($this->quoteAnswer(['dlo_door' => '23.80'])))->refresh($this->cart, time());
        self::assertSame(23.80, $this->shippingCost($this->cart, $this->door));
        self::assertSame(20.00, $this->shippingCost($this->cart, $this->door, false));

        $this->cart->updateQty(1, self::firstProduct($this->cart));
        $this->refresher(new FakeTransport($this->quoteAnswer(['dlo_door' => '15.99'])))->refresh($this->cart, time());
        self::assertSame(15.99, $this->shippingCost($this->cart, $this->door));
        self::assertSame(13.44, $this->shippingCost($this->cart, $this->door, false));
    }

    public function testTheBuyerPaysConnectatosAmountOnceTheShopsFreeShippingThresholdIsReached(): void
    {
        $group = $this->taxGroupForRomania(19.0);
        $this->door->setTaxRulesGroup((int) $group->id, true);
        $this->refresher(new FakeTransport($this->quoteAnswer(['dlo_door' => '23.80'])))->refresh($this->cart, time());

        // Either threshold, reached by any cart: PrestaShop 8 then adds no tax to the module's price, 9 does.
        foreach (['PS_SHIPPING_FREE_PRICE' => '1', 'PS_SHIPPING_FREE_WEIGHT' => '0.001'] as $key => $value) {
            $before = \Configuration::get($key);
            \Configuration::updateValue($key, $value);
            \Cache::clean('*');

            try {
                self::assertSame(23.80, $this->shippingCost($this->cart, $this->door), $key);
            } finally {
                \Configuration::updateValue($key, $before);
                \Cache::clean('*');
            }
        }
    }

    public function testLeavesTheTaxToPrestaShopWhenTaxesAreOffOrFollowTheProducts(): void
    {
        $group = $this->taxGroupForRomania(19.0);
        $this->door->setTaxRulesGroup((int) $group->id, true);
        $this->refresher(new FakeTransport($this->quoteAnswer(['dlo_door' => '23.80'])))->refresh($this->cart, time());

        foreach (['PS_TAX' => '0', 'PS_ATCP_SHIPWRAP' => '1'] as $key => $value) {
            $before = \Configuration::get($key);
            \Configuration::updateValue($key, $value);

            try {
                self::assertSame(23.80, $this->shippingCost($this->cart, $this->door), $key);
            } finally {
                \Configuration::updateValue($key, $before);
            }
        }
    }

    public function testTakesTheFallbackWhenConnectatoDidNotAnswerAndHidesAnOptionWithout(): void
    {
        $this->refresher(new FakeTransport(new Response(0, '')))->refresh($this->cart, time());

        self::assertSame(15.0, $this->shippingCost($this->cart, $this->door));
        self::assertFalse($this->shippingCost($this->cart, $this->box));
    }

    public function testTakesTheFallbackForACartChangedSinceItsQuote(): void
    {
        $this->refresher(new FakeTransport($this->quoteAnswer(['dlo_door' => '9.00', 'dlo_box' => '4.00'])))->refresh($this->cart, time());

        $this->cart->updateQty(3, self::firstProduct($this->cart));

        self::assertSame(15.0, $this->shippingCost($this->cart, $this->door));
        self::assertFalse($this->shippingCost($this->cart, $this->box));
    }

    public function testTakesNoFallbackInAnotherCurrency(): void
    {
        $this->sync(new FakeTransport($this->optionsAnswer([$this->option('dlo_door', 'Door', 'address', '15.00', 'RON')])))->sync($this->shopId());

        self::assertFalse($this->shippingCost($this->cart, $this->door));
    }

    public function testHidesEveryCarrierOfAShopNotConnected(): void
    {
        (new CartQuotes())->save((int) $this->cart->id, $this->shopId(), CartQuote::answered((new QuoteRequests())->of($this->cart)->hash(), ['dlo_door' => '9.00'], time()), time());
        self::assertSame(9.0, $this->shippingCost($this->cart, $this->door));

        foreach (['CONNECTATO_STORE_ID', 'CONNECTATO_SIGNING_SECRET'] as $key) {
            \Configuration::updateValue($key, '', false, null, $this->shopId());
        }

        self::assertFalse($this->shippingCost($this->cart, $this->door));
    }

    public function testHidesACarrierOfAnotherShopsOption(): void
    {
        \Db::getInstance()->update(CarrierMap::TABLE, ['id_shop' => $this->shopId() + 1000], '`option_id` = \'dlo_door\' AND `id_shop` = ' . $this->shopId());

        try {
            self::assertFalse($this->shippingCost($this->cart, $this->door));
        } finally {
            \Db::getInstance()->update(CarrierMap::TABLE, ['id_shop' => $this->shopId()], '`option_id` = \'dlo_door\' AND `id_shop` = ' . ($this->shopId() + 1000));
        }
    }

    public function testPricesNoCarrierThatIsNotTheModules(): void
    {
        $this->refresher(new FakeTransport($this->quoteAnswer(['dlo_door' => '9.00'])))->refresh($this->cart, time());
        $this->forgetWhatThisProcessKeeps();

        $this->module->id_carrier = (int) $this->door->id;
        self::assertSame(9.0, $this->module->getOrderShippingCost($this->cart, 3.0));
        self::assertSame(9.0, $this->module->getOrderShippingCostExternal($this->cart));

        foreach ([1, 999999] as $carrierId) {
            $this->module->id_carrier = $carrierId;
            self::assertFalse($this->module->getOrderShippingCost($this->cart, 3.0), 'carrier ' . $carrierId);
        }
    }

    /**
     * @param float $rate
     *
     * @return \TaxRulesGroup
     */
    private function taxGroupForRomania($rate)
    {
        $tax = new \Tax();
        $names = [];
        foreach (self::languages() as $languageId) {
            $names[$languageId] = 'Connectato test VAT';
        }
        $tax->name = $names;
        $tax->rate = $rate;
        $tax->active = true;
        self::assertTrue((bool) $tax->add());
        $this->made($tax);

        $group = new \TaxRulesGroup();
        $group->name = 'Connectato test VAT';
        $group->active = true;
        self::assertTrue((bool) $group->add());
        $this->made($group);

        $rule = new \TaxRule();
        $rule->id_tax_rules_group = (int) $group->id;
        $rule->id_country = self::country('RO');
        $rule->id_tax = (int) $tax->id;
        $rule->behavior = 0;
        $rule->zipcode_from = '0';
        $rule->zipcode_to = '0';
        self::assertTrue((bool) $rule->add());
        $this->made($rule);

        return $group;
    }
}
