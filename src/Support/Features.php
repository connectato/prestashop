<?php

namespace Connectato\PrestaShop\Support;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Carriers\CarriersFeature;
use Connectato\PrestaShop\Connection\ConnectionFeature;
use Connectato\PrestaShop\Delivery\DeliveryFeature;
use Connectato\PrestaShop\Display\DisplayFeature;
use Connectato\PrestaShop\Events\EventsFeature;
use Connectato\PrestaShop\Pickup\PickupFeature;
use Connectato\PrestaShop\Prices\PricesFeature;
use Connectato\PrestaShop\Status\StatusFeature;
use Connectato\PrestaShop\Update\UpdateFeature;

/**
 * The module's areas, in the order they install (and the reverse on
 * uninstall) and their panels show on the configuration page.
 */
final class Features
{
    /**
     * @return list<Feature>
     */
    public static function all()
    {
        $features = [
            new ConnectionFeature(),
            new StatusFeature(),
            new DeliveryFeature(),
            new CarriersFeature(),
            new PricesFeature(),
            new PickupFeature(),
            new EventsFeature(),
            new DisplayFeature(),
        ];

        // The GitHub build's own update: the Addons build ships without src/Update.
        if (class_exists(UpdateFeature::class)) {
            $features[] = new UpdateFeature();
        }

        return $features;
    }
}
