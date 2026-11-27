<?php

namespace Connectato\PrestaShop\Pickup\Hook;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Hook\HookHandler;
use Connectato\PrestaShop\Pickup\PointMissing;
use Connectato\PrestaShop\Pickup\PointRequirement;
use Connectato\PrestaShop\Pickup\Texts;

/**
 * `actionValidateOrderBefore` (PrestaShop 9 only, PaymentModule): the
 * order to a pickup point refused before it exists when the cart has no
 * point, by throwing (the hook's answer is not read). PrestaShop passes
 * the context's cart, before it loads the cart being ordered.
 *
 * Only in the buyer's own request (a front controller holding their cart):
 * never the back office or the Webservice, whose orders no buyer chose a
 * point for, nor a payment gateway's call, which holds no buyer's cart.
 * Such an order is kept as placed and Connectato flags its missing point.
 */
final class RequirePointAtOrder implements HookHandler
{
    /** @var PointRequirement */
    private $requirement;

    /** @var Texts */
    private $texts;

    public function __construct(PointRequirement $requirement, Texts $texts)
    {
        $this->requirement = $requirement;
        $this->texts = $texts;
    }

    public function handle(array $params)
    {
        $cart = isset($params['cart']) ? $params['cart'] : null;
        $context = \Context::getContext();

        if (!$cart instanceof \Cart || (int) $cart->id <= 0 || $context === null || !$context->controller instanceof \FrontController) {
            return null;
        }

        if (!$this->requirement->isMet($cart)) {
            throw new PointMissing($this->texts->noPoint());
        }

        return null;
    }
}
