<?php

namespace Connectato\PrestaShop\Tests\Integration\Http;

use Connectato\PrestaShop\Events\WakeToken;
use Connectato\PrestaShop\Tests\Support\IntegrationTestCase;
use Connectato\PrestaShop\Tests\Support\ShopHttp;

/**
 * The module's own flush call, which a buyer's request on mod_php starts:
 * only the shop, by its token, and by POST.
 */
final class FlushEndpointTest extends IntegrationTestCase
{
    public function testRunsForTheShopsOwnToken(): void
    {
        self::assertSame(204, $this->call((new WakeToken())->of($this->shopId()))->status());
    }

    public function testRefusesAnotherTokenOrAnythingButAPost(): void
    {
        self::assertSame(403, $this->call(str_repeat('0', 64))->status());
        self::assertSame(403, $this->call((new WakeToken())->of($this->shopId() + 1))->status(), 'another shop\'s');
        self::assertSame(405, ShopHttp::send('GET', $this->path())->status());
    }

    /**
     * @param string $token
     *
     * @return \Connectato\PrestaShop\Api\Response
     */
    private function call($token)
    {
        return ShopHttp::send('POST', $this->path(), ['Content-Type: application/x-www-form-urlencoded'], http_build_query(['token' => $token, 'limit' => 1]));
    }

    /**
     * @return string
     */
    private function path()
    {
        $context = \Context::getContext();
        self::assertNotNull($context);
        $link = $context->link;
        self::assertNotNull($link);
        $url = $link->getModuleLink('connectato', 'flush');

        return (string) parse_url($url, PHP_URL_PATH) . (parse_url($url, PHP_URL_QUERY) ? '?' . parse_url($url, PHP_URL_QUERY) : '');
    }
}
