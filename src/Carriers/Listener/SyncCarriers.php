<?php

namespace Connectato\PrestaShop\Carriers\Listener;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Carriers\CarrierSync;
use Connectato\PrestaShop\Support\Listener;

/**
 * Connectato says the store's delivery options changed: the carriers
 * follow. A failure is thrown, so Connectato's call is answered 500 and
 * sent again.
 */
final class SyncCarriers implements Listener
{
    /** @var CarrierSync */
    private $sync;

    public function __construct(CarrierSync $sync)
    {
        $this->sync = $sync;
    }

    public function handle($shopId, array $payload)
    {
        $this->sync->sync($shopId);
    }
}
