<?php

namespace Connectato\PrestaShop\Carriers;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Api\ConnectatoApi;
use Connectato\PrestaShop\Carriers\Listener\DeactivateCarriers;
use Connectato\PrestaShop\Carriers\Listener\SyncCarriers;
use Connectato\PrestaShop\Carriers\Listener\SyncCarriersOnConnect;
use Connectato\PrestaShop\Connection\ShopSettings;
use Connectato\PrestaShop\Support\BaseFeature;
use Connectato\PrestaShop\Support\Container;
use Connectato\PrestaShop\Support\Events;

/**
 * One PrestaShop carrier per active delivery option of the shop's store,
 * kept in step with Connectato (design 2.2), and what the other areas ask
 * of them (DeliveryOptions). Disconnecting takes them off the checkout;
 * uninstalling deletes them.
 */
final class CarriersFeature extends BaseFeature
{
    public const OPTIONS_CHANGED = Events::FROM_CONNECTATO . 'delivery_options.changed';

    public function services(\Module $module)
    {
        return [
            CarrierMap::class => static function () {
                return new CarrierMap();
            },
            PickupMaps::class => static function () {
                return new PickupMaps();
            },
            DeliveryOptions::class => static function (Container $container) {
                return new DeliveryOptions($container->get(CarrierMap::class), $container->get(PickupMaps::class));
            },
            CarrierObjects::class => static function () {
                return new CarrierObjects();
            },
            ShopCarriers::class => static function (Container $container) use ($module) {
                return new ShopCarriers((string) $module->name, $container->get(CarrierObjects::class), $container->get(PaymentLinks::class));
            },
            PaymentLinks::class => static function () {
                return new PaymentLinks();
            },
            CarrierSync::class => static function (Container $container) {
                return new CarrierSync(
                    $container->get(ShopSettings::class),
                    $container->get(ConnectatoApi::class),
                    $container->get(CarrierMap::class),
                    $container->get(PickupMaps::class),
                    $container->get(ShopCarriers::class),
                    $container->get(DeliveryOptions::class)
                );
            },
            SyncCarriers::class => static function (Container $container) {
                return new SyncCarriers($container->get(CarrierSync::class));
            },
            SyncCarriersOnConnect::class => static function (Container $container) use ($module) {
                return new SyncCarriersOnConnect($container->get(CarrierSync::class), (int) $module->id);
            },
            DeactivateCarriers::class => static function (Container $container) {
                return new DeactivateCarriers($container->get(CarrierSync::class));
            },
        ];
    }

    public function listeners()
    {
        return [
            Events::CONNECTED => SyncCarriersOnConnect::class,
            self::OPTIONS_CHANGED => SyncCarriers::class,
            Events::DISCONNECTED => DeactivateCarriers::class,
        ];
    }

    public function tables()
    {
        return [CarrierMap::table(), PickupMaps::table()];
    }

    /**
     * The carriers go before their table: an order that names one keeps it, marked deleted.
     */
    public function uninstall(Container $container)
    {
        try {
            $container->get(CarrierSync::class)->removeAll();
        } catch (\Exception $exception) {
            \PrestaShopLogger::addLog('Connectato: the carriers could not be deleted on uninstall: ' . $exception->getMessage(), 3);

            return false;
        }

        return true;
    }
}
