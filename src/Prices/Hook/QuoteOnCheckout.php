<?php

namespace Connectato\PrestaShop\Prices\Hook;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Hook\HookHandler;
use Connectato\PrestaShop\Prices\QuotePages;
use Connectato\PrestaShop\Prices\QuoteRefresher;

/**
 * `actionFrontControllerInitAfter`: the end of FrontController::init(), on
 * 8 and 9 alike, once the cart, its customer, addresses, currency and
 * automatic vouchers are settled and before the controller's own work
 * (postProcess, initContent) renders a price. On the cart and checkout
 * pages the cart's quote is asked here when it changed, so it is stored
 * before PrestaShop prices the carriers.
 */
final class QuoteOnCheckout implements HookHandler
{
    /** @var QuotePages */
    private $pages;

    /** @var QuoteRefresher */
    private $refresher;

    /** @var int */
    private $moduleId;

    /**
     * @param int $moduleId named on the log entry of a failure
     */
    public function __construct(QuotePages $pages, QuoteRefresher $refresher, $moduleId)
    {
        $this->pages = $pages;
        $this->refresher = $refresher;
        $this->moduleId = $moduleId;
    }

    public function handle(array $params)
    {
        $controller = isset($params['controller']) ? $params['controller'] : null;

        if (!$controller instanceof \FrontController) {
            return null;
        }

        $parameters = [];
        foreach (QuotePages::CART_CHANGES as $name) {
            if (\Tools::getIsset($name)) {
                $parameters[] = $name;
            }
        }

        $action = \Tools::getValue('action');

        $page = (string) $controller->php_self;
        if ($page === '' && $controller instanceof \ModuleFrontController) {
            $page = 'module-' . $controller->module->name;
        }

        if (!QuotePages::asks($page, (bool) $controller->ajax, is_string($action) ? $action : '', $parameters, \Connection::isBot())) {
            return null;
        }

        $this->pages->open();
        $context = \Context::getContext();

        if ($context !== null && $context->cart instanceof \Cart) {
            $this->refresh($context->cart);
        }

        return null;
    }

    /**
     * Never in the buyer's way: a failure leaves the cart without a fresh
     * quote (its carriers then take their fallback prices).
     *
     * @return void
     */
    private function refresh(\Cart $cart)
    {
        try {
            $this->refresher->refresh($cart, time());
        } catch (\Exception $exception) {
            \PrestaShopLogger::addLog('Connectato: the quote of the cart ' . (int) $cart->id . ' failed: ' . $exception->getMessage(), 3, null, 'Module', $this->moduleId);
        }
    }
}
