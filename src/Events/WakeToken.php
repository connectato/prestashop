<?php

namespace Connectato\PrestaShop\Events;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The token of the module's flush call, per shop, from the shop's secret
 * cookie key: only the shop itself wakes its own sending.
 */
final class WakeToken
{
    /**
     * @param int $shopId
     *
     * @return string
     */
    public function of($shopId)
    {
        return hash_hmac('sha256', 'connectato-flush:' . (int) $shopId, _COOKIE_KEY_);
    }

    /**
     * @param mixed $token
     * @param int $shopId
     *
     * @return bool
     */
    public function isValid($token, $shopId)
    {
        return is_string($token) && hash_equals($this->of($shopId), $token);
    }
}
