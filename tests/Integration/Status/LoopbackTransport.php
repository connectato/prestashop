<?php

namespace Connectato\PrestaShop\Tests\Integration\Status;

use Connectato\PrestaShop\Api\Response;
use Connectato\PrestaShop\Api\Transport;

/**
 * The shop's public address as a test reaches it from inside its container:
 * the request keeps its host and goes to the container's own web server (the
 * published port answers only outside it). It can drop the `Authorization`
 * header on the way, as a server that strips it does before PHP.
 */
final class LoopbackTransport implements Transport
{
    /** @var bool */
    private $dropsAuthorization;

    /** @var list<array{url: string, headers: array<string, string>}> */
    public $requests = [];

    /**
     * @param bool $dropsAuthorization
     */
    public function __construct($dropsAuthorization = false)
    {
        $this->dropsAuthorization = $dropsAuthorization;
    }

    public function send($method, $url, array $headers, $body, $timeout)
    {
        $this->requests[] = ['url' => $url, 'headers' => $headers];

        if ($this->dropsAuthorization) {
            unset($headers['Authorization']);
        }

        $parts = parse_url($url);
        if (!is_array($parts) || !isset($parts['host'])) {
            return new Response(0, '');
        }

        // A shop on HTTPS (behind the tunnel) is reached as the tunnel reaches it.
        if (isset($parts['scheme']) && $parts['scheme'] === 'https') {
            $url = 'http' . substr($url, 5);
            $headers['X-Forwarded-Proto'] = 'https';
        }

        $port = isset($parts['port']) ? $parts['port'] : 80;
        $handle = curl_init($url);
        if ($handle === false) {
            return new Response(0, '');
        }

        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }

        curl_setopt_array($handle, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $lines,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECT_TO => [$parts['host'] . ':' . $port . ':127.0.0.1:80'],
        ]);

        $received = [];
        curl_setopt($handle, CURLOPT_HEADERFUNCTION, static function ($handle, string $line) use (&$received) {
            $pair = explode(':', $line, 2);
            if (count($pair) === 2) {
                $received[strtolower(trim($pair[0]))] = trim($pair[1]);
            }

            return strlen($line);
        });

        $answer = curl_exec($handle);

        return is_string($answer) ? new Response((int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE), $answer, $received) : new Response(0, '');
    }
}
