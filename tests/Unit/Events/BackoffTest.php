<?php

namespace Connectato\PrestaShop\Tests\Unit\Events;

use Connectato\PrestaShop\Events\Backoff;
use PHPUnit\Framework\TestCase;

final class BackoffTest extends TestCase
{
    public function testDoublesFromAMinuteUpToSixHours(): void
    {
        $delays = [];
        for ($attempts = 1; $attempts <= Backoff::MAX_ATTEMPTS; ++$attempts) {
            $delays[] = Backoff::delay($attempts);
        }

        self::assertSame([60, 120, 240, 480, 960, 1920, 3840, 7680, 15360, 21600, 21600, 21600], $delays);
        self::assertSame(21600, Backoff::delay(500));
    }

    public function testGivesUpAfterTheLastAttemptAllowed(): void
    {
        self::assertFalse(Backoff::givesUp(Backoff::MAX_ATTEMPTS - 1));
        self::assertTrue(Backoff::givesUp(Backoff::MAX_ATTEMPTS));
    }
}
