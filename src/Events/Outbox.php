<?php

namespace Connectato\PrestaShop\Events;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The module's outbox of order events (as ps_eventbus keeps its own, E1.2):
 * each event written in the request it happened in, sent after, tried again
 * on failure.
 *
 * - One waiting event per shop, order and type (`waiting_key`, unique; a
 *   row being sent holds none, so what happens meanwhile is a new event).
 *   A new order's own changes in the same moments (its first status, its
 *   invoice) are no event beside its `order.created`: Connectato reads the
 *   order whole.
 * - A request takes the events it sends by claiming them (one UPDATE, row
 *   locks: two requests never claim the same row); a claim older than
 *   STALE_CLAIM_SECONDS was left by a request that died, and is taken over.
 * - Sent and given up events are kept KEEP_SECONDS, the last one sent of
 *   each shop always.
 */
final class Outbox
{
    public const TABLE = 'connectato_order_event';

    public const STALE_CLAIM_SECONDS = 300;

    public const KEEP_SECONDS = 2592000;

    /** The start of an answer's body kept, in characters. */
    public const ANSWER_LENGTH = 255;

    /** @var string */
    private $table;

    /**
     * @param string $table without the shop's prefix
     */
    public function __construct($table = self::TABLE)
    {
        $this->table = $table;
    }

    /**
     * The columns and keys of the table (Install/Table).
     *
     * @return string
     */
    public static function definition()
    {
        return '
            `id_connectato_order_event` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `id_shop` INT UNSIGNED NOT NULL,
            `id_order` INT UNSIGNED NOT NULL,
            `event` VARCHAR(32) NOT NULL,
            `state` VARCHAR(16) NOT NULL,
            `waiting_key` VARCHAR(64) NULL DEFAULT NULL,
            `attempts` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            `occurred_at` INT UNSIGNED NOT NULL,
            `available_at` INT UNSIGNED NOT NULL,
            `claim` CHAR(32) NULL DEFAULT NULL,
            `claimed_at` INT UNSIGNED NULL DEFAULT NULL,
            `attempted_at` INT UNSIGNED NULL DEFAULT NULL,
            `answer_status` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            `answer` VARCHAR(255) NOT NULL DEFAULT \'\',
            PRIMARY KEY (`id_connectato_order_event`),
            UNIQUE KEY `waiting_key` (`waiting_key`),
            KEY `state_available` (`state`, `available_at`),
            KEY `shop_state` (`id_shop`, `state`),
            KEY `claim` (`claim`)
        ';
    }

    /**
     * Writes the event unless the same one waits already, or the order's
     * `order.created` waits (which covers any change). A new order's event
     * takes the place of its changes still waiting.
     *
     * @param int $shopId
     * @param int $orderId
     * @param string $type one of OrderEvent::TYPES
     * @param int $now
     *
     * @return bool whether a new event was written
     */
    public function record($shopId, $orderId, $type, $now)
    {
        if ($type !== OrderEvent::CREATED && $this->waits($shopId, $orderId, OrderEvent::CREATED)) {
            return false;
        }

        $db = \Db::getInstance();
        $written = $db->execute('INSERT IGNORE INTO ' . $this->name() . ' (`id_shop`, `id_order`, `event`, `state`, `waiting_key`, `occurred_at`, `available_at`)'
            . ' VALUES (' . (int) $shopId . ', ' . (int) $orderId . ', \'' . pSQL($type) . '\', \'' . OrderEvent::WAITING . '\', \''
            . pSQL(OrderEvent::waitingKey($shopId, $orderId, $type)) . '\', ' . (int) $now . ', ' . (int) $now . ')', false)
            && $db->Affected_Rows() > 0;

        if ($written && $type === OrderEvent::CREATED) {
            $db->execute('DELETE FROM ' . $this->name() . ' WHERE `waiting_key` IN (\''
                . pSQL(OrderEvent::waitingKey($shopId, $orderId, OrderEvent::UPDATED)) . '\', \''
                . pSQL(OrderEvent::waitingKey($shopId, $orderId, OrderEvent::SHIPPING_CHANGED)) . '\')', false);
        }

        return $written;
    }

