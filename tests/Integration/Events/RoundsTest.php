<?php

namespace Connectato\PrestaShop\Tests\Integration\Events;

use Connectato\PrestaShop\Api\Response;
use Connectato\PrestaShop\Connection\Connection;
use Connectato\PrestaShop\Connection\ShopSettings;
use Connectato\PrestaShop\Events\FlushAtShutdown;
use Connectato\PrestaShop\Events\Hook\SendOnBackOffice;
use Connectato\PrestaShop\Events\OrderEvent;
use Connectato\PrestaShop\Events\Outbox;
use Connectato\PrestaShop\Events\OutboxFlusher;
use Connectato\PrestaShop\Events\WebhookSender;
use Connectato\PrestaShop\Tests\Support\Events\FakeRequestEnd;
use Connectato\PrestaShop\Tests\Support\Events\OutboxTable;
use Connectato\PrestaShop\Tests\Support\Events\RecordingTransport;
use Connectato\PrestaShop\Tests\Support\Events\RecordingWake;
use Connectato\PrestaShop\Tests\Support\IntegrationTestCase;

/**
 * When a round of sending happens: once per request, after it, the largest
 * asked; on a back office page, never on another.
 */
final class RoundsTest extends IntegrationTestCase
{
    /** @var Outbox */
    private $outbox;

    /** @var RecordingTransport */
    private $transport;

    /** @var FlushAtShutdown */
    private $flush;

    /** @var FakeRequestEnd */
    private $end;

    /** @var RecordingWake */
    private $wake;

    protected function setUp(): void
    {
        parent::setUp();
        $this->outbox = OutboxTable::create();
        $settings = new ShopSettings();
        $settings->saveConnection($this->shopId(), new Connection('store-uuid', 'https://connectato.test/webhooks/store-uuid', 'whsec_c2VjcmV0'));
        $this->transport = new RecordingTransport(...array_fill(0, 20, new Response(200, 'OK')));
        $this->end = new FakeRequestEnd();
        $this->wake = new RecordingWake();
        $this->flush = new FlushAtShutdown(new OutboxFlusher($this->outbox, $settings, new WebhookSender($this->transport, $this->module->version)), $this->end, $this->wake);
    }

    protected function tearDown(): void
    {
        // The round this process registered for its shutdown finds nothing asked.
        $this->flush->run();
        OutboxTable::drop();
        parent::tearDown();
    }

    public function testARequestRunsOneRoundTheLargestAsked(): void
    {
        $this->waiting(12);

        $this->flush->schedule(FlushAtShutdown::AFTER_EVENT);
        $this->flush->schedule(FlushAtShutdown::BACK_OFFICE);
        $this->flush->schedule(FlushAtShutdown::AFTER_EVENT);
        self::assertSame(FlushAtShutdown::BACK_OFFICE, $this->flush->scheduled());
        self::assertSame(12, $this->outbox->counts($this->shopId())['waiting'], 'Nothing is sent before the request ends.');

        $this->flush->run();
        $this->flush->run();

        self::assertCount(FlushAtShutdown::BACK_OFFICE, $this->transport->requests(), 'One round per request, the largest asked.');
        self::assertSame(2, $this->outbox->counts($this->shopId())['waiting']);
    }

    public function testABuyerNeverWaitsWhereTheAnswerCannotGoFirstTheFlushCallSends(): void
    {
        $this->waiting(3);
        $this->end->buyerWaits = true;

        $this->flush->schedule(FlushAtShutdown::AFTER_EVENT);
        $this->flush->run();

        self::assertSame([], $this->transport->requests(), 'nothing sent in the buyer\'s request');
        self::assertSame([[$this->shopId(), FlushAtShutdown::AFTER_EVENT]], $this->wake->calls);
        self::assertSame(3, $this->outbox->counts($this->shopId())['waiting']);
    }

    public function testABuyersRequestThatAnswersFirstSendsAfterTheAnswer(): void
    {
        $this->waiting(2);
        $this->end->buyerWaits = true;
        $this->end->canAnswerFirst = true;

        $this->flush->schedule(FlushAtShutdown::AFTER_EVENT);
        $this->flush->run();

        self::assertTrue($this->end->answered);
        self::assertCount(2, $this->transport->requests());
        self::assertSame([], $this->wake->calls);
    }

    public function testABackOfficePageAsksARound(): void
    {
        $this->waiting(1);
        $hook = new SendOnBackOffice($this->flush);

        foreach ([1, 3, 0, '1'] as $type) {
            $hook->handle(['controller_type' => $type]);
        }
        self::assertSame(0, $this->flush->scheduled(), 'The storefront and module front controllers ask none.');

        $hook->handle(['controller_type' => '2']);
        self::assertSame(FlushAtShutdown::BACK_OFFICE, $this->flush->scheduled());
        $this->flush->run();
        self::assertCount(1, $this->transport->requests());
    }

    /**
     * @param int $count
     *
     * @return void
     */
    private function waiting($count)
    {
        for ($orderId = 1; $orderId <= $count; ++$orderId) {
            $this->outbox->record($this->shopId(), $orderId, OrderEvent::CREATED, time() - 1);
        }
    }
}
