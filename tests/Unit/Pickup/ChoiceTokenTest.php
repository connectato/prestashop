<?php

namespace Connectato\PrestaShop\Tests\Unit\Pickup;

use Connectato\PrestaShop\Pickup\ChoiceToken;
use PHPUnit\Framework\TestCase;

/**
 * The checkout page's token for the module's front controller: good only
 * for the shop and cart it was made for, with the shop's secret.
 */
final class ChoiceTokenTest extends TestCase
{
    public function testMatchesOnlyTheShopAndCartItWasMadeFor(): void
    {
        $token = new ChoiceToken('secret-of-the-shop');
        $made = $token->of(1, 42);

        self::assertTrue($token->matches(1, 42, $made));
        self::assertFalse($token->matches(1, 43, $made), 'another cart');
        self::assertFalse($token->matches(2, 42, $made), 'another shop');
        self::assertFalse((new ChoiceToken('another-secret'))->matches(1, 42, $made), 'another shop install');
        self::assertFalse($token->matches(1, 42, strtoupper($made)));
        self::assertFalse($token->matches(1, 42, ''));
        self::assertFalse($token->matches(1, 42, null));
        self::assertFalse($token->matches(1, 42, [$made]));
    }

    public function testNoCartOrNoSecretMatchesNothing(): void
    {
        $token = new ChoiceToken('secret-of-the-shop');
        self::assertFalse($token->matches(1, 0, $token->of(1, 0)));

        $empty = new ChoiceToken('');
        self::assertFalse($empty->matches(1, 42, $empty->of(1, 42)));
    }
}
