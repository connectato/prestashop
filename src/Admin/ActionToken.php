<?php

namespace Connectato\PrestaShop\Admin;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The module's own token on its back office forms, beside PrestaShop's:
 * the shop's token check can be switched off, this one cannot. Bound to the
 * employee and the shop's secret cookie key.
 */
final class ActionToken
{
    /**
     * @param int $employeeId
     *
     * @return string
     */
    public function forEmployee($employeeId)
    {
        return hash_hmac('sha256', 'connectato-admin:' . (int) $employeeId, _COOKIE_KEY_);
    }

    /**
     * @param mixed $token
     * @param int $employeeId
     *
     * @return bool
     */
    public function isValid($token, $employeeId)
    {
        return is_string($token) && $employeeId > 0 && hash_equals($this->forEmployee($employeeId), $token);
    }
}
