<?php

namespace Connectato\PrestaShop\Connection;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Api\Signature;

/**
 * Whether a call that reaches the module comes from Connectato for this
 * shop: signed with this shop's secret, within the timestamp's tolerance,
 * and naming this shop's store in its signed body (`store_id`).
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
     * @param int $shopId
     * @param array<string, string> $headers lowercased names
     * @param string $body
     * @param int $now
     *
     * @return bool
     */
    public function isFromConnectato($shopId, array $headers, $body, $now)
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
            return false;
        }

        $message = json_decode($body, true);

        return is_array($message)
            && isset($message['store_id'])
            && is_string($message['store_id'])
            && hash_equals($connection->storeId(), $message['store_id']);
    }
}
