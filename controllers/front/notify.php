<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Connection\InboundCall;
use Connectato\PrestaShop\Support\Events;

/**
 * Where Connectato calls the module (the connection's `plugin_url`): a
 * signed POST naming what changed, handed to the features as the event
 * `connectato.<type>`. Machine to machine: no page, no cookie, answered in
 * maintenance mode too. A listener's failure is a 500, so Connectato sends
 * the message again.
 */
class ConnectatoNotifyModuleFrontController extends ModuleFrontController
{
    /** @var Connectato */
    public $module;

    /**
     * @return void
     */
    public function postProcess()
    {
        $method = isset($_SERVER['REQUEST_METHOD']) && is_string($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '';

        if (strtoupper($method) !== 'POST') {
            $this->answer(405);
        }

        $shop = $this->context->shop;
        if ($shop === null) {
            $this->answer(404);
        }

        $shopId = (int) $shop->id;
        $message = $this->module->service(InboundCall::class)->message(
            $shopId,
            $this->headers(),
            (string) file_get_contents('php://input'),
            time()
        );

        if ($message === null) {
            $this->answer(401);
        }

        try {
            $this->module->service(Events::class)->dispatch(Events::FROM_CONNECTATO . $message->type(), $shopId, $message->payload());
        } catch (Throwable $exception) {
            PrestaShopLogger::addLog('Connectato: ' . get_class($exception) . ' handling ' . $message->type() . ': ' . $exception->getMessage(), 3, null, 'Module', (int) $this->module->id);
            $this->answer(500);
        }

        $this->answer(204);
    }

    /**
     * Connectato's calls work while the shop is closed for maintenance.
     *
     * @return void
     */
    protected function displayMaintenancePage()
    {
    }

    /**
     * Nor are they refused by the shop's country restriction.
     *
     * @return void
     */
    protected function displayRestrictedCountryPage()
    {
    }

    /**
     * @return array<string, string> the request's headers, lowercased names
     */
    private function headers()
    {
        $headers = [];

        foreach ($_SERVER as $name => $value) {
            if (is_string($value) && strpos($name, 'HTTP_') === 0) {
                $headers[strtolower(str_replace('_', '-', substr($name, 5)))] = $value;
            }
        }

        return $headers;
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
