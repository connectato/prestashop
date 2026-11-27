<?php

namespace Connectato\PrestaShop\Api;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Sends one HTTP request. Never throws for a failed call: nothing answering
 * is a response with status 0.
 */
interface Transport
{
    /**
     * @param 'GET'|'POST'|'PUT'|'PATCH'|'DELETE' $method
     * @param string $url
     * @param array<string, string> $headers
     * @param string $body
     * @param int $timeout the whole call, in seconds
     *
     * @return Response
     */
    public function send($method, $url, array $headers, $body, $timeout);
}
