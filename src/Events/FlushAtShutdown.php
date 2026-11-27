<?php

namespace Connectato\PrestaShop\Events;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Sends the events due once the request is done with its own work: after
 * the order is whole (its first status and history are written after
 * `actionValidateOrder`), never while a page renders. At most once per
 * request, the largest round asked, after every other shutdown function;
 * under PHP-FPM the answer goes to the browser first
 * (`fastcgi_finish_request`), elsewhere the round's own limits bound the
 * wait (OutboxFlusher).
 */
final class FlushAtShutdown
{
    /** A request that recorded an event (the checkout, an order changed). */
    public const AFTER_EVENT = 5;

    /** A back office page. */
    public const BACK_OFFICE = 10;

    /** @var OutboxFlusher */
    private $flusher;

    /** @var int */
    private $limit = 0;

    public function __construct(OutboxFlusher $flusher)
    {
        $this->flusher = $flusher;
    }

    /**
     * @param int $limit the most events this request may send
     *
     * @return void
     */
    public function schedule($limit)
    {
        if ($this->limit === 0) {
            register_shutdown_function([$this, 'last']);
        }

        $this->limit = max($this->limit, (int) $limit);
    }

    /**
     * @return int the round asked so far, 0 when none
     */
    public function scheduled()
    {
        return $this->limit;
    }

    /**
     * At shutdown: the round goes after the shutdown functions registered
     * since (a function registered now runs after them).
     *
     * @return void
     */
    public function last()
    {
        register_shutdown_function([$this, 'run']);
    }

    /**
     * The round itself.
     *
     * @return void
     */
    public function run()
    {
        $limit = $this->limit;
        $this->limit = 0;

        if ($limit === 0) {
            return;
        }

        try {
            $now = time();

            if (!$this->flusher->due($now)) {
                return;
            }

            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            }

            $this->flusher->flush($limit, $now);
        } catch (\Throwable $exception) {
            FailureLog::add($exception, 'sending order events');
        }
    }
}
