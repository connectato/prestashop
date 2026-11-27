<?php

namespace Connectato\PrestaShop\Carriers\Listener;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Carriers\CarrierSync;
use Connectato\PrestaShop\Support\Listener;

/**
 * The shop was just connected: its carriers are made from the store's
 * options. The connection stands even when they cannot be read now (the
 * merchant is back on the module's page): the failure is logged, and the
 * next "options changed" from Connectato reads them again.
 */
final class SyncCarriersOnConnect implements Listener
{
    /** @var CarrierSync */
    private $sync;

    /** @var int */
    private $moduleId;

    /**
     * @param int $moduleId named on the log entry
     */
    public function __construct(CarrierSync $sync, $moduleId)
    {
        $this->sync = $sync;
        $this->moduleId = $moduleId;
    }

    public function handle($shopId, array $payload)
    {
        try {
            $this->sync->sync($shopId);
        } catch (\Exception $exception) {
            \PrestaShopLogger::addLog(
                'Connectato: the carriers of shop ' . (int) $shopId . ' could not be made on connecting: ' . $exception->getMessage(),
                3,
                null,
                'Module',
                $this->moduleId
            );
        }
    }
}
