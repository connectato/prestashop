<?php

namespace Connectato\PrestaShop\Prices;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * A cart's stored quote: Connectato's prices for the cart as it was (its
 * hash), or the failure to get them; asked again after `refreshAt`, and
 * sooner when the cart changes.
 */
final class CartQuote
{
    /** How long an answer is kept before it is asked again: as long as Connectato keeps a courier's answer (`shipment.cart_quotes.ttl_seconds`). */
    public const ANSWER_SECONDS = 900;

    /** How long a failure is kept: the pages after it do not wait for Connectato again. */
    public const FAILURE_SECONDS = 60;

    /** @var string */
    private $hash;

    /** @var bool */
    private $answered;

    /** @var array<string, string> option id => amount */
    private $amounts;

    /** @var int */
    private $refreshAt;

    /**
     * @param string $hash
     * @param bool $answered
     * @param array<string, string> $amounts
     * @param int $refreshAt
     */
    public function __construct($hash, $answered, array $amounts, $refreshAt)
    {
        $this->hash = $hash;
        $this->answered = $answered;
        $this->amounts = $amounts;
        $this->refreshAt = $refreshAt;
    }

    /**
     * @param string $hash
     * @param array<string, string> $amounts the options offered, by id
     * @param int $now
     *
     * @return self
     */
    public static function answered($hash, array $amounts, $now)
    {
        return new self($hash, true, $amounts, $now + self::ANSWER_SECONDS);
    }

    /**
     * @param string $hash
     * @param int $now
     *
     * @return self
     */
    public static function failed($hash, $now)
    {
        return new self($hash, false, [], $now + self::FAILURE_SECONDS);
    }

    /**
     * @return string
     */
    public function hash()
    {
        return $this->hash;
    }

    /**
     * @return bool false when Connectato gave no answer
     */
    public function isAnswered()
    {
        return $this->answered;
    }

    /**
     * @return array<string, string>
     */
    public function amounts()
    {
        return $this->amounts;
    }

    /**
     * @param string $optionId
     *
     * @return string|null null when the quote does not offer the option
     */
    public function amount($optionId)
    {
        return isset($this->amounts[$optionId]) ? $this->amounts[$optionId] : null;
    }

    /**
     * @return int
     */
    public function refreshAt()
    {
        return $this->refreshAt;
    }

    /**
     * @param string $hash the cart's as it is now
     * @param int $now
     *
     * @return bool
     */
    public function holdsFor($hash, $now)
    {
        return hash_equals($this->hash, $hash) && $now < $this->refreshAt;
    }
}
