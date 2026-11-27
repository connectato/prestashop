<?php

/*
 * Signs a release zip with the release key (Ed25519, detached): writes
 * `<zip>.sig`, base64 of the 64 signature bytes, and checks it with the
 * public key the updater carries, so a wrong key fails the release.
 *
 *   RELEASE_SIGNING_KEY=<base64 secret key> php tools/release/sign.php build/connectato.zip
 *   RELEASE_SIGNING_KEY_FILE=<file holding it> php tools/release/sign.php build/connectato.zip
 */
require __DIR__ . '/Module.php';

$zip = isset($argv[1]) ? $argv[1] : '';
$archive = is_file($zip) ? file_get_contents($zip) : false;
if (!is_string($archive)) {
    fwrite(STDERR, "Usage: php tools/release/sign.php <zip>\n");
    exit(1);
}

$encoded = getenv('RELEASE_SIGNING_KEY');
$file = getenv('RELEASE_SIGNING_KEY_FILE');
if ((!is_string($encoded) || $encoded === '') && is_string($file) && $file !== '') {
    $encoded = is_file($file) ? file_get_contents($file) : false;
}

$secretKey = is_string($encoded) ? base64_decode(trim($encoded), true) : false;
if (!is_string($secretKey) || strlen($secretKey) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
    fwrite(STDERR, "RELEASE_SIGNING_KEY (or RELEASE_SIGNING_KEY_FILE) holds no Ed25519 secret key.\n");
    exit(1);
}

$signature = sodium_crypto_sign_detached($archive, $secretKey);
$publicKey = base64_decode(ReleaseModule::publicKey(dirname(__DIR__, 2)), true);
sodium_memzero($secretKey);

if (!is_string($publicKey) || strlen($publicKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES || !sodium_crypto_sign_verify_detached($signature, $archive, $publicKey)) {
    fwrite(STDERR, "The signing key is not the one whose public key the module carries (src/Update/ReleaseSignature.php).\n");
    exit(1);
}

file_put_contents($zip . '.sig', base64_encode($signature) . "\n");
echo $zip, ".sig\n";
