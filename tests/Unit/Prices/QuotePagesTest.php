<?php

namespace Connectato\PrestaShop\Tests\Unit\Prices;

use Connectato\PrestaShop\Prices\QuotePages;
use PHPUnit\Framework\TestCase;

final class QuotePagesTest extends TestCase
{
    public function testEveryRequestOfTheCheckoutAsks(): void
    {
        self::assertTrue(QuotePages::asks('order', false, '', [], false));
        self::assertTrue(QuotePages::asks('order', true, 'selectDeliveryOption', [], false));
    }

    public function testEveryCallOfPrestaShopsOwnOnePageCheckoutAsks(): void
    {
        foreach (QuotePages::ONE_PAGE_CHECKOUTS as $page) {
            self::assertTrue(QuotePages::asks($page, true, '', [], false), $page);
            self::assertFalse(QuotePages::asks($page, true, '', [], true), $page);
        }

        self::assertTrue(QuotePages::asks('module-ps_onepagecheckout', true, '', [], false));
        self::assertFalse(QuotePages::asks('module-ps_wirepayment', false, '', [], false));
    }

    public function testTheCartAsksOnItsPageAndItsSummaryRefreshOnly(): void
    {
        self::assertTrue(QuotePages::asks('cart', false, 'show', [], false));
        self::assertTrue(QuotePages::asks('cart', false, '', [], false));
        self::assertTrue(QuotePages::asks('cart', true, 'refresh', [], false));

        self::assertFalse(QuotePages::asks('cart', true, 'update', ['add'], false));
        self::assertFalse(QuotePages::asks('cart', true, 'update', ['update'], false));
        self::assertFalse(QuotePages::asks('cart', true, '', ['delete'], false));
        foreach (QuotePages::CART_CHANGES as $change) {
            self::assertFalse(QuotePages::asks('cart', false, '', [$change], false), $change);
        }
    }

    public function testNoOtherPageAndNoCrawlerAsks(): void
    {
        foreach (['index', 'product', 'category', 'module-connectato-notify', 'order-confirmation', ''] as $page) {
            self::assertFalse(QuotePages::asks($page, false, '', [], false), $page);
        }

        self::assertFalse(QuotePages::asks('order', false, '', [], true));
        self::assertFalse(QuotePages::asks('cart', false, 'show', [], true));
    }
}
