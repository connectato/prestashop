<?php

namespace Connectato\PrestaShop\Tests\Integration\Events;

use Connectato\PrestaShop\Events\Backoff;
use Connectato\PrestaShop\Events\OrderEvent;
use Connectato\PrestaShop\Events\Outbox;
use Connectato\PrestaShop\Tests\Support\Events\OutboxTable;
use PHPUnit\Framework\TestCase;

final class OutboxTest extends TestCase
{
    public const NOW = 1800000000;

    public const SHOP = 1;

    /** @var Outbox */
    private $outbox;

    protected function setUp(): void
    {
        $this->outbox = OutboxTable::create();
    }

    protected function tearDown(): void
    {
        OutboxTable::drop();
    }

    public function testKeepsOneWaitingEventPerOrderAndType(): void
    {
        self::assertTrue($this->outbox->record(self::SHOP, 10, OrderEvent::UPDATED, self::NOW));
        self::assertFalse($this->outbox->record(self::SHOP, 10, OrderEvent::UPDATED, self::NOW + 1));
        self::assertTrue($this->outbox->record(self::SHOP, 10, OrderEvent::SHIPPING_CHANGED, self::NOW));
        self::assertTrue($this->outbox->record(self::SHOP, 11, OrderEvent::UPDATED, self::NOW));
        self::assertTrue($this->outbox->record(2, 10, OrderEvent::UPDATED, self::NOW));

        self::assertSame(4, OutboxTable::count());
    }

    public function testANewOrderCoversItsOtherEventsWaiting(): void
    {
        $this->outbox->record(self::SHOP, 10, OrderEvent::UPDATED, self::NOW);
        $this->outbox->record(self::SHOP, 10, OrderEvent::SHIPPING_CHANGED, self::NOW);

        self::assertTrue($this->outbox->record(self::SHOP, 10, OrderEvent::CREATED, self::NOW));
        self::assertFalse($this->outbox->record(self::SHOP, 10, OrderEvent::UPDATED, self::NOW));
        self::assertFalse($this->outbox->record(self::SHOP, 10, OrderEvent::SHIPPING_CHANGED, self::NOW));

        self::assertSame([OrderEvent::CREATED], $this->types(10));
    }

    public function testTwoClaimsNeverTakeTheSameEvent(): void
    {
        $this->outbox->record(self::SHOP, 10, OrderEvent::CREATED, self::NOW);
        $this->outbox->record(self::SHOP, 11, OrderEvent::CREATED, self::NOW);
        $this->outbox->record(self::SHOP, 12, OrderEvent::CREATED, self::NOW);

        $first = $this->outbox->claim(2, self::NOW);
        $second = $this->outbox->claim(5, self::NOW);

        self::assertSame([10, 11], $this->orderIds($first));
        self::assertSame([12], $this->orderIds($second));
        self::assertSame([], $this->outbox->claim(5, self::NOW));
        self::assertFalse($this->outbox->due(self::NOW));
    }

    public function testAClaimLeftByARequestThatDiedIsTakenOver(): void
    {
        $this->outbox->record(self::SHOP, 10, OrderEvent::CREATED, self::NOW);
        $lost = $this->outbox->claim(1, self::NOW);

        self::assertSame([], $this->outbox->claim(1, self::NOW + Outbox::STALE_CLAIM_SECONDS));
        $taken = $this->outbox->claim(1, self::NOW + Outbox::STALE_CLAIM_SECONDS + 1);
        self::assertSame([10], $this->orderIds($taken));

        // The request that died never settles it after: the claim is no longer its.
        $this->outbox->sent($lost[0], 200, '', self::NOW + 400);
        self::assertSame(OrderEvent::WAITING, $this->only(10)->state());

        $this->outbox->sent($taken[0], 200, '', self::NOW + 400);
        self::assertSame(OrderEvent::SENT, $this->only(10)->state());
    }

    public function testWhatHappensWhileAnEventIsBeingSentIsANewEvent(): void
    {
        $this->outbox->record(self::SHOP, 10, OrderEvent::UPDATED, self::NOW);
        $this->outbox->claim(1, self::NOW);

        self::assertTrue($this->outbox->record(self::SHOP, 10, OrderEvent::UPDATED, self::NOW + 1));
        self::assertSame(2, OutboxTable::count());
    }

