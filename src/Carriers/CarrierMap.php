<?php

namespace Connectato\PrestaShop\Carriers;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Install\Table;

/**
 * The module's table of each shop's delivery options and the carrier made
 * for each (by `id_reference`), with what Connectato said of the option
 * when it was last read.
 */
final class CarrierMap
{
    public const TABLE = 'connectato_carrier';

    /**
     * @return Table
     */
    public static function table()
    {
        return new Table(self::TABLE, '
            `id_connectato_carrier` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `id_shop` INT UNSIGNED NOT NULL,
            `option_id` VARCHAR(64) NOT NULL,
            `id_reference` INT UNSIGNED NOT NULL,
            `name` VARCHAR(255) NOT NULL,
            `kind` VARCHAR(32) NOT NULL,
            `couriers` TEXT NOT NULL,
            `point_carriers` TEXT NOT NULL,
            `fallback_amount` VARCHAR(32) NULL,
            `currency` VARCHAR(3) NOT NULL,
            `position` INT UNSIGNED NOT NULL DEFAULT 0,
            `date_add` DATETIME NOT NULL,
            `date_upd` DATETIME NOT NULL,
            PRIMARY KEY (`id_connectato_carrier`),
            UNIQUE KEY `shop_option` (`id_shop`, `option_id`),
            UNIQUE KEY `id_reference` (`id_reference`)
        ');
    }

    /**
     * @param int $shopId
     *
     * @return list<DeliveryOption> in Connectato's order
     */
    public function ofShop($shopId)
    {
        return $this->rows('`id_shop` = ' . (int) $shopId);
    }

    /**
     * @param int $carrierReference
     *
     * @return DeliveryOption|null
     */
    public function ofReference($carrierReference)
    {
        $rows = $this->rows('`id_reference` = ' . (int) $carrierReference);

        return $rows === [] ? null : $rows[0];
    }

    /**
     * @return bool false when the module was installed without it (an install that failed half way)
     */
    public function exists()
    {
        return (bool) \Db::getInstance()->getValue(
            "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = '" . pSQL(_DB_PREFIX_ . self::TABLE) . "'",
            false
        );
    }

    /**
     * @return list<int> every shop with options
     */
    public function shops()
    {
        return Rows::ints(Rows::of(\Db::getInstance()->executeS('SELECT DISTINCT `id_shop` FROM `' . bqSQL(_DB_PREFIX_ . self::TABLE) . '`')), 'id_shop');
    }

    /**
     * Inserts or replaces the shop's row of the option.
     *
     * @param int $position the option's place among the shop's, from 0
     *
     * @return void
     */
    public function save(DeliveryOption $option, $position)
    {
        $now = date('Y-m-d H:i:s');
        $values = [
            'id_reference' => (int) $option->carrierReference(),
            'name' => pSQL($option->name(), true),
            'kind' => pSQL($option->kind()),
            'couriers' => pSQL(self::encode($option->couriers()), true),
            'point_carriers' => pSQL(self::encode($option->pointCarriers()), true),
            'fallback_amount' => $option->fallbackAmount() === null ? null : pSQL($option->fallbackAmount()),
            'currency' => pSQL($option->currency()),
            'position' => (int) $position,
            'date_upd' => $now,
        ];

        $where = '`id_shop` = ' . (int) $option->shopId() . " AND `option_id` = '" . pSQL($option->id()) . "'";
        $exists = (bool) \Db::getInstance()->getValue('SELECT 1 FROM `' . bqSQL(_DB_PREFIX_ . self::TABLE) . '` WHERE ' . $where);

        $saved = $exists
            ? \Db::getInstance()->update(self::TABLE, $values, $where, 0, true)
            : \Db::getInstance()->insert(self::TABLE, $values + [
                'id_shop' => (int) $option->shopId(),
                'option_id' => pSQL($option->id()),
                'date_add' => $now,
            ], true);

        if (!$saved) {
            throw new \RuntimeException(sprintf('The carrier of %s could not be saved.', $option->id()));
        }
    }

    /**
     * @param int $shopId
     * @param string $optionId
     *
     * @return void
     */
    public function delete($shopId, $optionId)
    {
        \Db::getInstance()->delete(self::TABLE, '`id_shop` = ' . (int) $shopId . " AND `option_id` = '" . pSQL($optionId) . "'");
    }

    /**
     * @param string $where
     *
     * @return list<DeliveryOption>
     */
    private function rows($where)
    {
        $rows = Rows::of(\Db::getInstance()->executeS(
            'SELECT * FROM `' . bqSQL(_DB_PREFIX_ . self::TABLE) . '` WHERE ' . $where . ' ORDER BY `position` ASC, `id_connectato_carrier` ASC'
        ));

        $options = [];
        foreach ($rows as $row) {
            $options[] = $this->option($row);
        }

        return $options;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return DeliveryOption
     */
    private function option(array $row)
    {
        $couriers = self::decode(Rows::string($row, 'couriers'));
        $pointCarriers = self::decode(Rows::string($row, 'point_carriers'));

        return new DeliveryOption(
            Rows::int($row, 'id_shop'),
            Rows::string($row, 'option_id'),
            Rows::int($row, 'id_reference'),
            Rows::string($row, 'name'),
            Rows::string($row, 'kind'),
            $couriers,
            $pointCarriers,
            Rows::nullableString($row, 'fallback_amount'),
            Rows::string($row, 'currency')
        );
    }

    /**
     * @param list<Courier> $couriers
     *
     * @return string
     */
    private static function encode(array $couriers)
    {
        return (string) json_encode(array_map(static function (Courier $courier) {
            return $courier->toArray();
        }, $couriers));
    }

    /**
     * @param string $json
     *
     * @return list<Courier>
     */
    private static function decode($json)
    {
        $couriers = [];
        $decoded = json_decode($json, true);
        foreach (is_array($decoded) ? $decoded : [] as $courier) {
            if (is_array($courier) && isset($courier['code'], $courier['name']) && is_string($courier['code']) && is_string($courier['name'])) {
                $couriers[] = new Courier($courier['code'], $courier['name'], isset($courier['logo']) && is_string($courier['logo']) ? $courier['logo'] : null);
            }
        }

        return $couriers;
    }
}
