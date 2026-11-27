<?php

namespace Connectato\PrestaShop\Events;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Api\Transport;
use Connectato\PrestaShop\Connection\ShopSettings;
use Connectato\PrestaShop\Events\Admin\EventsPanel;
use Connectato\PrestaShop\Events\Hook\RecordNewOrder;
use Connectato\PrestaShop\Events\Hook\RecordOrderChange;
use Connectato\PrestaShop\Events\Hook\RecordShippingChange;
use Connectato\PrestaShop\Events\Hook\RecordStatusChange;
use Connectato\PrestaShop\Events\Hook\RememberShipping;
use Connectato\PrestaShop\Events\Hook\SendOnBackOffice;
use Connectato\PrestaShop\Events\Listener\ForgetShopEvents;
use Connectato\PrestaShop\Install\Table;
use Connectato\PrestaShop\Support\BaseFeature;
use Connectato\PrestaShop\Support\Container;
use Connectato\PrestaShop\Support\Events;

/**
 * Order events to Connectato (checkout-plugins.md 2.6): a new order, a
 * status change, a tracking number, any other change of the order, each
 * naming only the order, written to the outbox in the request it happened
 * in and sent after it, signed, to the connection's webhook address; sent
 * again after a failure, on the next event or back office page. Only for a
 * connected shop, the order's own.
 */
final class EventsFeature extends BaseFeature
{
    public function services(\Module $module)
    {
        return [
            Outbox::class => static function () {
                return new Outbox();
            },
            WebhookSender::class => static function (Container $container) use ($module) {
                return new WebhookSender($container->get(Transport::class), (string) $module->version);
            },
            OutboxFlusher::class => static function (Container $container) {
                return new OutboxFlusher($container->get(Outbox::class), $container->get(ShopSettings::class), $container->get(WebhookSender::class));
            },
            FlushAtShutdown::class => static function (Container $container) {
                return new FlushAtShutdown($container->get(OutboxFlusher::class), $container->get(RequestEnd::class), $container->get(SelfWake::class));
            },
            RequestEnd::class => static function () {
                return new RequestEnd();
            },
            WakeToken::class => static function () {
                return new WakeToken();
            },
            SelfWake::class => static function (Container $container) {
                return new SelfWake($container->get(WakeToken::class));
            },
            OrderEvents::class => static function (Container $container) {
                return new OrderEvents($container->get(Outbox::class), $container->get(ShopSettings::class), $container->get(FlushAtShutdown::class));
            },
            ShippingSnapshots::class => static function () {
                return new ShippingSnapshots();
            },
            RecordNewOrder::class => static function (Container $container) {
                return new RecordNewOrder($container->get(OrderEvents::class));
            },
            RecordStatusChange::class => static function (Container $container) {
                return new RecordStatusChange($container->get(OrderEvents::class));
            },
            RecordOrderChange::class => static function (Container $container) {
                return new RecordOrderChange($container->get(OrderEvents::class));
            },
            RememberShipping::class => static function (Container $container) {
                return new RememberShipping($container->get(ShippingSnapshots::class));
            },
            RecordShippingChange::class => static function (Container $container) {
                return new RecordShippingChange($container->get(OrderEvents::class), $container->get(ShippingSnapshots::class));
            },
            SendOnBackOffice::class => static function (Container $container) {
                return new SendOnBackOffice($container->get(FlushAtShutdown::class));
            },
            ForgetShopEvents::class => static function (Container $container) {
                return new ForgetShopEvents($container->get(Outbox::class));
            },
            EventsPanel::class => static function (Container $container) {
                return new EventsPanel($container->get(Outbox::class), $container->get(ShopSettings::class));
            },
        ];
    }

    public function hooks()
    {
        return [
            'actionValidateOrder' => RecordNewOrder::class,
            'actionOrderStatusPostUpdate' => RecordStatusChange::class,
            'actionObjectOrderUpdateAfter' => RecordOrderChange::class,
            'actionObjectOrderCarrierUpdateBefore' => RememberShipping::class,
            'actionObjectOrderCarrierUpdateAfter' => RecordShippingChange::class,
            'actionDispatcherBefore' => SendOnBackOffice::class,
        ];
    }

    public function listeners()
    {
        return [
            Events::CONNECTED => ForgetShopEvents::class,
            Events::DISCONNECTED => ForgetShopEvents::class,
        ];
    }

    public function tables()
    {
        return [new Table(Outbox::TABLE, Outbox::definition())];
    }

    public function adminPanels()
    {
        return [EventsPanel::class];
    }
}