    /**
     * Whether an event can be sent now: one SELECT, before any claim.
     *
     * @param int $now
     *
     * @return bool
     */
    public function due($now)
    {
        return (bool) \Db::getInstance()->getValue('SELECT 1 FROM ' . $this->name() . ' WHERE ' . $this->claimable($now), false);
    }

    /**
     * Claims the events due, oldest first, for this request alone.
     *
     * @param int $limit
     * @param int $now
     *
     * @return list<OrderEvent>
     */
    public function claim($limit, $now)
    {
        $claim = bin2hex(random_bytes(16));

        \Db::getInstance()->execute('UPDATE ' . $this->name()
            . ' SET `claim` = \'' . $claim . '\', `claimed_at` = ' . (int) $now . ', `waiting_key` = NULL'
            . ' WHERE ' . $this->claimable($now)
            . ' ORDER BY `available_at`, `id_connectato_order_event` LIMIT ' . max(1, (int) $limit), false);

        return $this->select('`claim` = \'' . $claim . '\' ORDER BY `available_at`, `id_connectato_order_event`');
    }

    /**
     * @param int $answerStatus
     * @param string $answer
     * @param int $now
     *
     * @return void
     */
    public function sent(OrderEvent $event, $answerStatus, $answer, $now)
    {
        $this->settle($event, OrderEvent::SENT, $event->availableAt(), $answerStatus, $answer, $now);
    }

    /**
     * The send failed: tried again after the backoff, or given up after the
     * last attempt allowed.
     *
     * @param int $answerStatus
     * @param string $answer
     * @param int $now
     *
     * @return void
     */
    public function failed(OrderEvent $event, $answerStatus, $answer, $now)
    {
        $attempts = $event->attempts() + 1;

        if (Backoff::givesUp($attempts)) {
            $this->settle($event, OrderEvent::FAILED, $event->availableAt(), $answerStatus, $answer, $now);

            return;
        }

        if ($this->settle($event, OrderEvent::WAITING, $now + Backoff::delay($attempts), $answerStatus, $answer, $now)) {
            $this->wait($event);
        }
    }

    /**
     * Back to waiting, not sent and not counted as an attempt (the request
     * stopped before it).
     *
     * @return void
     */
    public function release(OrderEvent $event)
    {
        $db = \Db::getInstance();
        $db->execute('UPDATE ' . $this->name() . ' SET `claim` = NULL, `claimed_at` = NULL'
            . ' WHERE `id_connectato_order_event` = ' . (int) $event->id() . ' AND `claim` = \'' . pSQL($event->claim()) . '\'', false);

        if ($db->Affected_Rows() > 0) {
            $this->wait($event);
        }
    }

    /**
     * An event nothing can be sent for any more (its shop is no longer
     * connected).
     *
     * @return void
     */
    public function discard(OrderEvent $event)
    {
        \Db::getInstance()->execute('DELETE FROM ' . $this->name()
            . ' WHERE `id_connectato_order_event` = ' . (int) $event->id() . ' AND `claim` = \'' . pSQL($event->claim()) . '\'', false);
    }

    /**
     * Every event of the shop: its connection ended or changed.
     *
     * @param int $shopId
     *
     * @return void
     */
    public function forgetShop($shopId)
    {
        \Db::getInstance()->execute('DELETE FROM ' . $this->name() . ' WHERE `id_shop` = ' . (int) $shopId, false);
    }

