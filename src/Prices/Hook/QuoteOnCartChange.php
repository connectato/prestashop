<?php

namespace Connectato\PrestaShop\Prices\Hook;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Hook\HookHandler;
use Connectato\PrestaShop\Prices\QuotePages;
use Connectato\PrestaShop\Prices\QuoteRefresher;

/**
 * `actionCartSave` (Cart::add and Cart::update, on 8 and 9): the buyer's
 * cart changed during a cart or checkout request (an address chosen at the
 * checkout, a quantity), after the cart was saved and before the request
 * renders it; the quote is asked again when the change moved its hash.
 */
final class QuoteOnCartChange implements HookHandler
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
        $cart = isset($params['cart']) ? $params['cart'] : null;
        $context = \Context::getContext();

        if (!$this->pages->isOpen() || !$cart instanceof \Cart || $context === null
            || !$context->cart instanceof \Cart || (int) $context->cart->id !== (int) $cart->id) {
            return null;
        }

        $this->refresh($cart);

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