    public function testAFailedSendWaitsItsBackoffWithItsAnswer(): void
    {
        $this->outbox->record(self::SHOP, 10, OrderEvent::CREATED, self::NOW);
        $claimed = $this->outbox->claim(1, self::NOW);

        $this->outbox->failed($claimed[0], 503, 'Service unavailable', self::NOW);

        $event = $this->only(10);
        self::assertSame(OrderEvent::WAITING, $event->state());
        self::assertSame(1, $event->attempts());
        self::assertSame(self::NOW + Backoff::FIRST_DELAY_SECONDS, $event->availableAt());
        self::assertSame(self::NOW, $event->attemptedAt());
        self::assertSame(503, $event->answerStatus());
        self::assertSame('Service unavailable', $event->answer());
        self::assertFalse($this->outbox->due(self::NOW + Backoff::FIRST_DELAY_SECONDS - 1));
        self::assertTrue($this->outbox->due(self::NOW + Backoff::FIRST_DELAY_SECONDS));
        self::assertFalse($this->outbox->record(self::SHOP, 10, OrderEvent::CREATED, self::NOW), 'Waiting again, it holds its place.');
    }

    public function testTheLastAttemptAllowedGivesUp(): void
    {
        $this->outbox->record(self::SHOP, 10, OrderEvent::CREATED, self::NOW);
        OutboxTable::update('`attempts` = ' . (Backoff::MAX_ATTEMPTS - 1), $this->only(10)->id());
        $claimed = $this->outbox->claim(1, self::NOW);

        $this->outbox->failed($claimed[0], 0, '', self::NOW);

        self::assertSame(OrderEvent::FAILED, $this->only(10)->state());
        self::assertSame(Backoff::MAX_ATTEMPTS, $this->only(10)->attempts());
        self::assertFalse($this->outbox->due(self::NOW + Backoff::MAX_DELAY_SECONDS));
        self::assertSame(['waiting' => 0, 'failing' => 0, 'failed' => 1], $this->outbox->counts(self::SHOP));
        self::assertTrue($this->outbox->record(self::SHOP, 10, OrderEvent::CREATED, self::NOW + 1), 'A new event of the order waits again.');
    }

    public function testAFailedEventGoesWhenANewerOneWaits(): void
    {
        $this->outbox->record(self::SHOP, 10, OrderEvent::UPDATED, self::NOW);
        $claimed = $this->outbox->claim(1, self::NOW);
        $this->outbox->record(self::SHOP, 10, OrderEvent::UPDATED, self::NOW + 1);

        $this->outbox->failed($claimed[0], 500, '', self::NOW + 1);

        $events = $this->outbox->ofOrder(self::SHOP, 10);
        self::assertCount(1, $events);
        self::assertSame(0, $events[0]->attempts());
    }

    public function testAFailedChangeGoesWhenTheOrdersCreationWaits(): void
    {
        $this->outbox->record(self::SHOP, 10, OrderEvent::SHIPPING_CHANGED, self::NOW);
        $claimed = $this->outbox->claim(1, self::NOW);
        $this->outbox->record(self::SHOP, 10, OrderEvent::CREATED, self::NOW + 1);

        $this->outbox->failed($claimed[0], 500, '', self::NOW + 1);

        self::assertSame([OrderEvent::CREATED], $this->types(10));
    }

    public function testAReleasedEventWaitsAgainUncounted(): void
    {
        $this->outbox->record(self::SHOP, 10, OrderEvent::CREATED, self::NOW);
        $claimed = $this->outbox->claim(1, self::NOW);

        $this->outbox->release($claimed[0]);

        $event = $this->only(10);
        self::assertSame(OrderEvent::WAITING, $event->state());
        self::assertSame(0, $event->attempts());
        self::assertNull($event->attemptedAt());
        self::assertTrue($this->outbox->due(self::NOW));
        self::assertFalse($this->outbox->record(self::SHOP, 10, OrderEvent::CREATED, self::NOW));
    }

