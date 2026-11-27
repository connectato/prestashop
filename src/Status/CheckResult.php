<?php

namespace Connectato\PrestaShop\Status;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * What one check found: its state, why (a reason the check words) and the
 * values its line names.
 */
final class CheckResult
{
    public const OK = 'ok';

    /** Works, though something is behind (an older module). */
    public const WARNING = 'warning';

    public const FAILED = 'failed';

    /** Not checked: what it depends on did not answer. */
    public const UNKNOWN = 'unknown';

    /** @var string */
    private $state;

    /** @var string */
    private $reason;

    /** @var array<string, string> */
    private $parameters;

    /**
     * @param string $state
     * @param string $reason
     * @param array<string, string> $parameters as `%url%` => value
     */
    private function __construct($state, $reason, array $parameters)
    {
        $this->state = $state;
        $this->reason = $reason;
        $this->parameters = $parameters;
    }

    /**
     * @param string $reason
     * @param array<string, string> $parameters
     *
     * @return self
     */
    public static function ok($reason, array $parameters = [])
    {
        return new self(self::OK, $reason, $parameters);
    }

    /**
     * @param string $reason
     * @param array<string, string> $parameters
     *
     * @return self
     */
    public static function warning($reason, array $parameters = [])
    {
        return new self(self::WARNING, $reason, $parameters);
    }

    /**
     * @param string $reason
     * @param array<string, string> $parameters
     *
     * @return self
     */
    public static function failed($reason, array $parameters = [])
    {
        return new self(self::FAILED, $reason, $parameters);
    }

    /**
     * @param string $reason
     * @param array<string, string> $parameters
     *
     * @return self
     */
    public static function unknown($reason, array $parameters = [])
    {
        return new self(self::UNKNOWN, $reason, $parameters);
    }

    /**
     * @return string one of OK, WARNING, FAILED, UNKNOWN
     */
    public function state()
    {
        return $this->state;
    }

    /**
     * @return string
     */
    public function reason()
    {
        return $this->reason;
    }

    /**
     * @return array<string, string>
     */
    public function parameters()
    {
        return $this->parameters;
    }
}
