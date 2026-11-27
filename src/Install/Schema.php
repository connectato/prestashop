<?php

namespace Connectato\PrestaShop\Install;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Delivery\Entity\ConnectatoDelivery;

/**
 * The module's own tables: created on install (and by an upgrade that adds
 * one), dropped on uninstall. Never a change to a core table.
 */
final class Schema
{
    /**
     * @return list<string> one CREATE TABLE IF NOT EXISTS per table
     */
    public function creates()
    {
        $table = _DB_PREFIX_ . ConnectatoDelivery::TABLE;

        return [
            'CREATE TABLE IF NOT EXISTS `' . bqSQL($table) . '` (
                `id_connectato_delivery` INT UNSIGNED NOT NULL AUTO_INCREMENT,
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
                KEY `id_cart` (`id_cart`)
            ) ENGINE=' . bqSQL(_MYSQL_ENGINE_) . ' DEFAULT CHARSET=utf8mb4',
        ];
    }

    /**
     * @return list<string> the module's tables, prefixed
     */
    public function tables()
    {
        return [_DB_PREFIX_ . ConnectatoDelivery::TABLE];
    }

    /**
     * @return bool
     */
    public function create()
    {
        foreach ($this->creates() as $statement) {
            if (!\Db::getInstance()->execute($statement)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return bool
     */
    public function drop()
    {
        foreach ($this->tables() as $table) {
            if (!\Db::getInstance()->execute('DROP TABLE IF EXISTS `' . bqSQL($table) . '`')) {
                return false;
            }
        }

        return true;
    }
}