    /**
     * Deletes sent and given up events older than KEEP_SECONDS, but each
     * shop's last one sent.
     *
     * @param int $now
     *
     * @return void
     */
    public function prune($now)
    {
        $keep = [0];
        foreach ($this->rows('SELECT MAX(`id_connectato_order_event`) AS `id` FROM ' . $this->name()
            . ' WHERE `state` = \'' . OrderEvent::SENT . '\' GROUP BY `id_shop`') as $row) {
            $keep[] = (int) $row['id'];
        }

        \Db::getInstance()->execute('DELETE FROM ' . $this->name()
            . ' WHERE `state` IN (\'' . OrderEvent::SENT . '\', \'' . OrderEvent::FAILED . '\')'
            . ' AND `attempted_at` < ' . ((int) $now - self::KEEP_SECONDS)
            . ' AND `id_connectato_order_event` NOT IN (' . implode(', ', $keep) . ')', false);
    }

    /**
     * @param int $shopId
     *
     * @return OrderEvent|null
     */
    public function lastSent($shopId)
    {
        $events = $this->select('`id_shop` = ' . (int) $shopId . ' AND `state` = \'' . OrderEvent::SENT . '\''
            . ' ORDER BY `id_connectato_order_event` DESC LIMIT 1');

        return $events === [] ? null : $events[0];
    }

    /**
     * The shop's events not sent, waiting or given up, oldest first.
     *
     * @param int $shopId
     * @param int $limit
     *
     * @return list<OrderEvent>
     */
    public function unsent($shopId, $limit)
    {
        return $this->select('`id_shop` = ' . (int) $shopId . ' AND `state` IN (\'' . OrderEvent::WAITING . '\', \'' . OrderEvent::FAILED . '\')'
            . ' ORDER BY `id_connectato_order_event` LIMIT ' . max(1, (int) $limit));
    }

    /**
     * How many of the shop's events are not sent: never tried, tried and
     * failing, given up.
     *
     * @param int $shopId
     *
     * @return array{waiting: int, failing: int, failed: int}
     */
    public function counts($shopId)
    {
        $row = \Db::getInstance()->getRow('SELECT'
            . ' SUM(`state` = \'' . OrderEvent::WAITING . '\' AND `attempts` = 0) AS `waiting`,'
            . ' SUM(`state` = \'' . OrderEvent::WAITING . '\' AND `attempts` > 0) AS `failing`,'
            . ' SUM(`state` = \'' . OrderEvent::FAILED . '\') AS `failed`'
            . ' FROM ' . $this->name() . ' WHERE `id_shop` = ' . (int) $shopId, false);

        return [
            'waiting' => is_array($row) && is_numeric($row['waiting']) ? (int) $row['waiting'] : 0,
            'failing' => is_array($row) && is_numeric($row['failing']) ? (int) $row['failing'] : 0,
            'failed' => is_array($row) && is_numeric($row['failed']) ? (int) $row['failed'] : 0,
        ];
    }

    /**
     * The order's events, oldest first.
     *
     * @param int $shopId
     * @param int $orderId
     *
     * @return list<OrderEvent>
     */
    public function ofOrder($shopId, $orderId)
    {
        return $this->select('`id_shop` = ' . (int) $shopId . ' AND `id_order` = ' . (int) $orderId . ' ORDER BY `id_connectato_order_event`');
    }

    /**
     * @return string the table's name with the shop's prefix, quoted
     */
    private function name()
    {
        return '`' . bqSQL(_DB_PREFIX_ . $this->table) . '`';
    }

    /**
     * @param int $now
     *
     * @return string
     */
    private function claimable($now)
    {
        return '`state` = \'' . OrderEvent::WAITING . '\' AND `available_at` <= ' . (int) $now
            . ' AND (`claim` IS NULL OR `claimed_at` < ' . ((int) $now - self::STALE_CLAIM_SECONDS) . ')';
    }

    /**
     * @param int $shopId
     * @param int $orderId
     * @param string $type
     *
     * @return bool
     */
    private function waits($shopId, $orderId, $type)
    {
        return (bool) \Db::getInstance()->getValue('SELECT 1 FROM ' . $this->name()
            . ' WHERE `waiting_key` = \'' . pSQL(OrderEvent::waitingKey($shopId, $orderId, $type)) . '\'', false);
    }

