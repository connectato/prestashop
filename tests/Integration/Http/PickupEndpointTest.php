<?php

namespace Connectato\PrestaShop\Tests\Integration\Http;

use Connectato\PrestaShop\Api\Response;
use Connectato\PrestaShop\Pickup\CartChoices;
use Connectato\PrestaShop\Pickup\ChoiceToken;
use Connectato\PrestaShop\Tests\Support\Pickup\PickupTestCase;
use Connectato\PrestaShop\Tests\Support\Pickup\ShopSession;
use Connectato\PrestaShop\Tests\Support\ShopHttp;

/**
 * The module's front controller over the shop's own web server, as the
 * checkout page's script calls it from the buyer's browser: their session
 * names the cart, the token must be that cart's, the request JSON.
 */
final class PickupEndpointTest extends PickupTestCase
{
    public function testKeepsThePointForTheCartOfTheBuyersSession(): void
    {
        $answer = $this->post(['token' => $this->token($this->cart), 'option' => 'dlo_box', 'point' => $this->point()]);

        self::assertSame(204, $answer->status());
        $kept = (new CartChoices())->of((int) $this->cart->id, 'dlo_box');
        self::assertNotNull($kept);
        self::assertSame('sameday:RO:7845', $kept->ref());
    }

    public function testNeverTheCartTheRequestNames(): void
    {
        list($other, $address) = $this->customer();
        $otherCart = $this->buyerCart($other, $address);

        $answer = $this->post(['token' => $this->token($otherCart), 'option' => 'dlo_box', 'point' => $this->point(), 'id_cart' => (int) $otherCart->id]);

        self::assertSame(403, $answer->status(), 'the token of another cart');
        self::assertNull((new CartChoices())->of((int) $otherCart->id, 'dlo_box'));
        self::assertNull((new CartChoices())->of((int) $this->cart->id, 'dlo_box'));

        $answer = $this->post(['token' => $this->token($this->cart), 'option' => 'dlo_box', 'point' => $this->point(), 'id_cart' => (int) $otherCart->id]);

        self::assertSame(204, $answer->status());
        self::assertNull((new CartChoices())->of((int) $otherCart->id, 'dlo_box'));
        self::assertNotNull((new CartChoices())->of((int) $this->cart->id, 'dlo_box'));
    }

    public function testRefusesAWrongOrMissingToken(): void
    {
        foreach (['wrong' => str_repeat('a', 64), 'missing' => null] as $case => $token) {
            $answer = $this->post(['token' => $token, 'option' => 'dlo_box', 'point' => $this->point()]);
            self::assertSame(403, $answer->status(), $case);
        }

        $noSession = ShopHttp::send('POST', $this->path(), ['Content-Type: application/json'], (string) json_encode(['token' => $this->token($this->cart), 'option' => 'dlo_box', 'point' => $this->point()]));
        self::assertSame(403, $noSession->status(), 'no session, no cart');
        self::assertNull((new CartChoices())->of((int) $this->cart->id, 'dlo_box'));
    }

    public function testTakesOnlyAJsonPost(): void
    {
        $session = ShopSession::header($this->shopId(), $this->cart, (int) $this->cart->id_lang);

        self::assertSame(405, ShopHttp::send('GET', $this->path(), [$session])->status());
        self::assertSame(415, ShopHttp::send('POST', $this->path(), [$session, 'Content-Type: application/x-www-form-urlencoded'], http_build_query(['token' => $this->token($this->cart), 'option' => 'dlo_box']))->status());
        self::assertSame(400, $this->post(['token' => $this->token($this->cart), 'point' => $this->point()])->status(), 'no option');
        self::assertNull((new CartChoices())->of((int) $this->cart->id, 'dlo_box'));
    }

    public function testSaysWhyAPointIsRefusedInTheShopsLanguage(): void
    {
        $romanian = (int) \Language::getIdByIso('ro');
        if ($romanian <= 0) {
            self::markTestSkipped('The shop has no Romanian.');
        }

        $answer = $this->post(['token' => $this->token($this->cart), 'option' => 'dlo_box', 'point' => $this->point(['carrier' => 'fancourier', 'ref' => 'fancourier:RO:7845'])], $romanian);

        self::assertSame(422, $answer->status());
        self::assertSame(['error' => 'Punctul de ridicare nu este valid pentru această livrare.'], $answer->json());
        self::assertSame(404, $this->post(['token' => $this->token($this->cart), 'option' => 'dlo_door', 'point' => $this->point()], $romanian)->status());
    }

    public function testForgetsThePointTheMapNoLongerHolds(): void
    {
        $this->choose($this->cart, 'dlo_box');

        $answer = $this->post(['token' => $this->token($this->cart), 'option' => 'dlo_box', 'point' => null]);

        self::assertSame(204, $answer->status());
        self::assertNull((new CartChoices())->of((int) $this->cart->id, 'dlo_box'));
    }

    /**
     * A JSON POST in the session holding the test's cart.
     *
     * @param array<string, mixed> $body
     * @param int|null $languageId
     *
     * @return Response
     */
    private function post(array $body, $languageId = null)
    {
        $languageId = $languageId ?: (int) $this->cart->id_lang;

        return ShopHttp::send('POST', $this->path($languageId), [
            ShopSession::header($this->shopId(), $this->cart, $languageId),
            'Content-Type: application/json',
            'Accept: application/json',
        ], (string) json_encode($body));
    }

    /**
     * @return string
     */
    private function token(\Cart $cart)
    {
        return (new ChoiceToken(_COOKIE_KEY_))->of($this->shopId(), (int) $cart->id);
    }

    /**
     * The front controller's address in a language, from the shop's root.
     *
     * @param int|null $languageId
     *
     * @return string
     */
    private function path($languageId = null)
    {
        $context = \Context::getContext();
        self::assertNotNull($context);
        self::assertNotNull($context->link);
        $url = (string) $context->link->getModuleLink('connectato', 'pickup', [], null, $languageId);
        $path = (string) parse_url($url, PHP_URL_PATH);
        $query = parse_url($url, PHP_URL_QUERY);

        return $path . (is_string($query) && $query !== '' ? '?' . $query : '');
    }
}
