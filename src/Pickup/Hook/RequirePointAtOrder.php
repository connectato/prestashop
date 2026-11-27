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
 * Only in the buyer's own request, and only where no money was taken yet:
 * PrestaShop's checkout and the offline payment modules, which place the
 * order before any payment. Never a payment gateway's return or callback,
 * which calls validateOrder after the payment was captured (refusing there
 * would keep the money without an order), nor the back office or the
 * Webservice, whose orders no buyer chose a point for. Such an order is
 * placed and Connectato flags its missing point.
 */
final class RequirePointAtOrder implements HookHandler
{
    /**
     * The pages that place an order before any payment: PrestaShop's
     * checkout, its one page checkout, its offline payment modules (each
     * module's front controllers, `module-<name>-<controller>`).
     */
    public const BEFORE_PAYMENT = ['order', 'module-ps_onepagecheckout', 'module-ps_wirepayment', 'module-ps_checkpayment', 'module-ps_cashondelivery'];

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

        if (!$cart instanceof \Cart || (int) $cart->id <= 0 || $context === null || !$context->controller instanceof \FrontController
            || !self::placesBeforePayment($context->controller)) {
            return null;
        }

        if (!$this->requirement->isMet($cart)) {
            throw new PointMissing($this->texts->noPoint());
        }

        return null;
    }

    /**
     * @return bool
     */
    private static function placesBeforePayment(\FrontController $controller)
    {
        $page = (string) $controller->php_self;
        if ($page === '' && $controller instanceof \ModuleFrontController) {
            $page = 'module-' . $controller->module->name;
        }

        foreach (self::BEFORE_PAYMENT as $known) {
            if ($page === $known || strpos($page, $known . '-') === 0) {
                return true;
            }
        }

        return false;
    }
}
