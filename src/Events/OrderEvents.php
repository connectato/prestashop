<?php

namespace Connectato\PrestaShop\Events;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Connection\ShopSettings;

/**
 * What the hooks call: an order event of the order's own shop, written to
 * the outbox only when that shop is connected, then a round of sending
 * after the request. Nothing here ever reaches the buyer or the employee:
 * a failure is logged.
 */
final class OrderEvents
{
    /** @var Outbox */
    private $outbox;

    /** @var ShopSettings */
    private $settings;

    /** @var FlushAtShutdown */
    private $flush;

    public function __construct(Outbox $outbox, ShopSettings $settings, FlushAtShutdown $flush)
    {
        $this->outbox = $outbox;
        $this->settings = $settings;
        $this->flush = $flush;
    }

    /**
     * @param string $type one of OrderEvent::TYPES
     * @param int $orderId
     * @param int|null $shopId the order's shop, read from the order when not given
     * @param int $now
     *
     * @return void
     */
    public function record($type, $orderId, $shopId, $now)
    {
        try {
            $orderId = (int) $orderId;
            $shopId = $shopId === null ? $this->shopOf($orderId) : (int) $shopId;

            if ($orderId <= 0 || $shopId <= 0) {
                return;
            }

            $connection = $this->settings->connection($shopId);

            if ($connection === null || $connection->webhookUrl() === '') {
                return;
            }

            $this->outbox->record($shopId, $orderId, $type, $now);
            $this->flush->schedule(FlushAtShutdown::AFTER_EVENT);
        } catch (\Throwable $exception) {
            FailureLog::add($exception, 'recording ' . $type);
        }
    }

    /**
     * @param int $orderId
     *
     * @return int 0 when there is no such order
     */
    private function shopOf($orderId)
    {
        if ($orderId <= 0) {
            return 0;
        }

        return (int) \Db::getInstance()->getValue(
            'SELECT `id_shop` FROM `' . _DB_PREFIX_ . 'orders` WHERE `id_order` = ' . (int) $orderId,
            false
        );
    }
}
