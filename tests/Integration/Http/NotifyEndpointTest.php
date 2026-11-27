<?php

namespace Connectato\PrestaShop\Tests\Integration\Http;

use Connectato\PrestaShop\Api\Signature;
use Connectato\PrestaShop\Connection\Connection;
use Connectato\PrestaShop\Connection\ShopSettings;
use Connectato\PrestaShop\Tests\Support\IntegrationTestCase;
use Connectato\PrestaShop\Tests\Support\ShopHttp;

final class NotifyEndpointTest extends IntegrationTestCase
{
    public const SECRET = 'whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw';

    /** @var ShopSettings */
    private $settings;

    protected function setUp(): void
    {
        parent::setUp();
        $this->settings = new ShopSettings();
        $this->settings->saveConnection($this->shopId(), new Connection('store-uuid', 'https://api.test/webhooks/store-uuid', self::SECRET));
    }

    public function testTakesASignedCallFromConnectato(): void
    {
        self::assertSame(204, $this->call('store-uuid', self::SECRET, time())->status());
    }

    public function testRefusesAnotherSecretAStoreOrAnOldCall(): void
    {
        self::assertSame(401, $this->call('store-uuid', 'whsec_' . base64_encode('another secret'), time())->status());
        self::assertSame(401, $this->call('another-store', self::SECRET, time())->status());
        self::assertSame(401, $this->call('store-uuid', self::SECRET, time() - Signature::TOLERANCE_SECONDS - 60)->status());
    }

    public function testRefusesAMessageWithoutAType(): void
    {
        self::assertSame(401, $this->call('store-uuid', self::SECRET, time(), ['store_id' => 'store-uuid'])->status());
    }

    public function testRefusesAnythingButAPost(): void
    {
        self::assertSame(405, ShopHttp::send('GET', $this->path())->status());
    }

    /**
     * A call as Connectato sends it (Order's StorePluginClient): the store
     * named in the signed body, no header of its own.
     *
     * @param string $store
     * @param string $secret
     * @param int $timestamp
     * @param array<string, string>|null $message
     *
     * @return \Connectato\PrestaShop\Api\Response
     */
    private function call($store, $secret, $timestamp, $message = null)
    {
        $body = (string) json_encode($message ?: ['type' => 'connectato_test.ping', 'store_id' => $store, 'occurred_at' => '2026-11-27T10:00:00.000000Z']);
        $id = 'msg_' . bin2hex(random_bytes(8));

        return ShopHttp::send('POST', $this->path(), [
            'Content-Type: application/json',
            'Accept: application/json',
            'webhook-id: ' . $id,
            'webhook-timestamp: ' . $timestamp,
            'webhook-signature: ' . Signature::sign($secret, $id, $timestamp, $body),
        ], $body);
    }

    /**
     * @return string the module's notify address, from the shop's root
     */
    private function path()
    {
        $context = \Context::getContext();
        self::assertNotNull($context);
        $link = $context->link;
        self::assertNotNull($link);
        $url = $link->getModuleLink('connectato', 'notify');

        return (string) parse_url($url, PHP_URL_PATH) . (parse_url($url, PHP_URL_QUERY) ? '?' . parse_url($url, PHP_URL_QUERY) : '');
    }
}
