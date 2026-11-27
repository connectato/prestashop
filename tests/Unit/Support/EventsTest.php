<?php

namespace Connectato\PrestaShop\Tests\Unit\Support;

use Connectato\PrestaShop\Support\Container;
use Connectato\PrestaShop\Support\Events;
use Connectato\PrestaShop\Tests\Support\RecordingListener;
use Connectato\PrestaShop\Tests\Support\SecondListener;
use PHPUnit\Framework\TestCase;

final class EventsTest extends TestCase
{
    public function testRunsEveryFeaturesListenersOfAnEventInOrder(): void
    {
        $first = new RecordingListener();
        $second = new SecondListener();
        $events = new Events(new Container([
            RecordingListener::class => static function () use ($first) {
                return $first;
            },
            SecondListener::class => static function () use ($second) {
                return $second;
            },
        ]), [
            ['connectato.delivery_options.changed' => RecordingListener::class],
            ['connectato.delivery_options.changed' => [SecondListener::class], Events::CONNECTED => SecondListener::class],
        ]);

        $events->dispatch('connectato.delivery_options.changed', 1, ['type' => 'delivery_options.changed']);

        self::assertSame([[1, ['type' => 'delivery_options.changed']]], $first->calls);
        self::assertSame([[1, ['type' => 'delivery_options.changed']]], $second->calls);
    }

    public function testAnEventNoFeatureListensToDoesNothing(): void
    {
        (new Events(new Container([]), []))->dispatch(Events::DISCONNECTED, 1);

        $this->addToAssertionCount(1);
    }
}
