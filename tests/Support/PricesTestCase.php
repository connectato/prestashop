<?php

namespace Connectato\PrestaShop\Tests\Support;

use Connectato\PrestaShop\Api\Response;
use Connectato\PrestaShop\Carriers\CarrierMap;
use Connectato\PrestaShop\Carriers\DeliveryOptions;
use Connectato\PrestaShop\Carriers\PickupMaps;
use Connectato\PrestaShop\Carriers\Rows;
use Connectato\PrestaShop\Connection\ShopSettings;
use Connectato\PrestaShop\Prices\CartQuotes;
use Connectato\PrestaShop\Prices\QuoteRefresher;
use Connectato\PrestaShop\Prices\QuoteRequests;

/**
 * A test of a buyer's cart priced by PrestaShop itself: a product, a
 * customer with an address in Romania, a cart in the context, the
 * module's carriers made from a fake Connectato. Everything made is
 * deleted after; the context is put back.
 */
abstract class PricesTestCase extends CarriersTestCase
{
    /** @var array<string, mixed> */
    private $contextBefore = [];

    protected function setUp(): void
    {
        parent::setUp();

        $context = \Context::getContext();
        self::assertNotNull($context);
        $this->contextBefore = [
            'cart' => $context->cart,
            'customer' => $context->customer,
            'currency' => $context->currency,
            'country' => $context->country,
            'controller' => $context->controller,
        ];
        $context->currency = \Currency::getCurrencyInstance((int) \Configuration::get('PS_CURRENCY_DEFAULT'));
        $context->country = new \Country((int) \Configuration::get('PS_COUNTRY_DEFAULT'));
        $this->forgetWhatThisProcessKeeps();
    }

    protected function tearDown(): void
    {
        $context = \Context::getContext();
        self::assertNotNull($context);
        foreach ($this->contextBefore as $field => $value) {
            $context->{$field} = $value;
        }

        parent::tearDown();
        $this->forgetWhatThisProcessKeeps();
    }

    /**
     * @param float $price tax excluded, no tax rule
     * @param float $weight kg
     * @param string $reference
     * @param bool $virtual
     *
     * @return \Product
     */
    protected function product($price = 50.0, $weight = 1.5, $reference = 'SKU-1', $virtual = false)
    {
        $product = new \Product();
        $product->name = $this->inEveryLanguage('Connectato test product');
        $product->link_rewrite = $this->inEveryLanguage('connectato-test-product');
        $product->price = $price;
        $product->id_tax_rules_group = 0;
        $product->weight = $weight;
        $product->width = 20;
        $product->height = 10;
        $product->depth = 30;
        $product->reference = $reference;
        $product->is_virtual = $virtual;
        $product->id_category_default = (int) \Configuration::get('PS_HOME_CATEGORY');
        $product->active = true;
        self::assertTrue($product->add());
        $this->made($product);
        \StockAvailable::setQuantity((int) $product->id, 0, 100);

        return $product;
    }

    /**
     * @param string $iso the address's country
     *
     * @return array{0: \Customer, 1: \Address}
     */
    protected function customer($iso = 'RO')
    {
        $customer = new \Customer();
        $customer->firstname = 'Ana';
        $customer->lastname = 'Pop';
        $customer->email = 'connectato-' . bin2hex(random_bytes(6)) . '@example.test';
        $customer->passwd = (string) password_hash(bin2hex(random_bytes(8)), PASSWORD_BCRYPT);
        self::assertTrue($customer->add());
        $this->made($customer);

        $address = new \Address();
        $address->id_customer = (int) $customer->id;
        $address->id_country = self::country($iso);
        $address->alias = 'Home';
        $address->firstname = 'Ana';
        $address->lastname = 'Pop';
        $address->address1 = 'Strada Memorandumului 1';
        $address->city = 'Cluj-Napoca';
        $address->postcode = '400114';
        self::assertTrue($address->add());
        $this->made($address);

        return [$customer, $address];
    }

