<?php

namespace Connectato\PrestaShop\Connection;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The secret a connect starts with: sent to Connectato, handed back with the
 * code, good once and for a short while. Only its hash is kept.
 */
final class ConnectState
{
    public const TTL_SECONDS = 900;

    /** @var ShopSettings */
    private $settings;

    public function __construct(ShopSettings $settings)
    {
        $this->settings = $settings;
    }

    /**
     * A new state for the shop, replacing any pending one.
     *
     * @param int $shopId
     * @param int $now
     *
     * @return string
     */
    public function issue($shopId, $now)
    {
        $state = bin2hex(random_bytes(32));
        $this->settings->set(ShopSettings::CONNECT_STATE, hash('sha256', $state) . ':' . ($now + self::TTL_SECONDS), $shopId);

        return $state;
    }

    /**
     * Whether the state is the shop's pending one, not expired; either way,
     * no state is pending after.
     *
     * @param int $shopId
     * @param string $state
     * @param int $now
     *
     * @return bool
     */
    public function consume($shopId, $state, $now)
    {
        $pending = explode(':', $this->settings->get(ShopSettings::CONNECT_STATE, $shopId));
        $this->settings->set(ShopSettings::CONNECT_STATE, '', $shopId);

        if (count($pending) !== 2 || $state === '' || (int) $pending[1] < $now) {
            return false;
        }

        return hash_equals($pending[0], hash('sha256', $state));
    }
}
