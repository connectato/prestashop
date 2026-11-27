<?php

namespace Connectato\PrestaShop\Tests\Integration\Prices;

use Connectato\PrestaShop\Prices\CartQuote;
use Connectato\PrestaShop\Prices\CartQuotes;
use Connectato\PrestaShop\Prices\Listener\ForgetQuotes;
use Connectato\PrestaShop\Tests\Support\CarriersTestCase;

final class CartQuotesTest extends CarriersTestCase
{
    public const NOW = 1800000000;

    /** Carts no shop has: the rows are the test's own. */
    public const CART = 990000001;

    protected function tearDown(): void
    {
        \Db::getInstance()->delete(CartQuotes::TABLE, '`id_cart` >= ' . self::CART);
        parent::tearDown();
    }

    public function testKeepsTheLastQuoteOfEachCart(): void
    {
        $quotes = new CartQuotes();
        $quotes->save(self::CART, $this->shopId(), CartQuote::answered(str_repeat('a', 64), ['dlo_door' => '12.49'], self::NOW), self::NOW);
        $quotes->save(self::CART, $this->shopId(), CartQuote::failed(str_repeat('b', 64), self::NOW + 5), self::NOW + 5);

        $quote = (new CartQuotes())->of(self::CART);

        self::assertNotNull($quote);
        self::assertSame(str_repeat('b', 64), $quote->hash());
        self::assertFalse($quote->isAnswered());
        self::assertSame([], $quote->amounts());
        self::assertTrue($quote->holdsFor(str_repeat('b', 64), self::NOW + 5 + CartQuote::FAILURE_SECONDS - 1));
        self::assertFalse($quote->holdsFor(str_repeat('b', 64), self::NOW + 5 + CartQuote::FAILURE_SECONDS));
        self::assertFalse($quote->holdsFor(str_repeat('a', 64), self::NOW + 6));
        self::assertNull((new CartQuotes())->of(self::CART + 1));
    }

    public function testTheShopsQuotesGoWhenItsOptionsChangeOrItsConnectionDoes(): void
    {
        $quotes = new CartQuotes();
        $quotes->save(self::CART, $this->shopId(), CartQuote::answered(str_repeat('a', 64), ['dlo_door' => '1.00'], time()), time());
        $quotes->save(self::CART + 1, $this->shopId() + 1000, CartQuote::answered(str_repeat('a', 64), ['dlo_door' => '1.00'], time()), time());

        (new ForgetQuotes($quotes))->handle($this->shopId(), []);

        self::assertNull((new CartQuotes())->of(self::CART));
        self::assertNotNull((new CartQuotes())->of(self::CART + 1), 'another shop\'s');
    }

    public function testAnAbandonedCartsQuoteGoesWhenAnotherIsStored(): void
    {
        $quotes = new CartQuotes();
        $quotes->save(self::CART, $this->shopId(), CartQuote::answered(str_repeat('a', 64), [], self::NOW), self::NOW);
        $quotes->save(self::CART + 1, $this->shopId(), CartQuote::answered(str_repeat('a', 64), [], self::NOW + 10), self::NOW + 10);

        $quotes->save(self::CART + 2, $this->shopId(), CartQuote::answered(str_repeat('a', 64), [], self::NOW + CartQuotes::KEEP_SECONDS + 5), self::NOW + CartQuotes::KEEP_SECONDS + 5);

        self::assertNull((new CartQuotes())->of(self::CART));
        self::assertNotNull((new CartQuotes())->of(self::CART + 1));
        self::assertNotNull((new CartQuotes())->of(self::CART + 2));
    }
}
