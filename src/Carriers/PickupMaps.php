<?php

namespace Connectato\PrestaShop\Carriers;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Install\Table;

/**
 * Each shop's pickup point map (its key and loader), as the last read of
 * the store's delivery options gave it.
 */
final class PickupMaps
{
    public const TABLE = 'connectato_pickup_map';

    /**
     * @return Table
     */
    public static function table()
    {
        return new Table(self::TABLE, '
            `id_shop` INT UNSIGNED NOT NULL,
            `map_key` VARCHAR(255) NOT NULL,
            `script_url` VARCHAR(2048) NOT NULL,
            `date_upd` DATETIME NOT NULL,
            PRIMARY KEY (`id_shop`)
        ');
    }

    /**
     * @param int $shopId
     *
     * @return PickupMap|null
     */
    public function of($shopId)
    {
        $rows = Rows::of([\Db::getInstance()->getRow(
            'SELECT `map_key`, `script_url` FROM `' . bqSQL(_DB_PREFIX_ . self::TABLE) . '` WHERE `id_shop` = ' . (int) $shopId,
            false
        )]);

        return $rows === [] ? null : new PickupMap(Rows::string($rows[0], 'map_key'), Rows::string($rows[0], 'script_url'));
    }

    /**
     * @param int $shopId
     *
     * @return void
     */
    public function save($shopId, ?PickupMap $map = null)
    {
        $this->forget($shopId);

        if ($map === null) {
            return;
        }

        if (!\Db::getInstance()->insert(self::TABLE, [
            'id_shop' => (int) $shopId,
            'map_key' => pSQL($map->key()),
            'script_url' => pSQL($map->script(), true),
            'date_upd' => date('Y-m-d H:i:s'),
        ])) {
            throw new \RuntimeException('The pickup point map could not be saved.');
        }
    }

    /**
     * @param int $shopId
     *
     * @return void
     */
    public function forget($shopId)
    {
        \Db::getInstance()->delete(self::TABLE, '`id_shop` = ' . (int) $shopId);
    }
}
