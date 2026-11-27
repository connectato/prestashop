<?php

namespace Connectato\PrestaShop\Prices;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * What a cart's quote is asked with (Connectato's quote request, plugin API
 * v1) and the hash of everything the quote depends on: a stored quote holds
 * for the cart while the hash is the same.
 */
final class QuoteRequest
{
    /** @var array<string, mixed> */
    private $body;

    /** @var string */
    private $hash;

    /**
     * @param array<string, mixed> $body
     * @param string $hash
     */
    public function __construct(array $body, $hash)
    {
        $this->body = $body;
        $this->hash = $hash;
    }

    /**
     * @return array<string, mixed>
     */
    public function body()
    {
        return $this->body;
    }

    /**
     * @return string the cart's currency (ISO 4217)
     */
    public function currency()
    {
        return isset($this->body['currency']) && is_string($this->body['currency']) ? $this->body['currency'] : '';
    }

    /**
     * @return string 64 hex characters
     */
    public function hash()
    {
        return $this->hash;
    }

    /**
     * @return bool whether the cart holds anything to ship
     */
    public function hasLines()
    {
        return isset($this->body['lines']) && is_array($this->body['lines']) && $this->body['lines'] !== [];
    }
}
