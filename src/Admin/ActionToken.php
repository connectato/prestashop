<?php

namespace Connectato\PrestaShop\Admin;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The module's own token on its back office forms, beside PrestaShop's:
 * the shop's token check can be switched off, this one cannot. Bound to the
 * employee, to their login session (the employee cookie's session token,
 * PrestaShop 8 and 9: a new login, a new token) and to the shop's secret
 * cookie key.
 */
class ActionToken
{
    /**
     * @param int $employeeId
     *
     * @return string
     */
    public function forEmployee($employeeId)
    {
        return hash_hmac('sha256', 'connectato-admin:' . (int) $employeeId . ':' . $this->session(), _COOKIE_KEY_);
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

    /**
     * @return string the employee's login session, empty outside one (the command line)
     */
    protected function session()
    {
        $context = \Context::getContext();
        $cookie = $context !== null ? $context->cookie : null;

        return $cookie !== null && isset($cookie->session_token) ? (string) $cookie->session_token : '';
    }
}
