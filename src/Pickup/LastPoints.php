<?php

namespace Connectato\PrestaShop\Pickup;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Carriers\Rows;
use Connectato\PrestaShop\Install\Table;

/**
 * Each customer's last point, the one of their last order: offered first
 * at their next checkout (the map shows it while the option still reaches
 * it). Only its `ref` is kept.
 */
final class LastPoints
{
    public const TABLE = 'connectato_pickup_last';

    /**
     * @return Table
     */
    public static function table()
    {
        return new Table(self::TABLE, '
            `id_customer` INT UNSIGNED NOT NULL,
            `point_ref` VARCHAR(330) NOT NULL,
            `date_upd` DATETIME NOT NULL,
            PRIMARY KEY (`id_customer`)
        ');
    }

    /**
     * @param int $customerId
     *
     * @return string|null the point's `ref`
     */
    public function of($customerId)
    {
        if ((int) $customerId <= 0) {
            return null;
        }

        $ref = \Db::getInstance()->getValue(
            'SELECT `point_ref` FROM `' . bqSQL(_DB_PREFIX_ . self::TABLE) . '` WHERE `id_customer` = ' . (int) $customerId,
            false
        );

        return is_string($ref) && $ref !== '' ? $ref : null;
    }

    /**
     * @param int $customerId
     * @param string $ref
     *
     * @return void
     */
    public function remember($customerId, $ref)
    {
        if ((int) $customerId <= 0) {
            return;
        }

        if (!\Db::getInstance()->insert(self::TABLE, [
            'id_customer' => (int) $customerId,
            'point_ref' => pSQL($ref),
            'date_upd' => date('Y-m-d H:i:s'),
        ], false, false, \Db::ON_DUPLICATE_KEY)) {
            throw new \RuntimeException('The last pickup point of the customer could not be saved.');
        }
    }

    /**
     * @param int $customerId
     *
     * @return list<array<string, mixed>> `point_ref`, `date_upd`
     */
    public function rowsOf($customerId)
    {
        return Rows::of(\Db::getInstance()->executeS(
            'SELECT `point_ref`, `date_upd` FROM `' . bqSQL(_DB_PREFIX_ . self::TABLE) . '` WHERE `id_customer` = ' . (int) $customerId,
            true,
            false
        ));
    }

    /**
     * @param int $customerId
     *
     * @return bool
     */
    public function forget($customerId)
    {
        return \Db::getInstance()->delete(self::TABLE, '`id_customer` = ' . (int) $customerId);
    }
}
