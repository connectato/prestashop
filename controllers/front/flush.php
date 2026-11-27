<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Events\OutboxFlusher;
use Connectato\PrestaShop\Events\WakeToken;

/**
 * The shop's own call to send its order events, started by a buyer's
 * request that cannot answer the browser first (mod_php, Events\SelfWake):
 * it goes on after its caller stopped listening. Only the shop calls it
 * (its token), answered in maintenance mode too.
 */
class ConnectatoFlushModuleFrontController extends ModuleFrontController
{
    /** @var Connectato */
    public $module;

    /** The most events one call sends. */
    public const MAX_EVENTS = 10;

    /**
     * @return void
     */
    public function postProcess()
    {
        $method = isset($_SERVER['REQUEST_METHOD']) && is_string($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '';
        $shop = $this->context->shop;

        if (strtoupper($method) !== 'POST' || $shop === null) {
            $this->answer(405);
        }

        if (!$this->module->service(WakeToken::class)->isValid(Tools::getValue('token'), (int) $shop->id)) {
            $this->answer(403);
        }

        ignore_user_abort(true);
        $asked = Tools::getValue('limit');
        $limit = is_numeric($asked) ? (int) $asked : 1;

        try {
            $this->module->service(OutboxFlusher::class)->flush(max(1, min(self::MAX_EVENTS, $limit)), time());
        } catch (Throwable $exception) {
            PrestaShopLogger::addLog('Connectato: ' . get_class($exception) . ' sending order events: ' . $exception->getMessage(), 3, null, 'Module', (int) $this->module->id);
        }

        $this->answer(204);
    }

    /**
     * @return void
     */
    protected function displayMaintenancePage()
    {
    }

    /**
     * @return void
     */
    protected function displayRestrictedCountryPage()
    {
    }

    /**
     * @param int $status
     *
     * @return never
     */
    private function answer($status)
    {
        http_response_code($status);
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex, nofollow');
        exit;
    }
}
