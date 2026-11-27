<?php

namespace Connectato\PrestaShop\Prices;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Carriers\Rows;
use Connectato\PrestaShop\Install\Table;

/**
 * Each cart's last quote, in the module's table (never a cookie: a payment
 * confirmed by a gateway's call still prices the cart as the buyer saw it).
 * Read once per request.
 */
final class CartQuotes
{
    public const TABLE = 'connectato_cart_quote';

    /** A cart not priced for this long is abandoned: its quote goes. */
    public const KEEP_SECONDS = 604800;

    /** @var array<int, CartQuote|null> */
    private $read = [];

    /**
     * @return Table
     */
    public static function table()
    {
        return new Table(self::TABLE, '
            `id_cart` INT UNSIGNED NOT NULL,
            `id_shop` INT UNSIGNED NOT NULL,
            `hash` CHAR(64) NOT NULL,
            `answered` TINYINT(1) UNSIGNED NOT NULL,
            `amounts` TEXT NOT NULL,
            `refresh_at` INT UNSIGNED NOT NULL,
            `date_upd` DATETIME NOT NULL,
            PRIMARY KEY (`id_cart`),
            KEY `id_shop` (`id_shop`),
            KEY `date_upd` (`date_upd`)
        ');
    }

    /**
     * @param int $cartId
     *
     * @return CartQuote|null
     */
    public function of($cartId)
    {
        $cartId = (int) $cartId;

        if (!array_key_exists($cartId, $this->read)) {
            $rows = Rows::of([\Db::getInstance()->getRow(
                'SELECT `hash`, `answered`, `amounts`, `refresh_at` FROM `' . bqSQL(_DB_PREFIX_ . self::TABLE) . '` WHERE `id_cart` = ' . $cartId,
                false
            )]);

            $this->read[$cartId] = $rows === [] ? null : $this->quote($rows[0]);
        }

        return $this->read[$cartId];
    }

    /**
     * @param int $cartId
     * @param int $shopId
     * @param int $now
     *
     * @return void
     */
    public function save($cartId, $shopId, CartQuote $quote, $now)
    {
        $saved = \Db::getInstance()->insert(self::TABLE, [
            'id_cart' => (int) $cartId,
            'id_shop' => (int) $shopId,
            'hash' => pSQL($quote->hash()),
            'answered' => $quote->isAnswered() ? 1 : 0,
            'amounts' => pSQL((string) json_encode((object) $quote->amounts()), true),
            'refresh_at' => (int) $quote->refreshAt(),
            'date_upd' => date('Y-m-d H:i:s', $now),
        ], false, true, \Db::REPLACE);

        if (!$saved) {
            throw new \RuntimeException(sprintf('The quote of the cart %d could not be saved.', (int) $cartId));
        }

        $this->read[(int) $cartId] = $quote;

        \Db::getInstance()->delete(self::TABLE, "`date_upd` < '" . pSQL(date('Y-m-d H:i:s', $now - self::KEEP_SECONDS)) . "'");
    }

    /**
     * Every quote of the shop goes: its options changed, or it left Connectato.
     *
     * @param int $shopId
     *
     * @return void
     */
    public function forgetShop($shopId)
    {
        \Db::getInstance()->delete(self::TABLE, '`id_shop` = ' . (int) $shopId);
        $this->read = [];
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return CartQuote
     */
    private function quote(array $row)
    {
        $amounts = [];
        $decoded = json_decode(Rows::string($row, 'amounts'), true);
        foreach (is_array($decoded) ? $decoded : [] as $id => $amount) {
            if (is_string($amount)) {
                $amounts[(string) $id] = $amount;
            }
        }

        return new CartQuote(Rows::string($row, 'hash'), Rows::int($row, 'answered') === 1, $amounts, Rows::int($row, 'refresh_at'));
    }
}
