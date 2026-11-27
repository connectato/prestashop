<?php

namespace Connectato\PrestaShop\Pickup\Hook;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Hook\HookHandler;
use Connectato\PrestaShop\Pickup\PointRequirement;
use Connectato\PrestaShop\Pickup\Texts;

/**
 * `actionValidateStepComplete`: the delivery step refused, server side,
 * while a pickup option of the cart has no point (design 2.5, A2.2).
 * PrestaShop asks only the module of the chosen option, on the step's
 * "Continue" (CheckoutDeliveryStep::isModuleComplete, 8.0 and 9.2 alike)
 * and on 9.2's one page checkout's submit, with `completed` by reference
 * and `request_params` the request's values (the map's hidden inputs among
 * them). The cart is the buyer's, from the context. The reason goes to the
 * page's notifications.
 */
final class RequirePointAtStep implements HookHandler
{
    public const STEP = 'delivery';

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
        $context = \Context::getContext();
        if ($context === null || !isset($params['step_name']) || $params['step_name'] !== self::STEP) {
            return null;
        }

        $cart = $context->cart;
        if (!$cart instanceof \Cart || (int) $cart->id <= 0) {
            return null;
        }

        $request = isset($params['request_params']) && is_array($params['request_params']) ? $params['request_params'] : null;

        if ($this->requirement->isMet($cart, $request)) {
            return null;
        }

        $params['completed'] = false;

        if ($context->controller instanceof \FrontController) {
            $context->controller->errors[] = $this->texts->noPoint();
        }

        return null;
    }
}
