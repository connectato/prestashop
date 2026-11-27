<?php

namespace Connectato\PrestaShop\Pickup\Hook;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Hook\HookHandler;
use Connectato\PrestaShop\Pickup\CartChoices;
use Connectato\PrestaShop\Pickup\CartOptions;

/**
 * `actionPresentPaymentOptions` (PaymentOptionsFinder::present, from 8.0):
 * cash on delivery taken off the payment options when the cart's point
 * does not take cash, as the map says (`payments` without `cash`; a point
 * the map says nothing of keeps it). `paymentOptions` is by reference,
 * keyed by the payment module's name. Cash on delivery is PrestaShop's own
 * module; another one taking cash is not known as such.
 */
final class HideCashOnDelivery implements HookHandler
{
    public const CASH_ON_DELIVERY = ['ps_cashondelivery'];

    /** @var CartOptions */
    private $cartOptions;

    /** @var CartChoices */
    private $choices;

    public function __construct(CartOptions $cartOptions, CartChoices $choices)
    {
        $this->cartOptions = $cartOptions;
        $this->choices = $choices;
    }

    public function handle(array $params)
    {
        $context = \Context::getContext();
        $cart = $context === null ? null : $context->cart;

        if (!isset($params['paymentOptions']) || !is_array($params['paymentOptions']) || !$cart instanceof \Cart || (int) $cart->id <= 0) {
            return null;
        }

        foreach ($this->cartOptions->pickupOf($cart) as $option) {
            $point = $this->choices->of((int) $cart->id, $option->id());

            if ($point !== null && !$point->takesCash()) {
                foreach (self::CASH_ON_DELIVERY as $module) {
                    unset($params['paymentOptions'][$module]);
                }
            }
        }

        return null;
    }
}
