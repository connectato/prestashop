<?php

namespace Connectato\PrestaShop\Events\Listener;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Events\Outbox;
use Connectato\PrestaShop\Support\Listener;

/**
 * A shop connected (again, maybe to another store) or disconnected: its
 * events of before are for a connection that is no more, never sent with
 * the next one's secret. Connectato's pull reads what they named.
 */
final class ForgetShopEvents implements Listener
{
    /** @var Outbox */
    private $outbox;

    public function __construct(Outbox $outbox)
    {
        $this->outbox = $outbox;
    }

    public function handle($shopId, array $payload)
    {
        $this->outbox->forgetShop($shopId);
    }
}
