<?php

namespace Connectato\PrestaShop\Update;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The release zip's Ed25519 signature (`connectato.zip.sig`: base64 of the
 * 64 signature bytes), checked with the public key the module carries. The
 * private key exists only as the release workflow's secret.
 */
final class ReleaseSignature
{
    /** Base64 of the release signing key's 32 public bytes. */
    public const PUBLIC_KEY = 'jYpadi0Mc1bbT+JfKtDJj7OeKppVWkOW8k8e0+PEl10=';

    private const KEY_BYTES = 32;

    private const SIGNATURE_BYTES = 64;

    /** @var string */
    private $publicKey;

    /**
     * @param string $publicKey base64 of the 32 public bytes
     */
    public function __construct($publicKey)
    {
        $this->publicKey = (string) base64_decode($publicKey, true);
    }

    /**
     * Whether this PHP can check a signature: ext-sodium, bundled with PHP
     * since 7.2 but optional at its build.
     *
     * @return bool
     */
    public static function supported()
    {
        return function_exists('sodium_crypto_sign_verify_detached');
    }

    /**
     * @param string $archive the zip's bytes
     * @param string $signature the signature file's content
     *
     * @return bool
     */
    public function verifies($archive, $signature)
    {
        $bytes = base64_decode(trim($signature), true);

        if (!self::supported() || !is_string($bytes) || strlen($bytes) !== self::SIGNATURE_BYTES || strlen($this->publicKey) !== self::KEY_BYTES) {
            return false;
        }

        return sodium_crypto_sign_verify_detached($bytes, $archive, $this->publicKey);
    }
}
