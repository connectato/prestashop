<?php

namespace Connectato\PrestaShop\Support;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Reacts to one of the module's events (Events), for the feature that
 * declares it. Throwing tells the caller the event was not handled (a call
 * from Connectato is then answered 500 and sent again).
 */
interface Listener
{
    /**
     * @param int $shopId
     * @param array<string, mixed> $payload
     *
     * @return void
     */
    public function handle($shopId, array $payload);
}
