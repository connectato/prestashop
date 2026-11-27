<?php

namespace Connectato\PrestaShop\Events;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * One order event in the outbox, as read back: what happened to which order
 * of which shop, and how its sending went so far. Its types are the ones
 * Connectato's PrestaShop driver takes (`order.prestashop.webhook_events`);
 * each names only the order, which Connectato then reads.
 */
final class OrderEvent
{
    public const CREATED = 'order.created';

    public const UPDATED = 'order.updated';

    public const SHIPPING_CHANGED = 'order.shipping_changed';

    public const TYPES = [self::CREATED, self::UPDATED, self::SHIPPING_CHANGED];

    /** Waiting to be sent, for the first time or again. */
    public const WAITING = 'waiting';

    public const SENT = 'sent';

    /** Not sent after the last attempt allowed. */
    public const FAILED = 'failed';

    /** @var int */
    private $id;

    /** @var int */
    private $shopId;

    /** @var int */
    private $orderId;

    /** @var string */
    private $type;

    /** @var string */
    private $state;

    /** @var int */
    private $attempts;

    /** @var int */
    private $occurredAt;

    /** @var int */
    private $availableAt;

    /** @var int|null */
    private $attemptedAt;

    /** @var int */
    private $answerStatus;

    /** @var string */
    private $answer;

    /** @var string */
    private $claim;

    /**
     * @param int $id
     * @param int $shopId
     * @param int $orderId
     * @param string $type
     * @param string $state
     * @param int $attempts
     * @param int $occurredAt
     * @param int $availableAt
     * @param int|null $attemptedAt
     * @param int $answerStatus
     * @param string $answer
     * @param string $claim
     */
    public function __construct($id, $shopId, $orderId, $type, $state, $attempts, $occurredAt, $availableAt, $attemptedAt, $answerStatus, $answer, $claim)
    {
        $this->id = $id;
        $this->shopId = $shopId;
        $this->orderId = $orderId;
        $this->type = $type;
        $this->state = $state;
        $this->attempts = $attempts;
        $this->occurredAt = $occurredAt;
        $this->availableAt = $availableAt;
        $this->attemptedAt = $attemptedAt;
        $this->answerStatus = $answerStatus;
        $this->answer = $answer;
        $this->claim = $claim;
    }

    /**
     * @return int
     */
    public function id()
    {
        return $this->id;
    }

    /**
     * @return int
     */
    public function shopId()
    {
        return $this->shopId;
    }

    /**
     * @return int
     */
    public function orderId()
    {
        return $this->orderId;
    }

    /**
     * @return string one of TYPES
     */
    public function type()
    {
        return $this->type;
    }

    /**
     * @return string WAITING, SENT or FAILED
     */
    public function state()
    {
        return $this->state;
    }

    /**
     * @return int the sends tried so far
     */
    public function attempts()
    {
        return $this->attempts;
    }

    /**
     * @return int when it happened (Unix time)
     */
    public function occurredAt()
    {
        return $this->occurredAt;
    }

    /**
     * @return int not sent before this time (Unix time)
     */
    public function availableAt()
    {
        return $this->availableAt;
    }

    /**
     * @return int|null the last send (Unix time), null before the first
     */
    public function attemptedAt()
    {
        return $this->attemptedAt;
    }

    /**
     * @return int the last answer's HTTP status, 0 when nothing answered
     */
    public function answerStatus()
    {
        return $this->answerStatus;
    }

    /**
     * @return string the start of the last answer's body
     */
    public function answer()
    {
        return $this->answer;
    }

    /**
     * @return string the claim of the request sending it now, empty when none
     */
    public function claim()
    {
        return $this->claim;
    }

    /**
     * The key that keeps one waiting event per shop, order and type.
     *
     * @param int $shopId
     * @param int $orderId
     * @param string $type
     *
     * @return string
     */
    public static function waitingKey($shopId, $orderId, $type)
    {
        return (int) $shopId . ':' . (int) $orderId . ':' . $type;
    }
}
