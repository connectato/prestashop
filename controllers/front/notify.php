<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Connection\InboundCall;

/**
 * Where Connectato calls the module (the connection's `plugin_url`): a
 * signed POST naming what changed. Machine to machine: no page, no cookie,
 * answered in maintenance mode too.
 */
class ConnectatoNotifyModuleFrontController extends ModuleFrontController
{
    /** @var Connectato */
    public $module;

    public function postProcess()
    {
        if (strtoupper((string) $_SERVER['REQUEST_METHOD']) !== 'POST') {
            $this->answer(405);
        }

        $body = (string) file_get_contents('php://input');
        $verified = $this->module->service(InboundCall::class)->isFromConnectato(
            (int) $this->context->shop->id,
            $this->headers(),
            $body,
            time()
        );

        $this->answer($verified ? 204 : 401);
    }

    /**
     * Connectato's calls work while the shop is closed for maintenance.
     */
    protected function displayMaintenancePage()
    {
    }

    /**
     * Nor are they refused by the shop's country restriction.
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
     */
    private function answer($status)
    {
        http_response_code($status);
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex, nofollow');
        exit;
    }
}
