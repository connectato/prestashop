<?php

namespace Connectato\PrestaShop\Events;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * When a send that failed is tried again: a minute after the first failure,
 * doubling each time up to six hours, for at most twelve attempts (about a
 * day). Connectato's scheduled pull catches whatever is never delivered.
 */
final class Backoff
{
    public const FIRST_DELAY_SECONDS = 60;

    public const MAX_DELAY_SECONDS = 21600;

    public const MAX_ATTEMPTS = 12;

    /**
     * @param int $attempts the attempts made, the one that just failed included
     *
     * @return int seconds until the next attempt
     */
    public static function delay($attempts)
    {
        $exponent = max(0, min($attempts - 1, 20));

        return (int) min(self::MAX_DELAY_SECONDS, self::FIRST_DELAY_SECONDS * (2 ** $exponent));
    }

    /**
     * @param int $attempts the attempts made
     *
     * @return bool whether no attempt is left
     */
    public static function givesUp($attempts)
    {
        return $attempts >= self::MAX_ATTEMPTS;
    }
}
