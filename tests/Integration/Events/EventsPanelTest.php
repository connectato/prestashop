<?php

namespace Connectato\PrestaShop\Tests\Integration\Events;

use Connectato\PrestaShop\Admin\PageContext;
use Connectato\PrestaShop\Connection\Connection;
use Connectato\PrestaShop\Connection\ShopSettings;
use Connectato\PrestaShop\Events\Admin\EventsPanel;
use Connectato\PrestaShop\Events\Backoff;
use Connectato\PrestaShop\Events\OrderEvent;
use Connectato\PrestaShop\Events\Outbox;
use Connectato\PrestaShop\Tests\Support\Events\OutboxTable;
use Connectato\PrestaShop\Tests\Support\IntegrationTestCase;

final class EventsPanelTest extends IntegrationTestCase
{
    /** @var Outbox */
    private $outbox;

    protected function setUp(): void
    {
        parent::setUp();
        $this->outbox = OutboxTable::create();
    }

    protected function tearDown(): void
    {
        OutboxTable::drop();
        parent::tearDown();
    }

    public function testShowsTheLastEventSentWithItsAnswerAndThoseNotSent(): void
    {
        (new ShopSettings())->saveConnection($this->shopId(), new Connection('store-uuid', 'https://connectato.test/webhooks/store-uuid', 'whsec_c2VjcmV0'));
        $now = time();
        foreach ([31, 32, 33, 34] as $orderId) {
            $this->outbox->record($this->shopId(), $orderId, OrderEvent::CREATED, $now);
        }
        $this->outbox->record($this->shopId(), 35, OrderEvent::SHIPPING_CHANGED, $now);
        $claimed = $this->outbox->claim(3, $now);
        $this->outbox->sent($claimed[0], 200, '', $now);
        $this->outbox->failed($claimed[1], 401, 'Unauthorized.', $now);
        OutboxTable::update('`attempts` = ' . (Backoff::MAX_ATTEMPTS - 1), $claimed[2]->id());
        $this->outbox->failed($this->outbox->ofOrder($this->shopId(), 33)[0], 0, '', $now);

        $html = $this->render();

        self::assertStringContainsString('Last event sent', $html);
        self::assertMatchesPattern('#<dd>New order</dd>\s*<dt>Order</dt>\s*<dd>31</dd>#', $html);
        self::assertStringContainsString('<code>HTTP 200</code>', $html);
        self::assertMatchesPattern('#Waiting to be sent</dt>\s*<dd>2</dd>#', $html);
        self::assertMatchesPattern('#Failed, to be sent again</dt>\s*<dd>1</dd>#', $html);
        self::assertMatchesPattern('#Sending given up</dt>\s*<dd>1</dd>#', $html);
        self::assertStringContainsString('<code>HTTP 401: Unauthorized.</code>', $html);
        self::assertStringContainsString('<code>No answer</code>', $html);
        self::assertStringContainsString('Shipping changed', $html);
        self::assertStringContainsString('Not sent yet', $html);
        self::assertStringNotContainsString('The shop is not connected', $html);
    }

    public function testSaysWhenTheShopIsNotConnectedAndNothingWasSent(): void
    {
        $html = $this->render();

        self::assertStringContainsString('The shop is not connected: no order events are sent.', $html);
        self::assertStringContainsString('No event was sent yet.', $html);
        self::assertStringNotContainsString('<table', $html);
    }

    /**
     * @return string
     */
    private function render()
    {
        $context = \Context::getContext();
        self::assertNotNull($context);
        self::assertNotNull($context->shop);
        self::assertNotNull($context->link);

        $page = new PageContext($context, $context->shop, $context->link, 'https://shop.test/admin-dev/index.php?controller=AdminModules&configure=connectato', 'token', $this->module->getLocalPath());

        return (new EventsPanel($this->outbox, new ShopSettings()))->render($page);
    }

    /**
     * @param string $pattern
     * @param string $html
     *
     * @return void
     */
    private static function assertMatchesPattern($pattern, $html)
    {
        self::assertSame(1, preg_match($pattern, $html), $pattern);
    }
}
