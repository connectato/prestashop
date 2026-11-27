<?php

namespace Connectato\PrestaShop\Api;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * What came back from one HTTP call: the status (0 when nothing answered),
 * the headers (lowercased names), the body, and the JSON it holds, if any.
 */
final class Response
{
    /** @var int */
    private $status;

    /** @var string */
    private $body;

    /** @var array<string, string> */
    private $headers;

    /**
     * @param int $status
     * @param string $body
     * @param array<string, string> $headers lowercased names
     */
    public function __construct($status, $body, array $headers = [])
    {
        $this->status = $status;
        $this->body = $body;
        $this->headers = $headers;
    }

    /**
     * @param string $name any case
     *
     * @return string empty when the answer has no such header
     */
    public function header($name)
    {
        $name = strtolower($name);

        return isset($this->headers[$name]) ? $this->headers[$name] : '';
    }

    /**
     * @return int
     */
    public function status()
    {
        return $this->status;
    }

    /**
     * @return bool
     */
    public function successful()
    {
        return $this->status >= 200 && $this->status < 300;
    }

    /**
     * @return array<mixed> the JSON in the body, empty when there is none
     */
    public function json()
    {
        $decoded = json_decode($this->body, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * The JSON field as a string, empty when missing or not a string.
     *
     * @param string $field
     *
     * @return string
     */
    public function string($field)
    {
        $json = $this->json();

        return isset($json[$field]) && is_string($json[$field]) ? $json[$field] : '';
    }
}
