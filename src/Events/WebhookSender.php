<?php

namespace Connectato\PrestaShop\Events;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Api\ConnectatoApi;
use Connectato\PrestaShop\Api\Response;
use Connectato\PrestaShop\Api\Signature;
use Connectato\PrestaShop\Api\Transport;
use Connectato\PrestaShop\Connection\Connection;

/**
 * Sends one order event to the connection's webhook address as Connectato's
 * PrestaShop driver verifies it (`PrestaShopStore::verify()`): Standard
 * Webhooks v1 over the raw body, signed with the connection's secret, the
 * body naming the event's `type` and the order (`data.order_id`).
 *
 * Every attempt is a new message id: the driver takes an id once and refuses
 * it after (a replay), so an attempt whose answer was lost could never be
 * sent again under its first id.
 */
final class WebhookSender
{
    /** The whole call, connecting included (ps_eventbus' 3 seconds, E4). */
    public const TIMEOUT_SECONDS = 3;

    /** @var Transport */
    private $transport;

    /** @var string */
    private $version;

    /**
     * @param string $version the module's own version
     */
    public function __construct(Transport $transport, $version)
    {
        $this->transport = $transport;
        $this->version = $version;
    }

    /**
     * @param int $now the message's timestamp
     *
     * @return Response
     */
    public function send(Connection $connection, OrderEvent $event, $now)
    {
        $body = self::body($event);
        $id = 'msg_' . bin2hex(random_bytes(16));

        return $this->transport->send('POST', $connection->webhookUrl(), [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            ConnectatoApi::VERSION_HEADER => $this->version,
            'webhook-id' => $id,
            'webhook-timestamp' => (string) $now,
            'webhook-signature' => Signature::sign($connection->signingSecret(), $id, $now, $body),
        ], $body, self::TIMEOUT_SECONDS);
    }

    /**
     * Standard Webhooks' payload: the type, when it happened, the order.
     *
     * @return string
     */
    public static function body(OrderEvent $event)
    {
        return (string) json_encode([
            'type' => $event->type(),
            'timestamp' => gmdate('Y-m-d\TH:i:s\Z', $event->occurredAt()),
            'data' => ['order_id' => $event->orderId()],
        ]);
    }
}
