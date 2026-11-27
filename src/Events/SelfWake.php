<?php

namespace Connectato\PrestaShop\Events;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Where the request cannot answer the browser first (mod_php): the sending
 * moves to a request of its own, the module's flush call, which the buyer's
 * request only starts and never waits for (WAIT_MS). A shop its own address
 * cannot reach keeps the events for the next back office page.
 */
class SelfWake
{
    public const WAIT_MS = 300;

    /** @var WakeToken */
    private $tokens;

    public function __construct(WakeToken $tokens)
    {
        $this->tokens = $tokens;
    }

    /**
     * @param int $shopId
     * @param int $limit the most events the call sends
     *
     * @return void
     */
    public function wake($shopId, $limit)
    {
        $context = \Context::getContext();
        if ($context === null || $context->link === null) {
            return;
        }

        $url = $context->link->getModuleLink('connectato', 'flush', [], null, null, (int) $shopId);
        $handle = curl_init($url);
        if ($handle === false) {
            return;
        }

        curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query(['token' => $this->tokens->of($shopId), 'limit' => (int) $limit]),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_NOSIGNAL => true,
            CURLOPT_TIMEOUT_MS => self::WAIT_MS,
            CURLOPT_CONNECTTIMEOUT_MS => self::WAIT_MS,
        ]);
        curl_exec($handle);
    }
}