    /**
     * Ends this request's claim on the event with its new state.
     *
     * @param string $state
     * @param int $availableAt
     * @param int $answerStatus
     * @param string $answer
     * @param int $now
     *
     * @return bool whether the claim was still this request's
     */
    private function settle(OrderEvent $event, $state, $availableAt, $answerStatus, $answer, $now)
    {
        $db = \Db::getInstance();
        $db->execute('UPDATE ' . $this->name() . ' SET'
            . ' `state` = \'' . pSQL($state) . '\','
            . ' `attempts` = `attempts` + 1,'
            . ' `available_at` = ' . (int) $availableAt . ','
            . ' `attempted_at` = ' . (int) $now . ','
            . ' `answer_status` = ' . max(0, min(65535, (int) $answerStatus)) . ','
            . ' `answer` = \'' . pSQL(self::excerpt($answer)) . '\','
            . ' `claim` = NULL, `claimed_at` = NULL'
            . ' WHERE `id_connectato_order_event` = ' . (int) $event->id() . ' AND `claim` = \'' . pSQL($event->claim()) . '\'', false);

        return $db->Affected_Rows() > 0;
    }

    /**
     * An event back to waiting takes its key again, unless an event that
     * covers it came meanwhile: then it goes.
     *
     * @return void
     */
    private function wait(OrderEvent $event)
    {
        $db = \Db::getInstance();
        $id = (int) $event->id();

        if ($event->type() !== OrderEvent::CREATED && $this->waits($event->shopId(), $event->orderId(), OrderEvent::CREATED)) {
            $db->execute('DELETE FROM ' . $this->name() . ' WHERE `id_connectato_order_event` = ' . $id . ' AND `claim` IS NULL', false);

            return;
        }

        $db->execute('UPDATE IGNORE ' . $this->name()
            . ' SET `waiting_key` = \'' . pSQL(OrderEvent::waitingKey($event->shopId(), $event->orderId(), $event->type())) . '\''
            . ' WHERE `id_connectato_order_event` = ' . $id . ' AND `state` = \'' . OrderEvent::WAITING . '\' AND `claim` IS NULL', false);

        if ($db->Affected_Rows() === 0) {
            // The same event waits again, newer: this one adds nothing.
            $db->execute('DELETE FROM ' . $this->name() . ' WHERE `id_connectato_order_event` = ' . $id
                . ' AND `waiting_key` IS NULL AND `claim` IS NULL', false);
        }
    }

    /**
     * Valid UTF-8 cut to the column, else nothing.
     *
     * @param string $answer
     *
     * @return string
     */
    private static function excerpt($answer)
    {
        $answer = trim($answer);

        if ($answer === '' || preg_match('//u', $answer) !== 1) {
            return '';
        }

        $excerpt = \Tools::substr($answer, 0, self::ANSWER_LENGTH);

        return is_string($excerpt) ? $excerpt : '';
    }

    /**
     * @param string $where
     *
     * @return list<OrderEvent>
     */
    private function select($where)
    {
        $events = [];

        foreach ($this->rows('SELECT * FROM ' . $this->name() . ' WHERE ' . $where) as $row) {
            $events[] = new OrderEvent(
                (int) $row['id_connectato_order_event'],
                (int) $row['id_shop'],
                (int) $row['id_order'],
                (string) $row['event'],
                (string) $row['state'],
                (int) $row['attempts'],
                (int) $row['occurred_at'],
                (int) $row['available_at'],
                $row['attempted_at'] === null ? null : (int) $row['attempted_at'],
                (int) $row['answer_status'],
                (string) $row['answer'],
                (string) $row['claim']
            );
        }

        return $events;
    }

    /**
     * @param string $sql
     *
     * @return list<array<string, string|null>>
     */
    private function rows($sql)
    {
        $rows = \Db::getInstance()->executeS($sql, true, false);

        if (!is_array($rows)) {
            return [];
        }

        /** @var list<array<string, string|null>> $listed */
        $listed = array_values($rows);

        return $listed;
    }
}
