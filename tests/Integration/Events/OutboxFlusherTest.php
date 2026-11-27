<?php

namespace Connectato\PrestaShop\Tests\Integration\Events;

use Connectato\PrestaShop\Api\ConnectatoApi;
use Connectato\PrestaShop\Api\Response;
use Connectato\PrestaShop\Api\Signature;
use Connectato\PrestaShop\Connection\Connection;
use Connectato\PrestaShop\Connection\ShopSettings;
use Connectato\PrestaShop\Events\Backoff;
use Connectato\PrestaShop\Events\OrderEvent;
use Connectato\PrestaShop\Events\Outbox;
use Connectato\PrestaShop\Events\OutboxFlusher;
use Connectato\PrestaShop\Events\WebhookSender;
use Connectato\PrestaShop\Tests\Support\Events\OutboxTable;
use Connectato\PrestaShop\Tests\Support\Events\RecordingTransport;
use Connectato\PrestaShop\Tests\Support\IntegrationTestCase;

final class OutboxFlusherTest extends IntegrationTestCase
{
    public const NOW = 1800000000;

    public const SECRET = 'whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw';

    public const WEBHOOK_URL = 'https://connectato.test/webhooks/store-uuid';

    /** @var Outbox */
    private $outbox;

    /** @var ShopSettings */
    private $settings;

    protected function setUp(): void
    {
        parent::setUp();
        $this->outbox = OutboxTable::create();
        $this->settings = new ShopSettings();
        $this->settings->saveConnection($this->shopId(), new Connection('store-uuid', self::WEBHOOK_URL, self::SECRET));
    }

    protected function tearDown(): void
    {
        OutboxTable::drop();
        parent::tearDown();
    }

    public function testSendsEachEventDueSignedAsConnectatosDriverVerifiesIt(): void
    {
        $this->outbox->record($this->shopId(), 10, OrderEvent::CREATED, self::NOW - 5);
        $this->outbox->record($this->shopId(), 11, OrderEvent::SHIPPING_CHANGED, self::NOW - 3);
        $transport = new RecordingTransport(new Response(200, 'OK'), new Response(200, 'OK'));

        self::assertSame(2, $this->flusher($transport)->flush(5, self::NOW));

        self::assertCount(2, $transport->requests());
        $ids = [];
        foreach ($transport->requests() as $index => $request) {
            self::assertSame('POST', $request['method']);
            self::assertSame(self::WEBHOOK_URL, $request['url']);
            self::assertSame(WebhookSender::TIMEOUT_SECONDS, $request['timeout']);
            $headers = $request['headers'];
            self::assertSame('application/json', $headers['Content-Type']);
            self::assertSame($this->module->version, $headers[ConnectatoApi::VERSION_HEADER]);
            self::assertSame((string) self::NOW, $headers['webhook-timestamp']);
            self::assertTrue(Signature::verify(self::SECRET, $headers['webhook-id'], $headers['webhook-timestamp'], $request['body'], $headers['webhook-signature'], self::NOW));
            $ids[] = $headers['webhook-id'];

            $body = json_decode($request['body'], true);
            self::assertIsArray($body);
            self::assertSame($index === 0
                ? ['type' => OrderEvent::CREATED, 'timestamp' => gmdate('Y-m-d\TH:i:s\Z', self::NOW - 5), 'data' => ['order_id' => 10]]
                : ['type' => OrderEvent::SHIPPING_CHANGED, 'timestamp' => gmdate('Y-m-d\TH:i:s\Z', self::NOW - 3), 'data' => ['order_id' => 11]], $body);
        }
        self::assertCount(2, array_unique($ids));

        $last = $this->outbox->lastSent($this->shopId());
        self::assertNotNull($last);
        self::assertSame(11, $last->orderId());
        self::assertSame(200, $last->answerStatus());
        self::assertSame(['waiting' => 0, 'failing' => 0, 'failed' => 0], $this->outbox->counts($this->shopId()));
    }

    public function testARefusalIsKeptWithItsWordsAndTheRoundGoesOn(): void
    {
        $this->outbox->record($this->shopId(), 10, OrderEvent::CREATED, self::NOW);
        $this->outbox->record($this->shopId(), 11, OrderEvent::CREATED, self::NOW);
        $transport = new RecordingTransport(new Response(401, '{"message":"Unauthorized."}'), new Response(200, 'OK'));

        self::assertSame(1, $this->flusher($transport)->flush(5, self::NOW));

        self::assertCount(2, $transport->requests());
        $refused = $this->outbox->ofOrder($this->shopId(), 10)[0];
        self::assertSame(OrderEvent::WAITING, $refused->state());
        self::assertSame(1, $refused->attempts());
        self::assertSame(401, $refused->answerStatus());
        self::assertSame('Unauthorized.', $refused->answer());
        self::assertSame(OrderEvent::SENT, $this->outbox->ofOrder($this->shopId(), 11)[0]->state());
    }

