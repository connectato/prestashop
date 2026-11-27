<?php

namespace Connectato\PrestaShop\Prices;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Api\ConnectatoApi;
use Connectato\PrestaShop\Carriers\CarrierObjects;
use Connectato\PrestaShop\Carriers\CarriersFeature;
use Connectato\PrestaShop\Carriers\DeliveryOptions;
use Connectato\PrestaShop\Connection\ShopSettings;
use Connectato\PrestaShop\Prices\Hook\QuoteOnCartChange;
use Connectato\PrestaShop\Prices\Hook\QuoteOnCheckout;
use Connectato\PrestaShop\Prices\Listener\ForgetQuotes;
use Connectato\PrestaShop\Support\BaseFeature;
use Connectato\PrestaShop\Support\Container;
use Connectato\PrestaShop\Support\Events;

/**
 * The carriers' prices (design 2.3): every option's price for a cart asked
 * of Connectato in one call, on the cart and checkout pages only, stored
 * per cart; the carrier contract reads what is stored (ShippingPrices).
 */
final class PricesFeature extends BaseFeature
{
    public function services(\Module $module)
    {
        return [
            QuoteRequests::class => static function () {
                return new QuoteRequests();
            },
            CartQuotes::class => static function () {
                return new CartQuotes();
            },
            QuotePages::class => static function () {
                return new QuotePages();
            },
            QuoteRefresher::class => static function (Container $container) {
                return new QuoteRefresher(
                    $container->get(ShopSettings::class),
                    $container->get(ConnectatoApi::class),
                    $container->get(DeliveryOptions::class),
                    $container->get(QuoteRequests::class),
                    $container->get(CartQuotes::class)
                );
            },
            ShippingPrices::class => static function (Container $container) {
                return new ShippingPrices(
                    $container->get(DeliveryOptions::class),
                    $container->get(ShopSettings::class),
                    $container->get(QuoteRequests::class),
                    $container->get(CartQuotes::class),
                    $container->get(CarrierObjects::class)
                );
            },
            QuoteOnCheckout::class => static function (Container $container) use ($module) {
                return new QuoteOnCheckout($container->get(QuotePages::class), $container->get(QuoteRefresher::class), (int) $module->id);
            },
            QuoteOnCartChange::class => static function (Container $container) use ($module) {
                return new QuoteOnCartChange($container->get(QuotePages::class), $container->get(QuoteRefresher::class), (int) $module->id);
            },
            ForgetQuotes::class => static function (Container $container) {
                return new ForgetQuotes($container->get(CartQuotes::class));
            },
        ];
    }

    public function hooks()
    {
        return [
            'actionFrontControllerInitAfter' => QuoteOnCheckout::class,
            'actionCartSave' => QuoteOnCartChange::class,
        ];
    }

    public function listeners()
    {
        return [
            Events::CONNECTED => ForgetQuotes::class,
            CarriersFeature::OPTIONS_CHANGED => ForgetQuotes::class,
            Events::DISCONNECTED => ForgetQuotes::class,
        ];
    }

    public function tables()
    {
        return [CartQuotes::table()];
    }
}
