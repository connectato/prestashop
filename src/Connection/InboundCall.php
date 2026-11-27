<?php

namespace Connectato\PrestaShop\Connection;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Api\Signature;

/**
 * Whether a call that reaches the module comes from Connectato for this
 * shop, and what it says.
 */
final class InboundCall
{
    /** @var ShopSettings */
    private $settings;

    public function __construct(ShopSettings $settings)
    {
        $this->settings = $settings;
    }

    /**
     * Connectato's message, when the call comes from it for this shop: signed
     * with this shop's secret, within the timestamp's tolerance, naming this
     * shop's store in its signed body (`store_id`) and its `type`.
     *
     * @param int $shopId
     * @param array<string, string> $headers lowercased names
     * @param string $body
     * @param int $now
     *
     * @return Message|null
     */
    public function message($shopId, array $headers, $body, $now)
    {
        $connection = $this->settings->connection($shopId);
        $header = static function (string $name) use ($headers) {
            return isset($headers[$name]) ? $headers[$name] : '';
        };

        if ($connection === null || !Signature::verify(
            $connection->signingSecret(),
            $header('webhook-id'),
            $header('webhook-timestamp'),
            $body,
            $header('webhook-signature'),
            $now
        )) {
            return null;
        }

        $message = json_decode($body, true);

        if (!is_array($message)
            || !isset($message['store_id'], $message['type'])
            || !is_string($message['store_id'])
            || !is_string($message['type'])
            || !hash_equals($connection->storeId(), $message['store_id'])) {
            return null;
        }

        $payload = [];
        foreach ($message as $key => $value) {
            $payload[(string) $key] = $value;
        }

        return new Message($message['type'], $payload);
    }
}
