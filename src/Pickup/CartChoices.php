<?php

namespace Connectato\PrestaShop\Pickup;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Carriers\Rows;
use Connectato\PrestaShop\Install\Table;

/**
 * The point the buyer chose for each pickup option of a cart, in the
 * module's table keyed by the cart (never a cookie: an order a payment
 * gateway's call places later, without the buyer's browser, still finds
 * it). One per option, so going back to an option shows the point chosen
 * for it.
 */
final class CartChoices
{
    public const TABLE = 'connectato_pickup_choice';

    /**
     * @return Table
     */
    public static function table()
    {
        return new Table(self::TABLE, '
            `id_cart` INT UNSIGNED NOT NULL,
            `option_id` VARCHAR(64) NOT NULL,
            `point_ref` VARCHAR(330) NOT NULL,
            `point_carrier` VARCHAR(64) NOT NULL,
            `point_carrier_point_id` VARCHAR(255) NOT NULL,
            `point_type` VARCHAR(32) NOT NULL,
            `point_name` VARCHAR(255) NOT NULL,
            `point_address` VARCHAR(255) NOT NULL,
            `point_city` VARCHAR(128) NOT NULL,
            `point_postal_code` VARCHAR(32) NOT NULL,
            `point_country_code` VARCHAR(2) NOT NULL,
            `point_payments` VARCHAR(255) NOT NULL,
            `date_upd` DATETIME NOT NULL,
            PRIMARY KEY (`id_cart`, `option_id`)
        ');
    }

    /**
     * @param int $cartId
     * @param string $optionId
     *
     * @return Point|null
     */
    public function of($cartId, $optionId)
    {
        $rows = Rows::of([\Db::getInstance()->getRow(
            'SELECT * FROM `' . bqSQL(_DB_PREFIX_ . self::TABLE) . '` WHERE ' . $this->where($cartId, $optionId),
            false
        )]);

        return $rows === [] ? null : Point::fromRow($rows[0]);
    }

    /**
     * @param int $cartId
     * @param string $optionId
     *
     * @return void
     */
    public function save($cartId, $optionId, Point $point)
    {
        $values = ['id_cart' => (int) $cartId, 'option_id' => pSQL($optionId)];
        foreach ($point->toRow() as $column => $value) {
            $values[$column] = pSQL($value);
        }
        $values['date_upd'] = date('Y-m-d H:i:s');

        if (!\Db::getInstance()->insert(self::TABLE, $values, false, false, \Db::ON_DUPLICATE_KEY)) {
            throw new \RuntimeException('The pickup point of the cart could not be saved.');
        }
    }

    /**
     * @param int $cartId
     * @param string $optionId
     *
     * @return void
     */
    public function forget($cartId, $optionId)
    {
        \Db::getInstance()->delete(self::TABLE, $this->where($cartId, $optionId));
    }

    /**
     * Every choice made in a customer's carts, for their personal data.
     *
     * @param int $customerId
     *
     * @return list<array<string, mixed>> `id_cart`, `option_id`, `point_*`, `date_upd`
     */
    public function ofCustomer($customerId)
    {
        return Rows::of(\Db::getInstance()->executeS(
            'SELECT p.* FROM `' . bqSQL(_DB_PREFIX_ . self::TABLE) . '` p
            JOIN `' . bqSQL(_DB_PREFIX_ . 'cart') . '` c ON c.`id_cart` = p.`id_cart`
            WHERE c.`id_customer` = ' . (int) $customerId . ' ORDER BY p.`id_cart`, p.`option_id`',
            true,
            false
        ));
    }

    /**
     * @param int $customerId
     *
     * @return bool
     */
    public function forgetCustomer($customerId)
    {
        return \Db::getInstance()->execute(
            'DELETE p FROM `' . bqSQL(_DB_PREFIX_ . self::TABLE) . '` p
            JOIN `' . bqSQL(_DB_PREFIX_ . 'cart') . '` c ON c.`id_cart` = p.`id_cart`
            WHERE c.`id_customer` = ' . (int) $customerId
        );
    }

    /**
     * @param int $cartId
     * @param string $optionId
     *
     * @return string
     */
    private function where($cartId, $optionId)
    {
        return '`id_cart` = ' . (int) $cartId . " AND `option_id` = '" . pSQL($optionId) . "'";
    }
}
