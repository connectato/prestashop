<?php

namespace Connectato\PrestaShop\Support;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The module's own events, for one feature to react to another's without
 * knowing it: each feature declares the events it listens to.
 *
 * - `connected` / `disconnected`: a shop was connected to Connectato, or
 *   disconnected (payload empty).
 * - `connectato.<type>`: Connectato called the module (the notify endpoint),
 *   signed; the payload is its message, as `connectato.delivery_options.changed`.
 */
final class Events
{
    public const CONNECTED = 'connected';

    public const DISCONNECTED = 'disconnected';

    public const FROM_CONNECTATO = 'connectato.';

    /** @var Container */
    private $container;

    /** @var array<string, list<class-string<Listener>>> */
    private $listeners = [];

    /**
     * @param list<array<string, class-string<Listener>|list<class-string<Listener>>>> $declared each feature's event => listener(s)
     */
    public function __construct(Container $container, array $declared)
    {
        $this->container = $container;

        foreach ($declared as $events) {
            foreach ($events as $event => $listeners) {
                foreach ((array) $listeners as $listener) {
                    $this->listeners[$event][] = $listener;
                }
            }
        }
    }

    /**
     * Runs every listener of the event, in the features' order.
     *
     * @param string $event
     * @param int $shopId
     * @param array<string, mixed> $payload
     *
     * @return void
     */
    public function dispatch($event, $shopId, array $payload = [])
    {
        if (!isset($this->listeners[$event])) {
            return;
        }

        foreach ($this->listeners[$event] as $listener) {
            $this->container->get($listener)->handle($shopId, $payload);
        }
    }
}
