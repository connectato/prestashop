<?php

namespace Connectato\PrestaShop\Events\Admin;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Admin\AdminPanel;
use Connectato\PrestaShop\Admin\PageContext;
use Connectato\PrestaShop\Connection\ShopSettings;
use Connectato\PrestaShop\Events\OrderEvent;
use Connectato\PrestaShop\Events\Outbox;

/**
 * The shop's order events on the configuration page: the last one sent and
 * Connectato's answer, and those not sent (waiting, failing, given up).
 * Read from the outbox only; nothing to set.
 */
final class EventsPanel implements AdminPanel
{
    public const DOMAIN = 'Modules.Connectato.Events';

    public const TEMPLATE = 'views/templates/admin/events.tpl';

    /** The events not sent listed, oldest first. */
    public const LISTED = 10;

    /** @var Outbox */
    private $outbox;

    /** @var ShopSettings */
    private $settings;

    public function __construct(Outbox $outbox, ShopSettings $settings)
    {
        $this->outbox = $outbox;
        $this->settings = $settings;
    }

    public function key()
    {
        return 'events';
    }

    public function handle(PageContext $page, $action)
    {
        return [];
    }

    public function arrive(PageContext $page)
    {
        return [];
    }

    public function render(PageContext $page)
    {
        $shopId = $page->shopId();
        $last = $this->outbox->lastSent($shopId);
        $unsent = [];

        foreach ($this->outbox->unsent($shopId, self::LISTED) as $event) {
            $unsent[] = $this->row($page, $event);
        }

        return $page->render(self::TEMPLATE, $this->key(), [
            'connected' => $this->settings->connection($shopId) !== null,
            'last' => $last === null ? null : $this->row($page, $last),
            'counts' => $this->outbox->counts($shopId),
            'unsent' => $unsent,
        ]);
    }

    /**
     * @return array<string, string|int|bool>
     */
    private function row(PageContext $page, OrderEvent $event)
    {
        $attempted = $event->attemptedAt();

        return [
            'order_id' => $event->orderId(),
            'type' => $this->typeName($page, $event->type()),
            'occurred_at' => $this->date($event->occurredAt()),
            'attempts' => $event->attempts(),
            'given_up' => $event->state() === OrderEvent::FAILED,
            'next_attempt' => $event->state() === OrderEvent::WAITING ? $this->date($event->availableAt()) : '',
            'attempted_at' => $attempted === null ? '' : $this->date($attempted),
            'answer' => $attempted === null ? '' : $this->answer($page, $event),
        ];
    }

    /**
     * @param string $type
     *
     * @return string
     */
    private function typeName(PageContext $page, $type)
    {
        switch ($type) {
            case OrderEvent::CREATED:
                return $page->trans('New order', [], self::DOMAIN);
            case OrderEvent::SHIPPING_CHANGED:
                return $page->trans('Shipping changed', [], self::DOMAIN);
            default:
                return $page->trans('Order changed', [], self::DOMAIN);
        }
    }

    /**
     * @return string
     */
    private function answer(PageContext $page, OrderEvent $event)
    {
        if ($event->answerStatus() === 0) {
            return $page->trans('No answer', [], self::DOMAIN);
        }

        $status = 'HTTP ' . $event->answerStatus();

        return $event->answer() === '' ? $status : $status . ': ' . $event->answer();
    }

    /**
     * @param int $time
     *
     * @return string in the shop's zone and its language's format
     */
    private function date($time)
    {
        return (string) \Tools::displayDate(date('Y-m-d H:i:s', $time), true);
    }
}
