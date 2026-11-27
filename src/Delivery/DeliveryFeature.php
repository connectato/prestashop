<?php

namespace Connectato\PrestaShop\Delivery;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Delivery\Entity\ConnectatoDelivery;
use Connectato\PrestaShop\Delivery\Hook\AddWebserviceResources;
use Connectato\PrestaShop\Install\Table;
use Connectato\PrestaShop\Support\BaseFeature;

/**
 * Each order's delivery as the buyer chose it (option, carriers, pickup
 * point), kept in the module's table and read by Connectato through the
 * Webservice resource `connectato_deliveries`.
 */
final class DeliveryFeature extends BaseFeature
{
    public function services(\Module $module)
    {
        return [
            AddWebserviceResources::class => static function () {
                return new AddWebserviceResources();
            },
        ];
    }

    public function hooks()
    {
        return ['addWebserviceResources' => AddWebserviceResources::class];
    }

    public function tables()
    {
        return [new Table(ConnectatoDelivery::TABLE, '
            `id_connectato_delivery` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `id_shop` INT UNSIGNED NOT NULL,
            `id_order` INT UNSIGNED NOT NULL,
            `id_cart` INT UNSIGNED NOT NULL,
            `option_id` VARCHAR(64) NOT NULL DEFAULT \'\',
            `kind` VARCHAR(32) NOT NULL DEFAULT \'\',
            `carriers` VARCHAR(255) NOT NULL DEFAULT \'\',
            `point_ref` VARCHAR(330) NOT NULL DEFAULT \'\',
            `point_carrier` VARCHAR(64) NOT NULL DEFAULT \'\',
            `point_carrier_point_id` VARCHAR(255) NOT NULL DEFAULT \'\',
            `point_type` VARCHAR(32) NOT NULL DEFAULT \'\',
            `point_name` VARCHAR(255) NOT NULL DEFAULT \'\',
            `point_address` VARCHAR(255) NOT NULL DEFAULT \'\',
            `point_city` VARCHAR(128) NOT NULL DEFAULT \'\',
            `point_postal_code` VARCHAR(32) NOT NULL DEFAULT \'\',
            `point_country_code` VARCHAR(2) NOT NULL DEFAULT \'\',
            `date_add` DATETIME NOT NULL,
            `date_upd` DATETIME NOT NULL,
            PRIMARY KEY (`id_connectato_delivery`),
            UNIQUE KEY `id_order` (`id_order`),
            KEY `id_cart` (`id_cart`),
            KEY `id_shop` (`id_shop`)
        ')];
    }
}
