<?php

namespace Connectato\PrestaShop\Api;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Standard Webhooks' symmetric scheme, the one Connectato signs and checks
 * with: the secret is `whsec_` + base64 of its bytes; a signature is `v1,` +
 * base64 of HMAC-SHA256 over `{webhook-id}.{webhook-timestamp}.{body}`.
 */
final class Signature
{
    public const SECRET_PREFIX = 'whsec_';

    /** How far a signed call's timestamp may be from now, either way, in seconds. */
    public const TOLERANCE_SECONDS = 300;

    /**
     * The `webhook-signature` header's value for one message.
     *
     * @param string $secret
     * @param string $id
     * @param int $timestamp
     * @param string $body
     *
     * @return string
     */
    public static function sign($secret, $id, $timestamp, $body)
    {
        return 'v1,' . base64_encode(hash_hmac('sha256', $id . '.' . $timestamp . '.' . $body, self::key($secret), true));
    }

    /**
     * Whether the header holds a `v1` signature of this message (it may list
     * several, space separated, while a secret rotates) and the timestamp is
     * within the tolerance of now.
     *
     * @param string $secret
     * @param string $id
     * @param string $timestamp
     * @param string $body
     * @param string $header
     * @param int $now
     *
     * @return bool
     */
    public static function verify($secret, $id, $timestamp, $body, $header, $now)
    {
        if ($id === '' || !ctype_digit($timestamp) || abs($now - (int) $timestamp) > self::TOLERANCE_SECONDS) {
            return false;
        }

        $expected = self::sign($secret, $id, (int) $timestamp, $body);

        foreach (preg_split('/\s+/', trim($header)) ?: [] as $signature) {
            if (strpos($signature, 'v1,') === 0 && hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param string $secret
     *
     * @return string the secret's bytes
     */
    private static function key($secret)
    {
        $encoded = strpos($secret, self::SECRET_PREFIX) === 0 ? substr($secret, strlen(self::SECRET_PREFIX)) : $secret;

        return (string) base64_decode($encoded, true);
    }
}