    public function testKeepsTheStartOfTheAnswerAsValidText(): void
    {
        $this->outbox->record(self::SHOP, 10, OrderEvent::CREATED, self::NOW);
        $this->outbox->record(self::SHOP, 11, OrderEvent::CREATED, self::NOW);
        $claimed = $this->outbox->claim(2, self::NOW);

        $this->outbox->sent($claimed[0], 200, str_repeat('ă', 300), self::NOW);
        $this->outbox->failed($claimed[1], 500, "\xC3\x28 not text", self::NOW);

        self::assertSame(str_repeat('ă', Outbox::ANSWER_LENGTH), $this->only(10)->answer());
        self::assertSame('', $this->only(11)->answer());
    }

    public function testPrunesOldSentAndGivenUpEventsButEachShopsLastSent(): void
    {
        $old = self::NOW - Outbox::KEEP_SECONDS - 1;
        foreach ([10, 11] as $orderId) {
            $this->outbox->record(self::SHOP, $orderId, OrderEvent::CREATED, $old);
        }
        $this->outbox->record(2, 20, OrderEvent::CREATED, $old);
        $this->outbox->record(self::SHOP, 12, OrderEvent::CREATED, $old);
        $this->outbox->record(self::SHOP, 13, OrderEvent::CREATED, $old);
        $claimed = $this->outbox->claim(5, $old);
        foreach ($claimed as $event) {
            if ($event->orderId() === 12) {
                OutboxTable::update('`attempts` = ' . (Backoff::MAX_ATTEMPTS - 1), $event->id());
                $this->outbox->failed($this->only(12, $event->claim()), 500, '', $old);
            } elseif ($event->orderId() === 13) {
                $this->outbox->release($event);
            } else {
                $this->outbox->sent($event, 200, '', $old);
            }
        }

        $this->outbox->prune(self::NOW);

        self::assertSame([], $this->outbox->ofOrder(self::SHOP, 10));
        self::assertNotNull($this->outbox->lastSent(self::SHOP));
        self::assertSame(11, $this->outbox->lastSent(self::SHOP)->orderId());
        self::assertNotNull($this->outbox->lastSent(2));
        self::assertSame([], $this->outbox->ofOrder(self::SHOP, 12), 'Given up long ago.');
        self::assertCount(1, $this->outbox->ofOrder(self::SHOP, 13), 'Waiting is never pruned.');
    }

    public function testForgetsOneShopsEventsOnly(): void
    {
        $this->outbox->record(self::SHOP, 10, OrderEvent::CREATED, self::NOW);
        $this->outbox->record(2, 10, OrderEvent::CREATED, self::NOW);

        $this->outbox->forgetShop(self::SHOP);

        self::assertSame([], $this->outbox->ofOrder(self::SHOP, 10));
        self::assertCount(1, $this->outbox->ofOrder(2, 10));
    }

    public function testCountsAndListsTheShopsEventsNotSent(): void
    {
        $this->outbox->record(self::SHOP, 10, OrderEvent::CREATED, self::NOW);
        $this->outbox->record(self::SHOP, 11, OrderEvent::CREATED, self::NOW);
        $this->outbox->record(self::SHOP, 12, OrderEvent::CREATED, self::NOW);
        $claimed = $this->outbox->claim(2, self::NOW);
        $this->outbox->sent($claimed[0], 200, '', self::NOW);
        $this->outbox->failed($claimed[1], 500, '', self::NOW);

        self::assertSame(['waiting' => 1, 'failing' => 1, 'failed' => 0], $this->outbox->counts(self::SHOP));
        self::assertSame([11, 12], $this->orderIds($this->outbox->unsent(self::SHOP, 10)));
        self::assertSame(['waiting' => 0, 'failing' => 0, 'failed' => 0], $this->outbox->counts(2));
    }

    /**
     * @param int $orderId
     *
     * @return list<string>
     */
    private function types($orderId)
    {
        return array_map(static function (OrderEvent $event) {
            return $event->type();
        }, $this->outbox->ofOrder(self::SHOP, $orderId));
    }

    /**
     * @param list<OrderEvent> $events
     *
     * @return list<int>
     */
    private function orderIds(array $events)
    {
        return array_map(static function (OrderEvent $event) {
            return $event->orderId();
        }, $events);
    }

    /**
     * @param int $orderId
     * @param string|null $claim
     *
     * @return OrderEvent
     */
    private function only($orderId, $claim = null)
    {
        $events = $this->outbox->ofOrder(self::SHOP, $orderId);
        self::assertCount(1, $events);
        self::assertTrue($claim === null || $events[0]->claim() === $claim);

        return $events[0];
    }
}
