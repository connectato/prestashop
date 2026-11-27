<?php

namespace Connectato\PrestaShop\Tests\Integration\Prices;

use Connectato\PrestaShop\Prices\Hook\QuoteOnCartChange;
use Connectato\PrestaShop\Prices\Hook\QuoteOnCheckout;
use Connectato\PrestaShop\Prices\QuotePages;
use Connectato\PrestaShop\Tests\Support\FakeTransport;
use Connectato\PrestaShop\Tests\Support\PricesTestCase;

/**
 * When a request asks Connectato for the cart's quote: the moment the hooks
 * run on the cart and checkout pages, never elsewhere or for a crawler.
 */
final class QuoteHooksTest extends PricesTestCase
{
    /** @var array<mixed> */
    private $get = [];

    /** @var array<mixed> */
    private $server = [];

    /** @var \Cart */
    private $cart;

    protected function setUp(): void
    {
        parent::setUp();
        $this->get = $_GET;
        $this->server = $_SERVER;
        $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Safari/605.1.15';

        $this->connect();
        $this->sync(new FakeTransport($this->optionsAnswer([$this->option('dlo_door', 'Door')])))->sync($this->shopId());
        list($customer, $address) = $this->customer();
        $this->cart = $this->cart([(int) $this->product()->id => 1], $customer, $address);
    }

    protected function tearDown(): void
    {
        $_GET = $this->get;
        $_SERVER = $this->server;
        parent::tearDown();
    }

    public function testAsksOnTheCheckoutAndTheCartPagesOnly(): void
    {
        /** @var array<string, array{0: string, 1: bool, 2: array<string, string>, 3: bool}> $cases */
        $cases = [
            'checkout page' => ['order', false, [], true],
            'checkout ajax' => ['order', true, ['action' => 'selectDeliveryOption'], true],
            'cart page' => ['cart', false, ['action' => 'show'], true],
            'cart summary refresh' => ['cart', true, ['action' => 'refresh'], true],
            'add to cart from a product page' => ['cart', true, ['action' => 'update', 'add' => '1'], false],
            'quantity change' => ['cart', true, ['action' => 'update', 'update' => '1', 'op' => 'up'], false],
            'voucher' => ['cart', false, ['addDiscount' => '1'], false],
            'product page' => ['product', false, [], false],
            'home page' => ['index', false, [], false],
        ];

        foreach ($cases as $name => $case) {
            list($page, $ajax, $query, $asks) = $case;
            \Db::getInstance()->delete('connectato_cart_quote', '`id_cart` = ' . (int) $this->cart->id);
            $_GET = $query;
            $transport = new FakeTransport($this->quoteAnswer(['dlo_door' => '9.00']));
            $pages = new QuotePages();

            (new QuoteOnCheckout($pages, $this->refresher($transport), 0))->handle(['controller' => $this->controller($page, $ajax)]);

            self::assertSame($asks ? 1 : 0, self::sent($transport), $name);
            self::assertSame($asks, $pages->isOpen(), $name);
        }
    }

    public function testNeverAsksForACrawler(): void
    {
        $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';
        $transport = new FakeTransport($this->quoteAnswer(['dlo_door' => '9.00']));
        $pages = new QuotePages();

        (new QuoteOnCheckout($pages, $this->refresher($transport), 0))->handle(['controller' => $this->controller('order', false)]);

        self::assertSame(0, self::sent($transport));
        self::assertFalse($pages->isOpen());
    }

    public function testAsksAgainWhenTheCartChangesDuringACheckoutRequest(): void
    {
        $transport = new FakeTransport($this->quoteAnswer(['dlo_door' => '9.00']), $this->quoteAnswer(['dlo_door' => '11.00']));
        $pages = new QuotePages();
        $refresher = $this->refresher($transport);
        $change = new QuoteOnCartChange($pages, $refresher, 0);

        $change->handle(['cart' => $this->cart]);
        self::assertSame(0, self::sent($transport), 'not before the checkout set the request up');

        (new QuoteOnCheckout($pages, $refresher, 0))->handle(['controller' => $this->controller('order', false)]);
        self::assertSame(1, self::sent($transport));

        $change->handle(['cart' => $this->cart]);
        self::assertSame(1, self::sent($transport), 'a save that changed nothing the quote depends on');

        $this->cart->updateQty(2, self::firstProduct($this->cart));
        $change->handle(['cart' => $this->cart]);
        self::assertSame(2, self::sent($transport));

        $other = new \Cart();
        $other->id = (int) $this->cart->id + 1;
        $change->handle(['cart' => $other]);
        self::assertSame(2, self::sent($transport), "only the buyer's own cart");
    }

    /**
     * A front controller as the hook gets it, without what a real one sets up.
     *
     * @param string $page
     * @param bool $ajax
     *
     * @return \FrontController
     */
    private function controller($page, $ajax)
    {
        $controller = new class extends \FrontController {
            public function __construct()
            {
            }
        };
        $controller->php_self = $page;
        $controller->ajax = $ajax;

        return $controller;
    }
}
