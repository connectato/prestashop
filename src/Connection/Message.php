<?php

namespace Connectato\PrestaShop\Connection;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * One call from Connectato, verified: its type (as `delivery_options.changed`)
 * and the whole signed message.
 */
final class Message
{
    /** @var string */
    private $type;

    /** @var array<string, mixed> */
    private $payload;

    /**
     * @param string $type
     * @param array<string, mixed> $payload
     */
    public function __construct($type, array $payload)
    {
        $this->type = $type;
        $this->payload = $payload;
    }

    /**
     * @return string
     */
    public function type()
    {
        return $this->type;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload()
    {
        return $this->payload;
    }
}
