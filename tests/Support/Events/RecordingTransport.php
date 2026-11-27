<?php

namespace Connectato\PrestaShop\Tests\Support\Events;

use Connectato\PrestaShop\Api\Response;
use Connectato\PrestaShop\Api\Transport;

/**
 * Connectato's webhook endpoint as a test sees it: each request recorded
 * with its timeout, each answer queued (nothing answering once they run out).
 */
final class RecordingTransport implements Transport
{
    /** @var list<array{method: string, url: string, headers: array<string, string>, body: string, timeout: int}> */
    private $requests = [];

    /** @var list<Response> */
    private $answers;

    public function __construct(Response ...$answers)
    {
        $this->answers = array_values($answers);
    }

    /**
     * The requests so far.
     *
     * @return list<array{method: string, url: string, headers: array<string, string>, body: string, timeout: int}>
     */
    public function requests()
    {
        return $this->requests;
    }

    public function send($method, $url, array $headers, $body, $timeout)
    {
        $this->requests[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body, 'timeout' => $timeout];

        return array_shift($this->answers) ?: new Response(0, '');
    }
}
