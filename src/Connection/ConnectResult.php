<?php

namespace Connectato\PrestaShop\Connection;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * How a connect ended: connected, or why not (one of the reasons below, and
 * Connectato's own words when it refused).
 */
final class ConnectResult
{
    /** The state is not the pending one, or expired: start again. */
    public const EXPIRED = 'expired';

    /** The Webservice key could not be set up. */
    public const WEBSERVICE = 'webservice';

    /** Connectato did not answer. */
    public const UNREACHABLE = 'unreachable';

    /** Connectato answered with a refusal. */
    public const REFUSED = 'refused';

    /** @var string|null */
    private $failure;

    /** @var string */
    private $detail;

    /**
     * @param string|null $failure
     * @param string $detail
     */
    private function __construct($failure, $detail)
    {
        $this->failure = $failure;
        $this->detail = $detail;
    }

    /**
     * @return self
     */
    public static function connected()
    {
        return new self(null, '');
    }

    /**
     * @param string $failure
     * @param string $detail
     *
     * @return self
     */
    public static function failed($failure, $detail = '')
    {
        return new self($failure, $detail);
    }

    /**
     * @return bool
     */
    public function isConnected()
    {
        return $this->failure === null;
    }

    /**
     * @return string|null
     */
    public function failure()
    {
        return $this->failure;
    }

    /**
     * @return string
     */
    public function detail()
    {
        return $this->detail;
    }
}
