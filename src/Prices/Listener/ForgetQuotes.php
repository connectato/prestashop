<?php

namespace Connectato\PrestaShop\Prices\Listener;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Prices\CartQuotes;
use Connectato\PrestaShop\Support\Listener;

/**
 * The shop's options changed, or it was connected or disconnected: no
 * stored quote prices its carts any more.
 */
final class ForgetQuotes implements Listener
{
    /** @var CartQuotes */
    private $quotes;

    public function __construct(CartQuotes $quotes)
    {
        $this->quotes = $quotes;
    }

    public function handle($shopId, array $payload)
    {
        $this->quotes->forgetShop($shopId);
    }
}
