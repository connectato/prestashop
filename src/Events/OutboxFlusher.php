<?php

namespace Connectato\PrestaShop\Events;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Api\Response;
use Connectato\PrestaShop\Connection\ShopSettings;

/**
 * Sends the events due, a few per request, each to its own shop's
 * connection. A round ends at Connectato not answering, or once it has
 * taken ROUND_SECONDS: the events left wait for the next round, never
 * costing the request another timeout.
 */
final class OutboxFlusher
{
    /** How long a round goes on starting sends. */
    public const ROUND_SECONDS = 3.0;

    /** @var Outbox */
    private $outbox;

    /** @var ShopSettings */
    private $settings;

    /** @var WebhookSender */
    private $sender;

    /** @var float */
    private $roundSeconds;

    /**
     * @param float $roundSeconds
     */
    public function __construct(Outbox $outbox, ShopSettings $settings, WebhookSender $sender, $roundSeconds = self::ROUND_SECONDS)
    {
        $this->outbox = $outbox;
        $this->settings = $settings;
        $this->sender = $sender;
        $this->roundSeconds = $roundSeconds;
    }

    /**
     * @param int $now
     *
     * @return bool whether an event can be sent now
     */
    public function due($now)
    {
        return $this->outbox->due($now);
    }

    /**
     * @param int $limit the most events sent
     * @param int $now
     *
     * @return int how many were sent
     */
    public function flush($limit, $now)
    {
        if (!$this->outbox->due($now)) {
            return 0;
        }

        $started = microtime(true);
        $events = $this->outbox->claim($limit, $now);
        $sent = 0;

        foreach ($events as $index => $event) {
            if ($index > 0 && microtime(true) - $started >= $this->roundSeconds) {
                $this->releaseFrom($events, $index);

                break;
            }

            $connection = $this->settings->connection($event->shopId());

            if ($connection === null || $connection->webhookUrl() === '') {
                $this->outbox->discard($event);

                continue;
            }

            try {
                $response = $this->sender->send($connection, $event, $now);
            } catch (\Throwable $exception) {
                $this->releaseFrom($events, $index);

                throw $exception;
            }

            if ($response->successful()) {
                $this->outbox->sent($event, $response->status(), self::answer($response), $now);
                ++$sent;

                continue;
            }

            $this->outbox->failed($event, $response->status(), self::answer($response), $now);

            if ($response->status() === 0) {
                $this->releaseFrom($events, $index + 1);

                break;
            }
        }

        $this->outbox->prune($now);

        return $sent;
    }

    /**
     * @param list<OrderEvent> $events
     * @param int $index the first one released
     *
     * @return void
     */
    private function releaseFrom(array $events, $index)
    {
        foreach (array_slice($events, $index) as $event) {
            $this->outbox->release($event);
        }
    }

    /**
     * Connectato's own words, when its answer has some: a problem's detail
     * or title (RFC 9457), else a JSON error's message.
     *
     * @return string
     */
    private static function answer(Response $response)
    {
        $json = $response->json();

        foreach (['detail', 'title', 'message'] as $field) {
            if (isset($json[$field]) && is_string($json[$field]) && $json[$field] !== '') {
                return $json[$field];
            }
        }

        return '';
    }
}
