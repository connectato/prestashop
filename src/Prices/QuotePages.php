<?php

namespace Connectato\PrestaShop\Prices;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Which requests may ask Connectato for a cart's quote (design 2.3): the
 * cart page and the checkout, never another page, never a crawler. On the
 * cart controller only its page and the summary refresh its page asks for
 * after every change (the theme's `updateCart`): a product added from a
 * product page (the same controller) never waits for Connectato. Within an
 * allowed request, a change of the cart asks again (QuoteOnCartChange).
 */
final class QuotePages
{
    public const CART = 'cart';

    public const CHECKOUT = 'order';

    /**
     * The one page checkouts whose every request prices the carriers: PrestaShop
     * 9.2's own, whose front controllers (carriers, totals, address, payment,
     * submit) answer the page's calls, never a reload.
     */
    public const ONE_PAGE_CHECKOUTS = ['module-ps_onepagecheckout'];

    /** The cart controller's parameters that change the cart, as CartController::updateCart reads them. */
    public const CART_CHANGES = ['add', 'update', 'delete', 'addDiscount', 'deleteDiscount'];

    /** @var bool */
    private $open = false;

    /**
     * @param string $page the controller's `php_self`, or `module-<name>` for a module's front controller
     * @param bool $ajax
     * @param string $action the request's `action`
     * @param list<string> $parameters the names the request carries
     * @param bool $bot
     *
     * @return bool
     */
    public static function asks($page, $ajax, $action, array $parameters, $bot)
    {
        if ($bot) {
            return false;
        }

        if ($page === self::CHECKOUT || in_array($page, self::ONE_PAGE_CHECKOUTS, true)) {
            return true;
        }

        if ($page !== self::CART) {
            return false;
        }

        return $ajax ? $action === 'refresh' : array_intersect(self::CART_CHANGES, $parameters) === [];
    }

    /**
     * This request is one of those pages, past PrestaShop's own set up of the cart.
     *
     * @return void
     */
    public function open()
    {
        $this->open = true;
    }

    /**
     * @return bool
     */
    public function isOpen()
    {
        return $this->open;
    }
}
