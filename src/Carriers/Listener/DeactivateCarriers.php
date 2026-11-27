<?php

namespace Connectato\PrestaShop\Carriers\Listener;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Carriers\CarrierSync;
use Connectato\PrestaShop\Support\Listener;

/**
 * The shop was disconnected: no quote can price its carriers any more, so
 * they leave the checkout until it is connected again.
 */
final class DeactivateCarriers implements Listener
{
    /** @var CarrierSync */
    private $sync;

    public function __construct(CarrierSync $sync)
    {
        $this->sync = $sync;
    }

    public function handle($shopId, array $payload)
    {
        $this->sync->deactivate($shopId);
    }
}
