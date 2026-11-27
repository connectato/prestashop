<?php

namespace Connectato\PrestaShop\Events;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * What went wrong recording or sending an event, in the shop's own log:
 * never in the buyer's or the employee's way, never a secret.
 */
final class FailureLog
{
    /**
     * @param string $while what was being done, as `recording order.created`
     *
     * @return void
     */
    public static function add(\Throwable $exception, $while)
    {
        try {
            \PrestaShopLogger::addLog('Connectato: ' . get_class($exception) . ' ' . $while . ': ' . $exception->getMessage(), 3, null, 'Module');
        } catch (\Throwable $ignored) {
            // The log itself failing must not reach the request either.
        }
    }
}
