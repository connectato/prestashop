<?php

namespace Connectato\PrestaShop\Events\Hook;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Events\FlushAtShutdown;
use Connectato\PrestaShop\Hook\HookHandler;

/**
 * `actionDispatcherBefore` with a back office controller: a round of the
 * events due after the page, on every back office request of 8 and 9
 * (legacy pages through `Dispatcher::dispatch()` or, on 9, its
 * `LegacyRouterChecker`; Symfony pages through
 * `ActionDispatcherLegacyHooksSubscriber`). An action hook, not a display
 * one: nothing is sent while the page renders.
 */
final class SendOnBackOffice implements HookHandler
{
    /** `Dispatcher::FC_ADMIN`, the subscriber's `BACK_OFFICE_CONTROLLER`. */
    public const BACK_OFFICE = 2;

    /** @var FlushAtShutdown */
    private $flush;

    public function __construct(FlushAtShutdown $flush)
    {
        $this->flush = $flush;
    }

    public function handle(array $params)
    {
        $type = isset($params['controller_type']) && is_numeric($params['controller_type']) ? (int) $params['controller_type'] : 0;

        if ($type === self::BACK_OFFICE) {
            $this->flush->schedule(FlushAtShutdown::BACK_OFFICE);
        }

        return null;
    }
}
