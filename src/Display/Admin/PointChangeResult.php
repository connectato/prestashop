<?php

namespace Connectato\PrestaShop\Display\Admin;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * How a change of an order's pickup point went, with the sentence the
 * employee reads.
 */
final class PointChangeResult
{
    public const CHANGED = 'changed';

    public const UNCHANGED = 'unchanged';

    public const REFUSED = 'refused';

    /** @var string */
    private $outcome;

    /** @var string */
    private $message;

    /**
     * @param string $outcome
     * @param string $message
     */
    private function __construct($outcome, $message)
    {
        $this->outcome = $outcome;
        $this->message = $message;
    }

    /**
     * @param string $message
     *
     * @return self
     */
    public static function changed($message)
    {
        return new self(self::CHANGED, $message);
    }

    /**
     * The point asked is the order's already: nothing written, nothing sent.
     *
     * @param string $message
     *
     * @return self
     */
    public static function unchanged($message)
    {
        return new self(self::UNCHANGED, $message);
    }

    /**
     * @param string $message
     *
     * @return self
     */
    public static function refused($message)
    {
        return new self(self::REFUSED, $message);
    }

    /**
     * @return string
     */
    public function outcome()
    {
        return $this->outcome;
    }

    /**
     * @return bool
     */
    public function isRefused()
    {
        return $this->outcome === self::REFUSED;
    }

    /**
     * @return string
     */
    public function message()
    {
        return $this->message;
    }

    /**
     * @return array{type: string, text: string} as the panel shows it
     */
    public function toMessage()
    {
        return ['type' => $this->isRefused() ? 'danger' : 'success', 'text' => $this->message];
    }
}