    /**
     * A cart in the context, with its lines.
     *
     * @param array<int, int> $lines product id => quantity
     *
     * @return \Cart
     */
    protected function cart(array $lines, ?\Customer $customer = null, ?\Address $address = null)
    {
        $context = \Context::getContext();
        self::assertNotNull($context);

        $cart = new \Cart();
        $cart->id_currency = (int) \Configuration::get('PS_CURRENCY_DEFAULT');
        $cart->id_lang = (int) \Configuration::get('PS_LANG_DEFAULT');
        $cart->id_shop = $this->shopId();
        $cart->id_shop_group = (int) \Shop::getGroupFromShop($this->shopId());
        $cart->id_customer = $customer !== null ? (int) $customer->id : 0;
        $cart->id_address_delivery = $address !== null ? (int) $address->id : 0;
        $cart->id_address_invoice = $cart->id_address_delivery;
        self::assertTrue($cart->add());
        $this->made($cart);

        $context->cart = $cart;
        $context->customer = $customer ?: new \Customer();

        foreach ($lines as $productId => $quantity) {
            self::assertNotFalse($cart->updateQty($quantity, $productId));
        }

        return $cart;
    }

    /**
     * Connectato's quote answer.
     *
     * @param array<string, string> $amounts option id => amount
     * @param string $currency
     *
     * @return Response
     */
    protected function quoteAnswer(array $amounts, $currency = 'EUR')
    {
        $options = [];
        foreach ($amounts as $id => $amount) {
            $options[] = ['id' => $id, 'amount' => $amount, 'currency' => $currency, 'kind' => 'address'];
        }

        return new Response(200, (string) json_encode(['options' => $options]));
    }

    /**
     * @return QuoteRefresher
     */
    protected function refresher(FakeTransport $transport)
    {
        return new QuoteRefresher(new ShopSettings(), $this->api($transport), new DeliveryOptions(new CarrierMap(), new PickupMaps()), new QuoteRequests(), new CartQuotes());
    }

    /**
     * What PrestaShop charges for the carrier on the cart, as its checkout asks it.
     *
     * @param bool $withTax
     *
     * @return float|false
     */
    protected function shippingCost(\Cart $cart, \CarrierCore $carrier, $withTax = true)
    {
        $this->forgetWhatThisProcessKeeps();

        $cost = $cart->getPackageShippingCost((int) $carrier->id, $withTax);

        return $cost === false ? false : (float) $cost;
    }

    /**
     * The carriers PrestaShop's checkout offers the cart (Cart::getDeliveryOptionList).
     *
     * @return list<int>
     */
    protected function offered(\Cart $cart)
    {
        $this->forgetWhatThisProcessKeeps();

        $offered = [];
        foreach ($cart->getDeliveryOptionList(null, true) as $options) {
            foreach (is_array($options) ? $options : [] as $option) {
                foreach (is_array($option) && isset($option['carrier_list']) && is_array($option['carrier_list']) ? $option['carrier_list'] : [] as $carrierId => $carrier) {
                    $offered[] = (int) $carrierId;
                }
            }
        }
        sort($offered);

        return array_values(array_unique($offered));
    }

    /**
     * PrestaShop keeps prices and the module keeps what it read for the whole
     * request; a test is many requests in one process.
     *
     * @return void
     */
    protected function forgetWhatThisProcessKeeps()
    {
        \Cache::clean('*');
        \Cart::resetStaticCache();
        \CarrierCore::resetStaticCache();
        \Product::resetStaticCache();

        $container = new \ReflectionProperty(\Connectato::class, 'container');
        $container->setAccessible(true);
        $container->setValue($this->module, null);
    }

    /**
     * @return list<int>
     */
    protected static function languages()
    {
        $ids = [];
        foreach ((array) \Language::getIDs(false) as $id) {
            $ids[] = is_numeric($id) ? (int) $id : 0;
        }

        return $ids;
    }

    /**
     * @param string $iso
     *
     * @return int
     */
    protected static function country($iso)
    {
        $id = \Country::getByIso($iso);

        return is_numeric($id) ? (int) $id : 0;
    }

    /**
     * The first line's product of the cart.
     *
     * @return int
     */
    protected static function firstProduct(\Cart $cart)
    {
        $products = Rows::of($cart->getProducts());

        return $products === [] ? 0 : Rows::int($products[0], 'id_product');
    }

    /**
     * How many calls the fake Connectato got.
     *
     * @return int
     */
    protected static function sent(FakeTransport $transport)
    {
        return count($transport->requests);
    }

    /**
     * @param string $text
     *
     * @return array<int, string>
     */
    private function inEveryLanguage($text)
    {
        $values = [];
        foreach (self::languages() as $languageId) {
            $values[$languageId] = $text;
        }

        return $values;
    }
}