    public function testConnectatoNotAnsweringEndsTheRound(): void
    {
        foreach ([10, 11, 12] as $orderId) {
            $this->outbox->record($this->shopId(), $orderId, OrderEvent::CREATED, self::NOW);
        }
        $transport = new RecordingTransport();

        self::assertSame(0, $this->flusher($transport)->flush(5, self::NOW));

        self::assertCount(1, $transport->requests());
        self::assertSame(1, $this->outbox->ofOrder($this->shopId(), 10)[0]->attempts());
        self::assertSame(0, $this->outbox->ofOrder($this->shopId(), 11)[0]->attempts());
        self::assertSame(['waiting' => 2, 'failing' => 1, 'failed' => 0], $this->outbox->counts($this->shopId()));
        self::assertSame([11, 12], array_map(static function (OrderEvent $event) {
            return $event->orderId();
        }, $this->outbox->claim(5, self::NOW)), 'The events left are free for the next round.');
    }

    public function testSendsNoMoreThanItsRound(): void
    {
        foreach ([10, 11, 12] as $orderId) {
            $this->outbox->record($this->shopId(), $orderId, OrderEvent::CREATED, self::NOW);
        }
        $transport = new RecordingTransport(new Response(200, 'OK'), new Response(200, 'OK'), new Response(200, 'OK'));

        self::assertSame(2, $this->flusher($transport)->flush(2, self::NOW));
        self::assertSame(['waiting' => 1, 'failing' => 0, 'failed' => 0], $this->outbox->counts($this->shopId()));
    }

    public function testARoundStartsNoSendOnceItsTimeIsUp(): void
    {
        foreach ([10, 11, 12] as $orderId) {
            $this->outbox->record($this->shopId(), $orderId, OrderEvent::CREATED, self::NOW);
        }
        $transport = new RecordingTransport(new Response(200, 'OK'), new Response(200, 'OK'), new Response(200, 'OK'));
        $flusher = new OutboxFlusher($this->outbox, $this->settings, new WebhookSender($transport, $this->module->version), 0.0);

        self::assertSame(1, $flusher->flush(5, self::NOW));

        self::assertSame(['waiting' => 2, 'failing' => 0, 'failed' => 0], $this->outbox->counts($this->shopId()));
        self::assertTrue($this->outbox->due(self::NOW), 'The events left are free for the next round.');
    }

    public function testSendsAFailedEventAgainAfterItsBackoffAsANewMessage(): void
    {
        $this->outbox->record($this->shopId(), 10, OrderEvent::UPDATED, self::NOW);
        $transport = new RecordingTransport(new Response(503, ''), new Response(200, 'OK'));
        $flusher = $this->flusher($transport);

        self::assertSame(0, $flusher->flush(5, self::NOW));
        self::assertSame(0, $flusher->flush(5, self::NOW + Backoff::FIRST_DELAY_SECONDS - 1), 'Not before its backoff.');
        self::assertSame(1, $this->outbox->ofOrder($this->shopId(), 10)[0]->attempts());

        self::assertSame(1, $flusher->flush(5, self::NOW + Backoff::FIRST_DELAY_SECONDS));
        $requests = $transport->requests();
        self::assertCount(2, $requests);
        self::assertNotSame($requests[0]['headers']['webhook-id'], $requests[1]['headers']['webhook-id']);
        self::assertSame($requests[0]['body'], $requests[1]['body']);
        $event = $this->outbox->ofOrder($this->shopId(), 10)[0];
        self::assertSame(OrderEvent::SENT, $event->state());
        self::assertSame(2, $event->attempts());
    }

    public function testCallsNothingWhenNothingIsDue(): void
    {
        $transport = new RecordingTransport();

        self::assertSame(0, $this->flusher($transport)->flush(5, self::NOW));
        self::assertSame([], $transport->requests());
    }

    public function testDropsTheEventsOfAShopNoLongerConnected(): void
    {
        $this->outbox->record($this->shopId(), 10, OrderEvent::CREATED, self::NOW);
        $this->settings->forgetConnection($this->shopId());
        $transport = new RecordingTransport();

        $this->flusher($transport)->flush(5, self::NOW);

        self::assertSame([], $transport->requests());
        self::assertSame(0, OutboxTable::count());
    }

    /**
     * @return OutboxFlusher
     */
    private function flusher(RecordingTransport $transport)
    {
        return new OutboxFlusher($this->outbox, $this->settings, new WebhookSender($transport, $this->module->version));
    }
}
