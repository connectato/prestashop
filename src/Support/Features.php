<?php

namespace Connectato\PrestaShop\Support;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Carriers\CarriersFeature;
use Connectato\PrestaShop\Connection\ConnectionFeature;
use Connectato\PrestaShop\Delivery\DeliveryFeature;
use Connectato\PrestaShop\Events\EventsFeature;
use Connectato\PrestaShop\Prices\PricesFeature;
use Connectato\PrestaShop\Status\StatusFeature;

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
        return [
            new ConnectionFeature(),
            new StatusFeature(),
            new DeliveryFeature(),
            new CarriersFeature(),
            new PricesFeature(),
            new EventsFeature(),
        ];
    }
}
