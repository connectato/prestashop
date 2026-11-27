<?php

namespace Connectato\PrestaShop\Pickup;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The token the checkout page hands the module's front controller with a
 * point: bound to the shop and the buyer's cart and signed with the shop's
 * own secret (`_COOKIE_KEY_`), so another site cannot make the buyer's
 * browser choose a point for them. Never PrestaShop's static token, the
 * same for every guest.
 */
final class ChoiceToken
{
    /** @var string */
    private $secret;

    /**
     * @param string $secret
     */
    public function __construct($secret)
    {
        $this->secret = $secret;
    }

    /**
     * @param int $shopId
     * @param int $cartId
     *
     * @return string
     */
    public function of($shopId, $cartId)
    {
        return hash_hmac('sha256', 'connectato-pickup|' . (int) $shopId . '|' . (int) $cartId, $this->secret);
    }

    /**
     * @param int $shopId
     * @param int $cartId
     * @param mixed $token as the request sent it
     *
     * @return bool
     */
    public function matches($shopId, $cartId, $token)
    {
        return (int) $cartId > 0 && $this->secret !== '' && is_string($token) && hash_equals($this->of($shopId, $cartId), $token);
    }
}
