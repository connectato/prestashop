<?php

namespace Connectato\PrestaShop\Tests\Support;

use Connectato\PrestaShop\Api\Response;
use Connectato\PrestaShop\Api\Transport;

/**
 * Connectato as a test sees it: each request recorded, each answer queued.
 */
final class FakeTransport implements Transport
{
    /** @var list<array{method: string, url: string, headers: array<string, string>, body: string}> */
    public $requests = [];

    /** @var list<Response> */
    private $answers;

    public function __construct(Response ...$answers)
    {
        $this->answers = array_values($answers);
    }

    public function send($method, $url, array $headers, $body, $timeout)
    {
        $this->requests[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];

        return array_shift($this->answers) ?: new Response(0, '');
    }
}
