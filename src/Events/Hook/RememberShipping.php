<?php

namespace Connectato\PrestaShop\Events\Hook;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Events\FailureLog;
use Connectato\PrestaShop\Events\ShippingSnapshots;
use Connectato\PrestaShop\Hook\HookHandler;

/**
 * `actionObjectOrderCarrierUpdateBefore`: the order carrier row as stored,
 * before PrestaShop writes the new values (`ObjectModel::update()`).
 */
final class RememberShipping implements HookHandler
{
    /** @var ShippingSnapshots */
    private $snapshots;

    public function __construct(ShippingSnapshots $snapshots)
    {
        $this->snapshots = $snapshots;
    }

    public function handle(array $params)
    {
        $orderCarrier = isset($params['object']) ? $params['object'] : null;

        if ($orderCarrier instanceof \OrderCarrier) {
            try {
                $this->snapshots->remember($orderCarrier);
            } catch (\Throwable $exception) {
                FailureLog::add($exception, 'reading the order carrier');
            }
        }

        return null;
    }
}
