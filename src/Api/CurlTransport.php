<?php

namespace Connectato\PrestaShop\Api;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * HTTP over ext-curl, the module's only client: no library, so nothing to
 * clash with another module's copy of it. TLS is verified, redirects are not
 * followed, and a call never outlasts its timeout.
 */
final class CurlTransport implements Transport
{
    public const CONNECT_TIMEOUT_SECONDS = 5;

    public function send($method, $url, array $headers, $body, $timeout)
    {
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
            CURLOPT_CONNECTTIMEOUT => min(self::CONNECT_TIMEOUT_SECONDS, $timeout),
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
        ]);

        if ($body !== '') {
            curl_setopt($handle, CURLOPT_POSTFIELDS, $body);
        }

        $answer = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);

        return new Response(is_string($answer) ? $status : 0, is_string($answer) ? $answer : '');
    }
}
