<?php

namespace Connectato\PrestaShop\Update;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * A release file over ext-curl. GitHub answers a release file with a
 * redirect to its storage, so redirects are followed, a few and on the
 * channel's own scheme only; TLS is verified, the size is capped, the call
 * never outlasts its timeout.
 */
final class CurlDownloader implements Downloader
{
    public const CONNECT_TIMEOUT_SECONDS = 10;

    public const TIMEOUT_SECONDS = 120;

    public const MAX_REDIRECTS = 5;

    public const MAX_BYTES = 33554432;

    /** @var int */
    private $protocols;

    /** @var string */
    private $userAgent;

    /**
     * @param string $scheme `https`, or `http` for a test channel
     * @param string $version the module's own, named in the User-Agent
     */
    public function __construct($scheme, $version)
    {
        $this->protocols = $scheme === 'http' ? CURLPROTO_HTTP : CURLPROTO_HTTPS;
        $this->userAgent = 'Connectato-PrestaShop/' . $version;
    }

    public function get($url)
    {
        $handle = curl_init($url);

        if ($handle === false) {
            return null;
        }

        $body = '';
        $tooLarge = false;

        curl_setopt_array($handle, [
            CURLOPT_HTTPGET => true,
            CURLOPT_HTTPHEADER => ['User-Agent: ' . $this->userAgent],
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => self::MAX_REDIRECTS,
            CURLOPT_PROTOCOLS => $this->protocols,
            CURLOPT_REDIR_PROTOCOLS => $this->protocols,
            CURLOPT_CONNECTTIMEOUT => self::CONNECT_TIMEOUT_SECONDS,
            CURLOPT_TIMEOUT => self::TIMEOUT_SECONDS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body, &$tooLarge) {
                if (strlen($body) + strlen($chunk) > self::MAX_BYTES) {
                    $tooLarge = true;

                    return 0;
                }

                $body .= $chunk;

                return strlen($chunk);
            },
        ]);

        $completed = curl_exec($handle) !== false;
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);

        return $completed && !$tooLarge && $status === 200 ? $body : null;
    }
}
