<?php

namespace Connectato\PrestaShop\Tests\Integration\Prices;

use Connectato\PrestaShop\Api\ConnectatoApi;
use Connectato\PrestaShop\Api\Response;
use Connectato\PrestaShop\Api\Signature;
use Connectato\PrestaShop\Api\Transport;
use Connectato\PrestaShop\Carriers\CarrierMap;
use Connectato\PrestaShop\Carriers\DeliveryOptions;
use Connectato\PrestaShop\Carriers\PickupMaps;
use Connectato\PrestaShop\Carriers\Rows;
use Connectato\PrestaShop\Connection\ShopSettings;
use Connectato\PrestaShop\Prices\CartQuote;
use Connectato\PrestaShop\Prices\CartQuotes;
use Connectato\PrestaShop\Prices\QuoteRefresher;
use Connectato\PrestaShop\Prices\QuoteRequests;
use Connectato\PrestaShop\Support\Endpoints;
use Connectato\PrestaShop\Tests\Support\FakeTransport;
use Connectato\PrestaShop\Tests\Support\PricesTestCase;

final class QuoteRefresherTest extends PricesTestCase
{
    public const NOW = 1800000000;

    /** @var \Product */
    private $product;

    /** @var \Customer */
    private $customer;

    /** @var \Address */
    private $address;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connect();
        $this->sync(new FakeTransport($this->optionsAnswer([$this->option('dlo_door', 'Door')])))->sync($this->shopId());
        $this->product = $this->product(50.0, 1.5, 'SKU-1');
        list($this->customer, $this->address) = $this->customer();
    }

    public function testAsksEveryOptionsPriceForTheCartInOneSignedCall(): void
    {
        $cart = $this->cart([(int) $this->product->id => 2, (int) $this->product(9.9, 0.0, '', true)->id => 1], $this->customer, $this->address);
        $transport = new FakeTransport($this->quoteAnswer(['dlo_door' => '12.49']));

        self::assertTrue($this->refresher($transport)->refresh($cart, self::NOW));

        self::assertSame(1, self::sent($transport));
        $request = $transport->requests[0];
        self::assertSame('POST', $request['method']);
        self::assertSame('https://api.test/plugin/v1/delivery-options/quote', $request['url']);
        self::assertSame('store-uuid', $request['headers'][ConnectatoApi::STORE_HEADER]);
        self::assertSame('application/json', $request['headers']['Content-Type']);
        self::assertTrue(Signature::verify(self::SECRET, $request['headers']['webhook-id'], $request['headers']['webhook-timestamp'], $request['body'], $request['headers']['webhook-signature'], time()));

        self::assertSame([
            'currency' => 'EUR',
            'value' => '109.90',
            'cash_on_delivery' => false,
            'lines' => [[
                'product_id' => (string) $this->product->id,
                'sku' => 'SKU-1',
                'quantity' => 2,
                'unit_price' => '50.00',
                'weight_kg' => '1.500',
                'length_cm' => '30.00',
                'width_cm' => '20.00',
                'height_cm' => '10.00',
            ]],
            'destination' => ['country_code' => 'RO', 'region' => null, 'city' => 'Cluj-Napoca', 'postcode' => '400114'],
        ], json_decode($request['body'], true));

        $quote = (new CartQuotes())->of((int) $cart->id);
        self::assertNotNull($quote);
        self::assertTrue($quote->isAnswered());
        self::assertSame(['dlo_door' => '12.49'], $quote->amounts());
        self::assertSame(self::NOW + CartQuote::ANSWER_SECONDS, $quote->refreshAt());
    }

    public function testTheBuyerWaitsForTheQuoteNoLongerThanItsTimeout(): void
    {
        $cart = $this->cart([(int) $this->product->id => 1], $this->customer, $this->address);
        $transport = new class implements Transport {
            /** @var list<int> */
            public $timeouts = [];

            public function send($method, $url, array $headers, $body, $timeout)
            {
                $this->timeouts[] = $timeout;

                return new Response(0, '');
            }
        };

        (new QuoteRefresher(new ShopSettings(), new ConnectatoApi($transport, new Endpoints('https://app.test', 'https://api.test'), '0.0.0'), new DeliveryOptions(new CarrierMap(), new PickupMaps()), new QuoteRequests(), new CartQuotes()))->refresh($cart, self::NOW);

        self::assertSame([ConnectatoApi::QUOTE_TIMEOUT_SECONDS], $transport->timeouts);
    }

    public function testAsksAgainOnlyWhenTheCartChangedOrItsQuoteIsDue(): void
    {
        $cart = $this->cart([(int) $this->product->id => 1], $this->customer, $this->address);
        $transport = new FakeTransport($this->quoteAnswer(['dlo_door' => '10.00']), $this->quoteAnswer(['dlo_door' => '11.00']), $this->quoteAnswer(['dlo_door' => '12.00']), $this->quoteAnswer(['dlo_door' => '13.00']));
        $refresher = $this->refresher($transport);

        self::assertTrue($refresher->refresh($cart, self::NOW));
        self::assertFalse($refresher->refresh($cart, self::NOW + 60));
        self::assertFalse($this->refresher($transport)->refresh($cart, self::NOW + CartQuote::ANSWER_SECONDS - 1));
        self::assertSame(1, self::sent($transport));

        $cart->updateQty(1, (int) $this->product->id);
        self::assertTrue($this->refresher($transport)->refresh($cart, self::NOW + 120));

        list(, $sameElsewhere) = $this->customer();
        $cart->id_address_delivery = (int) $sameElsewhere->id;
        $cart->update();
        self::assertFalse($this->refresher($transport)->refresh($cart, self::NOW + 150), 'another address, the same place');

        $sameElsewhere->city = 'Iași';
        $sameElsewhere->postcode = '700259';
        $sameElsewhere->update();
        self::assertTrue($this->refresher($transport)->refresh($cart, self::NOW + 180));

        self::assertTrue($this->refresher($transport)->refresh($cart, self::NOW + 180 + CartQuote::ANSWER_SECONDS));
        self::assertSame(4, self::sent($transport));
        self::assertSame(['dlo_door' => '13.00'], $this->quote($cart)->amounts());
    }

    public function testStoresAFailureBrieflySoThePagesAfterItDoNotWaitAgain(): void
    {
        $cart = $this->cart([(int) $this->product->id => 1], $this->customer, $this->address);
        $transport = new FakeTransport(new Response(0, ''), $this->quoteAnswer(['dlo_door' => '10.00']));

        self::assertTrue($this->refresher($transport)->refresh($cart, self::NOW));
        self::assertFalse($this->quote($cart)->isAnswered());
        self::assertSame(self::NOW + CartQuote::FAILURE_SECONDS, $this->quote($cart)->refreshAt());

        self::assertFalse($this->refresher($transport)->refresh($cart, self::NOW + CartQuote::FAILURE_SECONDS - 1));
        self::assertTrue($this->refresher($transport)->refresh($cart, self::NOW + CartQuote::FAILURE_SECONDS));
        self::assertTrue($this->quote($cart)->isAnswered());
    }

    public function testTakesNoAnswerThatIsNotTheDocumentedOne(): void
    {
        $cart = $this->cart([(int) $this->product->id => 1], $this->customer, $this->address);
        $answers = [
            new Response(422, '{"title":"The cart is not valid.","errors":{"destination.country_code":["Unknown."]}}'),
            new Response(500, ''),
            new Response(200, 'not json'),
            new Response(200, '{"options":[{"id":"dlo_door","amount":12.5,"currency":"EUR"}]}'),
            new Response(200, '{"options":[{"id":"dlo_door","amount":"1e3","currency":"EUR"}]}'),
        ];

        foreach ($answers as $index => $answer) {
            self::assertTrue($this->refresher(new FakeTransport($answer))->refresh($cart, self::NOW + $index * CartQuote::FAILURE_SECONDS), 'answer ' . $index);
            self::assertFalse($this->quote($cart)->isAnswered(), 'answer ' . $index);
        }
    }

    public function testKeepsNoAmountInAnotherCurrencyThanTheCarts(): void
    {
        $cart = $this->cart([(int) $this->product->id => 1], $this->customer, $this->address);

        $this->refresher(new FakeTransport($this->quoteAnswer(['dlo_door' => '50.00'], 'RON')))->refresh($cart, self::NOW);

        self::assertTrue($this->quote($cart)->isAnswered());
        self::assertSame([], $this->quote($cart)->amounts());
    }

    public function testAsksNothingForAnEmptyOrVirtualCartAShopNotConnectedOrWithoutCarriers(): void
    {
        $transport = new FakeTransport();

        self::assertFalse($this->refresher($transport)->refresh($this->cart([], $this->customer, $this->address), self::NOW));
        self::assertFalse($this->refresher($transport)->refresh($this->cart([(int) $this->product(9.9, 0.0, '', true)->id => 1], $this->customer, $this->address), self::NOW));

        $cart = $this->cart([(int) $this->product->id => 1], $this->customer, $this->address);
        \Db::getInstance()->delete('connectato_carrier', '`id_shop` = ' . $this->shopId());
        self::assertFalse($this->refresher($transport)->refresh($cart, self::NOW));

        $this->sync(new FakeTransport($this->optionsAnswer([$this->option('dlo_door', 'Door')])))->sync($this->shopId());
        foreach (['CONNECTATO_STORE_ID', 'CONNECTATO_SIGNING_SECRET'] as $key) {
            \Configuration::updateValue($key, '', false, null, $this->shopId());
        }
        self::assertFalse($this->refresher($transport)->refresh($cart, self::NOW));

        self::assertSame(0, self::sent($transport));
    }

    public function testDestinationIsTheCountryTheShopPricesACartWithoutAnAddressFor(): void
    {
        $cart = $this->cart([(int) $this->product->id => 1]);

        $body = (new QuoteRequests())->of($cart)->body();

        self::assertSame(['country_code' => 'RO', 'region' => null, 'city' => null, 'postcode' => null], $body['destination']);
    }

    public function testNamesTheRegionOfAnAddressInACountryWithStates(): void
    {
        list($customer, $address) = $this->customer('US');
        $state = (int) \Db::getInstance()->getValue('SELECT `id_state` FROM `' . _DB_PREFIX_ . 'state` WHERE `id_country` = ' . (int) $address->id_country . ' ORDER BY `id_state`');
        if ($state === 0) {
            self::markTestSkipped('The shop has no states for the United States.');
        }
        $address->id_state = $state;
        $address->update();

        $body = (new QuoteRequests())->of($this->cart([(int) $this->product->id => 1], $customer, $address))->body();

        self::assertIsArray($body['destination']);
        self::assertSame('US', $body['destination']['country_code']);
        self::assertSame(\State::getNameById($state), $body['destination']['region']);
    }

    public function testSendsWeightsAndSizesInKilogramsAndCentimetresWhateverTheShopsUnits(): void
    {
        $cart = $this->cart([(int) $this->product->id => 1], $this->customer, $this->address);
        $before = [\Configuration::get('PS_WEIGHT_UNIT'), \Configuration::get('PS_DIMENSION_UNIT')];

        try {
            \Configuration::updateValue('PS_WEIGHT_UNIT', 'lb');
            \Configuration::updateValue('PS_DIMENSION_UNIT', 'in');
            $line = $this->firstLine($cart);
            self::assertSame('0.680', $line['weight_kg']);
            self::assertSame('76.20', $line['length_cm']);
            self::assertSame('50.80', $line['width_cm']);
            self::assertSame('25.40', $line['height_cm']);

            \Configuration::updateValue('PS_WEIGHT_UNIT', 'stone');
            $this->forgetWhatThisProcessKeeps();
            $line = $this->firstLine($cart);
            self::assertNull($line['weight_kg'], 'a unit not known is no weight');
        } finally {
            \Configuration::updateValue('PS_WEIGHT_UNIT', $before[0]);
            \Configuration::updateValue('PS_DIMENSION_UNIT', $before[1]);
        }
    }

    public function testTheHashFollowsWhatTheQuoteDependsOn(): void
    {
        $cart = $this->cart([(int) $this->product->id => 1], $this->customer, $this->address);
        $hash = (new QuoteRequests())->of($cart)->hash();

        self::assertSame($hash, (new QuoteRequests())->of($cart)->hash(), 'the same cart, the same hash');

        list($guest, $sameAddress) = $this->customer();
        $guest->id_default_group = (int) \Configuration::get('PS_GUEST_GROUP');
        $guest->update();
        self::assertNotSame($hash, (new QuoteRequests())->of($this->cart([(int) $this->product->id => 1], $guest, $sameAddress))->hash(), 'another customer group');

        list(, $sameAddressAgain) = $this->customer();
        $twin = $this->cart([(int) $this->product->id => 1], $this->customer, $sameAddressAgain);
        self::assertSame($hash, (new QuoteRequests())->of($twin)->hash(), 'another cart as this one');

        $cart->updateQty(1, (int) $this->product->id);
        self::assertNotSame($hash, (new QuoteRequests())->of($cart)->hash(), 'another quantity');
    }

    /**
     * @return CartQuote
     */
    private function quote(\Cart $cart)
    {
        $quote = (new CartQuotes())->of((int) $cart->id);
        self::assertNotNull($quote);

        return $quote;
    }

    /**
     * @return array<string, mixed>
     */
    private function firstLine(\Cart $cart)
    {
        $body = (new QuoteRequests())->of($cart)->body();
        self::assertIsArray($body['lines']);
        $lines = Rows::of($body['lines']);
        self::assertNotEmpty($lines);

        return $lines[0];
    }
}
