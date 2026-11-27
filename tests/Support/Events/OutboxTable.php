<?php

namespace Connectato\PrestaShop\Tests\Support\Events;

use Connectato\PrestaShop\Events\Outbox;

/**
 * A copy of the outbox table of a test's own: the shop's real outbox may
 * hold a developer's events, which a test must never claim or send.
 */
final class OutboxTable
{
    public const NAME = 'connectato_order_event_test';

    /**
     * @return Outbox on an empty copy
     */
    public static function create()
    {
        self::drop();
        \Db::getInstance()->execute('CREATE TABLE `' . _DB_PREFIX_ . self::NAME . '` LIKE `' . _DB_PREFIX_ . Outbox::TABLE . '`');

        return new Outbox(self::NAME);
    }

    /**
     * @return void
     */
    public static function drop()
    {
        \Db::getInstance()->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . self::NAME . '`');
    }

    /**
     * @param string $set as `attempts = 3`
     * @param int $id
     *
     * @return void
     */
    public static function update($set, $id)
    {
        \Db::getInstance()->execute('UPDATE `' . _DB_PREFIX_ . self::NAME . '` SET ' . $set . ' WHERE `id_connectato_order_event` = ' . (int) $id);
    }

    /**
     * @return int
     */
    public static function count()
    {
        return (int) \Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::NAME . '`', false);
    }
}
