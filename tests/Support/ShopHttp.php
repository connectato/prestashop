<?php

namespace Connectato\PrestaShop\Tests\Support;

use Connectato\PrestaShop\Api\Response;

/**
 * Calls the shop the tests run in over real HTTP: to its own domain (which
 * names the shop), connected to the container's own web server, as HTTPS
 * when the shop is (the tunnel ends HTTPS in front of it).
 */
final class ShopHttp
{
    /**
     * @param 'GET'|'POST' $method
     * @param string $path from the shop's root, as `/api/orders`
     * @param list<string> $headers
     * @param string $body
     * @param string|null $user Basic authentication user (a Webservice key)
     *
     * @return Response
     */
    public static function send($method, $path, array $headers = [], $body = '', $user = null)
    {
        $domain = \Tools::getShopDomain();
        $port = strpos($domain, ':') !== false ? substr($domain, strpos($domain, ':') + 1) : '80';
        $host = strpos($domain, ':') !== false ? substr($domain, 0, strpos($domain, ':')) : $domain;

        $handle = curl_init('http://' . $domain . $path);
        if ($handle === false) {
            return new Response(0, '');
        }

        // A shop on HTTPS (behind the tunnel) is reached as the tunnel reaches it.
        if (\Configuration::get('PS_SSL_ENABLED')) {
            $headers[] = 'X-Forwarded-Proto: https';
        }

        curl_setopt_array($handle, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_CONNECT_TO => [$host . ':' . $port . ':127.0.0.1:80'],
        ]);

        if ($body !== '') {
            curl_setopt($handle, CURLOPT_POSTFIELDS, $body);
        }

        if ($user !== null) {
            curl_setopt($handle, CURLOPT_USERPWD, $user . ':');
        }

        $answer = curl_exec($handle);

        return new Response((int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE), is_string($answer) ? $answer : '');
    }
}
